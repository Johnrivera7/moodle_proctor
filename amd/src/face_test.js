// @license MIT
define(["jquery", "core/ajax", "core/notification"], function($, Ajax, Notification) {
    "use strict";

    var streams = {source: null, target: null};
    var images = {source: null, target: null};

    /**
     *
     * @param {File} file
     */
    function readFileAsDataUrl(file) {
        return new Promise(function(resolve, reject) {
            var reader = new FileReader();
            reader.onload = function() {
                resolve(reader.result);
            };
            reader.onerror = reject;
            reader.readAsDataURL(file);
        });
    }

    /**
     *
     * @param {string} dataUrl
     * @param {number} maxEdge
     * @param {number} quality
     */
    function compressDataUrl(dataUrl, maxEdge, quality) {
        return new Promise(function(resolve) {
            var img = new Image();
            img.onload = function() {
                var scale = 1;
                if (Math.max(img.width, img.height) > maxEdge) {
                    scale = maxEdge / Math.max(img.width, img.height);
                }
                var canvas = document.createElement("canvas");
                canvas.width = Math.round(img.width * scale);
                canvas.height = Math.round(img.height * scale);
                canvas.getContext("2d").drawImage(img, 0, 0, canvas.width, canvas.height);
                resolve(canvas.toDataURL("image/jpeg", quality));
            };
            img.onerror = function() {
                resolve(dataUrl);
            };
            img.src = dataUrl;
        });
    }

    /**
     *
     * @param {HTMLVideoElement} video
     */
    function captureFromVideo(video) {
        var canvas = document.createElement("canvas");
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        canvas.getContext("2d").drawImage(video, 0, 0);
        return canvas.toDataURL("image/jpeg", 0.85);
    }

    /**
     *
     * @param {HTMLVideoElement} video
     */
    function startCamera(video) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return Promise.reject(new Error("no camera"));
        }
        return navigator.mediaDevices.getUserMedia({
            video: {width: {ideal: 1280}, height: {ideal: 720}},
            audio: false
        }).then(function(s) {
            video.srcObject = s;
            return video.play().then(function() {
                return s;
            });
        });
    }

    /**
     *
     * @param {HTMLElement} box
     * @param {string} message
     * @param {string} type
     */
    function setStatus(box, message, type) {
        box.removeClass("d-none alert-secondary alert-danger alert-success alert-info");
        box.addClass("alert alert-" + (type || "secondary")).text(message || "");
    }

    /**
     *
     * @param {string} role
     * @param {string} dataUrl
     * @return {Promise}
     */
    function store(role, dataUrl) {
        return compressDataUrl(dataUrl, 1024, 0.82).then(function(compressed) {
            images[role] = compressed;
            $("[data-face=" + role + "-preview]").attr("src", compressed).removeClass("d-none");
            return compressed;
        });
    }

    /**
     *
     * @param {HTMLElement} resultBox
     * @param {Object} resp
     * @param {Object} strings
     */
    function renderResult(resultBox, resp, strings) {
        resultBox.removeClass("d-none").empty();
        var sim = (resp.similarity || 0).toFixed(2);
        var matched = !!resp.matched;
        var table = $('<table class="generaltable w-auto"><tbody></tbody></table>');
        var body = table.find("tbody");
        body.append($("<tr></tr>")
            .append($('<th scope="row"></th>').text(strings.similarity))
            .append($("<td></td>").append(
                $("<span></span>").addClass("fs-4 fw-bold " + (matched ? "text-success" : "text-danger"))
                    .text(sim + "%")
            )));
        body.append($("<tr></tr>")
            .append($('<th scope="row"></th>').text(strings.threshold))
            .append($("<td></td>").text((resp.threshold || 0) + "%")));
        body.append($("<tr></tr>")
            .append($('<th scope="row"></th>').text(strings.matched))
            .append($("<td></td>").append(
                $("<span></span>").addClass("badge " + (matched ? "bg-success" : "bg-danger"))
                    .text(matched ? strings.matched : strings.notmatched)
            )));
        resultBox.append(table);
    }

    /**
     *
     * @param {Object} strings
     * @param {HTMLElement} resultBox
     * @param {HTMLElement} statusBox
     */
    function compare(strings, resultBox, statusBox) {
        var btn = $("#proctor-face-compare");
        if (!images.source || !images.target) {
            setStatus(statusBox, strings.needboth, "danger");
            return;
        }
        btn.prop("disabled", true);
        resultBox.addClass("d-none").empty();
        setStatus(statusBox, strings.running, "info");

        Ajax.call([{
            methodname: "local_moodle_proctor_test_compare_faces",
            args: {idimage: images.source, faceimage: images.target}
        }])[0].then(function(resp) {
            if (resp && resp.usage) {
                var u = resp.usage;
                setStatus(statusBox, strings.usage
                    .replace("{month}", u.monthlabel).replace("{used}", u.used)
                    .replace("{limit}", u.limit).replace("{percent}", u.percent)
                    .replace("{remaining}", u.remaining < 0 ? "\u221e" : u.remaining),
                    "secondary");
            } else {
                statusBox.addClass("d-none");
            }
            if (!resp || !resp.success) {
                var msg = (resp && resp.error) || strings.notmatched;
                Notification.addNotification({message: strings.fail
                    ? strings.fail.replace("{$a}", msg) : msg, type: "error"});
                if (resp && resp.error) {
                    setStatus(statusBox, resp.error, "danger");
                }
                return;
            }
            renderResult(resultBox, resp, strings);
            Notification.addNotification({message: strings.ok, type: "success"});
        }).catch(function(err) {
            var msg = (err && (err.message || err.error)) || "error";
            setStatus(statusBox, msg, "danger");
            Notification.addNotification({message: msg, type: "error"});
        }).always(function() {
            btn.prop("disabled", false);
        });
    }

    /**
     *
     * @param {string} role
     * @param {Object} strings
     */
    function wirePanel(role, strings) {
        var video = document.querySelector("[data-face=" + role + "-video]");

        startCamera(video).then(function(s) {
            streams[role] = s;
        }).catch(function() {
            // Camera optional; user can still upload a file.
            $(video).addClass("d-none");
        });

        $("[data-face=" + role + "-capture]").on("click", function() {
            if (!video.videoWidth) {
                Notification.addNotification({message: strings.cameraerror, type: "warning"});
                return;
            }
            store(role, captureFromVideo(video));
        });

        $("[data-face=" + role + "-file]").on("change", function(e) {
            var file = e.target.files && e.target.files[0];
            if (!file) {
                return;
            }
            readFileAsDataUrl(file).then(function(dataUrl) {
                return store(role, dataUrl);
            });
        });
    }

    /**
     *
     * @param {Object} strings
     */
    function init(strings) {
        var resultBox = $("#proctor-face-result");
        var statusBox = $("#proctor-face-status");
        wirePanel("source", strings);
        wirePanel("target", strings);
        $("#proctor-face-compare").on("click", function() {
            compare(strings, resultBox, statusBox);
        });
    }

    return {init: init};
});
