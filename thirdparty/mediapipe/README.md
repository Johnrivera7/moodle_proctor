# MediaPipe Tasks Vision (face detection)

Used by `amd/src/face_detect.js` for the identity steps: ID photo detection (step 1)
and face liveness + face crop (step 2). Everything runs in the browser; no image leaves it.

| File | Source |
|---|---|
| `vision_bundle.mjs`, `wasm/vision_wasm_internal.{js,wasm}` | npm `@mediapipe/tasks-vision@1.0.1` (Apache-2.0) |
| `blaze_face_short_range.tflite` | https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite (Apache-2.0) |

Only the SIMD wasm build is shipped (all browsers since 2021). If it cannot load, the
plugin falls back to its previous behaviour.

## Local patch

`vision_bundle.mjs` is patched so the built-in usage logger never sends data to
`odml.pa.googleapis.com` (its `flush()` returns immediately and the URL is blanked).
Re-apply the patch when upgrading:

    flush(t,e){if(this.error)  ->  flush(t,e){this.h=[];if(!0){t?.();return}if(this.error)
    https://odml.pa.googleapis.com/v1/log  ->  about:blank

`wasm/vision_wasm_internal.js` is patched to drop its UMD `define([], ...)` branch. The
file already sets the global `ModuleFactory` that MediaPipe uses; the anonymous AMD define
would otherwise break Moodle's RequireJS ("Mismatched anonymous define() module").

`wasm/vision_wasm_internal.js` is also patched so `custom_dbg()` writes through `err`
(`Module.printErr`) instead of calling `console.warn` directly. `face_detect.js` supplies
`print`/`printErr`, so MediaPipe logs only reach the console when Moodle developer debugging
is on.
