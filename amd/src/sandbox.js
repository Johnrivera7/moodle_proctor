// @license MIT
define(['core/ajax', 'core/notification'], function(Ajax, Notification) {
    'use strict';

    var stream = null;
    var courseid = 0;
    var captureWidth = 640;
    var captureHeight = 480;
    var alertTitle = 'Proctoring alert';

    /**
     *
     * @param {string} msg
     */
    function log(msg) {
        var el = document.getElementById('proctor-sandbox-log');
        if (el) {
            el.textContent = new Date().toLocaleTimeString() + ' — ' + msg;
        }
    }

    /**
     *
     * @param {string} facesjson
     */
    function parseFaces(facesjson) {
        try {
            var faces = JSON.parse(facesjson || '[]');
            return Array.isArray(faces) ? faces : [];
        } catch (e) {
            return [];
        }
    }

    /**
     *
     */
    function removeExistingAlert() {
        var existing = document.getElementById('proctor-live-alert-banner');
        if (existing) {
            existing.remove();
        }
    }

    /**
     *
     * @param {Object} response
     * @param {string} thumbDataUrl
     */
    function showLiveAlert(response, thumbDataUrl) {
        if (!response) {
            return;
        }

        removeExistingAlert();

        var severity = response.alertseverity || 'info';
        var wrapper = document.createElement('div');
        wrapper.id = 'proctor-live-alert-banner';
        wrapper.className = 'proctor-live-alert ' + severity;
        wrapper.setAttribute('role', 'alert');

        var body = document.createElement('div');
        body.className = 'proctor-alert-body';

        if (thumbDataUrl) {
            var thumbWrap = document.createElement('div');
            thumbWrap.className = 'proctor-alert-thumb-wrap';

            var img = document.createElement('img');
            img.className = 'proctor-alert-thumb';
            img.src = thumbDataUrl;
            img.alt = '';
            thumbWrap.appendChild(img);

            var faces = parseFaces(response.facesjson);
            var imgW = response.imagewidth || captureWidth;
            var displayW = 160;
            var scale = displayW / imgW;
            var displayH = (response.imageheight || captureHeight) * scale;
            img.style.height = displayH + 'px';

            faces.forEach(function(face) {
                var box = document.createElement('div');
                box.className = 'proctor-face-box';
                box.style.left = (face.x * scale) + 'px';
                box.style.top = (face.y * scale) + 'px';
                box.style.width = (face.w * scale) + 'px';
                box.style.height = (face.h * scale) + 'px';
                thumbWrap.appendChild(box);
            });

            body.appendChild(thumbWrap);
        }

        var text = document.createElement('div');
        text.className = 'proctor-alert-text';
        var title = document.createElement('div');
        title.className = 'proctor-alert-title';
        title.textContent = alertTitle;
        var message = document.createElement('div');
        message.textContent = response.alertmessage || response.message || '';
        text.appendChild(title);
        text.appendChild(message);
        body.appendChild(text);

        var dismiss = document.createElement('button');
        dismiss.type = 'button';
        dismiss.className = 'proctor-alert-dismiss';
        dismiss.textContent = 'OK';
        dismiss.addEventListener('click', function() {
            wrapper.remove();
        });

        wrapper.appendChild(body);
        wrapper.appendChild(dismiss);
        document.body.appendChild(wrapper);
    }

    /**
     *
     */
    function captureFrame() {
        var video = document.getElementById('proctor-sandbox-video');
        if (!video || !stream) {
            Notification.addNotification({message: 'Webcam not ready', type: 'error'});
            return null;
        }
        var canvas = document.createElement('canvas');
        canvas.width = captureWidth;
        canvas.height = captureHeight;
        var ctx = canvas.getContext('2d');
        ctx.drawImage(video, 0, 0, captureWidth, captureHeight);
        return canvas.toDataURL('image/jpeg', 0.85);
    }

    /**
     *
     */
    function analyzeCapture() {
        var image = captureFrame();
        if (!image) {
            return;
        }
        log('Analyzing capture…');
        Ajax.call([{
            methodname: 'local_moodle_proctor_sandbox_capture',
            args: {image: image, courseid: courseid}
        }])[0].then(function(response) {
            if (response.analysisskipped && response.message) {
                Notification.addNotification({message: response.message, type: 'warning'});
                log(response.message);
            } else if (response.success) {
                log(response.livealert ? 'Alert: ' + response.alerttype : 'OK — ' + (response.alertmessage || ''));
                showLiveAlert(response, image);
            } else {
                var errMsg = response.message || 'Analysis failed';
                if (response.errordetail) {
                    errMsg += ' — ' + response.errordetail;
                }
                Notification.addNotification({message: errMsg, type: 'error'});
                log(errMsg);
            }
        }).catch(function() {
            Notification.addNotification({message: 'Sandbox request failed', type: 'error'});
        });
    }

    /**
     *
     * @param {string} type
     * @param {string} message
     * @param {string} severity
     */
    function simulateIncident(type, message, severity) {
        showLiveAlert({
            livealert: true,
            alerttype: type,
            alertseverity: severity || 'critical',
            alertmessage: message,
            facesjson: '[]'
        }, captureFrame());
        log('Simulated: ' + type);
    }

    /**
     *
     */
    function startWebcam() {
        if (!navigator.mediaDevices) {
            Notification.addNotification({message: 'Webcam not supported', type: 'error'});
            return;
        }
        navigator.mediaDevices.getUserMedia({video: true, audio: false}).then(function(s) {
            stream = s;
            var video = document.getElementById('proctor-sandbox-video');
            if (video) {
                video.srcObject = stream;
            }
            log('Webcam ready');
        }).catch(function() {
            Notification.addNotification({message: 'Camera permission required', type: 'error'});
        });
    }

    return {
        init: function(courseId, width, height, liveAlertTitle) {
            courseid = courseId || 0;
            captureWidth = width || 640;
            captureHeight = height || 480;
            alertTitle = liveAlertTitle || alertTitle;

            startWebcam();

            document.getElementById('proctor-sandbox-capture').addEventListener('click', analyzeCapture);
            document.getElementById('proctor-sandbox-tab').addEventListener('click', function() {
                simulateIncident('tab_hidden', 'Simulación: cambio de pestaña', 'critical');
            });
            document.getElementById('proctor-sandbox-copy').addEventListener('click', function() {
                simulateIncident('copy_attempt', 'Simulación: intento de copiar', 'critical');
            });
        }
    };
});
