#!/usr/bin/env python3
"""
Moodle Proctor — embedded face counter with bounding boxes and reference match.

Reads one job JSON file (absolute path as sole CLI argument), detects faces
with OpenCV, optionally compares largest face to enrollment reference image,
writes result JSON, and removes the job file.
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


def _largest_face_roi(gray, faces):
    """Return grayscale ROI of the largest detected face."""
    import cv2

    if faces is None or len(faces) == 0:
        return None
    largest = max(faces, key=lambda f: f[2] * f[3])
    x, y, w, h = largest
    roi = gray[y:y + h, x:x + w]
    if roi.size == 0:
        return None
    return cv2.resize(roi, (64, 64))


def _histogram_similarity(a, b) -> float:
    """Compare two grayscale face ROIs (0–100 score)."""
    import cv2

    hist_a = cv2.calcHist([a], [0], None, [64], [0, 256])
    hist_b = cv2.calcHist([b], [0], None, [64], [0, 256])
    cv2.normalize(hist_a, hist_a)
    cv2.normalize(hist_b, hist_b)
    score = cv2.compareHist(hist_a, hist_b, cv2.HISTCMP_CORREL)
    return max(0.0, min(100.0, score * 100.0))


def _identity_match_score(gray, faces, reference_path: Path | None) -> tuple[float | None, bool]:
    """Compare live face to enrollment reference; returns score and mismatch flag."""
    if reference_path is None or not reference_path.is_file():
        return None, False

    import cv2

    ref_img = cv2.imread(str(reference_path))
    if ref_img is None:
        return None, False

    cascade_path = cv2.data.haarcascades + "haarcascade_frontalface_default.xml"
    cascade = cv2.CascadeClassifier(cascade_path)
    ref_gray = cv2.cvtColor(ref_img, cv2.COLOR_BGR2GRAY)
    ref_faces = cascade.detectMultiScale(ref_gray, 1.1, 5, minSize=(30, 30))
    ref_roi = _largest_face_roi(ref_gray, ref_faces)
    live_roi = _largest_face_roi(gray, faces)
    if ref_roi is None or live_roi is None:
        return None, False

    score = _histogram_similarity(ref_roi, live_roi)
    return score, False


def detect_faces(image_path: Path, reference_path: Path | None = None, match_threshold: int = 55) -> dict:
    """Detect faces using OpenCV Haar cascade."""
    try:
        import cv2
    except ImportError as exc:
        raise RuntimeError(
            "opencv-python-headless is not installed in the plugin venv"
        ) from exc

    cascade_path = cv2.data.haarcascades + "haarcascade_frontalface_default.xml"
    face_cascade = cv2.CascadeClassifier(cascade_path)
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
    gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
    faces = face_cascade.detectMultiScale(
        gray, scaleFactor=1.1, minNeighbors=5, minSize=(30, 30)
    )
    count = len(faces) if faces is not None else 0
    facelist = _face_list(faces, img_w, img_h)

    alert = count > 1 or count == 0
    reason = "ok"
    if count > 1:
        reason = "multiple_faces"
    elif count == 0:
        reason = "no_face"

    identity_score = None
    if count >= 1 and reference_path is not None:
        identity_score, _ = _identity_match_score(gray, faces, reference_path)
        if identity_score is not None and identity_score < match_threshold:
            alert = True
            reason = "identity_mismatch"

    result = {
        "face_count": int(count),
        "alert": alert,
        "alert_reason": reason,
        "faces": facelist,
        "image_width": int(img_w),
        "image_height": int(img_h),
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

    threshold = data.get("match_threshold", 55)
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
