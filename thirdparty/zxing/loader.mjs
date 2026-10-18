// Loads zxing-wasm (ES module) and exposes it to local_moodle_proctor/id_qr (AMD).
import * as ZXing from './es/reader/index.js';

window.MoodleProctorZXing = ZXing;
