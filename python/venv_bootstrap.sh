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

if ! resolve_venv_python >/dev/null 2>&1; then
    rm -rf "${VENV_DIR}"
    python3 -m venv "${VENV_DIR}"
fi

PYTHON="$(resolve_venv_python)"
if [ ! -x "${PYTHON}" ]; then
    echo "venv python not found after creation: ${VENV_DIR}" >&2
    exit 1
fi

"${PYTHON}" -m pip install --upgrade pip
"${PYTHON}" -m pip install --no-cache-dir -r "${REQ_FILE}"
"${PYTHON}" -c "import cv2; import numpy"
echo "venv ready: ${VENV_DIR}"
