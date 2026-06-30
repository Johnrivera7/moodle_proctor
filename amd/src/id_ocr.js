// @license MIT
/**
 * OCR de cédula chilena con Tesseract.js (carga dinámica).
 *
 * @module local_moodle_proctor/id_ocr
 */
define([], function() {
    'use strict';

    var TESSERACT_CDN = 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js';
    var LANG_CDN = 'https://cdn.jsdelivr.net/npm/@tesseract.js-data/spa/4.0.0_best_int';

    /** Marco interior donde el usuario alinea la cédula (coincide con CSS). */
    var CARD_FRAME = {x: 0.08, y: 0.08, w: 0.84, h: 0.84};

    /** Zonas relativas al marco de cédula (formato chileno actual: foto+RUN izquierda). */
    var ID_ZONES_FRAME = {
        rut: {x: 0.04, y: 0.70, w: 0.36, h: 0.22},
        name: {x: 0.38, y: 0.16, w: 0.58, h: 0.44}
    };

    var tesseractLoadPromise = null;
    var workerPromise = null;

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
            if (document.querySelector('script[src="' + src + '"]')) {
                resolve();
                return;
            }
            var script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = function() {
                resolve();
            };
            script.onerror = function() {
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
            tesseractLoadPromise = loadScript(TESSERACT_CDN).then(function() {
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
                return Tesseract.createWorker('spa', 1, {
                    langPath: LANG_CDN,
                    logger: function() {
                        // Silencioso en producción.
                    }
                });
            });
        }
        return workerPromise;
    }

    function warmup() {
        return getWorker().then(function() {
            return true;
        }).catch(function() {
            return false;
        });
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

    function cropZone(img, region, scale) {
        scale = scale || 2.5;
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
        for (i = 0; i < d.length; i += 4) {
            gray = grays[i / 4];
            var norm = ((gray - min) / range) * 255;
            var v = norm > 145 ? 255 : 0;
            d[i] = d[i + 1] = d[i + 2] = v;
        }
        ctx.putImageData(imgData, 0, 0);
        return canvas;
    }

    function recognizeCanvas(canvas, psm) {
        return getWorker().then(function(worker) {
            return worker.setParameters({
                tessedit_pageseg_mode: psm
            }).then(function() {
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
        return parts.join(' ').trim();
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

    /**
     * Ejecuta OCR sobre la imagen de cédula capturada.
     *
     * @param {string} dataUrl Imagen JPEG base64
     * @return {Promise<object>}
     */
    function run(dataUrl) {
        return loadImage(dataUrl).then(function(img) {
            var rutCanvas = enhanceForOcr(cropZone(img, mapZoneToImage(ID_ZONES_FRAME.rut)));
            var nameCanvas = enhanceForOcr(cropZone(img, mapZoneToImage(ID_ZONES_FRAME.name)));
            var fullCanvas = enhanceForOcr(cropZone(img, CARD_FRAME, 1.5));

            return Promise.all([
                recognizeCanvas(rutCanvas, '7'),
                recognizeCanvas(nameCanvas, '6'),
                recognizeCanvas(fullCanvas, '6')
            ]).then(function(texts) {
                var rut = extractRut(texts[0]) || extractRut(texts[2]);
                var fullname = extractName(texts[1]) || extractName(texts[2]);
                return {
                    rut: rut,
                    rutdisplay: formatRutDisplay(rut),
                    fullname: fullname,
                    rutvalid: validateRut(rut),
                    ocr: {
                        rutraw: texts[0],
                        nameraw: texts[1],
                        fullraw: texts[2]
                    }
                };
            });
        });
    }

    return {
        run: run,
        warmup: warmup,
        validateRut: validateRut,
        formatRutDisplay: formatRutDisplay,
        normalizeRutInput: normalizeRutInput,
        extractRut: extractRut,
        extractName: extractName
    };
});
