#!/usr/bin/env bash
# Creates a local venv for Moodle Proctor embedded Python (no root required).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VENV_DIR="${PROCTOR_VENV_DIR:-${SCRIPT_DIR}/venv}"
REQ_FILE="${SCRIPT_DIR}/requirements.txt"
GET_PIP="${SCRIPT_DIR}/get-pip.py"

if ! command -v python3 >/dev/null 2>&1; then
    echo "python3 not found in PATH" >&2
    exit 1
fi

resolve_venv_python() {
    if [ -x "${VENV_DIR}/bin/python" ]; then
        echo "${VENV_DIR}/bin/python"
        return 0
    fi
    if [ -x "${VENV_DIR}/Scripts/python.exe" ]; then
        echo "${VENV_DIR}/Scripts/python.exe"
        return 0
    fi
    return 1
}

venv_has_pip() {
    local py="$1"
    "${py}" -m pip --version >/dev/null 2>&1
}

create_venv() {
    rm -rf "${VENV_DIR}"
    if python3 -m venv --help 2>/dev/null | grep -q '\--upgrade-deps'; then
        python3 -m venv --upgrade-deps "${VENV_DIR}"
    else
        python3 -m venv "${VENV_DIR}"
    fi
}

ensure_pip_in_venv() {
    local py="$1"
    if venv_has_pip "${py}"; then
        return 0
    fi

    if "${py}" -m ensurepip --upgrade 2>&1; then
        venv_has_pip "${py}" && return 0
    fi

    if [ ! -f "${GET_PIP}" ]; then
        if command -v curl >/dev/null 2>&1; then
            curl -fsSL https://bootstrap.pypa.io/get-pip.py -o "${GET_PIP}" || true
        elif command -v wget >/dev/null 2>&1; then
            wget -q -O "${GET_PIP}" https://bootstrap.pypa.io/get-pip.py || true
        fi
    fi

    if [ ! -f "${GET_PIP}" ]; then
        echo "get-pip.py not found and could not download" >&2
        return 1
    fi

    "${py}" "${GET_PIP}" --no-warn-script-location
    venv_has_pip "${py}"
}

if ! resolve_venv_python >/dev/null 2>&1; then
    create_venv
fi

PYTHON="$(resolve_venv_python)"
if [ ! -x "${PYTHON}" ]; then
    echo "venv python not found after creation: ${VENV_DIR}" >&2
    exit 1
fi

if ! ensure_pip_in_venv "${PYTHON}"; then
    echo "Recreating venv because pip is missing..." >&2
    create_venv
    PYTHON="$(resolve_venv_python)"
    if ! ensure_pip_in_venv "${PYTHON}"; then
        echo "pip not available in venv after ensurepip/get-pip" >&2
        exit 1
    fi
fi

"${PYTHON}" -m pip install --upgrade pip
"${PYTHON}" -m pip install --no-cache-dir -r "${REQ_FILE}"
"${PYTHON}" -c "import cv2; import numpy; import pytesseract" || true
"${PYTHON}" -c "import easyocr" || echo "WARNING: easyocr not installed yet (pip install -r requirements.txt)" >&2
echo "venv ready: ${VENV_DIR}"

if command -v tesseract >/dev/null 2>&1; then
    echo "tesseract: $(tesseract --version 2>&1 | head -n 1)"
else
    echo "WARNING: tesseract binary not found in PATH. Install with: apt install tesseract-ocr tesseract-ocr-spa" >&2
fi
