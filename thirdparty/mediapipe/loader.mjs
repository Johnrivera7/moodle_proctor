// Loads MediaPipe Tasks Vision (ES module) and exposes it to local_moodle_proctor/face_detect (AMD).
import * as Vision from './vision_bundle.mjs';

window.MoodleProctorVision = Vision;
