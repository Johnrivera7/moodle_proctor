// @license MIT
/**
 * Lectura de cédula chilena con Tesseract.js.
 *
 * @module local_moodle_proctor/id_ocr
 */
define(['local_moodle_proctor/id_card_detect'], function(IdCardDetect) {
    'use strict';

    // Bundled copy (thirdparty/tesseract); nothing is loaded from a CDN.
    var LOCAL_BASE = M.cfg.wwwroot + '/local/moodle_proctor/thirdparty/tesseract/';

    var moduleConfig = {
        tesseractBase: LOCAL_BASE,
        corePath: LOCAL_BASE + 'tesseract-core.wasm.js',
        langPath: LOCAL_BASE + 'lang/'
    };

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
    function getZonesFromVideo(videoEl) {
        var frameEl = document.querySelector('.proctor-id-frame');
        var cardRect = IdCardDetect.resolveCardRect(videoEl, frameEl);
        return {
            cardRect: cardRect,
            zones: IdCardDetect.layoutZones(cardRect)
        };
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} img
     * @param {Object} zone
     */
    function mapLayoutOnImage(img, zone) {
        var layout = IdCardDetect.CARD_LAYOUT[zone];
        if (!layout) {
            return null;
        }
        return {
            x: layout.x,
            y: layout.y,
            w: layout.w,
            h: layout.h
        };
    }

    var tesseractLoadPromise = null;
    var workerPromise = null;
    var workerReady = false;
    var workerError = '';
    var progressCallback = null;

    /**
     *
     * @param {Object} cfg
     */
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

    /**
     *
     * @param {string} message
     */
    function notifyProgress(message) {
        if (progressCallback) {
            progressCallback(message);
        }
    }

    /**
     *
     * @param {string} filename
     */
    function scriptUrl(filename) {
        return moduleConfig.tesseractBase + filename;
    }

    /**
     *
     * @param {string} src
     */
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

            /**
             *
             */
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

    /**
     *
     */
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

    /**
     *
     */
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

    /**
     *
     */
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

    /**
     *
     */
    function isReady() {
        return workerReady;
    }

    /**
     *
     */
    function getLastError() {
        return workerError;
    }

    /**
     *
     * @param {string} dataUrl
     */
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

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} img
     * @param {Object} region
     * @param {number} scale
     */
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

    /**
     *
     * @param {HTMLCanvasElement} canvas
     */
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
        var threshold = min + range * 0.38;
        for (i = 0; i < d.length; i += 4) {
            gray = grays[i / 4];
            var norm = ((gray - min) / range) * 255;
            var v = norm > threshold ? 255 : 0;
            d[i] = d[i + 1] = d[i + 2] = v;
        }
        ctx.putImageData(imgData, 0, 0);
        return canvas;
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     */
    function enhanceForOcrText(canvas) {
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
        for (i = 0; i < d.length; i += 4) {
            gray = grays[i / 4];
            var norm = Math.max(0, Math.min(255, ((gray - min) / range) * 255));
            var v = norm < 28 ? 0 : (norm > 215 ? 255 : Math.round(norm * 1.08));
            d[i] = d[i + 1] = d[i + 2] = v;
        }
        ctx.putImageData(imgData, 0, 0);
        return canvas;
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     * @param {number} psm
     * @param {Object} extraParams
     */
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

    /**
     *
     * @param {string} text
     */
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

    /**
     *
     * @param {string} text
     * @param {Object} labels
     */
    function stripLabelPrefix(text, labels) {
        if (!text) {
            return '';
        }
        var out = text.replace(/\r/g, '\n');
        var i;
        for (i = 0; i < labels.length; i++) {
            var re = new RegExp('^\\s*' + labels[i] + '\\s*[:\\-]?\\s*', 'i');
            out = out.replace(re, '');
        }
        return out.trim();
    }

    /**
     *
     * @param {string} text
     */
    function cleanNameLine(text) {
        return stripLabelPrefix(text, [
            'APELLIDOS', 'APELLIDO', 'NOMBRES', 'NOMBRE', 'RUN', 'RUT',
            'NACIONALIDAD', 'SEXO', 'CHILENA', 'CHILE', 'REPUBLICA'
        ]).replace(/[^A-Za-zÁÉÍÓÚÑáéíóúñ\s]/g, ' ').replace(/\s+/g, ' ').trim();
    }

    /**
     *
     * @param {string} name
     */
    function nameQualityScore(name) {
        if (!name) {
            return 0;
        }
        if (/NACIONALIDAD|SEXO|CHILENA|DOCUMENTO|EMISI|VENCIMIENTO|\bFECHA\b|\bRUN\b|\bRUT\b|REPUBLICA|CEDULA|IDENTIDAD/i.test(name)) { // eslint-disable-line max-len
            return 0;
        }
        var words = name.split(/\s+/).filter(Boolean);
        if (words.length < 2 || words.length > 6) {
            return 0;
        }
        var single = 0;
        var letters = 0;
        var total = name.length;
        var i;
        for (i = 0; i < words.length; i++) {
            if (words[i].length === 1) {
                single++;
            }
            letters += (words[i].match(/[A-Za-zÁÉÍÓÚÑáéíóúñ]/g) || []).length;
        }
        if (single > 1 || letters / Math.max(1, total) < 0.82) {
            return 0;
        }
        if (!/[aeiouáéíóúAEIOUÁÉÍÓÚ]/.test(name)) {
            return 0;
        }
        var score = words.length * 10 + letters;
        if (words.every(function(w) {
            return w.length >= 2;
        })) {
            score += 20;
        }
        return score;
    }

    /**
     *
     * @param {string} name
     */
    function isPlausibleName(name) {
        return nameQualityScore(name) >= 24;
    }

    /**
     *
     * @param {string} text
     */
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

    /**
     *
     * @param {string} text
     */
    function extractName(text) {
        if (!text) {
            return '';
        }
        var skip = /^(APELLIDO|NOMBRE|RUN|RUT|N[°º]|NACIONAL|CHILENA|CHILE|REPUBLICA|CEDULA|IDENTIDAD|SEXO|FECHA|NUMERO|DOCUMENTO|EMISION|VENCIMIENTO)/i; // eslint-disable-line max-len
        var lines = text.split('\n');
        var parts = [];
        var i;
        for (i = 0; i < lines.length; i++) {
            var line = cleanNameLine(lines[i]);
            if (line.length < 3 || skip.test(line)) {
                continue;
            }
            if (/^[A-Za-zÁÉÍÓÚÑáéíóúñ\s]+$/.test(line) && nameQualityScore(line) > 0) {
                parts.push(line);
            }
        }
        var joined = parts.slice(0, 2).join(' ').trim();
        return isPlausibleName(joined) ? joined : '';
    }

    /**
     *
     * @param {string} text
     */
    function stripFieldNoise(text) {
        if (!text) {
            return '';
        }
        // Also labels the OCR misread by one letter (AFELLIDOS, NOMBRFS).
        return text.replace(/\b(NACIONALIDAD|SEXO|CHILENA|CHILE|REPUBLICA|CEDULA|IDENTIDAD|DOCUMENTO|EMISION|VENCIMIENTO|FECHA|NUMERO|N[O0]MBR[EF3]S|A[PFR]ELL[I1]D[O0]S|RUN|RUT)\b/gi, ' '); // eslint-disable-line max-len
    }

    /**
     *
     * @param {string} text
     * @param {Object} labels
     * @param {number} maxWords
     */
    function extractFieldValue(text, labels, maxWords) {
        maxWords = maxWords || 4;
        if (!text) {
            return '';
        }
        var line = stripLabelPrefix(stripFieldNoise(text.replace(/\r/g, '\n')), labels);
        line = line.split('\n').map(function(row) {
            return cleanNameLine(row);
        }).filter(Boolean)[0] || '';
        var stop = /^(NACIONALIDAD|SEXO|CHILENA|CHILE|FECHA|NUMERO|DOCUMENTO|EMISION|VENCIMIENTO|N[O0]MBR[EF3]S|A[PFR]ELL[I1]D[O0]S|RUN|RUT|REPUBLICA|CEDULA|IDENTIDAD)/i; // eslint-disable-line max-len
        var words = line.split(/\s+/).filter(Boolean);
        var out = [];
        var i;
        for (i = 0; i < words.length; i++) {
            if (stop.test(words[i])) {
                break;
            }
            if (words[i].length === 1 && words[i] !== 'Y') {
                break;
            }
            out.push(words[i]);
            if (out.length >= maxWords) {
                break;
            }
        }
        return out.join(' ').trim();
    }

    /**
     *
     * @param {string} apellidosText
     * @param {string} nombresText
     */
    function buildFullNameFromFields(apellidosText, nombresText) {
        var ap = extractFieldValue(apellidosText, ['APELLIDOS', 'APELLIDO'], 2);
        var nom = extractFieldValue(nombresText, ['NOMBRES', 'NOMBRE'], 2);
        var parts = [];
        if (ap) {
            parts.push(ap);
        }
        if (nom) {
            parts.push(nom);
        }
        var fullname = parts.join(' ').replace(/\s+/g, ' ').trim();
        return isPlausibleName(fullname) ? fullname : '';
    }

    /**
     *
     * @param {string} text
     */
    function extractDocNumber(text) {
        if (!text) {
            return '';
        }
        var clean = text.replace(/\s/g, '').replace(/[oO]/g, '0');
        var m = clean.match(/\d{8,12}/);
        return m ? m[0] : '';
    }

    /**
     *
     * @param {string} text
     */
    function extractSexo(text) {
        if (!text) {
            return '';
        }
        var m = text.match(/\b([MF])\b/i);
        return m ? m[1].toUpperCase() : '';
    }

    /**
     *
     * @param {string} text
     */
    function extractNacionalidad(text) {
        if (!text) {
            return '';
        }
        var line = extractFieldValue(text, ['NACIONALIDAD'], 2);
        return line.replace(/[^A-Za-zÁÉÍÓÚÑáéíóúñ]/g, ' ').trim();
    }

    /**
     *
     * @param {Object} fields
     * @param {Object} ocr
     */
    function buildResult(fields, ocr) {
        var rut = fields.rut || '';
        var fullname = fields.fullname || '';
        return {
            rut: rut,
            rutdisplay: formatRutDisplay(rut),
            fullname: fullname,
            birthdate: fields.birthdate || '',
            nacionalidad: fields.nacionalidad || '',
            sexo: fields.sexo || '',
            numdoc: fields.numdoc || '',
            fechaemision: fields.fechaemision || '',
            fechavenc: fields.fechavenc || '',
            rutvalid: validateRut(rut),
            ocr: ocr || {}
        };
    }

    /**
     *
     * @param {string} rut
     */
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

    /**
     *
     * @param {string} rut
     */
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

    /**
     *
     * @param {string} rut
     */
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

    /**
     *
     * @param {Array} texts
     */
    function parseOcrTexts(texts) {
        var rut = extractRut(texts.rut);
        var fullname = buildFullNameFromFields(texts.apellidos, texts.nombres);
        return {
            rut: rut,
            fullname: fullname,
            birthdate: extractBirthDate(texts.fechanac),
            nacionalidad: extractNacionalidad(texts.nacionalidad),
            sexo: extractSexo(texts.sexo),
            numdoc: extractDocNumber(texts.numdoc),
            fechaemision: extractBirthDate(texts.fechaemision),
            fechavenc: extractBirthDate(texts.fechavenc),
            ocr: texts
        };
    }

    /**
     *
     * @param {Array} canvases
     */
    function recognizeZonesFromCanvases(canvases) {
        var rutParams = {tessedit_char_whitelist: '0123456789.-kKRUN '};
        var nameParams = {
            tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZÁÉÍÓÚÑabcdefghijklmnopqrstuvwxyzáéíóúñ '
        };
        var dateParams = {tessedit_char_whitelist: '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz./- '};
        var keys = IdCardDetect.OCR_KEYS;
        var tasks = keys.map(function(key) {
            if (!canvases[key]) {
                return Promise.resolve('');
            }
            if (key === 'rut') {
                return recognizeCanvas(canvases[key], '7', rutParams);
            }
            if (key === 'apellidos' || key === 'nombres' || key === 'nacionalidad') {
                return recognizeCanvas(canvases[key], '7', nameParams);
            }
            if (key === 'sexo') {
                return recognizeCanvas(canvases[key], '7', {tessedit_char_whitelist: 'MFmf '});
            }
            return recognizeCanvas(canvases[key], '7', dateParams);
        });
        return Promise.all(tasks).then(function(values) {
            var texts = {};
            var i;
            for (i = 0; i < keys.length; i++) {
                texts[keys[i]] = values[i];
            }
            return parseOcrTexts(texts);
        });
    }

    /**
     *
     * @param {Object} partial
     */
    function mergeOcrPartial(partial) {
        return buildResult(partial, partial.ocr);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} zonePack
     */
    function buildCanvasesFromVideo(videoEl, zonePack) {
        var zones = zonePack.zones;
        var out = {};
        var key;
        for (key in zones) {
            if (!zones.hasOwnProperty(key)) {
                continue;
            }
            var canvas = IdCardDetect.cropVideoRegion(videoEl, zones[key], key === 'rut' ? 6 : 5);
            if (!canvas) {
                out[key] = null;
                continue;
            }
            out[key] = (key === 'rut') ? enhanceForOcr(canvas) : enhanceForOcrText(canvas);
        }
        return out;
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {number} quality
     */
    function captureFrame(videoEl, quality) {
        var frameEl = document.querySelector('.proctor-id-frame');
        var cardRect = IdCardDetect.resolveCardRect(videoEl, frameEl);
        return IdCardDetect.cropCardFrame(videoEl, cardRect, quality);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
    function runOnVideo(videoEl) {
        if (!videoEl || !videoEl.videoWidth) {
            return Promise.reject(new Error('no video frame'));
        }
        var zonePack = getZonesFromVideo(videoEl);
        var canvases = buildCanvasesFromVideo(videoEl, zonePack);
        if (!canvases.rut) {
            return Promise.reject(new Error('crop failed'));
        }
        return recognizeZonesFromCanvases(canvases).then(function(partial) {
            return mergeOcrPartial(partial);
        });
    }

    /**
     *
     * @param {string} dataUrl
     */
    function run(dataUrl) {
        return loadImage(dataUrl).then(function(img) {
            var canvases = {};
            IdCardDetect.OCR_KEYS.forEach(function(k) {
                var region = mapLayoutOnImage(img, k);
                if (!region) {
                    return;
                }
                var canvas = cropZone(img, region, k === 'rut' ? 6 : 5);
                canvases[k] = (k === 'rut') ? enhanceForOcr(canvas) : enhanceForOcrText(canvas);
            });
            return recognizeZonesFromCanvases(canvases).then(function(partial) {
                return mergeOcrPartial(partial);
            });
        });
    }

    return {
        configure: configure,
        run: run,
        runOnVideo: runOnVideo,
        captureFrame: captureFrame,
        getZonesFromVideo: getZonesFromVideo,
        warmup: warmup,
        isReady: isReady,
        getLastError: getLastError,
        validateRut: validateRut,
        isPlausibleName: isPlausibleName,
        formatRutDisplay: formatRutDisplay,
        normalizeRutInput: normalizeRutInput,
        extractRut: extractRut,
        extractName: extractName
    };
});
