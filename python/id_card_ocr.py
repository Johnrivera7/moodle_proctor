#!/usr/bin/env python3
"""
Moodle Proctor — server-side Chilean ID card OCR (hybrid).

Strategy (most robust first):
  1. EasyOCR (es+en) — deep learning, best on mobile captures
  2. Label-based line parsing (APELLIDOS, NOMBRES, …)
  3. Fixed zone crops + Tesseract (psm 7)
  4. Regex over full card text for RUN and dates

Optional debug sidecar when PROCTOR_OCR_DEBUG=1 or 4th CLI arg "debug".
"""
from __future__ import annotations

import json
import os
import re
import sys
from pathlib import Path

MONTHS = "ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC"

CARD_LAYOUT = {
    "rut": {"x": 0.04, "y": 0.86, "w": 0.50, "h": 0.12},
    "apellidos": {"x": 0.35, "y": 0.28, "w": 0.60, "h": 0.09},
    "nombres": {"x": 0.35, "y": 0.37, "w": 0.60, "h": 0.09},
    "nacionalidad": {"x": 0.35, "y": 0.46, "w": 0.26, "h": 0.08},
    "sexo": {"x": 0.61, "y": 0.46, "w": 0.20, "h": 0.08},
    "fechanac": {"x": 0.35, "y": 0.55, "w": 0.26, "h": 0.08},
    "numdoc": {"x": 0.61, "y": 0.55, "w": 0.34, "h": 0.08},
    "fechaemision": {"x": 0.35, "y": 0.64, "w": 0.26, "h": 0.08},
    "fechavenc": {"x": 0.61, "y": 0.64, "w": 0.34, "h": 0.08},
}

LABEL_WORDS = [
    "APELLIDOS", "APELLIDO", "NOMBRES", "NOMBRE", "NACIONALIDAD", "SEXO",
    "FECHA", "NACIMIENTO", "DOCUMENTO", "EMISION", "EMISIÓN", "VENCIMIENTO",
    "RUN", "RUT", "REPUBLICA", "REPÚBLICA", "CHILE", "CEDULA", "CÉDULA",
    "IDENTIDAD", "SERVICIO", "REGISTRO", "CIVIL", "NUMERO", "NÚMERO",
]
LABEL_RE = re.compile(r"\b(" + "|".join(LABEL_WORDS) + r")\b", re.IGNORECASE)

_EASYOCR_READER = None


def _has_easyocr() -> bool:
    try:
        import easyocr  # noqa: F401
        return True
    except ImportError:
        return False


def _easyocr_model_dir() -> str:
    custom = os.environ.get("PROCTOR_EASYOCR_MODELS", "").strip()
    if custom:
        path = Path(custom)
        path.mkdir(parents=True, exist_ok=True)
        return str(path)
    return ""


def _get_easyocr_reader():
    global _EASYOCR_READER
    if _EASYOCR_READER is not None:
        return _EASYOCR_READER
    import easyocr

    kwargs = {"gpu": False, "verbose": False}
    model_dir = _easyocr_model_dir()
    if model_dir:
        kwargs["model_storage_directory"] = model_dir
        kwargs["download_enabled"] = True
    _EASYOCR_READER = easyocr.Reader(["es", "en"], **kwargs)
    return _EASYOCR_READER


def _easyocr_to_lines(img) -> list[dict]:
    """Run EasyOCR and group detections into horizontal lines."""
    if not _has_easyocr():
        return []
    reader = _get_easyocr_reader()
    try:
        results = reader.readtext(img, paragraph=False, min_size=8, text_threshold=0.5)
    except Exception:
        return []

    items = []
    for bbox, text, conf in results:
        text = (text or "").strip()
        if not text or conf < 0.2:
            continue
        cy = sum(float(p[1]) for p in bbox) / 4.0
        cx = sum(float(p[0]) for p in bbox) / 4.0
        items.append({"text": text, "top": cy, "left": cx, "conf": float(conf)})

    items.sort(key=lambda it: (it["top"], it["left"]))
    lines: list[dict] = []
    for item in items:
        if lines and abs(item["top"] - lines[-1]["top"]) < 22:
            lines[-1]["text"] = (lines[-1]["text"] + " " + item["text"]).strip()
        else:
            lines.append({"text": item["text"], "top": item["top"]})
    return lines


def _merge_line_lists(*sources: list[dict]) -> list[dict]:
    merged: list[dict] = []
    seen = set()
    for source in sources:
        for ln in source:
            text = (ln.get("text") or "").strip()
            if not text or text in seen:
                continue
            seen.add(text)
            merged.append({"text": text, "top": ln.get("top", 0)})
    merged.sort(key=lambda ln: ln.get("top", 0))
    return merged


def _preprocess(img, scale_min=1800):
    import cv2

    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    h, w = gray.shape[:2]
    if w < scale_min:
        scale = scale_min / float(max(w, 1))
        gray = cv2.resize(gray, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    clahe = cv2.createCLAHE(clipLimit=2.5, tileGridSize=(8, 8))
    gray = clahe.apply(gray)
    denoised = cv2.bilateralFilter(gray, 5, 50, 50)
    return denoised


def _preprocess_zone(crop):
    import cv2

    if crop is None or crop.size == 0:
        return None
    gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
    gray = cv2.resize(gray, None, fx=4, fy=4, interpolation=cv2.INTER_CUBIC)
    _, binary = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    if binary.mean() < 127:
        binary = cv2.bitwise_not(binary)
    return binary


def _crop_zone(img, zone):
    h, w = img.shape[:2]
    pad = 0.15
    y0 = max(0, int((zone["y"] - zone["h"] * pad) * h))
    y1 = min(h, int((zone["y"] + zone["h"] * (1 + pad)) * h))
    x0 = max(0, int(zone["x"] * w))
    x1 = min(w, int((zone["x"] + zone["w"]) * w))
    if x1 <= x0 or y1 <= y0:
        return None
    return img[y0:y1, x0:x1]


def _ocr(image, lang, whitelist="", psm=7):
    try:
        import pytesseract
    except ImportError:
        return ""

    if image is None:
        return ""
    config = f"--psm {psm} --oem 1"
    if whitelist:
        config += f" -c tessedit_char_whitelist={whitelist}"
    try:
        return (pytesseract.image_to_string(image, lang=lang, config=config) or "").strip()
    except Exception:
        return (pytesseract.image_to_string(image, config=config) or "").strip()


def _full_text(image, lang):
    texts = []
    for psm in (6, 3, 4):
        t = _ocr(image, lang, psm=psm)
        if t:
            texts.append(t)
    return "\n".join(texts)


def _image_to_lines(image, lang):
    try:
        import pytesseract
        from pytesseract import Output
    except ImportError:
        return []

    config = "--psm 6 --oem 1"
    try:
        data = pytesseract.image_to_data(image, lang=lang, config=config, output_type=Output.DICT)
    except Exception:
        data = pytesseract.image_to_data(image, config=config, output_type=Output.DICT)

    groups = {}
    for i, word in enumerate(data["text"]):
        word = (word or "").strip()
        if not word:
            continue
        try:
            conf = float(data["conf"][i])
        except (TypeError, ValueError):
            conf = -1
        if conf < 5:
            continue
        key = (data["block_num"][i], data["par_num"][i], data["line_num"][i])
        groups.setdefault(key, {"words": [], "top": data["top"][i]})
        groups[key]["words"].append(word)
        groups[key]["top"] = min(groups[key]["top"], data["top"][i])

    lines = []
    for info in groups.values():
        text = " ".join(info["words"]).strip()
        if text:
            lines.append({"text": text, "top": info["top"]})
    lines.sort(key=lambda ln: ln["top"])
    return lines


def _clean_letters(text, max_words=4):
    text = LABEL_RE.sub(" ", text or "")
    text = re.sub(r"[^A-Za-zÁÉÍÓÚÑáéíóúñ ]", " ", text)
    text = re.sub(r"\s+", " ", text).strip().upper()
    words = [w for w in text.split(" ") if len(w) >= 2]
    return " ".join(words[:max_words])


def _is_label_line(text):
    stripped = LABEL_RE.sub(" ", text or "")
    return len(re.sub(r"[^A-Za-zÁÉÍÓÚÑáéíóúñ]", "", stripped)) < 2


def _value_after(lines, labels, max_lines=2):
    labels_up = [lbl.upper() for lbl in labels]
    for i, ln in enumerate(lines):
        up = ln["text"].upper()
        if not any(lbl in up for lbl in labels_up):
            continue
        inline = LABEL_RE.sub(" ", ln["text"])
        inline = re.sub(r"\s+", " ", inline).strip()
        if len(re.sub(r"[^A-Za-z0-9]", "", inline)) >= 3:
            return inline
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


def _extract_rut(text):
    if not text:
        return ""
    patterns = [
        r"(\d{1,2})[\.\s]?(\d{3})[\.\s]?(\d{3})[-–]?([\dkK])",
        r"(\d{7,8})[-–]?([\dkK])",
    ]
    for pat in patterns:
        m = re.search(pat, text.replace("O", "0").replace("o", "0"))
        if m:
            if len(m.groups()) == 4:
                return f"{m.group(1)}{m.group(2)}{m.group(3)}-{m.group(4).lower()}"
            return f"{m.group(1)}-{m.group(2).lower()}"
    return ""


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


def _pick(*values):
    for v in values:
        if v and str(v).strip():
            return str(v).strip()
    return ""


def _zone_ocr(img, lang):
    name_wl = "ABCDEFGHIJKLMNOPQRSTUVWXYZÁÉÍÓÚÑ "
    rut_wl = "0123456789.-kKRUN "
    date_wl = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ./- "
    out = {}
    for key, zone in CARD_LAYOUT.items():
        crop = _crop_zone(img, zone)
        prepared = _preprocess_zone(crop)
        if key == "rut":
            out[key] = _ocr(prepared, lang, rut_wl, 7)
        elif key in ("apellidos", "nombres", "nacionalidad"):
            out[key] = _ocr(prepared, lang, name_wl, 7)
        elif key == "sexo":
            out[key] = _ocr(prepared, lang, "MF ", 7)
        else:
            out[key] = _ocr(prepared, lang, date_wl, 7)
    return out


def _parse_from_labels(lines):
    apellidos = _clean_letters(_value_after(lines, ["APELLIDOS", "APELLIDO"], 1), 2)
    nombres = _clean_letters(_value_after(lines, ["NOMBRES", "NOMBRE"], 1), 2)
    natline = _value_after(lines, ["NACIONALIDAD"], 1)
    nacionalidad = _clean_letters(natline, 2)
    sexo_m = re.search(r"\b([MF])\b", natline.upper())
    sexo = sexo_m.group(1) if sexo_m else ""
    if nacionalidad.endswith(" M") or nacionalidad.endswith(" F"):
        nacionalidad = nacionalidad[:-2].strip()
    birthline = _value_after(lines, ["NACIMIENTO"], 1)
    birthdates = _find_dates(birthline)
    birthdate = birthdates[0] if birthdates else ""
    numdoc = ""
    doc_m = re.search(r"\d{8,12}", re.sub(r"[^0-9]", "", birthline.replace("O", "0")))
    if doc_m:
        numdoc = doc_m.group(0)
    emitline = _value_after(lines, ["EMISION", "EMISIÓN", "EMISI"], 1)
    emitdates = _find_dates(emitline)
    fechaemision = emitdates[0] if emitdates else ""
    fechavenc = emitdates[1] if len(emitdates) > 1 else ""
    if not fechavenc:
        vdates = _find_dates(_value_after(lines, ["VENCIMIENTO"], 1))
        fechavenc = vdates[0] if vdates else ""
    return {
        "apellidos": apellidos,
        "nombres": nombres,
        "nacionalidad": nacionalidad,
        "sexo": sexo,
        "birthdate": birthdate,
        "numdoc": numdoc,
        "fechaemision": fechaemision,
        "fechavenc": fechavenc,
    }


def _parse_from_zones(zone_texts):
    apellidos = _clean_letters(zone_texts.get("apellidos", ""), 2)
    nombres = _clean_letters(zone_texts.get("nombres", ""), 2)
    natline = zone_texts.get("nacionalidad", "") + " " + zone_texts.get("sexo", "")
    nacionalidad = _clean_letters(zone_texts.get("nacionalidad", ""), 2)
    sexo_m = re.search(r"\b([MF])\b", natline.upper())
    sexo = sexo_m.group(1) if sexo_m else ""
    birthdate = (_find_dates(zone_texts.get("fechanac", "")) or [""])[0]
    numdoc = ""
    doc_m = re.search(r"\d{8,12}", re.sub(r"[^0-9]", "", zone_texts.get("numdoc", "").replace("O", "0")))
    if doc_m:
        numdoc = doc_m.group(0)
    emitdates = _find_dates(zone_texts.get("fechaemision", "") + " " + zone_texts.get("fechavenc", ""))
    return {
        "apellidos": apellidos,
        "nombres": nombres,
        "nacionalidad": nacionalidad,
        "sexo": sexo,
        "birthdate": birthdate,
        "numdoc": numdoc,
        "fechaemision": emitdates[0] if emitdates else "",
        "fechavenc": emitdates[1] if len(emitdates) > 1 else (_find_dates(zone_texts.get("fechavenc", "")) or [""])[0],
        "rut": _extract_rut(zone_texts.get("rut", "")),
    }


def parse_card(image_path: Path, lang: str = "spa", debug: bool = False) -> dict:
    import cv2

    img = cv2.imread(str(image_path))
    if img is None:
        return {"error": "cannot_read_image"}

    prepared = _preprocess(img)
    lines_easy = _easyocr_to_lines(img)
    lines_tess = _image_to_lines(prepared, lang)
    lines = _merge_line_lists(lines_easy, lines_tess)
    full_text_parts = [_ocr(prepared, lang, psm=psm) for psm in (6, 3, 4)]
    full_text_parts.append("\n".join(ln["text"] for ln in lines_easy))
    full_text = "\n".join(p for p in full_text_parts if p)
    label_fields = _parse_from_labels(lines)
    zone_texts = _zone_ocr(img, lang)
    zone_fields = _parse_from_zones(zone_texts)

    label_easy = _parse_from_labels(lines_easy) if lines_easy else {}
    for key in label_fields:
        label_fields[key] = _pick(label_easy.get(key, ""), label_fields[key])

    apellidos = _pick(label_fields["apellidos"], zone_fields["apellidos"])
    nombres = _pick(label_fields["nombres"], zone_fields["nombres"])
    fullname = " ".join(p for p in (apellidos, nombres) if p).strip()

    rut = _pick(
        zone_fields.get("rut", ""),
        _extract_rut(full_text),
        _extract_rut("\n".join(ln["text"] for ln in lines)),
    )

    engines = []
    if lines_easy:
        engines.append("easyocr")
    engines.append("tesseract")
    engine = "+".join(engines) + "-hybrid"

    result = {
        "rut": rut,
        "rutdisplay": _format_rut(rut),
        "rutvalid": _validate_rut(rut),
        "apellidos": apellidos,
        "nombres": nombres,
        "fullname": fullname,
        "birthdate": _pick(label_fields["birthdate"], zone_fields["birthdate"], (_find_dates(full_text) or [""])[0]),
        "nacionalidad": _pick(label_fields["nacionalidad"], zone_fields["nacionalidad"]),
        "sexo": _pick(label_fields["sexo"], zone_fields["sexo"]),
        "numdoc": _pick(label_fields["numdoc"], zone_fields["numdoc"]),
        "fechaemision": _pick(label_fields["fechaemision"], zone_fields["fechaemision"]),
        "fechavenc": _pick(label_fields["fechavenc"], zone_fields["fechavenc"]),
        "engine": engine,
    }

    if debug:
        result["_debug"] = {
            "full_text": full_text[:4000],
            "lines_easy": [ln["text"] for ln in lines_easy],
            "lines_tesseract": [ln["text"] for ln in lines_tess],
            "lines_merged": [ln["text"] for ln in lines],
            "zones": zone_texts,
        }
        debug_path = image_path.with_suffix(".ocr.json")
        debug_path.write_text(json.dumps(result, indent=2, ensure_ascii=False), encoding="utf-8")

    if "_debug" in result and not debug:
        del result["_debug"]

    return result


def main() -> None:
    if len(sys.argv) < 2:
        print("Usage: id_card_ocr.py /absolute/path/to/id_card.jpg [lang] [debug]", file=sys.stderr)
        sys.exit(2)

    image_arg = sys.argv[1]
    lang = "spa"
    debug = os.environ.get("PROCTOR_OCR_DEBUG") == "1"
    if len(sys.argv) > 2:
        if sys.argv[2] == "debug":
            debug = True
        else:
            lang = sys.argv[2]
    if len(sys.argv) > 3 and sys.argv[3] == "debug":
        debug = True

    if not image_arg.startswith("/") and not (len(image_arg) > 1 and image_arg[1] == ":"):
        print("Image path must be absolute", file=sys.stderr)
        sys.exit(2)

    image_path = Path(image_arg)
    if not image_path.is_file():
        print(f"Image not found: {image_path}", file=sys.stderr)
        sys.exit(1)

    try:
        import cv2  # noqa: F401
    except ImportError as exc:
        print(f"missing dependency: {exc}", file=sys.stderr)
        sys.exit(3)
    if not _has_easyocr():
        try:
            import pytesseract  # noqa: F401
        except ImportError as exc:
            print(f"missing ocr dependency (easyocr or pytesseract): {exc}", file=sys.stderr)
            sys.exit(3)

    try:
        result = parse_card(image_path, lang, debug)
        out = dict(result)
        out.pop("_debug", None)
        print(json.dumps(out))
        sys.exit(0)
    except Exception as exc:  # noqa: BLE001
        print(f"ocr error: {exc}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
