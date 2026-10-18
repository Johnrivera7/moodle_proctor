# Local face models (OpenCV Zoo)

Used by `python/face_counter.py` when the face match engine is "local" or "hybrid".
They run with the OpenCV already in the plugin venv (`cv2.FaceDetectorYN`,
`cv2.FaceRecognizerSF`, OpenCV >= 4.8); no extra Python packages.

| File | Model | License | SHA-256 |
|---|---|---|---|
| `face_detection_yunet_2023mar.onnx` | YuNet face detector | MIT (`LICENSE-yunet`) | 8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4 |
| `face_recognition_sface_2021dec.onnx` | SFace face recognition | Apache-2.0 (`LICENSE-sface`) | 0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79 |

Source: https://github.com/opencv/opencv_zoo (models/face_detection_yunet,
models/face_recognition_sface).

SFace compares two faces by cosine similarity of 128-d features. OpenCV's reference
threshold is 0.363 (same person at or above); the plugin stores it as 36 on a 0-100 scale
(setting "facematchthreshold").
