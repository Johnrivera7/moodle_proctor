// @license MIT
/**
 * Lectura de QR SIDIV (dorso cédula chilena).
 *
 * @module local_moodle_proctor/id_qr
 */
define([], function() {
    'use strict';

    var jsqrLoadPromise = null;
    var moduleConfig = {
        jsqrBase: 'https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/'
    };

    function configure(cfg) {
        if (cfg && cfg.jsqrBase) {
            moduleConfig.jsqrBase = String(cfg.jsqrBase).replace(/\/?$/, '/');
        }
    }

    function scriptUrl(filename) {
        return moduleConfig.jsqrBase + filename;
    }

    function loadScript(src) {
        return new Promise(function(resolve, reject) {
            var savedDefine = window.define;
            try {
                window.define = undefined;
            } catch (ignore) {
                // Ignore.
            }

            function restoreDefine() {
                if (typeof savedDefine === 'function') {
                    window.define = savedDefine;
                }
            }

            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = function() {
                restoreDefine();
                resolve();
            };
            script.onerror = function() {
                restoreDefine();
                reject(new Error('Failed to load ' + src));
            };
            document.head.appendChild(script);
        });
    }

    function loadJsQr() {
        if (window.jsQR) {
            return Promise.resolve(window.jsQR);
        }
        if (!jsqrLoadPromise) {
            jsqrLoadPromise = loadScript(scriptUrl('jsQR.min.js')).then(function() {
                if (!window.jsQR) {
                    throw new Error('jsQR not available');
                }
                return window.jsQR;
            });
        }
        return jsqrLoadPromise;
    }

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
                url: text
            };
        }

        if (url.hostname.indexOf('registrocivil') === -1 &&
            url.pathname.indexOf('document-validity') === -1) {
            return null;
        }

        return {
            run: url.searchParams.get('RUN') || url.searchParams.get('run') || '',
            serial: url.searchParams.get('serial') || '',
            mrz: url.searchParams.get('mrz') || '',
            type: url.searchParams.get('type') || 'CEDULA',
            url: url.href
        };
    }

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

    function scanCanvas(canvas) {
        return loadJsQr().then(function(jsQR) {
            var ctx = canvas.getContext('2d');
            var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
            var code = jsQR(img.data, img.width, img.height, {inversionAttempts: 'dontInvert'});
            if (!code || !code.data) {
                return null;
            }
            return parseSidivPayload(code.data);
        });
    }

    function scanVideoFrame(videoEl) {
        if (!videoEl || !videoEl.videoWidth) {
            return Promise.resolve(null);
        }
        var canvas = document.createElement('canvas');
        canvas.width = videoEl.videoWidth;
        canvas.height = videoEl.videoHeight;
        canvas.getContext('2d').drawImage(videoEl, 0, 0);
        return scanCanvas(canvas);
    }

    return {
        configure: configure,
        loadJsQr: loadJsQr,
        parseSidivPayload: parseSidivPayload,
        normalizeRun: normalizeRun,
        scanVideoFrame: scanVideoFrame
    };
});
