// @license MIT
define([
    'jquery', 'core/ajax', 'core/notification', 'core/str',
    'local_moodle_proctor/id_ocr', 'local_moodle_proctor/id_card_detect', 'local_moodle_proctor/id_qr'
], function($, Ajax, Notification, Str, IdOcr, IdCardDetect, IdQr) {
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
        jsqrbase: '',
        serverocr: false,
        idocrdebug: false,
        blockexpiredid: true,
        strexpired: '',
        facematchprovider: 'local',
        facematchthreshold: 55,
        rekognitionthreshold: 80
    };
    var idImageData = '';
    var faceImageData = '';
    var qrImageData = '';
    var verifyDetail = {};
    var livenessTimer = null;
    var liveScanTimer = null;
    var guideTimer = null;
    var qrScanTimer = null;
    var liveScanBusy = false;
    var LIVE_SCAN_INTERVAL = 5000;
    var FIRST_SCAN_DELAY = 2000;
    var autoCaptureCount = 0;
    var autoCaptureDone = false;
    var AUTO_CAPTURE_STABLE_TICKS = 12;
    var AUTO_CAPTURE_WARMUP_MS = 3500;
    var GUIDE_TICK_MS = 450;
    var guideLoopStartTime = 0;

    var LIVENESS_STEPS = [
        {key: 'center', minRatio: 0.18, maxRatio: 0.55},
        {key: 'closer', minRatio: 0.32, maxRatio: 1.0},
        {key: 'farther', minRatio: 0.0, maxRatio: 0.22},
        {key: 'turn', minRatio: 0.15, maxRatio: 0.55, turn: true}
    ];

    function getStrings(keys) {
        var requests = keys.map(function(key) {
            return {key: key, component: 'local_moodle_proctor'};
        });
        return Str.get_strings(requests);
    }

    function showStep(name) {
        $('.proctor-step').addClass('d-none');
        $('.proctor-step[data-step="' + name + '"]').removeClass('d-none');
    }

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

    function isCameraSupported() {
        ensureMediaDevices();
        return !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
    }

    function prepareVideoElement(videoEl) {
        if (!videoEl) {
            return;
        }
        videoEl.setAttribute('playsinline', 'true');
        videoEl.setAttribute('webkit-playsinline', 'true');
        videoEl.muted = true;
        videoEl.autoplay = true;
    }

    function buildVideoConstraints(facingMode) {
        var video = {
            width: {ideal: 1280, max: 1920},
            height: {ideal: 720, max: 1080}
        };
        if (facingMode) {
            video.facingMode = {ideal: facingMode};
        }
        return {video: video, audio: false};
    }

    function requestCameraWithFallback(facingMode) {
        ensureMediaDevices();
        var attempts = [
            buildVideoConstraints(facingMode || 'environment'),
            buildVideoConstraints('user'),
            {video: true, audio: false}
        ];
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

    function showCameraError(strings, err, fallbackStep) {
        stopCamera();
        if (fallbackStep) {
            showStep(fallbackStep);
        }
        var message = strings[18];
        if (err && err.name === 'NotAllowedError') {
            message = strings[17];
        } else if (!err || err.message === 'no camera') {
            message = strings[16];
        }
        Notification.addNotification({
            message: message,
            type: 'error'
        });
    }

    function startCamera(videoEl, facingMode) {
        stopCamera();
        if (!isCameraSupported()) {
            return Promise.reject(new Error('no camera'));
        }
        prepareVideoElement(videoEl);
        var wrap = videoEl ? videoEl.closest('.proctor-camera-wrap') : null;
        if (wrap) {
            wrap.classList.toggle('proctor-mirror', facingMode === 'user');
        }
        return requestCameraWithFallback(facingMode).then(function(s) {
            stream = s;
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
    function frameHintText(strings, hint) {
        var map = {
            dark: strings[40],
            bright: strings[41],
            closer: strings[42],
            farther: strings[43],
            blur: strings[44],
            wait: strings[39],
            hold: strings[45]
        };
        return map[hint] || strings[39];
    }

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

    function needsClientOcrFallback(result) {
        return !result.fullname || !result.birthdate || !result.rut;
    }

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

    function stopGuideLoop() {
        if (guideTimer) {
            clearInterval(guideTimer);
            guideTimer = null;
        }
    }

    function startGuideLoop(strings) {
        stopGuideLoop();
        autoCaptureCount = 0;
        autoCaptureDone = false;
        guideLoopStartTime = Date.now();
        var video = document.getElementById('proctor-id-video');
        var overlay = document.getElementById('proctor-id-guides-dynamic');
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

    function triggerAutoCapture(strings) {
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

    function maybeAutoCapture(strings) {
        var video = document.getElementById('proctor-id-video');
        var frameEl = document.querySelector('.proctor-id-frame');
        var quality = IdCardDetect.analyzeFrameQuality(video, frameEl);
        var warmingUp = (Date.now() - guideLoopStartTime) < AUTO_CAPTURE_WARMUP_MS;

        if (warmingUp) {
            quality = $.extend({}, quality, {ready: false, hint: 'wait'});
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

    function stopQrScan() {
        if (qrScanTimer) {
            clearInterval(qrScanTimer);
            qrScanTimer = null;
        }
    }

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

    function openQrScanner(strings) {
        showStep('idqr');
        stopQrScan();
        $('#proctor-qr-status').text(strings[37]).removeClass('text-success text-warning text-danger');
        $('#proctor-qr-result').addClass('d-none').text('');
        var video = document.getElementById('proctor-qr-video');

        return startCamera(video, 'environment').then(function() {
            IdQr.loadJsQr();
            qrScanTimer = window.setInterval(function() {
                if (!video.videoWidth) {
                    return;
                }
                IdQr.scanVideoFrame(video).then(function(parsed) {
                    if (!parsed || !parsed.run) {
                        return;
                    }
                    var rut = IdQr.normalizeRun(parsed.run);
                    if (!IdOcr.validateRut(rut)) {
                        $('#proctor-qr-status').text(strings[39]).addClass('text-warning');
                        return;
                    }
                    if (!rutMatchesQrProfile(rut)) {
                        $('#proctor-qr-status').text(strings[15]).addClass('text-danger');
                        return;
                    }
                    stopQrScan();
                    qrImageData = captureVideoFrame(video);
                    stopCamera();
                    verifyDetail.qr = {
                        run: rut,
                        serial: parsed.serial || '',
                        mrz: parsed.mrz || '',
                        type: parsed.type || '',
                        url: parsed.url || ''
                    };
                    if (!verifyDetail.rut || !verifyDetail.rutvalid) {
                        verifyDetail.rut = rut;
                        verifyDetail.rutvalid = true;
                    }
                    $('#proctor-qr-status').text(strings[38]).addClass('text-success');
                    $('#proctor-qr-result').removeClass('d-none').html(
                        '<strong>RUN:</strong> ' + IdOcr.formatRutDisplay(rut) +
                        (parsed.serial ? '<br><strong>Serial:</strong> ' + parsed.serial : '')
                    );
                    window.setTimeout(function() {
                        showReview(strings);
                    }, 900);
                });
            }, 700);
        }).catch(function(err) {
            showCameraError(strings, err, 'liveness');
        });
    }

    function ensureOcrWarmup(strings) {
        if (IdOcr.isReady()) {
            return Promise.resolve(true);
        }
        return IdOcr.warmup().then(function(ok) {
            if (!ok && strings) {
                var detail = IdOcr.getLastError();
                $('#proctor-id-hint').text(strings[24]);
                $('#proctor-live-status').text(detail ? strings[24] + ' (' + detail + ')' : strings[24])
                    .addClass('text-warning').removeClass('text-primary text-success');
            }
            return ok;
        });
    }

    function openIdCamera(strings) {
        showStep('idcard');
        resetLiveReadout();
        var video = document.getElementById('proctor-id-video');
        setIdScanUi('idle', strings);

        if (initConfig.serverocr) {
            // Server-side OCR: only guide the user, capture happens on button click.
            $('#proctor-id-hint').text(strings[39]);
            $('#proctor-live-status').text('').removeClass('text-primary text-warning text-success');
        return startCamera(video, 'environment').then(function() {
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
        $('#proctor-live-status').text(strings[25]).addClass('text-primary').removeClass('text-warning text-success');

        ensureOcrWarmup(strings);

        return startCamera(video, 'environment').then(function() {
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

    function openFaceCamera(strings, fallbackStep) {
        showStep('liveness');
        var video = document.getElementById('proctor-face-video');
        return startCamera(video, 'user').catch(function(err) {
            showCameraError(strings, err, fallbackStep || 'ocr');
            throw err;
        });
    }

    function captureVideoFrame(videoEl) {
        var canvas = document.createElement('canvas');
        canvas.width = videoEl.videoWidth || 640;
        canvas.height = videoEl.videoHeight || 480;
        canvas.getContext('2d').drawImage(videoEl, 0, 0);
        return canvas.toDataURL('image/jpeg', 0.88);
    }

    function hasFaceDetector() {
        return typeof window.FaceDetector !== 'undefined';
    }

    function detectFaceInSource(source) {
        if (!hasFaceDetector()) {
            return Promise.resolve(null);
        }
        var detector = new FaceDetector({maxDetectedFaces: 1, fastMode: true});
        return detector.detect(source).then(function(faces) {
            return faces && faces.length ? faces[0] : null;
        }).catch(function() {
            return null;
        });
    }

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

    function grayscaleVector(canvas) {
        var ctx = canvas.getContext('2d');
        var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        var vec = [];
        for (var i = 0; i < data.length; i += 4) {
            vec.push((data[i] * 0.299 + data[i + 1] * 0.587 + data[i + 2] * 0.114) / 255);
        }
        return vec;
    }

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

    function computeMatchScore(idData, faceData) {
        var idRegion = {x: 0.10, y: 0.22, w: 0.30, h: 0.55};
        return Promise.all([
            cropFaceFromImage(idData, idRegion),
            cropFaceFromImage(faceData, null)
        ]).then(function(canvases) {
            return compareVectors(grayscaleVector(canvases[0]), grayscaleVector(canvases[1]));
        });
    }

    function faceRatio(videoEl, face) {
        if (!face || !face.boundingBox || !videoEl.videoWidth) {
            return 0;
        }
        return face.boundingBox.width / videoEl.videoWidth;
    }

    function rutMatchesProfile(inputRut) {
        if (!initConfig.comparerut || !initConfig.profilerut) {
            return true;
        }
        return IdOcr.normalizeRutInput(inputRut) === IdOcr.normalizeRutInput(initConfig.profilerut);
    }

    function currentOcrFullname() {
        var apellidos = $('#proctor-ocr-apellidos').val().trim();
        var nombres = $('#proctor-ocr-nombres').val().trim();
        return (apellidos + ' ' + nombres).trim();
    }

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
            feedback.text(strings[15]).addClass('text-danger');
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

    function resetLiveReadout() {
        $('#proctor-live-rut').text('—').removeClass('text-success');
        $('#proctor-live-name').text('—').removeClass('text-success');
        $('#proctor-live-birth').text('—').removeClass('text-success');
        $('#proctor-live-status').text('').removeClass('text-primary text-warning');
    }

    function updateLiveReadout(result) {
        var rutText = result.rutdisplay || result.rut || '—';
        var nameText = result.fullname || '—';
        var birthText = result.birthdate || '—';
        $('#proctor-live-rut').text(rutText).toggleClass('text-success', !!result.rutvalid);
        $('#proctor-live-name').text(nameText).toggleClass('text-success', nameText.length >= 3);
        $('#proctor-live-birth').text(birthText).toggleClass('text-success', birthText !== '—');
    }

    function setExtraOcrField(ddId, dtId, value) {
        var text = value ? String(value).trim() : '';
        $('#' + ddId).text(text || '—').toggleClass('d-none', !text);
        $('#' + dtId).toggleClass('d-none', !text);
        return !!text;
    }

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

    function setCameraLoading(active) {
        $('#proctor-camera-loading').toggleClass('d-none', !active);
        $('#proctor-id-capture').prop('disabled', active);
    }

    function stopLiveIdScan() {
        if (liveScanTimer) {
            clearInterval(liveScanTimer);
            liveScanTimer = null;
        }
        liveScanBusy = false;
        $('#proctor-id-camera-wrap').removeClass('proctor-scanning proctor-scan-success proctor-scan-partial');
    }

    function setIdScanUi(state, strings) {
        var hint = $('#proctor-id-hint');
        var wrap = $('#proctor-id-camera-wrap');
        wrap.removeClass('proctor-scanning proctor-scan-success proctor-scan-partial');
        if (state === 'scanning') {
            wrap.addClass('proctor-scanning');
            hint.text(strings[19]);
        } else if (state === 'success') {
            wrap.addClass('proctor-scan-success');
            hint.text(strings[20]);
        } else if (state === 'partial') {
            wrap.addClass('proctor-scan-partial');
            hint.text(strings[21]);
        } else {
            hint.text(strings[22]);
        }
    }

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
            $('#proctor-ocr-feedback').text(strings[23]).addClass('text-success').removeClass('text-warning text-danger');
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

    function readIdImage(strings, dataUrl, autoContinue) {
        return IdOcr.run(dataUrl).then(function(result) {
            applyOcrResult(strings, result, autoContinue);
            return result;
        });
    }

    function startLiveIdScan(strings) {
        stopLiveIdScan();
        var video = document.getElementById('proctor-id-video');

        function showWaitingForReader() {
            if (liveScanBusy) {
                return;
            }
            setIdScanUi('idle', strings);
            $('#proctor-live-status').text(strings[25])
                .addClass('text-primary').removeClass('text-warning text-success');
        }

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
            $('#proctor-live-status').text(strings[19])
                .addClass('text-primary').removeClass('text-warning text-success');
            IdOcr.runOnVideo(video).then(function(result) {
                if (result.rut) {
                    $('#proctor-live-rut').text(result.rutdisplay || result.rut)
                        .toggleClass('text-success', !!result.rutvalid);
                }
                if (IdOcr.isPlausibleName(result.fullname)) {
                    $('#proctor-live-name').text(result.fullname).addClass('text-success');
                }
                if (result.birthdate) {
                    $('#proctor-live-birth').text(result.birthdate).addClass('text-success');
                }
                if (result.rutvalid && IdOcr.isPlausibleName(result.fullname)) {
                    stopLiveIdScan();
                    idImageData = IdOcr.captureFrame(video) || captureVideoFrame(video);
                    setIdScanUi('success', strings);
                    $('#proctor-live-status').text(strings[20]).addClass('text-success').removeClass('text-primary text-warning');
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
                    $('#proctor-live-status').text(strings[21]).addClass('text-warning').removeClass('text-primary text-success');
                } else {
                    setIdScanUi('idle', strings);
                    $('#proctor-live-status').text(strings[26]).addClass('text-primary').removeClass('text-warning text-success');
                }
            }).catch(function() {
                setIdScanUi('idle', strings);
                $('#proctor-live-status').text(strings[26]).addClass('text-primary').removeClass('text-warning text-success');
            }).then(function() {
                liveScanBusy = false;
            });
        }

        showWaitingForReader();
        window.setTimeout(scanOnce, FIRST_SCAN_DELAY);
        liveScanTimer = window.setInterval(scanOnce, LIVE_SCAN_INTERVAL);
    }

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

    function captureIdAndOcr(strings) {
        if (initConfig.serverocr) {
            captureIdAndServerOcr(strings);
            return;
        }
        stopLiveIdScan();
        var video = document.getElementById('proctor-id-video');
        setCameraLoading(true);
        setIdScanUi('scanning', strings);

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

    function runLivenessManual(videoEl, strings, onComplete) {
        var stepIndex = 0;
        var progressEl = $('#proctor-liveness-progress');
        var instructionEl = $('#proctor-liveness-instruction');
        var hintEl = $('#proctor-liveness-hint');
        verifyDetail.livenesspassed = false;
        verifyDetail.livenesssteps = [];
        verifyDetail.livenessmode = 'manual';

        function stepLabel(key) {
            switch (key) {
                case 'center': return strings[1];
                case 'closer': return strings[2];
                case 'farther': return strings[3];
                case 'turn': return strings[4];
                default: return '';
            }
        }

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
            hintEl.text(strings[6]);
            progressEl.css('width', Math.round((stepIndex / LIVENESS_STEPS.length) * 100) + '%');
            verifyDetail.livenesssteps.push({step: step.key, mode: 'manual'});
            stepIndex += 1;
            setTimeout(advance, 2800);
        }

        instructionEl.text(stepLabel('center'));
        hintEl.text(strings[11] || strings[6]);
        setTimeout(advance, 2800);
    }

    function runLiveness(videoEl, strings, onComplete) {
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

        function setProgress(pct) {
            progressEl.css('width', pct + '%').attr('aria-valuenow', pct);
        }

        function stepLabel(step) {
            switch (step.key) {
                case 'center': return strings[1];
                case 'closer': return strings[2];
                case 'farther': return strings[3];
                case 'turn': return strings[4];
                default: return '';
            }
        }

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
                    hintEl.text(strings[5]);
                    return;
                }
                var ratio = faceRatio(videoEl, face);
                var ok = ratio >= step.minRatio && ratio <= step.maxRatio;
                if (step.turn && face.boundingBox) {
                    var centerX = face.boundingBox.x + face.boundingBox.width / 2;
                    if (baselineX === null) {
                        baselineX = centerX;
                    }
                    ok = ok && Math.abs(centerX - baselineX) > videoEl.videoWidth * 0.06;
                }
                if (ok) {
                    verifyDetail.livenesssteps.push({step: step.key, ratio: ratio});
                    stepIndex += 1;
                    baselineX = null;
                    setProgress(Math.round((stepIndex / LIVENESS_STEPS.length) * 100));
                    if (stepIndex >= LIVENESS_STEPS.length) {
                        verifyDetail.livenesspassed = true;
                        faceImageData = captureVideoFrame(videoEl);
                        stopCamera();
                        onComplete();
                    } else {
                        instructionEl.text(stepLabel(LIVENESS_STEPS[stepIndex]));
                        hintEl.text(strings[6]);
                    }
                } else if (step.key === 'closer') {
                    hintEl.text(strings[7]);
                } else if (step.key === 'farther') {
                    hintEl.text(strings[8]);
                } else if (step.key === 'turn') {
                    hintEl.text(strings[9]);
                } else {
                    hintEl.text(strings[5]);
                }
            });
        }, 400);
    }

    function localMatchResult() {
        return computeMatchScore(idImageData, faceImageData).then(function(score) {
            return {score: score, provider: 'local', threshold: initConfig.facematchthreshold || 55};
        });
    }

    function resolveMatchScore() {
        if (initConfig.facematchprovider !== 'rekognition') {
            return localMatchResult();
        }
        return Ajax.call([{
            methodname: 'local_moodle_proctor_compare_faces',
            args: {courseid: initConfig.courseid, idimage: idImageData, faceimage: faceImageData}
        }])[0].then(function(resp) {
            if (resp && resp.success) {
                return {
                    score: Math.round(resp.similarity),
                    provider: 'rekognition',
                    threshold: initConfig.rekognitionthreshold || 80
                };
            }
            return localMatchResult();
        }).catch(function() {
            return localMatchResult();
        });
    }

    function finishReview(strings, res) {
        var score = res.score;
        var threshold = res.threshold || 55;
        verifyDetail.matchscore = score;
        verifyDetail.matchprovider = res.provider;
        verifyDetail.matchthreshold = threshold;
        verifyDetail.browser = navigator.userAgent;
        verifyDetail.facedetector = hasFaceDetector();
        $('#proctor-preview-id').attr('src', idImageData);
        $('#proctor-preview-face').attr('src', faceImageData);
        $('#proctor-review-rut').text(verifyDetail.rut ? IdOcr.formatRutDisplay(verifyDetail.rut) : '—');
        $('#proctor-review-name').text(verifyDetail.fullname || '—');
        if (verifyDetail.qr && verifyDetail.qr.serial) {
            $('#proctor-review-qr').removeClass('d-none');
            $('#proctor-review-serial-wrap').removeClass('d-none');
            $('#proctor-review-serial').text(verifyDetail.qr.serial);
        } else {
            $('#proctor-review-qr').addClass('d-none');
            $('#proctor-review-serial-wrap').addClass('d-none');
        }
        var msg = strings[10].replace('{$a}', score);
        var resultEl = $('#proctor-match-result');
        resultEl.text(msg);
        resultEl.toggleClass('text-success', score >= threshold);
        resultEl.toggleClass('text-danger', score < threshold);
        showStep('review');
    }

    function showReview(strings) {
        showStep('review');
        $('#proctor-match-result').text('…');

        var finished = false;
        var timeout = window.setTimeout(function() {
            if (finished) {
                return;
            }
            finished = true;
            finishReview(strings, {
                score: 0,
                provider: 'timeout',
                threshold: initConfig.facematchthreshold || 55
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
                threshold: initConfig.facematchthreshold || 55
            });
        });
    }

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
            stopCamera();
            showStep('liveness');
        });

        $('#proctor-qr-skip').on('click', function() {
            stopQrScan();
            stopCamera();
            showReview(strings);
        });

        $('#proctor-review-retry').on('click', function() {
            idImageData = '';
            faceImageData = '';
            qrImageData = '';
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
                    verifydetail: JSON.stringify(verifyDetail)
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
            if (initConfig.jsqrbase) {
                IdQr.configure({jsqrBase: initConfig.jsqrbase});
            }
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
                'identity_ocr_server_timeout'
            ]).then(function(strings) {
                bindEvents(strings);
            });
        }
    };
});
