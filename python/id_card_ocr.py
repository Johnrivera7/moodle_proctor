#!/usr/bin/env python3
"""
Moodle Proctor — server-side Chilean ID card OCR.

Reads a still capture of the front of a Chilean Cédula de Identidad (cropped to
the card), runs Tesseract over the whole card with layout analysis and then
extracts each field by locating its printed label (APELLIDOS, NOMBRES, …) and
reading the value that follows. This label-based approach is far more robust to
small misalignments than cropping fixed coordinate zones.

Usage:
    id_card_ocr.py /absolute/path/to/id_card.jpg [lang]

Tesseract must be installed on the host (apt install tesseract-ocr
tesseract-ocr-spa) and pytesseract in the plugin venv.
"""
from __future__ import annotations

import json
import re
import sys
from pathlib import Path

MONTHS = "ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC"

LABEL_WORDS = [
    "APELLIDOS", "APELLIDO", "NOMBRES", "NOMBRE", "NACIONALIDAD", "SEXO",
    "FECHA", "NACIMIENTO", "DOCUMENTO", "EMISION", "EMISIÓN", "VENCIMIENTO",
    "RUN", "RUT", "REPUBLICA", "REPÚBLICA", "CHILE", "CEDULA", "CÉDULA",
    "IDENTIDAD", "SERVICIO", "REGISTRO", "CIVIL", "NUMERO", "NÚMERO",
]
LABEL_RE = re.compile(r"\b(" + "|".join(LABEL_WORDS) + r")\b", re.IGNORECASE)


def _preprocess(img):
    """Grayscale + upscale the whole card for Tesseract."""
    import cv2

    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape[:2]
    if w < 1500:
        scale = 1500.0 / float(max(w, 1))
        gray = cv2.resize(gray, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    gray = clahe.apply(gray)
    return gray


def _image_to_lines(image, lang):
    """Return reconstructed text lines with their vertical position."""
    import pytesseract
    from pytesseract import Output

    config = "--psm 3 --oem 1"
    try:
        data = pytesseract.image_to_data(image, lang=lang, config=config, output_type=Output.DICT)
    except Exception:
        data = pytesseract.image_to_data(image, config=config, output_type=Output.DICT)

    groups = {}
    n = len(data["text"])
    for i in range(n):
        word = (data["text"][i] or "").strip()
        if not word:
            continue
        try:
            conf = float(data["conf"][i])
        except (TypeError, ValueError):
            conf = -1
        if conf < 10:
            continue
        key = (data["block_num"][i], data["par_num"][i], data["line_num"][i])
        groups.setdefault(key, {"words": [], "top": data["top"][i], "left": data["left"][i]})
        groups[key]["words"].append(word)
        groups[key]["top"] = min(groups[key]["top"], data["top"][i])

    lines = []
    for info in groups.values():
        text = " ".join(info["words"]).strip()
        if text:
            lines.append({"text": text, "top": info["top"], "left": info["left"]})
    lines.sort(key=lambda ln: (ln["top"], ln["left"]))
    return lines


def _clean_letters(text):
    text = re.sub(r"[^A-Za-zÁÉÍÓÚÑáéíóúñ ]", " ", text or "")
    text = re.sub(r"\s+", " ", text).strip().upper()
    words = [w for w in text.split(" ") if len(w) >= 2]
    return " ".join(words)


def _is_label_line(text):
    stripped = LABEL_RE.sub(" ", text or "")
    letters = re.sub(r"[^A-Za-zÁÉÍÓÚÑáéíóúñ]", "", stripped)
    return len(letters) < 2


def _value_after(lines, labels, max_lines=1):
    """Find the value following a label: inline first, else the next non-label line(s)."""
    labels_up = [lbl.upper() for lbl in labels]
    for i, ln in enumerate(lines):
        up = ln["text"].upper()
        if not any(lbl in up for lbl in labels_up):
            continue
        # Inline value (text on the same line after the label word).
        inline = LABEL_RE.sub(" ", ln["text"])
        inline = re.sub(r"\s+", " ", inline).strip()
        if len(re.sub(r"[^A-Za-z0-9]", "", inline)) >= 2:
            return inline
        # Otherwise look at following lines.
        collected = []
        j = i + 1
        while j < len(lines) and len(collected) < max_lines:
            if not _is_label_line(lines[j]["text"]):
                collected.append(lines[j]["text"])
            elif collected:
                break
            j += 1
        if collected:
            return " ".join(collected).strip()
    return ""


def _extract_name(lines, labels):
    raw = _value_after(lines, labels, max_lines=1)
    name = _clean_letters(raw)
    words = name.split(" ")
    return " ".join(words[:2])


def _extract_rut(text):
    if not text:
        return ""
    clean = re.sub(r"[^0-9kK]", "", text.replace("O", "0").replace("o", "0"))
    m = re.search(r"(\d{7,8})([\dkK])$", clean) or re.search(r"(\d{7,8})([\dkK])", clean)
    if not m:
        return ""
    return f"{m.group(1)}-{m.group(2).lower()}"


def _validate_rut(rut):
    if not rut or "-" not in rut:
        return False
    num, dv = rut.split("-", 1)
    if not num.isdigit():
        return False
    total, mult = 0, 2
    for digit in reversed(num):
        total += int(digit) * mult
        mult = 2 if mult == 7 else mult + 1
    expected = 11 - (total % 11)
    check = "0" if expected == 11 else ("k" if expected == 10 else str(expected))
    return check == dv.lower()


def _format_rut(rut):
    if not rut or "-" not in rut:
        return rut
    num, dv = rut.split("-", 1)
    if not num.isdigit():
        return rut
    grouped = ""
    for i, digit in enumerate(reversed(num)):
        if i and i % 3 == 0:
            grouped = "." + grouped
        grouped = digit + grouped
    return f"{grouped}-{dv}"


def _find_dates(text):
    up = (text or "").upper()
    dates = re.findall(rf"\d{{1,2}}\s*(?:{MONTHS})[A-Z]*\s*\d{{4}}", up)
    if not dates:
        dates = re.findall(r"\d{1,2}[\/\-\.]\d{1,2}[\/\-\.]\d{2,4}", up)
    return [re.sub(r"\s+", " ", d).strip() for d in dates]


def parse_card(image_path: Path, lang: str = "spa") -> dict:
    import cv2

    img = cv2.imread(str(image_path))
    if img is None:
        return {"error": "cannot_read_image"}

    prepared = _preprocess(img)
    lines = _image_to_lines(prepared, lang)
    full_text = "\n".join(ln["text"] for ln in lines)

    apellidos = _extract_name(lines, ["APELLIDOS", "APELLIDO"])
    nombres = _extract_name(lines, ["NOMBRES", "NOMBRE"])
    fullname_parts = [p for p in (apellidos, nombres) if p]
    fullname = " ".join(fullname_parts).strip()

    # Nationality + sex usually share one value line ("CHILENA   M").
    natline = _value_after(lines, ["NACIONALIDAD"], max_lines=1)
    nacionalidad = _clean_letters(natline)
    sexo_match = re.search(r"\b([MF])\b", natline.upper())
    sexo = sexo_match.group(1) if sexo_match else ""
    if nacionalidad.endswith(" M") or nacionalidad.endswith(" F"):
        nacionalidad = nacionalidad[:-2].strip()

    # Birth date + document number share one value line.
    birthline = _value_after(lines, ["NACIMIENTO"], max_lines=1)
    birthdates = _find_dates(birthline)
    birthdate = birthdates[0] if birthdates else ""
    docmatch = re.search(r"\d{8,12}", re.sub(r"[^0-9]", "", birthline.replace("O", "0")))
    numdoc = docmatch.group(0) if docmatch else ""
    if not numdoc:
        docline = _value_after(lines, ["DOCUMENTO"], max_lines=1)
        docmatch = re.search(r"\d{8,12}", re.sub(r"[^0-9]", "", docline.replace("O", "0")))
        numdoc = docmatch.group(0) if docmatch else ""

    # Issue + expiry dates share one value line.
    emitline = _value_after(lines, ["EMISION", "EMISIÓN", "EMISI"], max_lines=1)
    emitdates = _find_dates(emitline)
    fechaemision = emitdates[0] if emitdates else ""
    fechavenc = emitdates[1] if len(emitdates) > 1 else ""
    if not fechavenc:
        vencline = _value_after(lines, ["VENCIMIENTO"], max_lines=1)
        vdates = _find_dates(vencline)
        fechavenc = vdates[0] if vdates else ""

    rut = _extract_rut(full_text)

    return {
        "rut": rut,
        "rutdisplay": _format_rut(rut),
        "rutvalid": _validate_rut(rut),
        "apellidos": apellidos,
        "nombres": nombres,
        "fullname": fullname,
        "birthdate": birthdate,
        "nacionalidad": nacionalidad,
        "sexo": sexo,
        "numdoc": numdoc,
        "fechaemision": fechaemision,
        "fechavenc": fechavenc,
        "engine": "tesseract-server",
    }


def main() -> None:
    if len(sys.argv) < 2:
        print("Usage: id_card_ocr.py /absolute/path/to/id_card.jpg [lang]", file=sys.stderr)
        sys.exit(2)

    image_arg = sys.argv[1]
    lang = sys.argv[2] if len(sys.argv) > 2 else "spa"

    if not image_arg.startswith("/") and not (len(image_arg) > 1 and image_arg[1] == ":"):
        print("Image path must be absolute", file=sys.stderr)
        sys.exit(2)

    image_path = Path(image_arg)
    if not image_path.is_file():
        print(f"Image not found: {image_path}", file=sys.stderr)
        sys.exit(1)

    try:
        import cv2  # noqa: F401
    except ImportError:
        print("opencv-python-headless is not installed in the plugin venv", file=sys.stderr)
        sys.exit(3)
    try:
        import pytesseract  # noqa: F401
    except ImportError:
        print("pytesseract is not installed in the plugin venv", file=sys.stderr)
        sys.exit(3)

    try:
        result = parse_card(image_path, lang)
        print(json.dumps(result))
        sys.exit(0)
    except Exception as exc:  # noqa: BLE001
        print(f"ocr error: {exc}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
