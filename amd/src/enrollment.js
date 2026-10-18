// @license MIT
define(['jquery'], function($) {
    'use strict';

    var video = null;
    var stream = null;

    /**
     *
     */
    function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return;
        }
        navigator.mediaDevices.getUserMedia({video: true, audio: false})
            .then(function(s) {
                stream = s;
                video = document.getElementById('proctor-enrollment-video');
                if (video) {
                    video.srcObject = stream;
                }
            })
            .catch(function() {
                // Camera permission denied.
            });
    }

    /**
     *
     */
    function capturePhoto() {
        if (!video) {
            return;
        }
        var canvas = document.createElement('canvas');
        canvas.width = video.videoWidth || 640;
        canvas.height = video.videoHeight || 480;
        canvas.getContext('2d').drawImage(video, 0, 0);
        var data = canvas.toDataURL('image/jpeg', 0.85);
        $('#proctor-photo-data').val(data);
    }

    return {
        init: function() {
            startCamera();
            $('#proctor-capture-btn').on('click', capturePhoto);
        }
    };
});
