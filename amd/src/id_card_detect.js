// @license MIT
/**
 * Detección de cédula chilena en video y layout de campos.
 *
 * @module local_moodle_proctor/id_card_detect
 */
define([], function() {
    'use strict';

    var CARD_ASPECT = 1.586;
    /** Zonas relativas a la cédula chilena (frente): foto izq., datos der., RUN abajo izq. */
    var CARD_LAYOUT = {
        photo: {x: 0.05, y: 0.24, w: 0.27, h: 0.50, guide: true, shape: 'oval'},
        rut: {x: 0.04, y: 0.88, w: 0.48, h: 0.08, ocr: true},
        apellidos: {x: 0.36, y: 0.31, w: 0.58, h: 0.038, ocr: true},
        nombres: {x: 0.36, y: 0.40, w: 0.58, h: 0.038, ocr: true},
        nacionalidad: {x: 0.36, y: 0.49, w: 0.24, h: 0.038, ocr: true},
        sexo: {x: 0.62, y: 0.49, w: 0.18, h: 0.038, ocr: true},
        fechanac: {x: 0.36, y: 0.58, w: 0.24, h: 0.038, ocr: true},
        numdoc: {x: 0.62, y: 0.58, w: 0.32, h: 0.038, ocr: true},
        fechaemision: {x: 0.36, y: 0.67, w: 0.24, h: 0.038, ocr: true},
        fechavenc: {x: 0.62, y: 0.67, w: 0.32, h: 0.038, ocr: true}
    };

    var OCR_KEYS = [
        'rut', 'apellidos', 'nombres', 'nacionalidad', 'sexo',
        'fechanac', 'numdoc', 'fechaemision', 'fechavenc'
    ];

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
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

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
    function detectCardRect(videoEl) {
        if (!videoEl || !videoEl.videoWidth) {
            return null;
        }

        var sampleW = 400;
        var sampleH = Math.max(1, Math.round(sampleW * videoEl.videoHeight / videoEl.videoWidth));
        var canvas = document.createElement('canvas');
        canvas.width = sampleW;
        canvas.height = sampleH;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(videoEl, 0, 0, sampleW, sampleH);
        var img = ctx.getImageData(0, 0, sampleW, sampleH);
        var data = img.data;
        var x;
        var y;
        var i;
        var lum;
        var minX = sampleW;
        var minY = sampleH;
        var maxX = 0;
        var maxY = 0;
        var hits = 0;

        for (y = 0; y < sampleH; y++) {
            for (x = 0; x < sampleW; x++) {
                i = (y * sampleW + x) * 4;
                lum = 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
                if (lum > 100) {
                    hits++;
                    if (x < minX) {
                        minX = x;
                    }
                    if (x > maxX) {
                        maxX = x;
                    }
                    if (y < minY) {
                        minY = y;
                    }
                    if (y > maxY) {
                        maxY = y;
                    }
                }
            }
        }

        if (hits < sampleW * sampleH * 0.045) {
            return null;
        }

        var w = maxX - minX + 1;
        var h = maxY - minY + 1;
        var aspect = w / h;
        if (aspect < 1.15 || aspect > 2.15) {
            return null;
        }

        var padX = w * 0.02;
        var padY = h * 0.02;
        var padLeft = w * 0.14;
        minX = Math.max(0, minX - padX - padLeft);
        minY = Math.max(0, minY - padY);
        maxX = Math.min(sampleW - 1, maxX + padX);
        maxY = Math.min(sampleH - 1, maxY + padY);
        w = maxX - minX + 1;
        h = maxY - minY + 1;

        return {
            x: minX / sampleW,
            y: minY / sampleH,
            w: w / sampleW,
            h: h / sampleH,
            detected: true
        };
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {HTMLElement} frameEl
     */
    function fallbackFrameRect(videoEl, frameEl) {
        if (!frameEl || !videoEl.videoWidth) {
            return {x: 0.03, y: 0.10, w: 0.94, h: 0.78, detected: false};
        }

        var mapping = getCoverMapping(videoEl);
        var videoRect = mapping.rect;
        var frameRect = frameEl.getBoundingClientRect();
        var frameLeft = frameRect.left - videoRect.left - mapping.offsetX;
        var frameTop = frameRect.top - videoRect.top - mapping.offsetY;

        return {
            x: Math.max(0, frameLeft / mapping.renderW),
            y: Math.max(0, frameTop / mapping.renderH),
            w: Math.min(1, frameRect.width / mapping.renderW),
            h: Math.min(1, frameRect.height / mapping.renderH),
            detected: false
        };
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {HTMLElement} frameEl
     */
    function resolveCardRect(videoEl, frameEl) {
        var frame = fallbackFrameRect(videoEl, frameEl);
        var detected = detectCardRect(videoEl);
        if (!detected) {
            return frame;
        }
        var detectedArea = detected.w * detected.h;
        var frameArea = frame.w * frame.h;
        if (detectedArea < frameArea * 0.5) {
            return frame;
        }
        if (Math.abs((detected.w / detected.h) - CARD_ASPECT) > 0.45) {
            return frame;
        }
        return detected;
    }

    /**
     *
     * @param {Object} cardRect
     */
    function layoutZones(cardRect) {
        var zones = {};
        var key;
        for (key in CARD_LAYOUT) {
            if (!CARD_LAYOUT.hasOwnProperty(key)) {
                continue;
            }
            var z = CARD_LAYOUT[key];
            if (!z.ocr) {
                continue;
            }
            zones[key] = {
                x: cardRect.x + z.x * cardRect.w,
                y: cardRect.y + z.y * cardRect.h,
                w: z.w * cardRect.w,
                h: z.h * cardRect.h
            };
        }
        return zones;
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} region
     * @param {number} scale
     */
    function cropVideoRegion(videoEl, region, scale) {
        scale = scale || 4;
        if (!videoEl || !videoEl.videoWidth || !region) {
            return null;
        }

        var sx = Math.max(0, region.x * videoEl.videoWidth);
        var sy = Math.max(0, region.y * videoEl.videoHeight);
        var sw = Math.max(1, region.w * videoEl.videoWidth);
        var sh = Math.max(1, region.h * videoEl.videoHeight);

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

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {HTMLElement} frameEl
     * @param {number} quality
     */
    function captureWhiteFrame(videoEl, frameEl, quality) {
        quality = quality || 0.95;
        if (!videoEl || !videoEl.videoWidth) {
            return '';
        }
        var region = fallbackFrameRect(videoEl, frameEl);
        // Upscale only low-resolution streams; a 1080p frame is already ~1800 px wide.
        var canvas = cropVideoRegion(videoEl, region, videoEl.videoWidth >= 1600 ? 1 : 2);
        if (!canvas) {
            return '';
        }
        return canvas.toDataURL('image/jpeg', quality);
    }

    /**
     * Analyse the white guide frame: brightness, card fill, sharpness.
     * Used for auto-capture and user hints (light, distance, blur).
     *
     * @param {HTMLVideoElement} videoEl
     * @param {HTMLElement} frameEl
     * @returns {{ready: boolean, hint: string, brightness: number, lightRatio: number, sharpness: number}}
     */
    function analyzeFrameQuality(videoEl, frameEl) {
        var fail = {ready: false, hint: 'wait', brightness: 0, lightRatio: 0, sharpness: 0, contentRatio: 0};
        if (!videoEl || !videoEl.videoWidth || !frameEl) {
            return fail;
        }
        var region = fallbackFrameRect(videoEl, frameEl);
        // Thresholds below were tuned on a ~900 px wide frame (720p camera). Analyse at that
        // width whatever the camera resolution, so a 1080p stream is not judged "blurry".
        var canvas = cropVideoRegion(videoEl, region, Math.min(1, 900 / Math.max(1, region.w * videoEl.videoWidth)));
        if (!canvas) {
            return fail;
        }
        var ctx = canvas.getContext('2d', {willReadFrequently: true});
        var imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var d = imgData.data;
        var i;
        var lum;
        var sum = 0;
        var light = 0;
        var dark = 0;
        var count = d.length / 4;
        var grays = [];
        var sumSq = 0;

        for (i = 0; i < d.length; i += 4) {
            lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
            grays.push(lum);
            sum += lum;
            sumSq += lum * lum;
            if (lum > 125) {
                light++;
            }
            if (lum < 55) {
                dark++;
            }
        }

        var brightness = sum / count;
        var lightRatio = light / count;
        var darkRatio = dark / count;
        var variance = Math.max(0, (sumSq / count) - (brightness * brightness));
        var stdDev = Math.sqrt(variance);
        var sharpness = 0;
        var edgeHits = 0;
        var w = canvas.width;
        var h = canvas.height;
        var gx;
        var gy;
        var lap;
        var inner = Math.max(1, (w - 2) * (h - 2));
        for (gy = 1; gy < h - 1; gy++) {
            for (gx = 1; gx < w - 1; gx++) {
                var idx = gy * w + gx;
                lap = Math.abs(4 * grays[idx] - grays[idx - 1] - grays[idx + 1] -
                    grays[idx - w] - grays[idx + w]);
                sharpness += lap;
                if (lap > 18) {
                    edgeHits++;
                }
            }
        }
        sharpness = sharpness / inner;
        var edgeRatio = edgeHits / inner;

        var hint = 'hold';
        var ready = false;
        var contentRatio = (count - dark) / count;

        // Requiere documento con texto/foto dentro del marco (varianza + bordes), no fondo claro vacío.
        if (brightness < 52) {
            hint = 'dark';
        } else if (brightness > 248 && lightRatio > 0.97 && stdDev < 15) {
            hint = 'bright';
        } else if (darkRatio < 0.05 || contentRatio < 0.45) {
            hint = 'closer';
        } else if (stdDev < 20 || edgeRatio < 0.055) {
            hint = 'closer';
        } else if (sharpness < 3.8) {
            hint = 'blur';
        } else if (darkRatio > 0.42) {
            hint = 'dark';
        } else if (
            brightness >= 58 && brightness <= 238 &&
            darkRatio >= 0.06 && darkRatio <= 0.38 &&
            stdDev >= 20 && edgeRatio >= 0.055 &&
            sharpness >= 3.8
        ) {
            hint = 'hold';
            ready = true;
        } else {
            hint = 'hold';
        }

        return {
            ready: ready,
            hint: hint,
            brightness: Math.round(brightness),
            lightRatio: lightRatio,
            contentRatio: contentRatio,
            darkRatio: darkRatio,
            stdDev: Math.round(stdDev * 10) / 10,
            edgeRatio: edgeRatio,
            sharpness: Math.round(sharpness * 10) / 10
        };
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} cardRect
     * @param {number} quality
     */
    function cropCardFrame(videoEl, cardRect, quality) {
        quality = quality || 0.92;
        var canvas = cropVideoRegion(videoEl, cardRect, 2);
        if (!canvas) {
            return '';
        }
        return canvas.toDataURL('image/jpeg', quality);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {HTMLElement} overlayEl
     */
    function renderGuides(videoEl, overlayEl) {
        if (!overlayEl || !videoEl) {
            return null;
        }

        var frameEl = document.querySelector('.proctor-id-frame');
        // Guías fijas sobre el marco blanco — sin detección en vivo (evita saltos y verde prematuro).
        var cardRect = fallbackFrameRect(videoEl, frameEl);
        var mapping = getCoverMapping(videoEl);
        var key;

        overlayEl.innerHTML = '';

        var cardLeft = mapping.offsetX + cardRect.x * mapping.renderW;
        var cardTop = mapping.offsetY + cardRect.y * mapping.renderH;
        var cardW = cardRect.w * mapping.renderW;
        var cardH = cardRect.h * mapping.renderH;

        for (key in CARD_LAYOUT) {
            if (!CARD_LAYOUT.hasOwnProperty(key)) {
                continue;
            }
            var z = CARD_LAYOUT[key];
            var left = cardLeft + z.x * cardW;
            var top = cardTop + z.y * cardH;
            var width = z.w * cardW;
            var height = z.h * cardH;
            var pctLeft = left / mapping.rect.width * 100;
            var pctTop = top / mapping.rect.height * 100;
            var pctW = width / mapping.rect.width * 100;
            var pctH = height / mapping.rect.height * 100;

            if (z.shape === 'oval') {
                var oval = document.createElement('div');
                oval.className = 'proctor-id-photo-oval';
                oval.style.left = pctLeft + '%';
                oval.style.top = pctTop + '%';
                oval.style.width = pctW + '%';
                oval.style.height = pctH + '%';
                overlayEl.appendChild(oval);
                continue;
            }

            if (!z.ocr) {
                continue;
            }

            var line = document.createElement('div');
            line.className = 'proctor-id-guide-line-only';
            line.style.left = pctLeft + '%';
            line.style.top = (pctTop + pctH) + '%';
            line.style.width = pctW + '%';
            overlayEl.appendChild(line);
        }

        return cardRect;
    }

    return {
        CARD_LAYOUT: CARD_LAYOUT,
        OCR_KEYS: OCR_KEYS,
        detectCardRect: detectCardRect,
        resolveCardRect: resolveCardRect,
        layoutZones: layoutZones,
        cropVideoRegion: cropVideoRegion,
        cropCardFrame: cropCardFrame,
        captureWhiteFrame: captureWhiteFrame,
        analyzeFrameQuality: analyzeFrameQuality,
        fallbackFrameRect: fallbackFrameRect,
        renderGuides: renderGuides,
        getCoverMapping: getCoverMapping
    };
});
