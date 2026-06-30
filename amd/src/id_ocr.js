// @license MIT
/**
 * Lectura de cédula chilena con Tesseract.js.
 *
 * @module local_moodle_proctor/id_ocr
 */
define([], function() {
    'use strict';

    var CDN_BASE = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/';

    var moduleConfig = {
        tesseractBase: CDN_BASE,
        corePath: CDN_BASE + 'tesseract-core.wasm.js',
        langPath: CDN_BASE
    };

    /** Fallback si no hay DOM (captura estática). */
    var CARD_FRAME = {x: 0.03, y: 0.10, w: 0.94, h: 0.78};

    var DEFAULT_ZONES = {
        rut: {x: 0.02, y: 0.60, w: 0.32, h: 0.22},
        apellidos: {x: 0.35, y: 0.19, w: 0.51, h: 0.11},
        nombres: {x: 0.35, y: 0.32, w: 0.51, h: 0.11},
        fechanac: {x: 0.35, y: 0.60, w: 0.24, h: 0.10}
    };

    var tesseractLoadPromise = null;
    var workerPromise = null;
    var workerReady = false;
    var workerError = '';
    var progressCallback = null;

    function configure(cfg) {
        if (!cfg) {
            return;
        }
        if (cfg.tesseractBase) {
            moduleConfig.tesseractBase = String(cfg.tesseractBase).replace(/\/?$/, '/');
            moduleConfig.corePath = moduleConfig.tesseractBase + 'tesseract-core.wasm.js';
            moduleConfig.langPath = moduleConfig.tesseractBase + 'lang/';
        }
        if (typeof cfg.onProgress === 'function') {
            progressCallback = cfg.onProgress;
        }
    }

    function notifyProgress(message) {
        if (progressCallback) {
            progressCallback(message);
        }
    }

    function scriptUrl(filename) {
        return moduleConfig.tesseractBase + filename;
    }

    function parseZonePct(el) {
        return {
            x: parseFloat(el.style.left) / 100,
            y: parseFloat(el.style.top) / 100,
            w: parseFloat(el.style.width) / 100,
            h: parseFloat(el.style.height) / 100
        };
    }

    function getZonesFromDom(frameEl) {
        var zones = {};
        var keys = ['rut', 'apellidos', 'nombres', 'fechanac'];
        var i;
        for (i = 0; i < keys.length; i++) {
            var el = frameEl.querySelector('.proctor-id-' + keys[i]);
            if (el && el.style.left) {
                zones[keys[i]] = parseZonePct(el);
            }
        }
        if (!zones.rut) {
            return DEFAULT_ZONES;
        }
        return zones;
    }

    function mapZoneToImage(zone) {
        return {
            x: CARD_FRAME.x + zone.x * CARD_FRAME.w,
            y: CARD_FRAME.y + zone.y * CARD_FRAME.h,
            w: zone.w * CARD_FRAME.w,
            h: zone.h * CARD_FRAME.h
        };
    }

    function loadScript(src) {
        return new Promise(function(resolve, reject) {
            var existing = document.querySelector('script[data-proctor-tesseract="' + src + '"]');
            if (existing) {
                if (window.Tesseract) {
                    resolve();
                } else {
                    existing.addEventListener('load', function() {
                        resolve();
                    });
                    existing.addEventListener('error', reject);
                }
                return;
            }

            // Tesseract.js is UMD: with define.amd present it registers an anonymous
            // AMD module and RequireJS throws "Mismatched anonymous define()".
            var savedDefine = window.define;
            try {
                window.define = undefined;
            } catch (ignore) {
                // Some environments guard window.define.
            }

            function restoreDefine() {
                if (typeof savedDefine === 'function') {
                    window.define = savedDefine;
                }
            }

            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.setAttribute('data-proctor-tesseract', src);
            script.onload = function() {
                restoreDefine();
                if (!window.Tesseract) {
                    reject(new Error('Tesseract not available after load'));
                    return;
                }
                resolve();
            };
            script.onerror = function() {
                restoreDefine();
                reject(new Error('Failed to load ' + src));
            };
            document.head.appendChild(script);
        });
    }

    function loadTesseract() {
        if (window.Tesseract) {
            return Promise.resolve(window.Tesseract);
        }
        if (!tesseractLoadPromise) {
            notifyProgress('loading-script');
            tesseractLoadPromise = loadScript(scriptUrl('tesseract.min.js')).then(function() {
                if (!window.Tesseract) {
                    throw new Error('Tesseract not available');
                }
                return window.Tesseract;
            });
        }
        return tesseractLoadPromise;
    }

    function getWorker() {
        if (!workerPromise) {
            workerPromise = loadTesseract().then(function(Tesseract) {
                notifyProgress('loading-worker');
                return Tesseract.createWorker('spa', 1, {
                    workerPath: scriptUrl('worker.min.js'),
                    corePath: moduleConfig.corePath,
                    langPath: moduleConfig.langPath,
                    gzip: true,
                    logger: function(info) {
                        if (!info || !info.status) {
                            return;
                        }
                        if (info.status.indexOf('loading') !== -1 || info.status.indexOf('initializing') !== -1) {
                            notifyProgress(info.status);
                        }
                    }
                });
            }).then(function(worker) {
                workerReady = true;
                workerError = '';
                notifyProgress('ready');
                return worker;
            }).catch(function(err) {
                workerReady = false;
                workerError = err && err.message ? err.message : 'worker failed';
                workerPromise = null;
                throw err;
            });
        }
        return workerPromise;
    }

    function warmup() {
        notifyProgress('starting');
        return getWorker().then(function() {
            return true;
        }).catch(function(err) {
            workerReady = false;
            workerError = err && err.message ? err.message : 'warmup failed';
            return false;
        });
    }

    function isReady() {
        return workerReady;
    }

    function getLastError() {
        return workerError;
    }

    function loadImage(dataUrl) {
        return new Promise(function(resolve, reject) {
            var img = new Image();
            img.onload = function() {
                resolve(img);
            };
            img.onerror = reject;
            img.src = dataUrl;
        });
    }

    function getCoverMapping(videoEl) {
        var rect = videoEl.getBoundingClientRect();
        var vw = videoEl.videoWidth || 1;
        var vh = videoEl.videoHeight || 1;
        var videoAspect = vw / vh;
        var rectAspect = rect.width / rect.height;
        var renderW;
        var renderH;
        var offsetX;
        var offsetY;

        if (videoAspect > rectAspect) {
            renderH = rect.height;
            renderW = renderH * videoAspect;
            offsetX = (rect.width - renderW) / 2;
            offsetY = 0;
        } else {
            renderW = rect.width;
            renderH = renderW / videoAspect;
            offsetX = 0;
            offsetY = (rect.height - renderH) / 2;
        }

        return {renderW: renderW, renderH: renderH, offsetX: offsetX, offsetY: offsetY, rect: rect};
    }

    function cropVideoZone(videoEl, frameEl, zonePct, scale) {
        scale = scale || 3;
        if (!videoEl || !frameEl || !videoEl.videoWidth) {
            return null;
        }

        var mapping = getCoverMapping(videoEl);
        var videoRect = mapping.rect;
        var frameRect = frameEl.getBoundingClientRect();

        var frameLeft = frameRect.left - videoRect.left - mapping.offsetX;
        var frameTop = frameRect.top - videoRect.top - mapping.offsetY;
        var zLeft = frameLeft + zonePct.x * frameRect.width;
        var zTop = frameTop + zonePct.y * frameRect.height;
        var zW = zonePct.w * frameRect.width;
        var zH = zonePct.h * frameRect.height;

        var sx = Math.max(0, (zLeft / mapping.renderW) * videoEl.videoWidth);
        var sy = Math.max(0, (zTop / mapping.renderH) * videoEl.videoHeight);
        var sw = Math.max(1, (zW / mapping.renderW) * videoEl.videoWidth);
        var sh = Math.max(1, (zH / mapping.renderH) * videoEl.videoHeight);

        sw = Math.min(sw, videoEl.videoWidth - sx);
        sh = Math.min(sh, videoEl.videoHeight - sy);

        var canvas = document.createElement('canvas');
        canvas.width = Math.round(sw * scale);
        canvas.height = Math.round(sh * scale);
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(videoEl, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function cropZone(img, region, scale) {
        scale = scale || 3;
        var canvas = document.createElement('canvas');
        var sw = Math.max(1, Math.round(img.width * region.w));
        var sh = Math.max(1, Math.round(img.height * region.h));
        var sx = Math.round(img.width * region.x);
        var sy = Math.round(img.height * region.y);
        canvas.width = Math.round(sw * scale);
        canvas.height = Math.round(sh * scale);
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
        return canvas;
    }

    function enhanceForOcr(canvas) {
        var ctx = canvas.getContext('2d');
        var imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var d = imgData.data;
        var i;
        var gray;
        var min = 255;
        var max = 0;
        var grays = [];

        for (i = 0; i < d.length; i += 4) {
            gray = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
            grays.push(gray);
            if (gray < min) {
                min = gray;
            }
            if (gray > max) {
                max = gray;
            }
        }

        var range = Math.max(1, max - min);
        var threshold = min + range * 0.42;
        for (i = 0; i < d.length; i += 4) {
            gray = grays[i / 4];
            var norm = ((gray - min) / range) * 255;
            var v = norm > threshold ? 255 : 0;
            d[i] = d[i + 1] = d[i + 2] = v;
        }
        ctx.putImageData(imgData, 0, 0);
        return canvas;
    }

    function recognizeCanvas(canvas, psm, extraParams) {
        extraParams = extraParams || {};
        return getWorker().then(function(worker) {
            var params = {tessedit_pageseg_mode: psm};
            Object.keys(extraParams).forEach(function(key) {
                params[key] = extraParams[key];
            });
            return worker.setParameters(params).then(function() {
                return worker.recognize(canvas);
            });
        }).then(function(result) {
            return (result.data && result.data.text) ? result.data.text : '';
        });
    }

    function extractRut(text) {
        if (!text) {
            return '';
        }
        var clean = text.replace(/RUN\s*/gi, '').replace(/\s/g, '').replace(/[oO]/g, '0').replace(/[lI|]/g, '1');
        var patterns = [
            /(\d{1,2})[\.\s]?(\d{3})[\.\s]?(\d{3})[-–]?([\dkK])/,
            /(\d{7,8})[-–]?([\dkK])/
        ];
        var m;
        var i;
        for (i = 0; i < patterns.length; i++) {
            m = clean.match(patterns[i]);
            if (m) {
                if (m.length === 5) {
                    return m[1] + m[2] + m[3] + '-' + m[4].toLowerCase();
                }
                return m[1] + '-' + m[2].toLowerCase();
            }
        }
        return '';
    }

    function extractBirthDate(text) {
        if (!text) {
            return '';
        }
        var m = text.match(/(\d{1,2})\s*(ENE|FEB|MAR|ABR|MAY|JUN|JUL|AGO|SEP|OCT|NOV|DIC)[A-Z]*\s*(\d{4})/i);
        if (m) {
            return (m[1] + ' ' + m[2] + ' ' + m[3]).toUpperCase();
        }
        m = text.match(/(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})/);
        if (m) {
            return m[0];
        }
        return '';
    }

    function extractNameFromChileanId(text) {
        if (!text) {
            return '';
        }
        var normalized = text.replace(/\r/g, '\n');
        var apellidos = normalized.match(/APELLIDOS?\s*[:\s]*\n?\s*([A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ\s]{2,40})/i);
        var nombres = normalized.match(/NOMBRES?\s*[:\s]*\n?\s*([A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ\s]{2,40})/i);
        if (nombres && apellidos) {
            return (nombres[1].trim() + ' ' + apellidos[1].trim()).replace(/\s+/g, ' ').trim();
        }
        return extractName(text);
    }

    function extractName(text) {
        if (!text) {
            return '';
        }
        var skip = /^(APELLIDO|NOMBRE|RUN|RUT|N[°º]|NACIONAL|CHILENA|CHILE|REPUBLICA|CEDULA|IDENTIDAD|SEXO|FECHA|NUMERO|DOCUMENTO|EMISION|VENCIMIENTO)/i;
        var lines = text.split('\n');
        var parts = [];
        var i;
        for (i = 0; i < lines.length; i++) {
            var line = lines[i].replace(/[^A-Za-zÁÉÍÓÚÑáéíóúñ\s]/g, ' ').replace(/\s+/g, ' ').trim();
            if (line.length < 3 || skip.test(line)) {
                continue;
            }
            if (/^[A-Za-zÁÉÍÓÚÑáéíóúñ\s]+$/.test(line)) {
                parts.push(line);
            }
        }
        return parts.slice(0, 2).join(' ').trim();
    }

    function buildResult(rut, fullname, ocr) {
        return {
            rut: rut,
            rutdisplay: formatRutDisplay(rut),
            fullname: fullname,
            birthdate: (ocr && ocr.birthdate) ? ocr.birthdate : '',
            rutvalid: validateRut(rut),
            ocr: ocr || {}
        };
    }

    function validateRut(rut) {
        if (!rut) {
            return false;
        }
        var clean = rut.replace(/\./g, '').replace(/-/g, '');
        if (clean.length < 2) {
            return false;
        }
        var dv = clean.slice(-1).toLowerCase();
        var num = clean.slice(0, -1);
        if (!/^\d+$/.test(num)) {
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
        var check;
        if (expected === 11) {
            check = '0';
        } else if (expected === 10) {
            check = 'k';
        } else {
            check = String(expected);
        }
        return check === dv;
    }

    function formatRutDisplay(rut) {
        if (!rut || rut.indexOf('-') === -1) {
            var normalized = normalizeRutInput(rut);
            if (!normalized) {
                return rut;
            }
            rut = normalized;
        }
        var parts = rut.split('-');
        var num = parts[0].replace(/\D/g, '');
        if (!num) {
            return rut;
        }
        return num.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + '-' + parts[1];
    }

    function normalizeRutInput(rut) {
        if (!rut) {
            return '';
        }
        var clean = rut.replace(/\./g, '').replace(/\s/g, '').replace(/-/g, '');
        if (clean.length < 2) {
            return '';
        }
        return clean.slice(0, -1) + '-' + clean.slice(-1).toLowerCase();
    }

    function extractNameFromParts(apellidosText, nombresText) {
        var ap = extractName(apellidosText);
        var nom = extractName(nombresText);
        if (nom && ap) {
            return (nom + ' ' + ap).replace(/\s+/g, ' ').trim();
        }
        return nom || ap || '';
    }

    function recognizeZonesFromCanvases(canvases) {
        var rutParams = {tessedit_char_whitelist: '0123456789.-kKRUN '};
        return Promise.all([
            recognizeCanvas(canvases.rut, '7', rutParams),
            recognizeCanvas(canvases.apellidos, '6'),
            recognizeCanvas(canvases.nombres, '6'),
            recognizeCanvas(canvases.fechanac, '6')
        ]).then(function(texts) {
            var rut = extractRut(texts[0]);
            var fullname = extractNameFromParts(texts[1], texts[2]);
            var birthdate = extractBirthDate(texts[3]);
            return {
                rut: rut,
                fullname: fullname,
                birthdate: birthdate,
                ocr: {
                    rutraw: texts[0],
                    apellidosraw: texts[1],
                    nombresraw: texts[2],
                    fechanacraw: texts[3],
                    birthdate: birthdate
                }
            };
        });
    }

    function buildCanvasesFromVideo(videoEl, frameEl, zones) {
        return {
            rut: enhanceForOcr(cropVideoZone(videoEl, frameEl, zones.rut)),
            apellidos: enhanceForOcr(cropVideoZone(videoEl, frameEl, zones.apellidos)),
            nombres: enhanceForOcr(cropVideoZone(videoEl, frameEl, zones.nombres)),
            fechanac: enhanceForOcr(cropVideoZone(videoEl, frameEl, zones.fechanac))
        };
    }

    function runOnVideo(videoEl) {
        var frameEl = document.querySelector('.proctor-id-frame');
        if (!frameEl || !videoEl || !videoEl.videoWidth) {
            return Promise.reject(new Error('no video frame'));
        }

        var zones = getZonesFromDom(frameEl);
        var canvases = buildCanvasesFromVideo(videoEl, frameEl, zones);
        if (!canvases.rut) {
            return Promise.reject(new Error('crop failed'));
        }

        return recognizeZonesFromCanvases(canvases).then(function(partial) {
            if (partial.rut && partial.fullname.length >= 3) {
                return buildResult(partial.rut, partial.fullname, partial.ocr);
            }

            var fullCanvas = enhanceForOcr(cropVideoZone(videoEl, frameEl, {x: 0, y: 0, w: 1, h: 1}, 2));
            return recognizeCanvas(fullCanvas, '6').then(function(fullText) {
                var rut = partial.rut || extractRut(fullText);
                var fullname = partial.fullname || extractNameFromChileanId(fullText);
                var birthdate = partial.birthdate || extractBirthDate(fullText);
                partial.ocr.fullraw = fullText;
                if (birthdate) {
                    partial.ocr.birthdate = birthdate;
                }
                return buildResult(rut, fullname, partial.ocr);
            });
        });
    }

    function run(dataUrl) {
        return loadImage(dataUrl).then(function(img) {
            var zones = DEFAULT_ZONES;
            var canvases = {
                rut: enhanceForOcr(cropZone(img, mapZoneToImage(zones.rut))),
                apellidos: enhanceForOcr(cropZone(img, mapZoneToImage(zones.apellidos))),
                nombres: enhanceForOcr(cropZone(img, mapZoneToImage(zones.nombres))),
                fechanac: enhanceForOcr(cropZone(img, mapZoneToImage(zones.fechanac)))
            };
            return recognizeZonesFromCanvases(canvases).then(function(partial) {
                if (partial.rut && partial.fullname.length >= 3) {
                    return buildResult(partial.rut, partial.fullname, partial.ocr);
                }

                var fullCanvas = enhanceForOcr(cropZone(img, CARD_FRAME, 2));
                return recognizeCanvas(fullCanvas, '6').then(function(fullText) {
                    var rut = partial.rut || extractRut(fullText);
                    var fullname = partial.fullname || extractNameFromChileanId(fullText);
                    var birthdate = partial.birthdate || extractBirthDate(fullText);
                    partial.ocr.fullraw = fullText;
                    if (birthdate) {
                        partial.ocr.birthdate = birthdate;
                    }
                    return buildResult(rut, fullname, partial.ocr);
                });
            });
        });
    }

    return {
        configure: configure,
        run: run,
        runOnVideo: runOnVideo,
        warmup: warmup,
        isReady: isReady,
        getLastError: getLastError,
        validateRut: validateRut,
        formatRutDisplay: formatRutDisplay,
        normalizeRutInput: normalizeRutInput,
        extractRut: extractRut,
        extractName: extractName
    };
});
