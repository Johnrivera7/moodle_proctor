// @license MIT
/**
 * Lectura de QR SIDIV (dorso cédula chilena).
 *
 * html5-qrcode drives the camera; frames are decoded with the browser BarcodeDetector and
 * zxing-wasm (ZXing C++), which takes ~10 ms per 1080p frame and tolerates more blur than
 * the JavaScript ZXing port. html5-qrcode file scanning remains the fallback.
 *
 * @module local_moodle_proctor/id_qr
 */
define([], function() {
    'use strict';

    var moduleConfig = {
        html5QrBase: '',
        zxingBase: ''
    };
    var loadPromise = null;
    var zxingPromise = null;
    var nativeDetectorPromise = null;
    var scanner = null;
    var scanning = false;
    var stillTimer = null;
    var stillBusy = false;
    var activeElementId = '';
    var onDecodedCb = null;

    /**
     *
     * @param {Object} cfg
     */
    function configure(cfg) {
        if (cfg && cfg.html5QrBase) {
            moduleConfig.html5QrBase = String(cfg.html5QrBase).replace(/\/?$/, '/');
        }
        if (cfg && cfg.zxingBase) {
            moduleConfig.zxingBase = String(cfg.zxingBase).replace(/\/?$/, '/');
        } else if (moduleConfig.html5QrBase) {
            moduleConfig.zxingBase = new URL('../zxing/', moduleConfig.html5QrBase).href;
        }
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
     * Load zxing-wasm (ES module + local .wasm). Resolves null when unavailable.
     *
     * @return {Promise<Object|null>}
     */
    function loadZxing() {
        if (!zxingPromise) {
            if (!moduleConfig.zxingBase) {
                return Promise.resolve(null);
            }
            var base = moduleConfig.zxingBase;
            zxingPromise = loadEsModule(base + 'loader.mjs', 'MoodleProctorZXing').then(function(Z) {
                Z.prepareZXingModule({
                    overrides: {
                        locateFile: function(file) {
                            return base + file;
                        }
                    },
                    fireImmediately: true
                });
                // Instantiate the wasm now so the first real frame is not delayed.
                return Z.readBarcodes(new ImageData(8, 8), {formats: ['QRCode']}).then(function() {
                    return Z;
                });
            }).catch(function() {
                return null;
            });
        }
        return zxingPromise;
    }

    /**
     * Browser BarcodeDetector for QR (Chrome/Edge on macOS, Android, ChromeOS). Resolves null when unsupported.
     *
     * @return {Promise<Object|null>}
     */
    function loadNativeDetector() {
        if (!nativeDetectorPromise) {
            if (typeof window.BarcodeDetector !== 'function') {
                nativeDetectorPromise = Promise.resolve(null);
            } else {
                nativeDetectorPromise = window.BarcodeDetector.getSupportedFormats().then(function(formats) {
                    return formats && formats.indexOf('qr_code') !== -1
                        ? new window.BarcodeDetector({formats: ['qr_code']})
                        : null;
                }).catch(function() {
                    return null;
                });
            }
        }
        return nativeDetectorPromise;
    }

    /**
     * Decode one canvas with the fast engines.
     *
     * @param {HTMLCanvasElement} canvas
     * @return {Promise<string|null>} Raw QR text.
     */
    function decodeCanvasFast(canvas) {
        return loadNativeDetector().then(function(detector) {
            if (!detector) {
                return null;
            }
            return detector.detect(canvas).then(function(codes) {
                return codes && codes.length && codes[0].rawValue ? codes[0].rawValue : null;
            }).catch(function() {
                return null;
            });
        }).then(function(text) {
            if (text) {
                return text;
            }
            return loadZxing().then(function(Z) {
                if (!Z) {
                    return null;
                }
                var ctx = canvas.getContext('2d', {willReadFrequently: true});
                var data = ctx.getImageData(0, 0, canvas.width, canvas.height);
                return Z.readBarcodes(data, {
                    formats: ['QRCode'],
                    tryHarder: true,
                    tryInvert: false,
                    tryDownscale: true,
                    maxNumberOfSymbols: 1
                }).then(function(results) {
                    return results && results.length && results[0].text ? results[0].text : null;
                });
            }).catch(function() {
                return null;
            });
        });
    }

    /**
     * Centre crop of a canvas, optionally scaled.
     *
     * @param {HTMLCanvasElement} source
     * @param {number} portion Fraction of width/height to keep.
     * @param {number} scale
     * @return {HTMLCanvasElement}
     */
    function centreCrop(source, portion, scale) {
        var sw = Math.round(source.width * portion);
        var sh = Math.round(source.height * portion);
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(sw * scale);
        canvas.height = Math.round(sh * scale);
        var ctx = canvas.getContext('2d', {willReadFrequently: true});
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, Math.round((source.width - sw) / 2), Math.round((source.height - sh) / 2),
            sw, sh, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    /**
     * Try the fast engines on a frame and a few cheap variants.
     *
     * @param {HTMLCanvasElement} canvas
     * @param {boolean} thorough Also try contrast-boosted variants (manual capture / uploads).
     * @return {Promise<string|null>}
     */
    function decodeFrameFast(canvas, thorough) {
        var variants = [
            function() {
                return canvas;
            },
            function() {
                return centreCrop(canvas, 0.6, 1.6);
            }
        ];
        if (thorough) {
            variants.push(function() {
                return contrastCanvas(canvas, 1.6, 10);
            });
            variants.push(function() {
                return contrastCanvas(centreCrop(canvas, 0.6, 1.6), 1.8, 15);
            });
        }
        var i = 0;
        /**
         *
         */
        function next() {
            if (i >= variants.length) {
                return Promise.resolve(null);
            }
            var make = variants[i];
            i += 1;
            return decodeCanvasFast(make()).then(function(text) {
                return text || next();
            });
        }
        return next();
    }

    /**
     *
     */
    function scriptUrl() {
        return moduleConfig.html5QrBase + 'html5-qrcode.min.js';
    }

    /**
     *
     */
    function loadLibrary() {
        if (window.Html5Qrcode) {
            return Promise.resolve(window.Html5Qrcode);
        }
        if (!loadPromise) {
            loadPromise = new Promise(function(resolve, reject) {
                var existing = document.querySelector('script[data-proctor-html5-qrcode]');
                if (existing && window.Html5Qrcode) {
                    resolve(window.Html5Qrcode);
                    return;
                }
                var script = document.createElement('script');
                script.src = scriptUrl();
                script.async = true;
                script.setAttribute('data-proctor-html5-qrcode', '1');
                script.onload = function() {
                    if (!window.Html5Qrcode) {
                        reject(new Error('Html5Qrcode missing after load'));
                        return;
                    }
                    resolve(window.Html5Qrcode);
                };
                script.onerror = function() {
                    loadPromise = null;
                    reject(new Error('Failed to load html5-qrcode'));
                };
                document.head.appendChild(script);
            });
        }
        return loadPromise;
    }

    /**
     *
     * @param {Object} data
     */
    function parseSidivPayload(data) {
        if (!data) {
            return null;
        }

        var text = String(data).trim();
        var url;

        try {
            url = new URL(text);
        } catch (e) {
            var m = text.match(/RUN=([^&\s]+)/i);
            if (!m) {
                return null;
            }
            return {
                run: decodeURIComponent(m[1]),
                serial: (text.match(/serial=([^&\s]+)/i) || [])[1] || '',
                mrz: (text.match(/mrz=([^&\s]+)/i) || [])[1] || '',
                type: (text.match(/type=([^&\s]+)/i) || [])[1] || 'CEDULA',
                url: text,
                source: 'qr'
            };
        }

        var run = url.searchParams.get('RUN') || url.searchParams.get('run') ||
            url.searchParams.get('RUT') || url.searchParams.get('rut') || '';
        if (!run) {
            return null;
        }

        return {
            run: run,
            serial: url.searchParams.get('serial') || url.searchParams.get('SERIAL') || '',
            mrz: url.searchParams.get('mrz') || url.searchParams.get('MRZ') || '',
            type: url.searchParams.get('type') || 'CEDULA',
            url: url.href,
            source: 'qr'
        };
    }

    /**
     *
     * @param {Function} run
     */
    function normalizeRun(run) {
        if (!run) {
            return '';
        }
        var clean = run.replace(/\./g, '').replace(/\s/g, '').replace(/-/g, '');
        if (clean.length < 2) {
            return '';
        }
        return clean.slice(0, -1) + '-' + clean.slice(-1).toLowerCase();
    }

    /**
     *
     * @param {Function} run
     */
    function isValidRun(run) {
        var normalized = normalizeRun(run);
        if (!normalized) {
            return false;
        }
        var parts = normalized.split('-');
        var num = parts[0];
        var dv = parts[1].toLowerCase();
        if (!/^\d{7,8}$/.test(num)) {
            return false;
        }
        var sum = 0;
        var mult = 2;
        var i;
        for (i = num.length - 1; i >= 0; i--) {
            sum += parseInt(num[i], 10) * mult;
            mult = (mult === 7) ? 2 : mult + 1;
        }
        var expected = 11 - (sum % 11);
        var check = expected === 11 ? '0' : (expected === 10 ? 'k' : String(expected));
        return check === dv;
    }

    /**
     *
     * @param {string} elementId
     */
    function captureReaderFrame(elementId) {
        var root = document.getElementById(elementId);
        var video = root ? root.querySelector('video') : null;
        if (!video || !video.videoWidth) {
            return '';
        }
        var canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        var ctx = canvas.getContext('2d');
        if (!ctx) {
            return '';
        }
        ctx.drawImage(video, 0, 0);
        return canvas.toDataURL('image/jpeg', 0.85);
    }

    /**
     *
     * @param {HTMLVideoElement} video
     */
    function videoToJpegBlob(video) {
        return new Promise(function(resolve, reject) {
            if (!video || !video.videoWidth) {
                reject(new Error('no video'));
                return;
            }
            var canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            var ctx = canvas.getContext('2d');
            if (!ctx) {
                reject(new Error('no canvas'));
                return;
            }
            ctx.drawImage(video, 0, 0);
            canvas.toBlob(function(blob) {
                if (!blob) {
                    reject(new Error('blob failed'));
                    return;
                }
                resolve(blob);
            }, 'image/jpeg', 0.92);
        });
    }

    /**
     *
     * @param {string} elementId
     * @param {string} facing
     */
    function markQrMirror(elementId, facing) {
        var root = document.getElementById(elementId);
        var wrap = root ? root.closest('.proctor-camera-wrap') : null;
        if (!wrap) {
            return;
        }
        var mirror = facing === 'user' || facing === '';
        if (facing === 'environment') {
            mirror = false;
        }
        wrap.classList.toggle('proctor-mirror', mirror);
    }

    /**
     *
     * @param {string} decodedText
     */
    function emitDecoded(decodedText) {
        if (!scanning || !onDecodedCb) {
            return;
        }
        var parsed = parseSidivPayload(decodedText);
        if (parsed && parsed.run) {
            onDecodedCb(parsed, {raw: decodedText});
            return;
        }
        onDecodedCb({invalid: true, raw: decodedText}, {raw: decodedText});
    }

    /**
     *
     */
    function stopStillLoop() {
        if (stillTimer) {
            clearInterval(stillTimer);
            stillTimer = null;
        }
        stillBusy = false;
    }

    /**
     * Automatic decode loop: grab full-resolution frames from the live video and decode them
     * with the fast engines (plus a centre crop). Falls back to the slower html5-qrcode file
     * scan when neither BarcodeDetector nor zxing-wasm is available.
     * @param {string} elementId
     */
    function startStillLoop(elementId) {
        stopStillLoop();
        Promise.all([loadZxing(), loadNativeDetector()]).then(function(engines) {
            if (!scanning || activeElementId !== elementId || stillTimer) {
                return;
            }
            if (engines[0] || engines[1]) {
                startFastLoop(elementId);
            } else {
                startJpegLoop(elementId);
            }
        });
    }

    /**
     *
     * @param {string} elementId
     */
    function startFastLoop(elementId) {
        var stats = {frames: 0, hits: 0, ms: 0, since: Date.now()};
        var debug = !!(window.M && window.M.cfg && window.M.cfg.developerdebug);
        stillTimer = setInterval(function() {
            if (!scanning || stillBusy) {
                return;
            }
            var root = document.getElementById(elementId);
            var video = root ? root.querySelector('video') : null;
            if (!video || !video.videoWidth) {
                return;
            }
            stillBusy = true;
            var t0 = performance.now();
            decodeFrameFast(canvasFromVideo(video), false).then(function(text) {
                stats.frames++;
                stats.ms += performance.now() - t0;
                if (text) {
                    stats.hits++;
                    emitDecoded(text);
                }
            }).catch(function() {
                // Silent — keep looping.
            }).then(function() {
                stillBusy = false;
                // Developer debugging only: how fast and how often frames are decoded.
                if (debug && Date.now() - stats.since >= 2000) {
                    window.console.log('[proctor qr]', JSON.stringify({
                        video: video.videoWidth + 'x' + video.videoHeight,
                        frames: stats.frames,
                        decoded: stats.hits,
                        avgms: stats.frames ? Math.round(stats.ms / stats.frames) : 0,
                        sharpness: Math.round(measureSharpness(elementId)),
                        engines: {zxing: !!zxingPromise, "native": typeof window.BarcodeDetector === 'function'}
                    }));
                    stats = {frames: 0, hits: 0, ms: 0, since: Date.now()};
                }
            });
        }, 150);
    }

    /**
     *
     * @param {string} elementId
     */
    function startJpegLoop(elementId) {
        stillTimer = setInterval(function() {
            if (!scanning || stillBusy) {
                return;
            }
            var root = document.getElementById(elementId);
            var video = root ? root.querySelector('video') : null;
            if (!video || !video.videoWidth) {
                return;
            }
            stillBusy = true;
            videoToJpegBlob(video).then(function(blob) {
                if (!scanning) {
                    return null;
                }
                // Reuse scanFile path without stopping the live camera.
                return loadLibrary().then(function(Html5Qrcode) {
                    var formats = window.Html5QrcodeSupportedFormats
                        ? [window.Html5QrcodeSupportedFormats.QR_CODE]
                        : undefined;
                    var tempId = 'proctor-html5-qr-still-' + Date.now();
                    var holder = document.createElement('div');
                    holder.id = tempId;
                    holder.style.cssText = 'position:fixed;left:-9999px;width:1px;height:1px;opacity:0;';
                    document.body.appendChild(holder);
                    var reader = new Html5Qrcode(tempId, formats ? {formatsToSupport: formats} : undefined);
                    var file = new File([blob], 'qr-still.jpg', {type: 'image/jpeg'});
                    return reader.scanFile(file, true).then(function(text) {
                        try {
                            reader.clear();
                        } catch (ignore) {
                            // Ignore.
                        }
                        holder.remove();
                        return text;
                    }).catch(function() {
                        try {
                            reader.clear();
                        } catch (ignore2) {
                            // Ignore.
                        }
                        holder.remove();
                        return null;
                    });
                });
            }).then(function(text) {
                if (text) {
                    emitDecoded(text);
                }
            }).catch(function() {
                // Silent — live scanner keeps running.
            }).then(function() {
                stillBusy = false;
            });
        }, 900);
    }

    /**
     * Mean squared Laplacian of the centre of the live video, scaled to 320 px wide.
     * Sharp card frames score in the hundreds or more; an out-of-focus webcam scores under 100.
     *
     * @param {string} elementId
     * @return {number} -1 when no frame is available.
     */
    function measureSharpness(elementId) {
        var root = document.getElementById(elementId);
        var video = root ? root.querySelector('video') : null;
        if (!video || !video.videoWidth) {
            return -1;
        }
        var sx = video.videoWidth * 0.2;
        var sy = video.videoHeight * 0.2;
        var sw = video.videoWidth * 0.6;
        var sh = video.videoHeight * 0.6;
        var w = 320;
        var h = Math.max(3, Math.round(w * sh / sw));
        var canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        var ctx = canvas.getContext('2d', {willReadFrequently: true});
        if (!ctx) {
            return -1;
        }
        ctx.drawImage(video, sx, sy, sw, sh, 0, 0, w, h);
        var d = ctx.getImageData(0, 0, w, h).data;
        var grey = new Float32Array(w * h);
        var i;
        for (i = 0; i < w * h; i++) {
            grey[i] = 0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2];
        }
        var sum = 0;
        var n = 0;
        var x;
        var y;
        for (y = 1; y < h - 1; y++) {
            for (x = 1; x < w - 1; x++) {
                i = y * w + x;
                var lap = 4 * grey[i] - grey[i - 1] - grey[i + 1] - grey[i - w] - grey[i + w];
                sum += lap * lap;
                n++;
            }
        }
        return n ? sum / n : -1;
    }

    var BLUR_THRESHOLD = 120;

    /**
     *
     * @param {Object} lastMissAtRef
     */
    function bindScannerCallbacks(lastMissAtRef) {
        return {
            success: function(decodedText) {
                emitDecoded(decodedText);
            },
            failure: function() {
                var now = Date.now();
                if (onDecodedCb && now - lastMissAtRef.value > 1200) {
                    lastMissAtRef.value = now;
                    var sharpness = measureSharpness(activeElementId);
                    onDecodedCb(null, {
                        searching: true,
                        sharpness: sharpness,
                        blurry: sharpness >= 0 && sharpness < BLUR_THRESHOLD
                    });
                }
            }
        };
    }

    /**
     * Ask for a high-resolution stream: the dense SIDIV QR then still has enough pixels when the
     * card is held 30–45 cm away, where fixed-focus laptop webcams are actually sharp.
     *
     * @param {string} facing 'environment' or 'user'
     * @return {Object}
     */
    function videoConstraints(facing) {
        return {
            facingMode: facing,
            width: {ideal: 1920},
            height: {ideal: 1080},
            advanced: [{focusMode: 'continuous'}]
        };
    }

    /**
     * Start continuous QR scan with html5-qrcode + silent still captures.
     *
     * @param {string} elementId
     * @param {function} onDecoded function(parsed|null, meta)
     * @return {Promise}
     */
    function startScanner(elementId, onDecoded) {
        return stopScanner().then(function() {
            return loadLibrary();
        }).then(function(Html5Qrcode) {
            var formats = window.Html5QrcodeSupportedFormats
                ? [window.Html5QrcodeSupportedFormats.QR_CODE]
                : undefined;
            scanner = new Html5Qrcode(elementId, formats ? {formatsToSupport: formats} : undefined);
            scanning = true;
            activeElementId = elementId;
            onDecodedCb = onDecoded;

            // No qrbox: scan the full frame. Our CSS scan-line is only visual.
            /**
             *
             * @param {string} facing
             */
            function scanConfig(facing) {
                // Low fps: the fast loop in startStillLoop does most of the decoding.
                return {
                    fps: 5,
                    disableFlip: false,
                    videoConstraints: videoConstraints(facing),
                    experimentalFeatures: {
                        useBarCodeDetectorIfSupported: true
                    }
                };
            }

            var lastMissAt = {value: 0};
            var cbs = bindScannerCallbacks(lastMissAt);

            return scanner.start(
                {facingMode: 'environment'},
                scanConfig('environment'),
                cbs.success,
                cbs.failure
            ).then(function() {
                markQrMirror(elementId, 'environment');
                startStillLoop(elementId);
            }).catch(function(err) {
                // Fallback: laptop front camera.
                return scanner.start(
                    {facingMode: 'user'},
                    scanConfig('user'),
                    cbs.success,
                    cbs.failure
                ).then(function() {
                    markQrMirror(elementId, 'user');
                    startStillLoop(elementId);
                }).catch(function() {
                    scanning = false;
                    throw err;
                });
            });
        });
    }

    /**
     *
     */
    function stopScanner() {
        stopStillLoop();
        onDecodedCb = null;
        activeElementId = '';
        if (!scanner) {
            scanning = false;
            return Promise.resolve();
        }
        scanning = false;
        var current = scanner;
        scanner = null;
        return current.stop().then(function() {
            try {
                current.clear();
            } catch (ignore) {
                // Ignore.
            }
        }).catch(function() {
            try {
                current.clear();
            } catch (ignore2) {
                // Ignore.
            }
        });
    }

    /**
     *
     */
    function prepare() {
        loadZxing();
        loadNativeDetector();
        return loadLibrary().catch(function() {
            return null;
        });
    }

    /**
     * Decode a still image file (phone photo often works when the PC webcam does not).
     *
     * @param {File|Blob} file
     * @return {Promise<Object|null>}
     */
    function scanFile(file) {
        return createImageBitmap(file).then(function(bitmap) {
            var canvas = document.createElement('canvas');
            canvas.width = bitmap.width;
            canvas.height = bitmap.height;
            canvas.getContext('2d', {willReadFrequently: true}).drawImage(bitmap, 0, 0);
            if (bitmap.close) {
                bitmap.close();
            }
            return decodeFrameFast(canvas, true);
        }).catch(function() {
            return null;
        }).then(function(text) {
            if (text) {
                return parseSidivPayload(text) || {invalid: true, raw: text};
            }
            return scanFileHtml5(file);
        });
    }

    /**
     *
     * @param {File} file
     */
    function scanFileHtml5(file) {
        return loadLibrary().then(function(Html5Qrcode) {
            var formats = window.Html5QrcodeSupportedFormats
                ? [window.Html5QrcodeSupportedFormats.QR_CODE]
                : undefined;
            var tempId = 'proctor-html5-qr-file-' + Date.now();
            var holder = document.createElement('div');
            holder.id = tempId;
            holder.style.cssText = 'position:fixed;left:-9999px;width:1px;height:1px;opacity:0;';
            document.body.appendChild(holder);
            var reader = new Html5Qrcode(tempId, formats ? {formatsToSupport: formats} : undefined);
            return reader.scanFile(file, true).then(function(decodedText) {
                try {
                    reader.clear();
                } catch (ignore) {
                    // Ignore.
                }
                holder.remove();
                return parseSidivPayload(decodedText) || {invalid: true, raw: decodedText};
            }).catch(function(err) {
                try {
                    reader.clear();
                } catch (ignore2) {
                    // Ignore.
                }
                holder.remove();
                throw err;
            });
        });
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     */
    function detectNative(canvas) {
        if (typeof window.BarcodeDetector !== 'function' || !canvas) {
            return Promise.resolve(null);
        }
        return window.BarcodeDetector.getSupportedFormats().then(function(formats) {
            if (!formats || formats.indexOf('qr_code') === -1) {
                return null;
            }
            var detector = new window.BarcodeDetector({formats: ['qr_code']});
            return detector.detect(canvas).then(function(codes) {
                if (!codes || !codes.length || !codes[0].rawValue) {
                    return null;
                }
                return parseSidivPayload(codes[0].rawValue) || {invalid: true, raw: codes[0].rawValue};
            });
        }).catch(function() {
            return null;
        });
    }

    /**
     *
     * @param {HTMLVideoElement} video
     */
    function canvasFromVideo(video) {
        var canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        var ctx = canvas.getContext('2d', {willReadFrequently: true});
        ctx.drawImage(video, 0, 0);
        return canvas;
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     * @param {string} name
     * @param {number} quality
     */
    function canvasToFile(canvas, name, quality) {
        return new Promise(function(resolve, reject) {
            canvas.toBlob(function(blob) {
                if (!blob) {
                    reject(new Error('blob failed'));
                    return;
                }
                resolve(new File([blob], name || 'qr.jpg', {type: 'image/jpeg'}));
            }, 'image/jpeg', quality || 0.95);
        });
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     * @param {number} scale
     */
    function scaleCanvas(source, scale) {
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(source.width * scale);
        canvas.height = Math.round(source.height * scale);
        var ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(source, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     * @param {number} contrast
     * @param {number} brightness
     */
    function contrastCanvas(source, contrast, brightness) {
        var canvas = document.createElement('canvas');
        canvas.width = source.width;
        canvas.height = source.height;
        var ctx = canvas.getContext('2d', {willReadFrequently: true});
        ctx.drawImage(source, 0, 0);
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var d = img.data;
        var c = contrast;
        var b = brightness;
        var i;
        for (i = 0; i < d.length; i += 4) {
            d[i] = Math.min(255, Math.max(0, (d[i] - 128) * c + 128 + b));
            d[i + 1] = Math.min(255, Math.max(0, (d[i + 1] - 128) * c + 128 + b));
            d[i + 2] = Math.min(255, Math.max(0, (d[i + 2] - 128) * c + 128 + b));
        }
        ctx.putImageData(img, 0, 0);
        return canvas;
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     */
    function decodeCanvasVariants(canvas) {
        var variants = [
            canvas,
            scaleCanvas(canvas, 1.5),
            scaleCanvas(canvas, 2),
            contrastCanvas(canvas, 1.6, 10),
            contrastCanvas(scaleCanvas(canvas, 1.8), 1.8, 15)
        ];
        var i = 0;

        /**
         *
         */
        function next() {
            if (i >= variants.length) {
                return Promise.resolve(null);
            }
            var current = variants[i];
            i += 1;
            return detectNative(current).then(function(nativeHit) {
                if (nativeHit && nativeHit.run) {
                    return nativeHit;
                }
                return canvasToFile(current, 'qr-try-' + i + '.jpg', 0.95).then(function(file) {
                    return scanFileHtml5(file).then(function(parsed) {
                        if (parsed && parsed.run) {
                            return parsed;
                        }
                        return next();
                    }).catch(function() {
                        return next();
                    });
                }).catch(function() {
                    return next();
                });
            });
        }

        return next();
    }

    /**
     * Manual shutter: freeze current webcam frame and decode it.
     *
     * @param {string} elementId
     * @return {Promise<Object|null>}
     */
    function captureAndDecode(elementId) {
        var root = document.getElementById(elementId || activeElementId);
        var video = root ? root.querySelector('video') : null;
        if (!video || !video.videoWidth) {
            return Promise.reject(new Error('no video'));
        }

        // Pause silent still loop so it does not fight the manual decode.
        stopStillLoop();

        var track = video.srcObject && video.srcObject.getVideoTracks
            ? video.srcObject.getVideoTracks()[0]
            : null;

        var framePromise;
        if (track && typeof window.ImageCapture === 'function') {
            try {
                var ic = new window.ImageCapture(track);
                framePromise = (typeof ic.takePhoto === 'function'
                    ? ic.takePhoto().then(function(blob) {
                        return createImageBitmap(blob);
                    })
                    : ic.grabFrame()
                ).then(function(bitmap) {
                    var canvas = document.createElement('canvas');
                    canvas.width = bitmap.width;
                    canvas.height = bitmap.height;
                    canvas.getContext('2d').drawImage(bitmap, 0, 0);
                    if (bitmap.close) {
                        bitmap.close();
                    }
                    return canvas;
                }).catch(function() {
                    return canvasFromVideo(video);
                });
            } catch (ignore) {
                framePromise = Promise.resolve(canvasFromVideo(video));
            }
        } else {
            framePromise = Promise.resolve(canvasFromVideo(video));
        }

        return framePromise.then(function(canvas) {
            return decodeFrameFast(canvas, true).then(function(text) {
                if (text) {
                    return parseSidivPayload(text) || {invalid: true, raw: text};
                }
                // Slow path only when the fast engines found nothing.
                return decodeCanvasVariants(canvas);
            });
        }).then(function(parsed) {
            if (scanning && activeElementId) {
                startStillLoop(activeElementId);
            }
            return parsed;
        }).catch(function(err) {
            if (scanning && activeElementId) {
                startStillLoop(activeElementId);
            }
            throw err;
        });
    }

    return {
        configure: configure,
        prepare: prepare,
        startScanner: startScanner,
        stopScanner: stopScanner,
        scanFile: scanFile,
        captureAndDecode: captureAndDecode,
        captureReaderFrame: captureReaderFrame,
        measureSharpness: measureSharpness,
        parseSidivPayload: parseSidivPayload,
        normalizeRun: normalizeRun,
        isValidRun: isValidRun
    };
});
