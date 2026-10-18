// @license MIT
/**
 * In-browser face detection (MediaPipe BlazeFace short range) for the identity steps.
 *
 * Gives a face box plus 6 keypoints (eyes, nose, mouth, ears) in a few ms per frame on CPU,
 * in any modern browser. Used to find the photo on the ID card, run a real head-turn
 * liveness check and crop the live face. Nothing leaves the browser.
 *
 * @module local_moodle_proctor/face_detect
 */
define([], function() {
    'use strict';

    var base = '';
    var loadPromise = null;
    var detector = null;
    var lastTimestamp = 0;

    /**
     *
     * @param {Object} cfg
     */
    function configure(cfg) {
        if (cfg && cfg.mediapipeBase) {
            base = String(cfg.mediapipeBase).replace(/\/?$/, '/');
        }
    }

    /**
     * Load the wasm runtime and model once. Resolves null when unavailable.
     *
     * @return {Promise<Object|null>}
     */
    function load() {
        if (!loadPromise) {
            if (!base) {
                return Promise.resolve(null);
            }
            loadPromise = loadEsModule(base + 'loader.mjs', 'MoodleProctorVision').then(function(Vision) {
                // MediaPipe passes self.Module to the wasm factory (and clears it afterwards).
                self.Module = wasmOutput();
                return Vision.FaceDetector.createFromOptions({
                    wasmLoaderPath: base + 'wasm/vision_wasm_internal.js',
                    wasmBinaryPath: base + 'wasm/vision_wasm_internal.wasm'
                }, {
                    baseOptions: {
                        modelAssetPath: base + 'blaze_face_short_range.tflite',
                        delegate: 'CPU'
                    },
                    runningMode: 'VIDEO',
                    minDetectionConfidence: 0.5
                });
            }).then(function(instance) {
                detector = instance;
                return instance;
            }).catch(function() {
                detector = null;
                return null;
            });
        }
        return loadPromise;
    }

    /**
     * Load an ES module through a tiny loader (thirdparty/.../loader.mjs) that puts it on window.
     * AMD modules cannot use import(), so a module script does it for us.
     *
     * @param {string} src Loader URL.
     * @param {string} globalName Property the loader sets on window.
     * @return {Promise<Object>}
     */
    function loadEsModule(src, globalName) {
        if (window[globalName]) {
            return Promise.resolve(window[globalName]);
        }
        return new Promise(function(resolve, reject) {
            var script = document.createElement('script');
            script.type = 'module';
            script.src = src;
            script.onload = function() {
                if (window[globalName]) {
                    resolve(window[globalName]);
                } else {
                    reject(new Error(globalName + ' missing'));
                }
            };
            script.onerror = function() {
                reject(new Error('Failed to load ' + src));
            };
            document.head.appendChild(script);
        });
    }

    /**
     *
     */
    function debugEnabled() {
        return !!(window.M && window.M.cfg && window.M.cfg.developerdebug);
    }

    /**
     * Emscripten output hooks for the wasm runtime. MediaPipe logs info/warnings (GL version,
     * "Graph successfully started running", TFLite delegate…) on every load: keep the console
     * clean unless Moodle developer debugging is on.
     *
     * @return {Object}
     */
    function wasmOutput() {
        return {
            print: function(text) {
                if (debugEnabled()) {
                    window.console.log('[mediapipe]', text);
                }
            },
            printErr: function(text) {
                if (!debugEnabled()) {
                    return;
                }
                // Glog prefixes: I = info, W = warning, E/F = error/fatal.
                if (/^[EF]\d{4}\s/.test(text) || /^(ERROR|FATAL)\b/.test(text)) {
                    window.console.error('[mediapipe]', text);
                } else if (/^I\d{4}\s/.test(text) || /^INFO\b/.test(text)) {
                    window.console.log('[mediapipe]', text);
                } else {
                    window.console.warn('[mediapipe]', text);
                }
            }
        };
    }

    /**
     *
     */
    function isReady() {
        return !!detector;
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     */
    function sourceSize(source) {
        return {
            w: source.videoWidth || source.naturalWidth || source.width || 0,
            h: source.videoHeight || source.naturalHeight || source.height || 0
        };
    }

    /**
     * Detect faces synchronously (detector must be loaded).
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     * @return {Array<{x: number, y: number, w: number, h: number, score: number, keypoints: Array}>}
     *     Box and keypoints in source pixels, largest face first.
     */
    function detectSync(source) {
        var size = sourceSize(source);
        if (!detector || !size.w || !size.h) {
            return [];
        }
        // VIDEO mode needs strictly increasing timestamps, also across canvases.
        lastTimestamp = Math.max(performance.now(), lastTimestamp + 1);
        var result;
        try {
            result = detector.detectForVideo(source, lastTimestamp);
        } catch (e) {
            return [];
        }
        var faces = (result && result.detections ? result.detections : []).map(function(d) {
            var box = d.boundingBox || {};
            return {
                x: box.originX || 0,
                y: box.originY || 0,
                w: box.width || 0,
                h: box.height || 0,
                score: d.categories && d.categories[0] ? d.categories[0].score : 0,
                keypoints: (d.keypoints || []).map(function(k) {
                    return {x: k.x * size.w, y: k.y * size.h};
                })
            };
        });
        faces.sort(function(a, b) {
            return b.w * b.h - a.w * a.h;
        });
        return faces;
    }

    /**
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     * @return {Promise<Array>}
     */
    function detect(source) {
        return load().then(function() {
            return detectSync(source);
        });
    }

    /**
     * Horizontal head turn: nose offset from the eye midpoint, in inter-eye distances.
     * About 0 looking straight at the camera; the sign tells the side.
     *
     * @param {Object} face
     * @return {number}
     */
    function yaw(face) {
        var k = face && face.keypoints;
        if (!k || k.length < 3) {
            return 0;
        }
        var eyeDist = Math.abs(k[0].x - k[1].x);
        if (eyeDist < 1) {
            return 0;
        }
        return (k[2].x - (k[0].x + k[1].x) / 2) / eyeDist;
    }

    /**
     * Portrait crop around a face: forehead/hair to chin, without the background.
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     * @param {Object} face
     * @param {number} maxWidth
     * @return {HTMLCanvasElement}
     */
    function cropFace(source, face, maxWidth) {
        var size = sourceSize(source);
        var cx = face.x + face.w / 2;
        // BlazeFace boxes run roughly brow-to-chin; add a little hair and keep the background out.
        var cy = face.y + face.h / 2 - face.h * 0.1;
        var w = face.w * 1.25;
        var h = face.h * 1.55;
        var x = Math.max(0, cx - w / 2);
        var y = Math.max(0, cy - h / 2);
        w = Math.min(size.w - x, w);
        h = Math.min(size.h - y, h);
        var scale = Math.min(1, (maxWidth || 480) / w);
        var canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        var ctx = canvas.getContext('2d');
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, x, y, w, h, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    return {
        configure: configure,
        load: load,
        isReady: isReady,
        detect: detect,
        detectSync: detectSync,
        yaw: yaw,
        cropFace: cropFace
    };
});
