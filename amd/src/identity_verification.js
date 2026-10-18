// @license MIT
define([
    'jquery', 'core/ajax', 'core/notification', 'core/str',
    'local_moodle_proctor/id_ocr', 'local_moodle_proctor/id_card_detect', 'local_moodle_proctor/id_qr',
    'local_moodle_proctor/face_detect'
], function($, Ajax, Notification, Str, IdOcr, IdCardDetect, IdQr, FaceDetect) {
    'use strict';

    var stream = null;
    var initConfig = {
        courseid: 0,
        returnurl: '',
        profilerut: '',
        profilerutdisplay: '',
        comparerut: true,
        syncrut: true,
        requirerut: true,
        tesseractbase: '',
        html5qrbase: '',
        serverocr: false,
        idocrdebug: false,
        blockexpiredid: true,
        strexpired: '',
        servermatch: false,
        facematchthreshold: 36,
        rekognitionthreshold: 80
    };
    var idImageData = '';
    var faceImageData = '';
    var qrImageData = '';
    // Face photo per liveness step (center, turn1, turn2, front), shown in review and saved.
    var livenessPhotos = {};
    var verifyDetail = {};
    var livenessTimer = null;
    var liveScanTimer = null;
    var guideTimer = null;
    var qrScanTimer = null;
    var qrScanBusy = false;
    var qrMisses = 0;
    // Until when a "this QR is not accepted" message stays on screen.
    var qrRejectUntil = 0;
    var liveScanBusy = false;
    var LIVE_SCAN_INTERVAL = 5000;
    var FIRST_SCAN_DELAY = 2000;
    var autoCaptureCount = 0;
    var autoCaptureDone = false;
    // About 1 s of a stable, sharp card (4 x 250 ms) after a short camera warm-up.
    var AUTO_CAPTURE_STABLE_TICKS = 4;
    var AUTO_CAPTURE_WARMUP_MS = 800;
    var GUIDE_TICK_MS = 250;
    // If the ID photo is never detected (unusual card, low light), stop requiring it after this.
    var ID_PHOTO_GRACE_MS = 6000;
    var guideLoopStartTime = 0;
    var idPhotoSeenAt = 0;

    var LIVENESS_STEPS = [
        {key: 'center', minRatio: 0.18, maxRatio: 0.55},
        {key: 'closer', minRatio: 0.32, maxRatio: 1.0},
        {key: 'farther', minRatio: 0.0, maxRatio: 0.22},
        {key: 'turn', minRatio: 0.15, maxRatio: 0.55, turn: true}
    ];

    /**
     *
     * @param {Array} keys
     */
    function getStrings(keys) {
        var requests = keys.map(function(key) {
            return {key: key, component: 'local_moodle_proctor'};
        });
        return Str.get_strings(requests);
    }

    /**
     *
     * @param {string} name
     */
    function showStep(name) {
        $('.proctor-step').addClass('d-none');
        $('.proctor-step[data-step="' + name + '"]').removeClass('d-none');
    }

    /**
     *
     */
    function stopCamera() {
        stopLiveIdScan();
        stopGuideLoop();
        stopQrScan();
        if (stream) {
            stream.getTracks().forEach(function(track) {
                track.stop();
            });
            stream = null;
        }
        if (livenessTimer) {
            clearInterval(livenessTimer);
            livenessTimer = null;
        }
    }

    /**
     *
     */
    function ensureMediaDevices() {
        if (!navigator.mediaDevices) {
            navigator.mediaDevices = {};
        }
        if (!navigator.mediaDevices.getUserMedia) {
            var legacy = navigator.webkitGetUserMedia || navigator.mozGetUserMedia || navigator.getUserMedia;
            if (legacy) {
                navigator.mediaDevices.getUserMedia = function(constraints) {
                    return new Promise(function(resolve, reject) {
                        legacy.call(navigator, constraints, resolve, reject);
                    });
                };
            }
        }
    }

    /**
     *
     */
    function isCameraSupported() {
        ensureMediaDevices();
        return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
    function prepareVideoElement(videoEl) {
        if (!videoEl) {
            return;
        }
        videoEl.setAttribute('playsinline', 'true');
        videoEl.setAttribute('webkit-playsinline', 'true');
        videoEl.muted = true;
        videoEl.autoplay = true;
    }

    /**
     *
     * @param {string} facingMode
     * @param {boolean} highRes
     */
    function buildVideoConstraints(facingMode, highRes) {
        var video = {
            width: {ideal: highRes ? 1920 : 1280},
            height: {ideal: highRes ? 1080 : 720}
        };
        if (!highRes) {
            video.width.max = 1920;
            video.height.max = 1080;
        }
        if (facingMode) {
            video.facingMode = {ideal: facingMode};
        }
        return {video: video, audio: false};
    }

    /**
     *
     * @param {string} facingMode
     * @param {boolean} highRes
     */
    function requestCameraWithFallback(facingMode, highRes) {
        ensureMediaDevices();
        var attempts = [
            buildVideoConstraints(facingMode || 'environment', highRes),
            buildVideoConstraints('user', highRes),
            {video: true, audio: false}
        ];
        /**
         *
         * @param {number} index
         */
        function tryNext(index) {
            if (index >= attempts.length) {
                return Promise.reject(new Error('no camera'));
            }
            return navigator.mediaDevices.getUserMedia(attempts[index]).catch(function(err) {
                if (err.name === 'NotFoundError' || err.name === 'OverconstrainedError' ||
                    err.name === 'ConstraintNotSatisfiedError') {
                    return tryNext(index + 1);
                }
                throw err;
            });
        }
        return tryNext(0);
    }

    /**
     *
     * @param {Object} strings
     * @param {Error} err
     * @param {string} fallbackStep
     */
    function showCameraError(strings, err, fallbackStep) {
        stopCamera();
        if (fallbackStep) {
            showStep(fallbackStep);
        }
        var message = strings[17];
        if (err && err.name === 'NotAllowedError') {
            message = strings[16];
        } else if (!err || err.message === 'no camera') {
            message = strings[15];
        }
        Notification.addNotification({
            message: message,
            type: 'error'
        });
    }

    /**
     *
     * @param {HTMLElement} wrap
     * @param {MediaStream} mediaStream
     * @param {string} requestedFacing
     */
    function mirrorFromStream(wrap, mediaStream, requestedFacing) {
        if (!wrap) {
            return;
        }
        var facing = '';
        try {
            var track = mediaStream && mediaStream.getVideoTracks ? mediaStream.getVideoTracks()[0] : null;
            facing = (track && track.getSettings && track.getSettings().facingMode) || '';
        } catch (ignore) {
            facing = '';
        }
        // Rear camera: natural image. Front / unknown laptop webcam: mirror so
        // moving the ID to the right also moves it right on screen.
        var mirror = facing === 'user' || requestedFacing === 'user' || facing === '';
        if (facing === 'environment') {
            mirror = false;
        }
        wrap.classList.toggle('proctor-mirror', mirror);
    }

    /**
     * @param {HTMLVideoElement} videoEl
     * @param {string} facingMode
     * @param {boolean} highRes Ask for 1080p.
     * @param {boolean} noMirror Show the image as the camera sees it (ID card: readable text,
     *     photo on the left as the instructions say). Faces are mirrored like a mirror.
     * @return {Promise}
     */
    function startCamera(videoEl, facingMode, highRes, noMirror) {
        stopCamera();
        if (!isCameraSupported()) {
            return Promise.reject(new Error('no camera'));
        }
        prepareVideoElement(videoEl);
        var wrap = videoEl ? videoEl.closest('.proctor-camera-wrap') : null;
        return requestCameraWithFallback(facingMode, !!highRes).then(function(s) {
            stream = s;
            if (noMirror) {
                if (wrap) {
                    wrap.classList.remove('proctor-mirror');
                }
            } else {
                mirrorFromStream(wrap, s, facingMode);
            }
            videoEl.srcObject = s;
            var playPromise = videoEl.play();
            if (playPromise && typeof playPromise.catch === 'function') {
                return playPromise.catch(function() {
                    return undefined;
                });
            }
            return playPromise;
        });
    }
    /**
     *
     * @param {Object} strings
     * @param {string} hint
     */
    function frameHintText(strings, hint) {
        var map = {
            dark: strings[40],
            bright: strings[41],
            closer: strings[42],
            farther: strings[43],
            blur: strings[44],
            wait: strings[39],
            hold: strings[45],
            photo: strings[60]
        };
        return map[hint] || strings[39];
    }

    /**
     *
     * @param {Object} strings
     * @param {number} quality
     */
    function updateFrameFeedback(strings, quality) {
        var wrap = $('#proctor-id-camera-wrap');
        var status = $('#proctor-live-status');
        wrap.removeClass('proctor-frame-ready proctor-frame-warn proctor-scanning');

        if (quality.ready) {
            wrap.addClass('proctor-frame-ready');
            if (autoCaptureCount > 0) {
                wrap.addClass('proctor-scanning');
                var pct = Math.round((autoCaptureCount / AUTO_CAPTURE_STABLE_TICKS) * 100);
                $('#proctor-id-hint').text(strings[45] + ' (' + pct + '%)');
                status.text(strings[46]).addClass('text-primary').removeClass('text-warning text-success');
            } else {
                $('#proctor-id-hint').text(strings[45]);
                status.text('').removeClass('text-primary text-warning text-success');
            }
        } else {
            wrap.addClass('proctor-frame-warn');
            $('#proctor-id-hint').text(frameHintText(strings, quality.hint));
            status.text('').removeClass('text-primary text-success');
            if (quality.hint === 'dark' || quality.hint === 'bright' || quality.hint === 'blur') {
                status.text(frameHintText(strings, quality.hint)).addClass('text-warning');
            }
        }
    }

    /**
     *
     * @param {Object} primary
     * @param {Object} secondary
     */
    function mergeOcrResults(primary, secondary) {
        if (!secondary) {
            return primary;
        }
        var out = $.extend({}, primary);
        if (!out.rut && secondary.rut) {
            out.rut = secondary.rut;
            out.rutdisplay = secondary.rutdisplay || IdOcr.formatRutDisplay(secondary.rut);
            out.rutvalid = secondary.rutvalid;
        }
        if (!out.fullname && secondary.fullname) {
            out.fullname = secondary.fullname;
        }
        if (!out.birthdate && secondary.birthdate) {
            out.birthdate = secondary.birthdate;
        }
        if (!out.nacionalidad && secondary.nacionalidad) {
            out.nacionalidad = secondary.nacionalidad;
        }
        if (!out.sexo && secondary.sexo) {
            out.sexo = secondary.sexo;
        }
        if (!out.numdoc && secondary.numdoc) {
            out.numdoc = secondary.numdoc;
        }
        if (!out.fechaemision && secondary.fechaemision) {
            out.fechaemision = secondary.fechaemision;
        }
        if (!out.fechavenc && secondary.fechavenc) {
            out.fechavenc = secondary.fechavenc;
        }
        out.ocr = out.ocr || {};
        if (secondary.ocr) {
            out.ocr.fallback = secondary.ocr;
        }
        return out;
    }

    /**
     *
     * @param {Object} result
     */
    function needsClientOcrFallback(result) {
        return !result.fullname || !result.birthdate || !result.rut;
    }

    /**
     *
     * @param {Object} result
     * @param {string} dataUrl
     */
    function refineWithClientOcr(result, dataUrl) {
        if (!initConfig.tesseractbase || !needsClientOcrFallback(result)) {
            return Promise.resolve(result);
        }
        IdOcr.configure({tesseractBase: initConfig.tesseractbase});
        return IdOcr.warmup().then(function() {
            return IdOcr.run(dataUrl);
        }).then(function(clientResult) {
            return mergeOcrResults(result, clientResult);
        }).catch(function() {
            return result;
        });
    }

    /**
     *
     */
    function stopGuideLoop() {
        if (guideTimer) {
            clearInterval(guideTimer);
            guideTimer = null;
        }
    }

    /**
     *
     * @param {Object} strings
     */
    function startGuideLoop(strings) {
        stopGuideLoop();
        autoCaptureCount = 0;
        autoCaptureDone = false;
        guideLoopStartTime = Date.now();
        idPhotoSeenAt = 0;
        lastIdPhoto = null;
        var video = document.getElementById('proctor-id-video');
        var overlay = document.getElementById('proctor-id-guides-dynamic');
        /**
         *
         */
        function tick() {
            if (!video || !video.videoWidth || !overlay) {
                return;
            }
            var cardRect = IdCardDetect.renderGuides(video, overlay);
            if (!autoCaptureDone) {
                maybeAutoCapture(strings);
            }
            return cardRect;
        }
        tick();
        guideTimer = window.setInterval(tick, GUIDE_TICK_MS);
    }

    /**
     *
     * @param {Object} strings
     */
    function triggerAutoCapture(strings) {
        verifyDetail.idphotodetected = idPhotoSeenAt > 0;
        autoCaptureDone = true;
        autoCaptureCount = 0;
        $('#proctor-id-camera-wrap').addClass('proctor-scan-success');
        stopGuideLoop();
        if (initConfig.serverocr) {
            captureIdAndServerOcr(strings);
        } else {
            captureIdAndOcr(strings);
        }
    }

    /**
     * Find the ID card photo: a face in the left part of the white frame (raw video).
     * Its presence confirms the front of the card is in place and the right way round,
     * and its size tells whether the card fills the frame.
     *
     * @param {HTMLVideoElement} video
     * @param {HTMLElement} frameEl
     * @return {Object|null} {found, size, cx, cy} relative to the zone; null when face detection is unavailable.
     */
    function findIdPhoto(video, frameEl) {
        if (!FaceDetect.isReady()) {
            return null;
        }
        var card = IdCardDetect.fallbackFrameRect(video, frameEl);
        var zone = {
            x: card.x,
            y: card.y + card.h * 0.08,
            w: card.w * 0.42,
            h: card.h * 0.84
        };
        // Downscale the zone to ~320 px wide: plenty for BlazeFace and cheap.
        var scale = Math.min(1, 320 / Math.max(1, zone.w * video.videoWidth));
        var canvas = IdCardDetect.cropVideoRegion(video, zone, scale);
        var faces = canvas ? FaceDetect.detectSync(canvas) : [];
        if (!faces.length || faces[0].score < 0.5) {
            return {found: false};
        }
        var f = faces[0];
        return {
            found: true,
            size: f.w / canvas.width,
            cx: (f.x + f.w / 2) / canvas.width,
            cy: (f.y + f.h / 2) / canvas.height,
            score: f.score
        };
    }

    var lastIdPhoto = null;
    var lastIdDebugAt = 0;

    /**
     * Decide auto-capture from the ID photo (reliable on any webcam) plus loose light and
     * blur limits. Without face detection, fall back to the frame-statistics heuristic.
     *
     * @param {Object} quality From IdCardDetect.analyzeFrameQuality.
     * @param {Object} photo From findIdPhoto.
     * @param {number} elapsed ms since the camera started.
     * @return {Object} quality with ready/hint decided.
     */
    function judgeIdFrame(quality, photo, elapsed) {
        var out = $.extend({}, quality, {ready: false});
        if (quality.brightness < 45) {
            out.hint = 'dark';
        } else if (quality.brightness > 245) {
            out.hint = 'bright';
        } else if (!photo.found) {
            // Unusual card or very low light: after a while accept the old heuristic.
            out.ready = elapsed > ID_PHOTO_GRACE_MS && quality.ready;
            out.hint = out.ready ? 'hold' : 'photo';
        } else if (photo.size < 0.16) {
            out.hint = 'closer';
        } else if (photo.size > 0.75) {
            out.hint = 'farther';
        } else if (quality.sharpness < 2.2) {
            out.hint = 'blur';
        } else if (lastIdPhoto && lastIdPhoto.found &&
            Math.abs(photo.cx - lastIdPhoto.cx) + Math.abs(photo.cy - lastIdPhoto.cy) > 0.06) {
            out.hint = 'blur';
        } else {
            out.ready = true;
            out.hint = 'hold';
        }
        return out;
    }

    /**
     *
     * @param {Object} strings
     */
    function maybeAutoCapture(strings) {
        var video = document.getElementById('proctor-id-video');
        var frameEl = document.querySelector('.proctor-id-frame');
        var quality = IdCardDetect.analyzeFrameQuality(video, frameEl);
        var elapsed = Date.now() - guideLoopStartTime;
        var photo = null;

        if (elapsed < AUTO_CAPTURE_WARMUP_MS) {
            quality = $.extend({}, quality, {ready: false, hint: 'wait'});
        } else {
            photo = findIdPhoto(video, frameEl);
            if (photo) {
                if (photo.found) {
                    idPhotoSeenAt = Date.now();
                }
                quality = judgeIdFrame(quality, photo, elapsed);
                lastIdPhoto = photo;
            }
        }

        if (window.M && M.cfg && M.cfg.developerdebug && Date.now() - lastIdDebugAt > 1000) {
            lastIdDebugAt = Date.now();
            window.console.log('[proctor id]', JSON.stringify({
                ready: quality.ready, hint: quality.hint, brightness: quality.brightness,
                sharpness: quality.sharpness, photo: photo, stable: autoCaptureCount,
                video: video.videoWidth + 'x' + video.videoHeight
            }));
        }

        updateFrameFeedback(strings, quality);

        if (quality.ready) {
            autoCaptureCount += 1;
        } else {
            autoCaptureCount = 0;
        }

        if (autoCaptureCount >= AUTO_CAPTURE_STABLE_TICKS) {
            triggerAutoCapture(strings);
        }
    }

    /**
     *
     */
    function stopQrScan() {
        $('.proctor-qr-camera-wrap').removeClass('proctor-qr-searching');
        qrScanBusy = false;
        if (qrScanTimer) {
            clearInterval(qrScanTimer);
            qrScanTimer = null;
        }
        return IdQr.stopScanner();
    }

    /**
     *
     * @param {Object} qrRun
     */
    function rutMatchesQrProfile(qrRun) {
        var normalized = IdQr.normalizeRun(qrRun);
        if (!normalized) {
            return false;
        }
        if (!initConfig.comparerut || !initConfig.profilerut) {
            return true;
        }
        return IdOcr.normalizeRutInput(normalized) === IdOcr.normalizeRutInput(initConfig.profilerut);
    }

    /**
     * Show why a QR that was read is not accepted, and keep that message on screen for a few
     * seconds: the scanner keeps running and would otherwise replace it with "searching…"
     * (and re-read the same QR every frame), which looks like the QR is not being read.
     *
     * @param {string} message
     */
    function rejectQr(message) {
        qrRejectUntil = Date.now() + 5000;
        $('#proctor-qr-status').text(message).addClass('text-danger').removeClass('text-success text-warning');
    }

    /**
     *
     * @param {Object} strings
     * @param {Object} parsed
     */
    function acceptQrResult(strings, parsed) {
        var rut = IdQr.normalizeRun(parsed.run);
        if (!IdOcr.validateRut(rut)) {
            rejectQr(strings[38]);
            return false;
        }
        var display = IdOcr.formatRutDisplay(rut);
        // The back must belong to the same card shown on the front…
        if (verifyDetail.rut && IdOcr.normalizeRutInput(verifyDetail.rut) !== IdOcr.normalizeRutInput(rut)) {
            rejectQr(strings[72].replace('{$a}', display));
            return false;
        }
        // …and to the student.
        if (!rutMatchesQrProfile(rut)) {
            rejectQr(strings[71].replace('{$a}', display));
            return false;
        }
        if (qrScanBusy) {
            return false;
        }
        qrScanBusy = true;
        $('#proctor-qr-capture').prop('disabled', true);
        qrImageData = IdQr.captureReaderFrame('proctor-html5-qr-reader') || '';
        startBackOcr(qrImageData);
        stopQrScan().then(function() {
            stopCamera();
            verifyDetail.qr = {
                run: rut,
                serial: parsed.serial || '',
                mrz: parsed.mrz || '',
                type: parsed.type || '',
                url: parsed.url || '',
                source: 'html5-qrcode'
            };
            if (!verifyDetail.rut || !verifyDetail.rutvalid) {
                verifyDetail.rut = rut;
                verifyDetail.rutvalid = true;
            }
            $('#proctor-qr-status').text(strings[37]).addClass('text-success').removeClass('text-warning text-danger');
            // QR content is untrusted: build with text nodes, never .html().
            var resultEl = $('#proctor-qr-result').removeClass('d-none').empty();
            resultEl.append($('<strong>').text('RUN: '), document.createTextNode(IdOcr.formatRutDisplay(rut)));
            if (parsed.serial) {
                resultEl.append('<br>', $('<strong>').text(strings[54] + ': '), document.createTextNode(parsed.serial));
            }
            window.setTimeout(function() {
                showReview(strings);
            }, 400);
        });
        return true;
    }

    /**
     *
     * @param {Object} strings
     */
    function openQrScanner(strings) {
        showStep('idqr');
        stopCamera();
        stopQrScan();
        $('.proctor-qr-camera-wrap').addClass('proctor-qr-searching');
        $('#proctor-qr-status').text(strings[36]).removeClass('text-success text-warning text-danger');
        $('#proctor-qr-result').addClass('d-none').text('');
        $('#proctor-html5-qr-reader').empty();

        qrMisses = 0;
        qrScanBusy = false;
        $('#proctor-qr-capture').prop('disabled', false);
        IdQr.prepare();
        qrRejectUntil = 0;
        return IdQr.startScanner('proctor-html5-qr-reader', function(parsed, meta) {
            if (parsed && parsed.run) {
                acceptQrResult(strings, parsed);
                return;
            }
            qrMisses += 1;
            if (Date.now() < qrRejectUntil) {
                // Keep the rejection reason visible.
                return;
            }
            if (parsed && parsed.invalid) {
                $('#proctor-qr-status').text(strings[38]).addClass('text-warning').removeClass('text-success text-danger');
            } else if (meta && meta.blurry && qrMisses >= 2 && strings[49]) {
                $('#proctor-qr-status').text(strings[49]).addClass('text-warning').removeClass('text-success text-danger');
            } else if (qrMisses >= 8 && strings[48]) {
                $('#proctor-qr-status').text(strings[48]).addClass('text-warning').removeClass('text-success text-danger');
            } else {
                $('#proctor-qr-status').text(strings[36]).removeClass('text-success text-danger');
            }
        }).catch(function(err) {
            showCameraError(strings, err, 'liveness');
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function ensureOcrWarmup(strings) {
        if (IdOcr.isReady()) {
            return Promise.resolve(true);
        }
        return IdOcr.warmup().then(function(ok) {
            if (!ok && strings) {
                var detail = IdOcr.getLastError();
                $('#proctor-id-hint').text(strings[23]);
                $('#proctor-live-status').text(detail ? strings[23] + ' (' + detail + ')' : strings[23])
                    .addClass('text-warning').removeClass('text-primary text-success');
            }
            return ok;
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function openIdCamera(strings) {
        showStep('idcard');
        resetLiveReadout();
        var video = document.getElementById('proctor-id-video');
        setIdScanUi('idle', strings);

        if (initConfig.serverocr) {
            // Server-side OCR: only guide the user, capture happens on button click.
            $('#proctor-id-hint').text(strings[39]);
            $('#proctor-live-status').text('').removeClass('text-primary text-warning text-success');
        return startCamera(video, 'environment', true, true).then(function() {
            startGuideLoop(strings);
            if (!initConfig.serverocr) {
                ensureOcrWarmup(strings);
            }
        }).catch(function(err) {
                stopGuideLoop();
                $('#proctor-live-status').text('');
                showCameraError(strings, err, 'intro');
                throw err;
            });
        }

        if (initConfig.tesseractbase) {
            IdOcr.configure({tesseractBase: initConfig.tesseractbase});
        }
        $('#proctor-live-status').text(strings[24]).addClass('text-primary').removeClass('text-warning text-success');

        ensureOcrWarmup(strings);

        return startCamera(video, 'environment', true, true).then(function() {
            startGuideLoop(strings);
            startLiveIdScan(strings);
        }).catch(function(err) {
            stopGuideLoop();
            stopLiveIdScan();
            $('#proctor-live-status').text('');
            showCameraError(strings, err, 'intro');
            throw err;
        });
    }

    /**
     *
     * @param {Object} data
     */
    function buildResultFromServer(data) {
        var rut = data.rut || '';
        return {
            rut: rut,
            rutdisplay: data.rutdisplay || IdOcr.formatRutDisplay(rut),
            fullname: data.fullname || '',
            apellidos: data.apellidos || '',
            nombres: data.nombres || '',
            birthdate: data.birthdate || '',
            nacionalidad: data.nacionalidad || '',
            sexo: data.sexo || '',
            numdoc: data.numdoc || '',
            fechaemision: data.fechaemision || '',
            fechavenc: data.fechavenc || '',
            expired: !!data.expired,
            rutvalid: !!data.rutvalid || IdOcr.validateRut(rut),
            ocr: {engine: data.engine || 'tesseract-server'}
        };
    }

    /**
     *
     * @param {string} dataUrl
     */
    function parseIdCardOnServer(dataUrl) {
        return Ajax.call([{
            methodname: 'local_moodle_proctor_parse_id_card',
            args: {
                courseid: initConfig.courseid,
                image: dataUrl
            }
        }])[0].then(function(resp) {
            if (!resp || !resp.success) {
                var err = new Error((resp && resp.error) || 'server ocr failed');
                err.code = (resp && resp.errorcode) ? resp.errorcode : '';
                throw err;
            }
            return buildResultFromServer(resp);
        });
    }

    /**
     *
     * @param {Object} strings
     * @param {string} fallbackStep
     */
    function openFaceCamera(strings, fallbackStep) {
        showStep('liveness');
        var video = document.getElementById('proctor-face-video');
        return startCamera(video, 'user').catch(function(err) {
            showCameraError(strings, err, fallbackStep || 'ocr');
            throw err;
        });
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     */
    function captureVideoFrame(videoEl) {
        var canvas = document.createElement('canvas');
        canvas.width = videoEl.videoWidth || 640;
        canvas.height = videoEl.videoHeight || 480;
        canvas.getContext('2d').drawImage(videoEl, 0, 0);
        return canvas.toDataURL('image/jpeg', 0.88);
    }

    /**
     *
     */
    function hasFaceDetector() {
        return typeof window.FaceDetector !== 'undefined';
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} source
     */
    function detectFaceInSource(source) {
        if (FaceDetect.isReady()) {
            var faces = FaceDetect.detectSync(source);
            return Promise.resolve(faces.length ? {
                boundingBox: {x: faces[0].x, y: faces[0].y, width: faces[0].w, height: faces[0].h}
            } : null);
        }
        if (!hasFaceDetector()) {
            return Promise.resolve(null);
        }
        var detector = new window.FaceDetector({maxDetectedFaces: 1, fastMode: true});
        return detector.detect(source).then(function(faces) {
            return faces && faces.length ? faces[0] : null;
        }).catch(function() {
            return null;
        });
    }

    /**
     *
     * @param {string} dataUrl
     * @param {Object} fallbackRegion
     */
    function cropFaceFromImage(dataUrl, fallbackRegion) {
        return new Promise(function(resolve) {
            var img = new Image();
            img.onerror = function() {
                resolve(document.createElement('canvas'));
            };
            img.onload = function() {
                detectFaceInSource(img).then(function(face) {
                    var x, y, w, h;
                    if (face && face.boundingBox) {
                        x = face.boundingBox.x;
                        y = face.boundingBox.y;
                        w = face.boundingBox.width;
                        h = face.boundingBox.height;
                    } else if (fallbackRegion) {
                        x = img.width * fallbackRegion.x;
                        y = img.height * fallbackRegion.y;
                        w = img.width * fallbackRegion.w;
                        h = img.height * fallbackRegion.h;
                    } else {
                        x = img.width * 0.25;
                        y = img.height * 0.15;
                        w = img.width * 0.5;
                        h = img.height * 0.7;
                    }
                    var pad = Math.min(w, h) * 0.15;
                    x = Math.max(0, x - pad);
                    y = Math.max(0, y - pad);
                    w = Math.min(img.width - x, w + pad * 2);
                    h = Math.min(img.height - y, h + pad * 2);
                    var out = document.createElement('canvas');
                    out.width = 64;
                    out.height = 64;
                    out.getContext('2d').drawImage(img, x, y, w, h, 0, 0, 64, 64);
                    resolve(out);
                }).catch(function() {
                    resolve(document.createElement('canvas'));
                });
            };
            img.src = dataUrl;
        });
    }

    /**
     *
     * @param {HTMLCanvasElement} canvas
     */
    function grayscaleVector(canvas) {
        var ctx = canvas.getContext('2d');
        var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        var vec = [];
        for (var i = 0; i < data.length; i += 4) {
            vec.push((data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114) / 255);
        }
        return vec;
    }

    /**
     *
     * @param {Object} a
     * @param {Object} b
     */
    function compareVectors(a, b) {
        var meanA = 0;
        var meanB = 0;
        var i;
        for (i = 0; i < a.length; i++) {
            meanA += a[i];
            meanB += b[i];
        }
        meanA /= a.length;
        meanB /= b.length;
        var num = 0;
        var denA = 0;
        var denB = 0;
        for (i = 0; i < a.length; i++) {
            var da = a[i] - meanA;
            var db = b[i] - meanB;
            num += da * db;
            denA += da * da;
            denB += db * db;
        }
        if (denA === 0 || denB === 0) {
            return 0;
        }
        var corr = num / Math.sqrt(denA * denB);
        return Math.max(0, Math.min(100, Math.round((corr + 1) * 50)));
    }

    /**
     *
     * @param {Object} idData
     * @param {Object} faceData
     */
    function computeMatchScore(idData, faceData) {
        var idRegion = {x: 0.10, y: 0.22, w: 0.30, h: 0.55};
        return Promise.all([
            cropFaceFromImage(idData, idRegion),
            cropFaceFromImage(faceData, null)
        ]).then(function(canvases) {
            return compareVectors(grayscaleVector(canvases[0]), grayscaleVector(canvases[1]));
        });
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} face
     */
    function faceRatio(videoEl, face) {
        if (!face || !face.boundingBox || !videoEl.videoWidth) {
            return 0;
        }
        return face.boundingBox.width / videoEl.videoWidth;
    }

    /**
     * Compare the detected face with the on-screen oval.
     * object-fit:cover crops the video, and the user camera is mirrored.
     * @param {HTMLVideoElement} videoEl
     * @param {Object} face
     */
    function faceAgainstOval(videoEl, face) {
        if (!face || !face.boundingBox || !videoEl.videoWidth || !videoEl.clientWidth) {
            return null;
        }
        var box = face.boundingBox;
        var scale = Math.max(videoEl.clientWidth / videoEl.videoWidth, videoEl.clientHeight / videoEl.videoHeight);
        var offsetX = (videoEl.clientWidth - videoEl.videoWidth * scale) / 2;
        var offsetY = (videoEl.clientHeight - videoEl.videoHeight * scale) / 2;
        var left = box.x * scale + offsetX;
        var top = box.y * scale + offsetY;
        var width = box.width * scale;
        var height = box.height * scale;
        if (videoEl.closest('.proctor-mirror')) {
            left = videoEl.clientWidth - (left + width);
        }
        var ovalW = videoEl.clientWidth * 0.50;
        var ovalH = videoEl.clientHeight * 0.78;
        var ovalLeft = (videoEl.clientWidth - ovalW) / 2;
        var ovalTop = videoEl.clientHeight * 0.48 - ovalH / 2;
        var faceCx = left + width / 2;
        var faceCy = top + height / 2;
        return {
            widthRatio: width / ovalW,
            heightRatio: height / ovalH,
            centerDx: Math.abs(faceCx - (ovalLeft + ovalW / 2)) / ovalW,
            centerDy: Math.abs(faceCy - (ovalTop + ovalH / 2)) / ovalH,
            tooClose: width / ovalW > 1.02 || height / ovalH > 1.05 ||
                left < ovalLeft - ovalW * 0.06 || top < ovalTop - ovalH * 0.06,
            tooFar: width / ovalW < 0.62,
            offCenter: Math.abs(faceCx - (ovalLeft + ovalW / 2)) / ovalW > 0.18 ||
                Math.abs(faceCy - (ovalTop + ovalH / 2)) / ovalH > 0.22
        };
    }

    /**
     *
     * @param {Object} state
     */
    function setFaceGuide(state) {
        var wrap = document.querySelector('.proctor-step[data-step="liveness"] .proctor-camera-wrap');
        if (!wrap) {
            return;
        }
        wrap.classList.remove('proctor-face-fit', 'proctor-face-near', 'proctor-face-close', 'proctor-face-off');
        if (state) {
            wrap.classList.add(state);
        }
    }

    /**
     *
     * @param {string} inputRut
     */
    function rutMatchesProfile(inputRut) {
        if (!initConfig.comparerut || !initConfig.profilerut) {
            return true;
        }
        return IdOcr.normalizeRutInput(inputRut) === IdOcr.normalizeRutInput(initConfig.profilerut);
    }

    /**
     *
     */
    function currentOcrFullname() {
        var apellidos = $('#proctor-ocr-apellidos').val().trim();
        var nombres = $('#proctor-ocr-nombres').val().trim();
        return (nombres + ' ' + apellidos).trim();
    }

    /**
     *
     * @param {Object} strings
     */
    function updateOcrValidation(strings) {
        var rut = $('#proctor-ocr-rut').val().trim();
        var name = currentOcrFullname();
        var valid = IdOcr.validateRut(rut) && name.length >= 3;
        var feedback = $('#proctor-ocr-feedback');
        feedback.removeClass('text-danger text-success text-warning');
        if (!rut) {
            feedback.text('');
        } else if (!IdOcr.validateRut(rut)) {
            feedback.text(strings[11]).addClass('text-danger');
            valid = false;
        } else if (!rutMatchesProfile(rut)) {
            feedback.text(strings[14]).addClass('text-danger');
            valid = false;
        } else {
            feedback.text(strings[12]).addClass('text-success');
        }
        if (initConfig.blockexpiredid && verifyDetail.expired) {
            feedback.text(initConfig.strexpired || 'ID expired')
                .addClass('text-danger').removeClass('text-success text-warning');
            valid = false;
        }
        $('#proctor-ocr-continue').prop('disabled', !valid);
        return valid;
    }

    /**
     *
     */
    function resetLiveReadout() {
        $('#proctor-live-rut').text('—').removeClass('text-success');
        $('#proctor-live-name').text('—').removeClass('text-success');
        $('#proctor-live-birth').text('—').removeClass('text-success');
        $('#proctor-live-status').text('').removeClass('text-primary text-warning');
    }

    /**
     * "NOMBRES APELLIDOS" (the card prints surnames first).
     *
     * @param {Object} result OCR result.
     * @return {string}
     */
    function displayName(result) {
        if (result.nombres || result.apellidos) {
            return ((result.nombres || '') + ' ' + (result.apellidos || '')).trim();
        }
        return result.fullname || '';
    }

    /**
     *
     * @param {Object} result
     */
    function updateLiveReadout(result) {
        var rutText = result.rutdisplay || result.rut || '—';
        var nameText = displayName(result) || '—';
        var birthText = result.birthdate || '—';
        $('#proctor-live-rut').text(rutText).toggleClass('text-success', !!result.rutvalid);
        $('#proctor-live-name').text(nameText).toggleClass('text-success', nameText.length >= 3);
        $('#proctor-live-birth').text(birthText).toggleClass('text-success', birthText !== '—');
    }

    /**
     *
     * @param {string} ddId
     * @param {string} dtId
     * @param {string} value
     */
    function setExtraOcrField(ddId, dtId, value) {
        var text = value ? String(value).trim() : '';
        $('#' + ddId).text(text || '—').toggleClass('d-none', !text);
        $('#' + dtId).toggleClass('d-none', !text);
        return !!text;
    }

    /**
     *
     * @param {Object} result
     */
    function fillExtraOcrFields(result) {
        var any = false;
        any = setExtraOcrField('proctor-ocr-birth', 'proctor-ocr-birth-dt', result.birthdate) || any;
        any = setExtraOcrField('proctor-ocr-nac', 'proctor-ocr-nac-dt', result.nacionalidad) || any;
        any = setExtraOcrField('proctor-ocr-sexo', 'proctor-ocr-sexo-dt', result.sexo) || any;
        any = setExtraOcrField('proctor-ocr-numdoc', 'proctor-ocr-numdoc-dt', result.numdoc) || any;
        any = setExtraOcrField('proctor-ocr-emision', 'proctor-ocr-emision-dt', result.fechaemision) || any;
        any = setExtraOcrField('proctor-ocr-venc', 'proctor-ocr-venc-dt', result.fechavenc) || any;
        $('#proctor-ocr-extra').toggleClass('d-none', !any);
    }

    /**
     *
     * @param {boolean} active
     */
    function setCameraLoading(active) {
        $('#proctor-camera-loading').toggleClass('d-none', !active);
        $('#proctor-id-capture').prop('disabled', active);
    }

    /**
     *
     */
    function stopLiveIdScan() {
        if (liveScanTimer) {
            clearInterval(liveScanTimer);
            liveScanTimer = null;
        }
        liveScanBusy = false;
        $('#proctor-id-camera-wrap').removeClass('proctor-scanning proctor-scan-success proctor-scan-partial');
    }

    /**
     *
     * @param {Object} state
     * @param {Object} strings
     */
    function setIdScanUi(state, strings) {
        var hint = $('#proctor-id-hint');
        var wrap = $('#proctor-id-camera-wrap');
        wrap.removeClass('proctor-scanning proctor-scan-success proctor-scan-partial');
        if (state === 'scanning') {
            wrap.addClass('proctor-scanning');
            hint.text(strings[18]);
        } else if (state === 'success') {
            wrap.addClass('proctor-scan-success');
            hint.text(strings[19]);
        } else if (state === 'partial') {
            wrap.addClass('proctor-scan-partial');
            hint.text(strings[20]);
        } else {
            hint.text(strings[21]);
        }
    }

    /**
     *
     * @param {Object} strings
     * @param {Object} result
     * @param {boolean} autoContinue
     */
    function applyOcrResult(strings, result, autoContinue) {
        var hasRut = !!(result.rut && String(result.rut).trim());
        var hasName = !!(result.fullname && String(result.fullname).trim().length >= 3);

        verifyDetail.ocr = result.ocr || {};
        verifyDetail.ocrauto = {
            rut: hasRut ? result.rut : '',
            fullname: hasName ? result.fullname : '',
            rutvalid: hasRut && !!result.rutvalid
        };
        verifyDetail.rut = hasRut ? IdOcr.normalizeRutInput(result.rut) : '';
        verifyDetail.fullname = hasName ? result.fullname : '';
        verifyDetail.rutvalid = hasRut && !!result.rutvalid;

        updateLiveReadout(result);
        showStep('ocr');
        $('#proctor-ocr-preview').attr('src', idImageData);
        $('#proctor-ocr-loading').addClass('d-none');
        $('#proctor-ocr-form').removeClass('d-none');
        $('#proctor-ocr-rut').val(hasRut ? (result.rutdisplay || result.rut) : '');

        var apellidos = result.apellidos || '';
        var nombres = result.nombres || '';
        if (!apellidos && !nombres && hasName) {
            nombres = result.fullname;
        }
        $('#proctor-ocr-apellidos').val(apellidos);
        $('#proctor-ocr-nombres').val(nombres);
        fillExtraOcrFields(result);

        verifyDetail.expired = !!result.expired;
        var expiryEl = $('#proctor-ocr-expiry');
        if (result.expired) {
            var expmsg = initConfig.strexpired || 'ID expired';
            if (result.fechavenc) {
                expmsg += ' — ' + result.fechavenc;
            }
            expiryEl.text(expmsg).removeClass('d-none');
        } else {
            expiryEl.text('').addClass('d-none');
        }

        var hasData = hasRut || hasName;
        $('#proctor-ocr-confirm-help').toggleClass('d-none', !hasData);
        if (!hasData) {
            $('#proctor-ocr-feedback').text(strings[13]).addClass('text-warning').removeClass('text-success text-danger');
        } else if (result.rutvalid) {
            $('#proctor-ocr-feedback').text(strings[22]).addClass('text-success').removeClass('text-warning text-danger');
        } else if (result.rut) {
            $('#proctor-ocr-feedback').text(strings[11]).addClass('text-danger').removeClass('text-success text-warning');
        } else {
            $('#proctor-ocr-feedback').text(strings[13]).addClass('text-warning').removeClass('text-success text-danger');
        }
        updateOcrValidation(strings);

        if (autoContinue && result.rutvalid && IdOcr.isPlausibleName(result.fullname) &&
            rutMatchesProfile(verifyDetail.rut)) {
            window.setTimeout(function() {
                if (!$('#proctor-ocr-continue').prop('disabled')) {
                    proceedToLiveness(strings);
                }
            }, 1500);
        }
    }

    /**
     *
     * @param {Object} strings
     */
    function startLiveIdScan(strings) {
        stopLiveIdScan();
        var video = document.getElementById('proctor-id-video');

        /**
         *
         */
        function showWaitingForReader() {
            if (liveScanBusy) {
                return;
            }
            setIdScanUi('idle', strings);
            $('#proctor-live-status').text(strings[24])
                .addClass('text-primary').removeClass('text-warning text-success');
        }

        /**
         *
         */
        function scanOnce() {
            if (!video.videoWidth) {
                return;
            }
            if (!IdOcr.isReady()) {
                showWaitingForReader();
                ensureOcrWarmup(strings);
                return;
            }
            if (liveScanBusy) {
                return;
            }
            liveScanBusy = true;
            setIdScanUi('scanning', strings);
            $('#proctor-live-status').text(strings[18])
                .addClass('text-primary').removeClass('text-warning text-success');
            IdOcr.runOnVideo(video).then(function(result) {
                if (result.rut) {
                    $('#proctor-live-rut').text(result.rutdisplay || result.rut)
                        .toggleClass('text-success', !!result.rutvalid);
                }
                if (IdOcr.isPlausibleName(result.fullname)) {
                    $('#proctor-live-name').text(displayName(result)).addClass('text-success');
                }
                if (result.birthdate) {
                    $('#proctor-live-birth').text(result.birthdate).addClass('text-success');
                }
                if (result.rutvalid && IdOcr.isPlausibleName(result.fullname)) {
                    stopLiveIdScan();
                    idImageData = IdOcr.captureFrame(video) || captureVideoFrame(video);
                    setIdScanUi('success', strings);
                    $('#proctor-live-status').text(strings[19]).addClass('text-success').removeClass('text-primary text-warning');
                    window.setTimeout(function() {
                        stopCamera();
                        IdOcr.run(idImageData).then(function(refined) {
                            var finalResult = refined;
                            if (!IdOcr.isPlausibleName(refined.fullname) && IdOcr.isPlausibleName(result.fullname)) {
                                finalResult.fullname = result.fullname;
                            }
                            if (!refined.rutvalid && result.rutvalid) {
                                finalResult.rut = result.rut;
                                finalResult.rutdisplay = result.rutdisplay;
                                finalResult.rutvalid = true;
                            }
                            applyOcrResult(strings, finalResult, IdOcr.isPlausibleName(finalResult.fullname));
                        }).catch(function() {
                            applyOcrResult(strings, result, IdOcr.isPlausibleName(result.fullname));
                        });
                    }, 900);
                } else if (result.rutvalid || IdOcr.isPlausibleName(result.fullname)) {
                    setIdScanUi('partial', strings);
                    $('#proctor-live-status').text(strings[20]).addClass('text-warning').removeClass('text-primary text-success');
                } else {
                    setIdScanUi('idle', strings);
                    $('#proctor-live-status').text(strings[25]).addClass('text-primary').removeClass('text-warning text-success');
                }
            }).catch(function() {
                setIdScanUi('idle', strings);
                $('#proctor-live-status').text(strings[25]).addClass('text-primary').removeClass('text-warning text-success');
            }).then(function() {
                liveScanBusy = false;
            });
        }

        showWaitingForReader();
        window.setTimeout(scanOnce, FIRST_SCAN_DELAY);
        liveScanTimer = window.setInterval(scanOnce, LIVE_SCAN_INTERVAL);
    }

    /**
     *
     * @param {Object} strings
     */
    function captureIdAndServerOcr(strings) {
        stopLiveIdScan();
        var video = document.getElementById('proctor-id-video');
        var frameEl = document.querySelector('.proctor-id-frame');
        idImageData = IdCardDetect.captureWhiteFrame(video, frameEl, 0.95) ||
            IdOcr.captureFrame(video, 0.95) || captureVideoFrame(video);
        setCameraLoading(true);
        setIdScanUi('scanning', strings);
        $('#proctor-live-status').text(strings[46]).addClass('text-primary').removeClass('text-warning text-success');
        stopCamera();
        showStep('ocr');
        $('#proctor-ocr-preview').attr('src', idImageData);
        $('#proctor-ocr-loading').removeClass('d-none');
        $('#proctor-ocr-form').addClass('d-none');

        parseIdCardOnServer(idImageData).then(function(result) {
            return refineWithClientOcr(result, idImageData);
        }).then(function(result) {
            setCameraLoading(false);
            applyOcrResult(strings, result, false);
            if (!result.rut && !result.fullname) {
                Notification.addNotification({message: strings[13], type: 'warning'});
            }
        }).catch(function(err) {
            setCameraLoading(false);
            if (err && err.code === 'vision_limit_exceeded') {
                $('#proctor-ocr-loading').addClass('d-none');
                $('#proctor-ocr-form').removeClass('d-none');
                Notification.addNotification({message: err.message, type: 'error'});
                $('#proctor-ocr-feedback').text(err.message).addClass('text-danger')
                    .removeClass('text-success text-warning');
                return;
            }
            var timeoutMsg = strings[47] || strings[13];
            var isTimeout = err && (
                (err.message && /504|timeout|timed out/i.test(err.message)) ||
                err.errorcode === 'servicetimeout'
            );
            refineWithClientOcr(buildResultFromServer({}), idImageData).then(function(result) {
                applyOcrResult(strings, result, false);
                $('#proctor-ocr-feedback').text(isTimeout ? timeoutMsg : strings[13])
                    .addClass('text-warning').removeClass('text-success text-danger');
                if (isTimeout) {
                    Notification.addNotification({message: timeoutMsg, type: 'warning'});
                }
            });
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function captureIdAndOcr(strings) {
        if (initConfig.serverocr) {
            captureIdAndServerOcr(strings);
            return;
        }
        stopLiveIdScan();
        var video = document.getElementById('proctor-id-video');
        setCameraLoading(true);
        setIdScanUi('scanning', strings);

        /**
         *
         * @param {Object} result
         */
        function finishCapture(result) {
            idImageData = IdOcr.captureFrame(video) || captureVideoFrame(video);
            stopCamera();
            setCameraLoading(false);
            IdOcr.run(idImageData).then(function(refined) {
                applyOcrResult(strings, refined, false);
                if (!refined.rut && !refined.fullname) {
                    Notification.addNotification({
                        message: strings[13],
                        type: 'warning'
                    });
                }
            }).catch(function() {
                applyOcrResult(strings, result, false);
                if (!result.rut && !result.fullname) {
                    Notification.addNotification({
                        message: strings[13],
                        type: 'warning'
                    });
                }
            });
        }

        IdOcr.runOnVideo(video).then(finishCapture).catch(function() {
            idImageData = captureVideoFrame(video);
            return IdOcr.run(idImageData).then(finishCapture);
        }).catch(function() {
            stopCamera();
            setCameraLoading(false);
            setIdScanUi('idle', strings);
            showStep('ocr');
            $('#proctor-ocr-preview').attr('src', idImageData);
            $('#proctor-ocr-loading').addClass('d-none');
            $('#proctor-ocr-form').removeClass('d-none');
            $('#proctor-ocr-confirm-help').addClass('d-none');
            $('#proctor-ocr-feedback').text(strings[13]).addClass('text-warning');
            updateOcrValidation(strings);
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function proceedToLiveness(strings) {
        var rut = $('#proctor-ocr-rut').val().trim();
        var fullname = currentOcrFullname();
        if (!updateOcrValidation(strings)) {
            return;
        }
        verifyDetail.rut = IdOcr.normalizeRutInput(rut);
        verifyDetail.fullname = fullname;
        verifyDetail.apellidos = $('#proctor-ocr-apellidos').val().trim();
        verifyDetail.nombres = $('#proctor-ocr-nombres').val().trim();
        verifyDetail.birthdate = $('#proctor-ocr-birth').text().replace('—', '').trim();
        verifyDetail.nacionalidad = $('#proctor-ocr-nac').text().replace('—', '').trim();
        verifyDetail.sexo = $('#proctor-ocr-sexo').text().replace('—', '').trim();
        verifyDetail.numdoc = $('#proctor-ocr-numdoc').text().replace('—', '').trim();
        verifyDetail.fechaemision = $('#proctor-ocr-emision').text().replace('—', '').trim();
        verifyDetail.fechavenc = $('#proctor-ocr-venc').text().replace('—', '').trim();
        verifyDetail.rutvalid = IdOcr.validateRut(verifyDetail.rut);

        var faceVideo = document.getElementById('proctor-face-video');
        openFaceCamera(strings, 'ocr').then(function() {
            runLiveness(faceVideo, strings, function() {
                openQrScanner(strings);
            });
        });
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} strings
     * @param {Function} onComplete
     */
    function runLivenessManual(videoEl, strings, onComplete) {
        var stepIndex = 0;
        var progressEl = $('#proctor-liveness-progress');
        var instructionEl = $('#proctor-liveness-instruction');
        var hintEl = $('#proctor-liveness-hint');
        verifyDetail.livenesspassed = false;
        verifyDetail.livenesssteps = [];
        verifyDetail.livenessmode = 'manual';

        /**
         *
         * @param {string} key
         */
        function stepLabel(key) {
            switch (key) {
                case 'center': return strings[0];
                case 'closer': return strings[1];
                case 'farther': return strings[2];
                case 'turn': return strings[3];
                default: return '';
            }
        }

        /**
         *
         */
        function advance() {
            if (stepIndex >= LIVENESS_STEPS.length) {
                verifyDetail.livenesspassed = true;
                faceImageData = captureVideoFrame(videoEl);
                stopCamera();
                onComplete();
                return;
            }
            var step = LIVENESS_STEPS[stepIndex];
            instructionEl.text(stepLabel(step.key));
            hintEl.text(strings[5]);
            progressEl.css('width', Math.round((stepIndex / LIVENESS_STEPS.length) * 100) + '%');
            verifyDetail.livenesssteps.push({step: step.key, mode: 'manual'});
            stepIndex += 1;
            setTimeout(advance, 2800);
        }

        instructionEl.text(stepLabel('center'));
        hintEl.text(strings[10] || strings[5]);
        setTimeout(advance, 2800);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} strings
     * @param {Function} onComplete
     */
    function runLiveness(videoEl, strings, onComplete) {
        if (FaceDetect.isReady()) {
            runLivenessMediaPipe(videoEl, strings, onComplete);
            return;
        }
        // The model is normally preloaded during step 1; wait briefly, then fall back.
        $('#proctor-liveness-hint').text(strings[59]);
        var settled = false;
        var fallback = window.setTimeout(function() {
            if (!settled) {
                settled = true;
                runLivenessLegacy(videoEl, strings, onComplete);
            }
        }, 8000);
        FaceDetect.load().then(function(detector) {
            if (settled) {
                return;
            }
            settled = true;
            window.clearTimeout(fallback);
            if (detector) {
                runLivenessMediaPipe(videoEl, strings, onComplete);
            } else {
                runLivenessLegacy(videoEl, strings, onComplete);
            }
        });
    }

    /**
     * Liveness with MediaPipe: centre the face, turn to one side, turn to the other, look
     * straight again. Turning is measured from the nose position between the eyes, so a
     * printed photo held still cannot pass. The final frontal frame is cropped to the face.
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Array} strings
     * @param {function} onComplete
     */
    function runLivenessMediaPipe(videoEl, strings, onComplete) {
        var STEPS = ['center', 'turn1', 'turn2', 'front'];
        // Nose offset / eye distance: ~0.2 is a clear ~25° turn, ~0.1 is looking straight.
        var TURN_YAW = 0.2;
        var FRONT_YAW = 0.12;
        var LOST_RESET_MS = 1500;
        var stepIndex = 0;
        var hits = 0;
        var firstSide = 0;
        var lastSeenAt = Date.now();
        var progressEl = $('#proctor-liveness-progress');
        var instructionEl = $('#proctor-liveness-instruction');
        var hintEl = $('#proctor-liveness-hint');

        verifyDetail.livenessmode = 'mediapipe';
        verifyDetail.livenesspassed = false;
        verifyDetail.livenesssteps = [];
        livenessPhotos = {};

        /**
         *
         * @param {string} key
         */
        function label(key) {
            switch (key) {
                case 'center': return strings[0];
                case 'turn1': return strings[55];
                case 'turn2': return strings[56];
                case 'front': return strings[57];
                default: return '';
            }
        }

        /**
         *
         */
        function showStepUi() {
            instructionEl.text(label(STEPS[stepIndex]));
            progressEl.css('width', Math.round((stepIndex / STEPS.length) * 100) + '%')
                .attr('aria-valuenow', Math.round((stepIndex / STEPS.length) * 100));
        }

        /**
         *
         */
        function restart() {
            stepIndex = 0;
            hits = 0;
            firstSide = 0;
            verifyDetail.livenesssteps = [];
            livenessPhotos = {};
            showStepUi();
        }

        /**
         *
         * @param {string} step
         * @param {Object} face
         */
        function keepStepPhoto(step, face) {
            livenessPhotos[step] = FaceDetect.cropFace(videoEl, face, 320).toDataURL('image/jpeg', 0.85);
        }

        /**
         *
         * @param {Object} face
         */
        function finish(face) {
            window.clearInterval(livenessTimer);
            livenessTimer = null;
            var crop = FaceDetect.cropFace(videoEl, face, 480);
            faceImageData = crop.toDataURL('image/jpeg', 0.92);
            verifyDetail.livenesspassed = true;
            verifyDetail.facecropped = true;
            progressEl.css('width', '100%').attr('aria-valuenow', 100);
            setFaceGuide('');
            stopCamera();
            onComplete();
        }

        showStepUi();
        hintEl.text('');

        livenessTimer = window.setInterval(function() {
            if (!videoEl.videoWidth) {
                return;
            }
            var faces = FaceDetect.detectSync(videoEl);
            var now = Date.now();
            if (!faces.length) {
                hits = 0;
                hintEl.text(strings[4]);
                setFaceGuide('proctor-face-off');
                // Losing the face mid-way means someone could swap in a photo: start over.
                if (stepIndex > 0 && now - lastSeenAt > LOST_RESET_MS) {
                    restart();
                }
                return;
            }
            if (faces.length > 1 && faces[1].score >= 0.6) {
                hits = 0;
                hintEl.text(strings[58]);
                setFaceGuide('proctor-face-close');
                return;
            }
            lastSeenAt = now;
            var face = faces[0];
            var yaw = FaceDetect.yaw(face);
            var guide = faceAgainstOval(videoEl, {boundingBox: {x: face.x, y: face.y, width: face.w, height: face.h}});
            var step = STEPS[stepIndex];
            var frontal = step === 'center' || step === 'front';
            var tooFar = guide && guide.widthRatio < 0.5;
            // Turning moves the face sideways: only judge size then, not position.
            var tooClose = guide && (frontal ? guide.tooClose : guide.widthRatio > 1.05);
            var ok = false;

            if (tooClose) {
                hintEl.text(strings[7]);
                setFaceGuide('proctor-face-close');
            } else if (tooFar) {
                hintEl.text(strings[6]);
                setFaceGuide('proctor-face-near');
            } else if ((step === 'center' || step === 'front') && guide && guide.offCenter) {
                hintEl.text(strings[0]);
                setFaceGuide('proctor-face-off');
            } else if (step === 'center' || step === 'front') {
                ok = Math.abs(yaw) < FRONT_YAW;
                hintEl.text(ok ? strings[5] : strings[57]);
                setFaceGuide(ok ? 'proctor-face-fit' : 'proctor-face-near');
            } else if (step === 'turn1') {
                ok = Math.abs(yaw) >= TURN_YAW;
                hintEl.text(ok ? strings[5] : strings[8]);
                setFaceGuide('proctor-face-fit');
            } else if (step === 'turn2') {
                ok = Math.abs(yaw) >= TURN_YAW && (yaw > 0 ? 1 : -1) === -firstSide;
                hintEl.text(ok ? strings[5] : strings[56]);
                setFaceGuide('proctor-face-fit');
            }

            hits = ok ? hits + 1 : 0;
            // Frontal steps hold ~0.3 s; turns only need to be reached.
            if (hits < ((step === 'center' || step === 'front') ? 3 : 2)) {
                return;
            }
            if (step === 'turn1') {
                firstSide = yaw > 0 ? 1 : -1;
            }
            verifyDetail.livenesssteps.push({step: step, yaw: Math.round(yaw * 100) / 100});
            keepStepPhoto(step, face);
            if (step === 'front') {
                finish(face);
                return;
            }
            stepIndex += 1;
            hits = 0;
            showStepUi();
        }, 100);
    }

    /**
     *
     * @param {HTMLVideoElement} videoEl
     * @param {Object} strings
     * @param {Function} onComplete
     */
    function runLivenessLegacy(videoEl, strings, onComplete) {
        if (!hasFaceDetector()) {
            runLivenessManual(videoEl, strings, onComplete);
            return;
        }
        verifyDetail.livenessmode = 'facedetector';
        var stepIndex = 0;
        var baselineX = null;
        var progressEl = $('#proctor-liveness-progress');
        var instructionEl = $('#proctor-liveness-instruction');
        var hintEl = $('#proctor-liveness-hint');
        verifyDetail.livenesspassed = false;
        verifyDetail.livenesssteps = [];

        /**
         *
         * @param {number} pct
         */
        function setProgress(pct) {
            progressEl.css('width', pct + '%').attr('aria-valuenow', pct);
        }

        /**
         *
         * @param {Object} step
         */
        function stepLabel(step) {
            switch (step.key) {
                case 'center': return strings[0];
                case 'closer': return strings[1];
                case 'farther': return strings[2];
                case 'turn': return strings[3];
                default: return '';
            }
        }

        /**
         *
         */
        function nextStep() {
            if (stepIndex >= LIVENESS_STEPS.length) {
                verifyDetail.livenesspassed = true;
                faceImageData = captureVideoFrame(videoEl);
                stopCamera();
                onComplete();
                return;
            }
            var step = LIVENESS_STEPS[stepIndex];
            instructionEl.text(stepLabel(step));
            hintEl.text('');
            setProgress(Math.round((stepIndex / LIVENESS_STEPS.length) * 100));
        }

        nextStep();
        var lastWidthRatio = 0;
        var stableHits = 0;

        livenessTimer = setInterval(function() {
            if (!videoEl.videoWidth) {
                return;
            }
            var step = LIVENESS_STEPS[stepIndex];
            if (!step) {
                return;
            }

            detectFaceInSource(videoEl).then(function(face) {
                if (!face) {
                    stableHits = 0;
                    if (lastWidthRatio > 1) {
                        hintEl.text(strings[7]);
                        setFaceGuide('proctor-face-close');
                    } else {
                        hintEl.text(strings[4]);
                        setFaceGuide('proctor-face-off');
                    }
                    return;
                }
                var guide = faceAgainstOval(videoEl, face);
                var ratio = guide ? guide.widthRatio : faceRatio(videoEl, face);
                lastWidthRatio = ratio;
                var ok = false;
                if (guide) {
                    if (step.key === 'center') {
                        ok = !guide.tooClose && !guide.tooFar && !guide.offCenter;
                    } else if (step.key === 'closer') {
                        ok = guide.widthRatio >= 0.85 && !guide.tooClose && guide.centerDx < 0.22;
                    } else if (step.key === 'farther') {
                        ok = guide.widthRatio >= 0.35 && guide.widthRatio <= 0.68;
                    } else if (step.turn) {
                        ok = guide.widthRatio >= 0.45 && guide.widthRatio <= 1.05;
                    }
                }
                if (step.turn && face.boundingBox) {
                    var centerX = face.boundingBox.x + face.boundingBox.width / 2;
                    if (baselineX === null) {
                        baselineX = centerX;
                    }
                    ok = ok && Math.abs(centerX - baselineX) > videoEl.videoWidth * 0.06;
                }
                if (ok) {
                    stableHits += 1;
                    hintEl.text(strings[5]);
                    setFaceGuide('proctor-face-fit');
                } else {
                    stableHits = 0;
                }
                if (stableHits >= 2) {
                    verifyDetail.livenesssteps.push({step: step.key, ratio: ratio});
                    stepIndex += 1;
                    stableHits = 0;
                    baselineX = null;
                    setFaceGuide('proctor-face-fit');
                    setProgress(Math.round((stepIndex / LIVENESS_STEPS.length) * 100));
                    if (stepIndex >= LIVENESS_STEPS.length) {
                        verifyDetail.livenesspassed = true;
                        faceImageData = captureVideoFrame(videoEl);
                        setFaceGuide('');
                        stopCamera();
                        onComplete();
                    } else {
                        instructionEl.text(stepLabel(LIVENESS_STEPS[stepIndex]));
                        hintEl.text(strings[5]);
                    }
                    return;
                }
                if (ok) {
                    return;
                }
                if (guide && guide.tooClose) {
                    hintEl.text(strings[7]);
                    setFaceGuide('proctor-face-close');
                } else if (guide && (guide.tooFar || (step.key === 'closer' && guide.widthRatio < 0.85))) {
                    hintEl.text(strings[6]);
                    setFaceGuide('proctor-face-near');
                } else if (step.key === 'farther') {
                    hintEl.text(strings[7]);
                    setFaceGuide('proctor-face-close');
                } else if (step.key === 'turn') {
                    hintEl.text(strings[8]);
                    setFaceGuide('proctor-face-fit');
                } else if (guide && guide.offCenter) {
                    hintEl.text(strings[0]);
                    setFaceGuide('proctor-face-off');
                } else {
                    hintEl.text(strings[5]);
                    setFaceGuide('proctor-face-fit');
                }
            });
        }, 400);
    }

    /**
     *
     */
    function localMatchResult() {
        return computeMatchScore(idImageData, faceImageData).then(function(score) {
            return {score: score, provider: 'local', threshold: initConfig.facematchthreshold || 36};
        });
    }

    /**
     *
     */
    function resolveMatchScore() {
        if (!initConfig.servermatch) {
            return localMatchResult();
        }
        // The server engine (local SFace, Rekognition or hybrid) decides; it keeps the result for saving.
        return Ajax.call([{
            methodname: 'local_moodle_proctor_compare_faces',
            args: {courseid: initConfig.courseid, idimage: idImageData, faceimage: faceImageData}
        }])[0].then(function(resp) {
            if (resp && resp.success) {
                return {
                    score: Math.round(resp.similarity),
                    provider: resp.provider,
                    threshold: Math.round(resp.threshold || initConfig.facematchthreshold || 36)
                };
            }
            return localMatchResult();
        }).catch(function() {
            return localMatchResult();
        });
    }

    /**
     * Show everything the back QR contained, and whether RUN / document number match the front.
     *
     * @param {Array} strings
     */
    function renderQrReview(strings) {
        var qr = verifyDetail.qr;
        if (!qr) {
            $('#proctor-review-qr').addClass('d-none');
            return;
        }
        $('#proctor-review-qr').removeClass('d-none');

        /**
         *
         * @param {HTMLElement} el
         * @param {Array} matches
         */
        function setCheck(el, matches) {
            el.removeClass('text-success text-danger');
            if (matches === null) {
                el.text('');
                return;
            }
            el.text(matches ? '✓ ' + strings[52] : '✗ ' + strings[53]).addClass(matches ? 'text-success' : 'text-danger');
        }

        $('#proctor-review-qr-run').text(qr.run ? IdOcr.formatRutDisplay(qr.run) : '—');
        setCheck($('#proctor-review-qr-run-check'), qr.run && verifyDetail.rut
            ? IdOcr.normalizeRutInput(qr.run) === IdOcr.normalizeRutInput(verifyDetail.rut)
            : null);

        $('#proctor-review-serial').text(qr.serial || '—');
        var frontDoc = String(verifyDetail.numdoc || '').replace(/[^0-9]/g, '');
        setCheck($('#proctor-review-serial-check'), qr.serial && frontDoc
            ? String(qr.serial).replace(/[^0-9]/g, '') === frontDoc
            : null);

        $('#proctor-review-qr-type').text(qr.type || '—');
        $('#proctor-review-qr-mrz').text(qr.mrz || '—');
        var link = $('#proctor-review-qr-url');
        if (/^https:\/\/[^/]*registrocivil\.cl\//i.test(qr.url || '')) {
            link.attr('href', qr.url).text(qr.url);
        } else {
            link.removeAttr('href').text(qr.url || '—');
        }
    }

    /**
     * Thumbnails of the face at each liveness step.
     *
     * @param {Array} strings
     */
    function renderLivenessReview(strings) {
        var labels = {center: strings[61], turn1: strings[62], turn2: strings[63], front: strings[64]};
        var list = $('#proctor-review-liveness-list').empty();
        var any = false;
        ['center', 'turn1', 'turn2', 'front'].forEach(function(step) {
            if (!livenessPhotos[step]) {
                return;
            }
            any = true;
            list.append($('<figure class="proctor-liveness-thumb mb-0">').append(
                $('<img class="img-fluid rounded border">').attr({src: livenessPhotos[step], alt: labels[step]}),
                $('<figcaption class="small text-muted text-center">').text(labels[step])
            ));
        });
        $('#proctor-review-liveness').toggleClass('d-none', !any);
    }

    /**
     * "11 AGO 2031", "11/08/2031" or "11-08-2031" to "11-08-2031" for comparisons.
     *
     * @param {string} value
     * @return {string}
     */
    function normalizeCardDate(value) {
        var months = {ENE: 1, FEB: 2, MAR: 3, ABR: 4, MAY: 5, JUN: 6, JUL: 7, AGO: 8, SEP: 9, OCT: 10, NOV: 11, DIC: 12};
        var v = String(value || '').toUpperCase();
        var m = v.match(/(\d{1,2})\s*([A-Z]{3})[A-Z]*\s*(\d{4})/);
        var day;
        var mon;
        var year;
        if (m && months[m[2]]) {
            day = +m[1];
            mon = months[m[2]];
            year = +m[3];
        } else {
            m = v.match(/(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})/);
            if (!m) {
                return '';
            }
            day = +m[1];
            mon = +m[2];
            year = +m[3];
        }
        return (day < 10 ? '0' : '') + day + '-' + (mon < 10 ? '0' : '') + mon + '-' + year;
    }

    /**
     *
     * @param {string} id
     * @param {string} value
     */
    function setReviewField(id, value) {
        $('#' + id).text(value ? String(value) : '—');
    }

    /**
     * Everything read from the front of the card, available as soon as the review opens.
     */
    function renderFrontReview() {
        $('#proctor-preview-id').attr('src', idImageData);
        $('#proctor-preview-face').attr('src', faceImageData);
        setReviewField('proctor-review-rut', verifyDetail.rut ? IdOcr.formatRutDisplay(verifyDetail.rut) : '');
        setReviewField('proctor-review-nombres', verifyDetail.nombres);
        setReviewField('proctor-review-apellidos', verifyDetail.apellidos);
        setReviewField('proctor-review-nacionalidad', verifyDetail.nacionalidad);
        setReviewField('proctor-review-sexo', verifyDetail.sexo);
        setReviewField('proctor-review-birthdate', verifyDetail.birthdate);
        setReviewField('proctor-review-numdoc', verifyDetail.numdoc);
        setReviewField('proctor-review-fechaemision', verifyDetail.fechaemision);
        setReviewField('proctor-review-fechavenc', verifyDetail.fechavenc);
    }

    /**
     * Back of the card (read in the background from the QR frame): birthplace, profession and
     * the MRZ cross-check with the front.
     *
     * @param {Array} strings
     */
    function renderBackReview(strings) {
        var back = verifyDetail.back;
        var box = $('#proctor-review-back');
        if (!back) {
            box.addClass('d-none');
            return;
        }
        box.removeClass('d-none');
        var status = $('#proctor-review-back-status');
        var data = $('#proctor-review-back-data');
        if (back.status === 'pending') {
            status.text(strings[65]).removeClass('d-none');
            data.addClass('d-none');
            return;
        }
        if (back.status !== 'ok') {
            status.text(strings[66]).removeClass('d-none');
            data.addClass('d-none');
            return;
        }
        status.text('').addClass('d-none');
        data.removeClass('d-none');
        setReviewField('proctor-review-lugarnacimiento', back.lugarnacimiento);
        $('#proctor-review-profesion').text(back.profesion || strings[68]);

        // Compare what the MRZ repeats with the front; only check-digit-valid MRZ fields arrive here.
        var mrz = back.mrz || {};
        var checks = [];
        var frontDoc = String(verifyDetail.numdoc || (verifyDetail.qr && verifyDetail.qr.serial) || '').replace(/\D/g, '');
        if (mrz.numdoc && frontDoc) {
            checks.push({label: strings[54], ok: mrz.numdoc.replace(/\D/g, '') === frontDoc});
        }
        if (mrz.birthdate && verifyDetail.birthdate) {
            checks.push({label: strings[69], ok: normalizeCardDate(mrz.birthdate) === normalizeCardDate(verifyDetail.birthdate)});
        }
        if (mrz.run && verifyDetail.rut) {
            checks.push({label: 'RUN', ok: IdOcr.normalizeRutInput(mrz.run) === IdOcr.normalizeRutInput(verifyDetail.rut)});
        }
        back.mrzchecks = checks;
        var cell = $('#proctor-review-mrz').empty();
        if (!checks.length) {
            cell.text(strings[70]);
            return;
        }
        checks.forEach(function(c, i) {
            if (i) {
                cell.append(document.createTextNode(' · '));
            }
            cell.append($('<span>').addClass(c.ok ? 'text-success' : 'text-danger')
                .text((c.ok ? '✓ ' : '✗ ') + c.label));
        });
    }

    var backOcrStrings = null;

    /**
     * OCR the back of the card with Cloud Vision in the background, from the frame where the
     * QR was read. Never blocks the flow: the review fills it in when it arrives.
     *
     * @param {string} dataUrl
     */
    function startBackOcr(dataUrl) {
        if (!initConfig.visionback || !dataUrl) {
            return;
        }
        verifyDetail.back = {status: 'pending'};
        Ajax.call([{
            methodname: 'local_moodle_proctor_parse_id_back',
            args: {courseid: initConfig.courseid, image: dataUrl}
        }])[0].then(function(resp) {
            if (!resp || !resp.success) {
                verifyDetail.back = {status: 'failed'};
                return;
            }
            verifyDetail.back = {
                status: 'ok',
                lugarnacimiento: resp.lugarnacimiento,
                profesion: resp.profesion,
                mrz: {
                    numdoc: resp.mrznumdoc,
                    run: resp.mrzrun,
                    birthdate: resp.mrzbirthdate,
                    fechavenc: resp.mrzfechavenc,
                    sexo: resp.mrzsexo,
                    nacionalidad: resp.mrznacionalidad,
                    apellidos: resp.mrzapellidos,
                    nombres: resp.mrznombres
                }
            };
        }).catch(function() {
            verifyDetail.back = {status: 'failed'};
        }).then(function() {
            if (backOcrStrings && !$('.proctor-step[data-step="review"]').hasClass('d-none')) {
                renderBackReview(backOcrStrings);
            }
        });
    }

    /**
     * While the face match runs: translucent loading layer over both photos, spinner next to
     * the status line, and no submitting (the score is not known yet).
     *
     * @param {boolean} active
     */
    function setMatching(active) {
        $('#proctor-review-photos').toggleClass('proctor-matching', active);
        $('#proctor-match-spinner').toggleClass('d-none', !active);
        $('#proctor-review-submit').prop('disabled', active);
    }

    /**
     *
     * @param {Object} strings
     * @param {Object} res
     */
    function finishReview(strings, res) {
        var score = res.score;
        var threshold = res.threshold || 55;
        verifyDetail.matchscore = score;
        verifyDetail.matchprovider = res.provider;
        verifyDetail.matchthreshold = threshold;
        verifyDetail.browser = navigator.userAgent;
        verifyDetail.facedetector = hasFaceDetector();
        setMatching(false);
        var resultEl = $('#proctor-match-result');
        resultEl.text(strings[9].replace('{$a}', score));
        resultEl.toggleClass('text-success', score >= threshold);
        resultEl.toggleClass('text-danger', score < threshold);
    }

    /**
     *
     * @param {Object} strings
     */
    function showReview(strings) {
        backOcrStrings = strings;
        // Data is already known: show it right away; only the face match is awaited.
        renderFrontReview();
        renderQrReview(strings);
        renderLivenessReview(strings);
        renderBackReview(strings);
        showStep('review');
        $('#proctor-match-result').text(strings[67]).removeClass('text-success text-danger');
        setMatching(true);

        var finished = false;
        var timeout = window.setTimeout(function() {
            if (finished) {
                return;
            }
            finished = true;
            finishReview(strings, {
                score: 0,
                provider: 'timeout',
                threshold: initConfig.facematchthreshold || 36
            });
        }, 12000);

        resolveMatchScore().then(function(res) {
            if (finished) {
                return;
            }
            finished = true;
            window.clearTimeout(timeout);
            finishReview(strings, res);
        }).catch(function() {
            if (finished) {
                return;
            }
            finished = true;
            window.clearTimeout(timeout);
            finishReview(strings, {
                score: 0,
                provider: 'error',
                threshold: initConfig.facematchthreshold || 36
            });
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function bindEvents(strings) {
        $('#proctor-consent-check').on('change', function() {
            $('#proctor-start-btn').prop('disabled', !this.checked);
        });

        $('#proctor-start-btn').on('click', function() {
            openIdCamera(strings);
        });

        $('#proctor-id-back').on('click', function() {
            stopCamera();
            showStep('intro');
        });

        $('#proctor-id-capture').on('click', function() {
            if (autoCaptureDone) {
                return;
            }
            autoCaptureDone = true;
            autoCaptureCount = 0;
            stopGuideLoop();
            $('#proctor-id-camera-wrap').addClass('proctor-scan-success');
            if (initConfig.serverocr) {
                captureIdAndServerOcr(strings);
            } else {
                captureIdAndOcr(strings);
            }
        });

        $('#proctor-ocr-back').on('click', function() {
            openIdCamera(strings);
        });

        $('#proctor-ocr-rut, #proctor-ocr-apellidos, #proctor-ocr-nombres').on('input', function() {
            updateOcrValidation(strings);
        });

        $('#proctor-ocr-continue').on('click', function() {
            proceedToLiveness(strings);
        });

        $('#proctor-qr-back').on('click', function() {
            stopQrScan();
            stopCamera();
            showStep('liveness');
        });

        $('#proctor-qr-skip').on('click', function() {
            stopQrScan();
            stopCamera();
            showReview(strings);
        });

        $('#proctor-qr-capture').on('click', function() {
            var btn = $(this);
            if (btn.prop('disabled') || qrScanBusy) {
                return;
            }
            btn.prop('disabled', true);
            $('#proctor-qr-status').text(strings[51] || strings[36])
                .removeClass('text-success text-danger')
                .addClass('text-warning');
            IdQr.captureAndDecode('proctor-html5-qr-reader').then(function(parsed) {
                if (parsed && parsed.run) {
                    if (!acceptQrResult(strings, parsed)) {
                        // Rejected (other person / other card): let them try again.
                        btn.prop('disabled', false);
                    }
                    return;
                }
                btn.prop('disabled', false);
                $('#proctor-qr-status').text(strings[50] || strings[38])
                    .addClass('text-danger')
                    .removeClass('text-success text-warning');
            }).catch(function() {
                btn.prop('disabled', false);
                $('#proctor-qr-status').text(strings[50] || strings[38])
                    .addClass('text-danger')
                    .removeClass('text-success text-warning');
            });
        });

        $('#proctor-qr-file').on('change', function(ev) {
            var input = ev.target;
            var file = input.files && input.files[0] ? input.files[0] : null;
            input.value = '';
            if (!file) {
                return;
            }
            $('#proctor-qr-status').text(strings[51] || strings[36])
                .removeClass('text-success text-danger')
                .addClass('text-warning');
            IdQr.scanFile(file).then(function(parsed) {
                if (parsed && parsed.run) {
                    acceptQrResult(strings, parsed);
                    return;
                }
                $('#proctor-qr-status').text(strings[50] || strings[38])
                    .addClass('text-danger')
                    .removeClass('text-success text-warning');
            }).catch(function() {
                $('#proctor-qr-status').text(strings[50] || strings[38])
                    .addClass('text-danger')
                    .removeClass('text-success text-warning');
            });
        });

        $('#proctor-review-retry').on('click', function() {
            idImageData = '';
            faceImageData = '';
            qrImageData = '';
            livenessPhotos = {};
            verifyDetail = {};
            openIdCamera(strings);
        });

        $('#proctor-review-submit').on('click', function() {
            var btn = $(this);
            btn.prop('disabled', true);
            Ajax.call([{
                methodname: 'local_moodle_proctor_submit_identity',
                args: {
                    courseid: initConfig.courseid,
                    consent: true,
                    idimage: idImageData,
                    faceimage: faceImageData,
                    verifydetail: JSON.stringify(verifyDetail),
                    livenessimages: JSON.stringify(livenessPhotos)
                }
            }])[0].then(function(resp) {
                if (!resp || !resp.success || (typeof resp.status !== 'undefined' && resp.status !== 1)) {
                    throw new Error('Enrollment could not be completed. Please retry the face match step.');
                }
                showStep('done');
                if (initConfig.returnurl) {
                    window.setTimeout(function() {
                        window.location.href = initConfig.returnurl;
                    }, 1800);
                }
            }).catch(function(err) {
                btn.prop('disabled', false);
                Notification.addNotification({
                    message: err.message || 'Verification failed',
                    type: 'error'
                });
            });
        });
    }

    return {
        init: function(config) {
            if (typeof config === 'number') {
                initConfig.courseid = config;
            } else if (config && typeof config === 'object') {
                initConfig = $.extend({}, initConfig, config);
            }
            if (initConfig.tesseractbase) {
                IdOcr.configure({tesseractBase: initConfig.tesseractbase});
                if (!initConfig.serverocr) {
                    IdOcr.warmup();
                }
            }
            IdQr.configure({
                html5QrBase: initConfig.html5qrbase || '',
                zxingBase: initConfig.zxingbase || ''
            });
            // Preload QR engines and the face model while the user is on the earlier steps.
            IdQr.prepare();
            FaceDetect.configure({mediapipeBase: initConfig.mediapipebase || ''});
            FaceDetect.load();
            getStrings([
                'identity_liveness_center',
                'identity_liveness_closer',
                'identity_liveness_farther',
                'identity_liveness_turn',
                'identity_liveness_noface',
                'identity_liveness_ok',
                'identity_liveness_move_closer',
                'identity_liveness_move_farther',
                'identity_liveness_turn_head',
                'identity_match_score',
                'identity_liveness_manual_hint',
                'identity_ocr_rut_invalid',
                'identity_ocr_rut_valid',
                'identity_data_read_failed',
                'identity_ocr_rut_mismatch',
                'identity_camera_unsupported',
                'identity_camera_denied',
                'identity_camera_error',
                'identity_data_scanning',
                'identity_data_detected',
                'identity_data_partial',
                'identity_idcard_align_live',
                'identity_data_confirm_help',
                'identity_data_reader_unavailable',
                'identity_data_preparing',
                'identity_data_scan_ready',
                'identity_zone_photo',
                'identity_zone_rut',
                'identity_zone_apellidos',
                'identity_zone_nombres',
                'identity_zone_nacionalidad',
                'identity_zone_sexo',
                'identity_zone_fechanac',
                'identity_zone_numdoc',
                'identity_zone_fechaemision',
                'identity_zone_fechavenc',
                'identity_qr_scanning',
                'identity_qr_detected',
                'identity_qr_invalid',
                'identity_idcard_align_capture',
                'identity_frame_dark',
                'identity_frame_bright',
                'identity_frame_closer',
                'identity_frame_farther',
                'identity_frame_blur',
                'identity_frame_hold',
                'identity_server_reading',
                'identity_ocr_server_timeout',
                'identity_qr_hold',
                'identity_qr_blur',
                'identity_qr_upload_failed',
                'identity_qr_capturing',
                'identity_review_qr_match',
                'identity_review_qr_mismatch',
                'identity_review_serial',
                'identity_liveness_turn_first',
                'identity_liveness_turn_other',
                'identity_liveness_front',
                'identity_liveness_multiple',
                'identity_liveness_loading',
                'identity_idcard_photo_missing',
                'identity_liveness_photo_center',
                'identity_liveness_photo_turn1',
                'identity_liveness_photo_turn2',
                'identity_liveness_photo_front',
                'identity_review_back_reading',
                'identity_review_back_failed',
                'identity_review_matching',
                'identity_review_back_none',
                'identity_zone_fechanac',
                'identity_review_mrz_unreadable',
                'identity_qr_other_person',
                'identity_qr_other_card'
            ]).then(function(strings) {
                bindEvents(strings);
            });
        }
    };
});
