#!/usr/bin/env python3
"""
Moodle Proctor — server-side Chilean ID card OCR.

Reads a single still capture of the front of a Chilean Cédula de Identidad
(cropped to the card), crops each field zone, preprocesses with OpenCV and
runs Tesseract (via pytesseract) per field. Prints a JSON object to stdout.

Usage:
    id_card_ocr.py /absolute/path/to/id_card.jpg [lang]

The default OCR language is "spa". Tesseract must be installed on the host
(apt install tesseract-ocr tesseract-ocr-spa) and the pytesseract package in
the plugin venv.
"""
from __future__ import annotations

import json
import re
import sys
from pathlib import Path

# Field zones relative to the cropped card (must mirror amd/src/id_card_detect.js
# CARD_LAYOUT). x, y, w, h are fractions of the card image.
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

NAME_WHITELIST = "ABCDEFGHIJKLMNOPQRSTUVWXYZÁÉÍÓÚÑ "
RUT_WHITELIST = "0123456789.-kK"
DATE_WHITELIST = "0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ./- "

LABEL_NOISE = re.compile(
    r"\b(NACIONALIDAD|SEXO|CHILENA|CHILE|REPUBLICA|REP[ÚU]BLICA|CEDULA|C[ÉE]DULA|"
    r"IDENTIDAD|DOCUMENTO|EMISION|EMISI[ÓO]N|VENCIMIENTO|FECHA|NUMERO|N[ÚU]MERO|"
    r"NOMBRES|NOMBRE|APELLIDOS|APELLIDO|RUN|RUT|SERVICIO|REGISTRO|CIVIL)\b",
    re.IGNORECASE,
)


def _largest_text_image(crop):
    """Preprocess a field crop for OCR: grayscale, upscale, Otsu threshold."""
    import cv2

    if crop is None or crop.size == 0:
        return None
    gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
    scale = 3
    gray = cv2.resize(gray, None, fx=scale, fy=scale, interpolation=cv2.INTER_CUBIC)
    gray = cv2.bilateralFilter(gray, 5, 40, 40)
    _, binary = cv2.threshold(gray, 0, 255, cv2.THRESH_BINARY + cv2.THRESH_OTSU)
    # Ensure dark text on light background.
    if binary.mean() < 127:
        binary = cv2.bitwise_not(binary)
    return binary


def _crop_zone(img, zone):
    """Crop a field zone (with small vertical padding) from the card image."""
    h, w = img.shape[:2]
    pad_y = zone["h"] * 0.25
    y0 = max(0, int((zone["y"] - pad_y) * h))
    y1 = min(h, int((zone["y"] + zone["h"] + pad_y) * h))
    x0 = max(0, int(zone["x"] * w))
    x1 = min(w, int((zone["x"] + zone["w"]) * w))
    if x1 <= x0 or y1 <= y0:
        return None
    return img[y0:y1, x0:x1]


def _ocr(image, lang, whitelist, psm=7):
    import pytesseract

    if image is None:
        return ""
    config = f"--psm {psm} --oem 1"
    if whitelist:
        config += f" -c tessedit_char_whitelist={whitelist}"
    try:
        text = pytesseract.image_to_string(image, lang=lang, config=config)
    except Exception:
        text = pytesseract.image_to_string(image, config=config)
    return text.strip()


def _clean_name(text):
    text = LABEL_NOISE.sub(" ", text or "")
    text = re.sub(r"[^A-Za-zÁÉÍÓÚÑáéíóúñ ]", " ", text)
    text = re.sub(r"\s+", " ", text).strip().upper()
    words = [w for w in text.split(" ") if len(w) >= 2]
    return " ".join(words[:2])


def _extract_rut(text):
    if not text:
        return ""
    clean = re.sub(r"[^0-9kK]", "", text.replace("O", "0").replace("o", "0"))
    m = re.search(r"(\d{7,8})([\dkK])$", clean)
    if not m:
        m = re.search(r"(\d{7,8})([\dkK])", clean)
    if not m:
        return ""
    return f"{m.group(1)}-{m.group(2).lower()}"


def _validate_rut(rut):
    if not rut or "-" not in rut:
        return False
    num, dv = rut.split("-", 1)
    if not num.isdigit():
        return False
    total = 0
    mult = 2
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


def _extract_date(text):
    if not text:
        return ""
    up = text.upper()
    m = re.search(
        r"(\d{1,2})\s*(ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC)[A-Z]*\s*(\d{4})",
        up,
    )
    if m:
        return f"{m.group(1)} {m.group(2)} {m.group(3)}"
    m = re.search(r"(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})", up)
    if m:
        return m.group(0)
    return ""


def _extract_sexo(text):
    m = re.search(r"\b([MF])\b", (text or "").upper())
    return m.group(1) if m else ""


def _extract_docnumber(text):
    clean = re.sub(r"[^0-9]", "", (text or "").replace("O", "0"))
    m = re.search(r"\d{8,12}", clean)
    return m.group(0) if m else ""


def _is_plausible_name(name):
    if not name:
        return False
    words = name.split(" ")
    if len(words) < 2 or len(words) > 6:
        return False
    if not re.search(r"[AEIOUÁÉÍÓÚ]", name):
        return False
    return True


def parse_card(image_path: Path, lang: str = "spa") -> dict:
    import cv2

    img = cv2.imread(str(image_path))
    if img is None:
        return {"error": "cannot_read_image"}

    texts = {}
    for key, zone in CARD_LAYOUT.items():
        crop = _crop_zone(img, zone)
        prepared = _largest_text_image(crop)
        if key == "rut":
            whitelist = RUT_WHITELIST
        elif key in ("apellidos", "nombres", "nacionalidad"):
            whitelist = NAME_WHITELIST
        elif key == "sexo":
            whitelist = "MF "
        else:
            whitelist = DATE_WHITELIST
        texts[key] = _ocr(prepared, lang, whitelist)

    apellidos = _clean_name(texts.get("apellidos", ""))
    nombres = _clean_name(texts.get("nombres", ""))
    fullname_parts = [p for p in (apellidos, nombres) if p]
    fullname = " ".join(fullname_parts).strip()
    if not _is_plausible_name(fullname):
        fullname = ""

    rut = _extract_rut(texts.get("rut", ""))

    return {
        "rut": rut,
        "rutdisplay": _format_rut(rut),
        "rutvalid": _validate_rut(rut),
        "apellidos": apellidos,
        "nombres": nombres,
        "fullname": fullname,
        "birthdate": _extract_date(texts.get("fechanac", "")),
        "nacionalidad": _clean_name(texts.get("nacionalidad", "")),
        "sexo": _extract_sexo(texts.get("sexo", "")),
        "numdoc": _extract_docnumber(texts.get("numdoc", "")),
        "fechaemision": _extract_date(texts.get("fechaemision", "")),
        "fechavenc": _extract_date(texts.get("fechavenc", "")),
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
