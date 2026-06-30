#!/usr/bin/env bash
# Creates a local venv for Moodle Proctor embedded Python (no root required).
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
VENV_DIR="${PROCTOR_VENV_DIR:-${SCRIPT_DIR}/venv}"
REQ_FILE="${SCRIPT_DIR}/requirements.txt"

if ! command -v python3 >/dev/null 2>&1; then
    echo "python3 not found in PATH" >&2
    exit 1
fi

if [ ! -d "${VENV_DIR}" ]; then
    python3 -m venv "${VENV_DIR}"
fi

PIP="${VENV_DIR}/bin/pip"
if [ ! -x "${PIP}" ]; then
    PIP="${VENV_DIR}/Scripts/pip.exe"
fi

"${PIP}" install --upgrade pip
"${PIP}" install -r "${REQ_FILE}"

PYTHON="${VENV_DIR}/bin/python"
if [ ! -x "${PYTHON}" ]; then
    PYTHON="${VENV_DIR}/Scripts/python.exe"
fi

"${PYTHON}" -c "import cv2; import numpy" 
echo "venv ready: ${VENV_DIR}"
