#!/usr/bin/env python3
"""
Moodle Proctor — embedded face counter with bounding boxes and reference match.

Reads one job JSON file (absolute path as sole CLI argument), detects faces with
OpenCV YuNet, optionally checks the largest face is the enrolled person with
SFace (cosine similarity x100 vs the reference image), writes result JSON and
removes the job file. Without the ONNX models it falls back to a Haar face count.
"""
from __future__ import annotations

import json
import sys
import time
from pathlib import Path


def _face_list(faces, img_w: int, img_h: int) -> list[dict]:
    """Convert OpenCV detections to serializable boxes."""
    items = []
    if faces is None:
        return items
    for (x, y, w, h) in faces:
        items.append({
            "x": int(x),
            "y": int(y),
            "w": int(w),
            "h": int(h),
        })
    return items


MODELS_DIR = Path(__file__).resolve().parent / "models"
YUNET_MODEL = MODELS_DIR / "face_detection_yunet_2023mar.onnx"
SFACE_MODEL = MODELS_DIR / "face_recognition_sface_2021dec.onnx"
# YuNet runs on images at most this wide/tall; boxes are scaled back to the original.
DETECT_MAX_SIDE = 1280
DETECT_SCORE = 0.7


def models_available() -> bool:
    """YuNet + SFace present and supported by this OpenCV build."""
    try:
        import cv2
    except ImportError:
        return False
    return (
        YUNET_MODEL.is_file()
        and SFACE_MODEL.is_file()
        and hasattr(cv2, "FaceDetectorYN")
        and hasattr(cv2, "FaceRecognizerSF")
    )


def _detect_yunet(img):
    """Detect faces with YuNet. Returns rows [x, y, w, h, 10 landmarks, score] in original pixels."""
    import cv2
    import numpy as np

    h, w = img.shape[:2]
    scale = min(1.0, DETECT_MAX_SIDE / float(max(w, h)))
    work = img if scale == 1.0 else cv2.resize(img, (int(w * scale), int(h * scale)))
    wh, ww = work.shape[:2]
    detector = cv2.FaceDetectorYN.create(str(YUNET_MODEL), "", (ww, wh), DETECT_SCORE, 0.3, 5000)
    _, faces = detector.detect(work)
    if faces is None:
        return np.zeros((0, 15), dtype=np.float32)
    if scale != 1.0:
        faces = faces.copy()
        faces[:, :14] /= scale
    return faces


def _yunet_boxes(faces, img_w: int, img_h: int) -> list[dict]:
    items = []
    for row in faces:
        x, y, fw, fh = (int(round(v)) for v in row[:4])
        x = max(0, x)
        y = max(0, y)
        items.append({
            "x": x,
            "y": y,
            "w": int(min(fw, img_w - x)),
            "h": int(min(fh, img_h - y)),
            "score": round(float(row[14]), 3),
        })
    return items


def _largest(faces):
    return max(faces, key=lambda r: float(r[2]) * float(r[3]))


def _sface_feature(recognizer, img, face_row):
    aligned = recognizer.alignCrop(img, face_row)
    return recognizer.feature(aligned)


def _identity_score(img, faces, reference_path: Path | None) -> float | None:
    """SFace cosine similarity (x100) between the largest live face and the reference face."""
    if reference_path is None or not reference_path.is_file() or len(faces) == 0:
        return None
    import cv2

    ref = cv2.imread(str(reference_path))
    if ref is None:
        return None
    ref_faces = _detect_yunet(ref)
    if len(ref_faces) == 0:
        return None
    recognizer = cv2.FaceRecognizerSF.create(str(SFACE_MODEL), "")
    live_feat = _sface_feature(recognizer, img, _largest(faces))
    ref_feat = _sface_feature(recognizer, ref, _largest(ref_faces))
    cosine = recognizer.match(live_feat, ref_feat, cv2.FaceRecognizerSF_FR_COSINE)
    return max(0.0, min(100.0, float(cosine) * 100.0))


def _detect_haar(img):
    """Fallback detector when the ONNX models are missing (face count only, no identity)."""
    import cv2

    cascade = cv2.CascadeClassifier(cv2.data.haarcascades + "haarcascade_frontalface_default.xml")
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    faces = cascade.detectMultiScale(gray, scaleFactor=1.1, minNeighbors=5, minSize=(30, 30))
    return faces if faces is not None else []


def detect_faces(image_path: Path, reference_path: Path | None = None, match_threshold: int = 36) -> dict:
    """Count faces and, with a reference, check it is the same person (YuNet + SFace)."""
    try:
        import cv2
    except ImportError as exc:
        raise RuntimeError(
            "opencv-python-headless is not installed in the plugin venv"
        ) from exc

    img = cv2.imread(str(image_path))
    if img is None:
        return {
            "face_count": -1,
            "alert": True,
            "alert_reason": "cannot_read_image",
            "error": "cannot_read_image",
            "faces": [],
            "image_width": 0,
            "image_height": 0,
        }

    img_h, img_w = img.shape[:2]
    engine = "sface" if models_available() else "haar"
    if engine == "sface":
        faces = _detect_yunet(img)
        facelist = _yunet_boxes(faces, img_w, img_h)
    else:
        faces = _detect_haar(img)
        facelist = _face_list(faces, img_w, img_h)
    count = len(facelist)

    alert = count != 1
    reason = "ok"
    if count > 1:
        reason = "multiple_faces"
    elif count == 0:
        reason = "no_face"

    identity_score = None
    if engine == "sface" and count >= 1 and reference_path is not None:
        identity_score = _identity_score(img, faces, reference_path)
        if identity_score is not None and identity_score < match_threshold and reason == "ok":
            alert = True
            reason = "identity_mismatch"

    result = {
        "face_count": int(count),
        "alert": alert,
        "alert_reason": reason,
        "faces": facelist,
        "image_width": int(img_w),
        "image_height": int(img_h),
        "engine": engine,
    }
    if identity_score is not None:
        result["identity_match_score"] = round(identity_score, 2)
    return result


def validate_job_payload(data: dict) -> tuple[int, Path, Path, Path | None, int]:
    """Validate job JSON schema before processing."""
    if not isinstance(data, dict):
        raise ValueError("job must be a JSON object")

    snapshotid = data.get("snapshotid")
    if not isinstance(snapshotid, int) or snapshotid <= 0:
        raise ValueError("snapshotid must be a positive integer")

    image = data.get("image")
    result = data.get("result")
    if not isinstance(image, str) or not isinstance(result, str):
        raise ValueError("image and result must be strings")

    image_path = Path(image)
    result_path = Path(result)
    if not image_path.is_absolute() or not result_path.is_absolute():
        raise ValueError("image and result must be absolute paths")

    reference = data.get("reference_image")
    reference_path = None
    if isinstance(reference, str) and reference != "":
        reference_path = Path(reference)
        if not reference_path.is_absolute():
            raise ValueError("reference_image must be absolute")

    threshold = data.get("match_threshold", 36)
    if not isinstance(threshold, int):
        threshold = int(threshold)

    return snapshotid, image_path, result_path, reference_path, threshold


def process_job(job_path: Path) -> dict:
    """Process a single job file."""
    raw = job_path.read_text(encoding="utf-8")
    data = json.loads(raw)
    snapshotid, image_path, result_path, reference_path, threshold = validate_job_payload(data)

    if not image_path.is_file():
        raise FileNotFoundError(f"image not found: {image_path}")

    result = detect_faces(image_path, reference_path, threshold)
    result["snapshotid"] = snapshotid
    result["processed"] = int(time.time())

    result_path.parent.mkdir(parents=True, exist_ok=True)
    result_path.write_text(json.dumps(result, indent=2), encoding="utf-8")
    job_path.unlink(missing_ok=True)
    return result


def main() -> None:
    if len(sys.argv) != 2:
        print("Usage: face_counter.py /absolute/path/to/job_N.json", file=sys.stderr)
        sys.exit(2)

    job_arg = sys.argv[1]
    if not job_arg.startswith("/") and not (len(job_arg) > 1 and job_arg[1] == ":"):
        print("Job path must be absolute", file=sys.stderr)
        sys.exit(2)

    job_path = Path(job_arg).resolve()
    if not job_path.is_file():
        print(f"Job file not found: {job_path}", file=sys.stderr)
        sys.exit(1)

    try:
        outcome = process_job(job_path)
        print(json.dumps(outcome))
        sys.exit(0)
    except (json.JSONDecodeError, ValueError, FileNotFoundError) as exc:
        print(str(exc), file=sys.stderr)
        sys.exit(1)
    except Exception as exc:
        print(f"unexpected error: {exc}", file=sys.stderr)
        sys.exit(1)


if __name__ == "__main__":
    main()
