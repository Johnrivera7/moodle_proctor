define(["jquery", "core/ajax", "core/notification"], function($, Ajax, Notification) {
    "use strict";

    var stream = null;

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
                var w = img.width;
                var h = img.height;
                var scale = 1;
                if (Math.max(w, h) > maxEdge) {
                    scale = maxEdge / Math.max(w, h);
                }
                var canvas = document.createElement("canvas");
                canvas.width = Math.round(w * scale);
                canvas.height = Math.round(h * scale);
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
     * @param {HTMLElement} container
     * @param {Object} resp
     * @param {Object} labels
     */
    function renderRows(container, resp, labels) {
        container.empty();
        var fields = [
            ["rutdisplay", resp.rutdisplay],
            ["rutvalid", resp.rutvalid],
            ["apellidos", resp.apellidos],
            ["nombres", resp.nombres],
            ["fullname", resp.fullname],
            ["birthdate", resp.birthdate],
            ["nacionalidad", resp.nacionalidad],
            ["sexo", resp.sexo],
            ["numdoc", resp.numdoc],
            ["fechaemision", resp.fechaemision],
            ["fechavenc", resp.fechavenc],
            ["engine", resp.engine]
        ];
        var table = $('<table class="generaltable"><tbody></tbody></table>');
        fields.forEach(function(pair) {
            var key = pair[0];
            var val = pair[1];
            if (key === "rutvalid") {
                val = resp.rutvalid ? (labels.yes || "Yes") : (labels.no || "No");
            } else {
                val = (val || "").toString().trim();
            }
            if (!val) {
                return;
            }
            var td = $("<td></td>").text(val);
            if (key === "fechavenc") {
                var status = resp.expired ? (labels.expired || "EXPIRED") : (labels.validexpiry || "Valid");
                td.append(
                    $("<span></span>").text(" — " + status)
                        .addClass(resp.expired ? "text-danger fw-bold" : "text-success")
                );
            }
            table.find("tbody").append(
                $("<tr></tr>")
                    .append($("<th scope=\"row\"></th>").text(labels[key] || key))
                    .append(td)
            );
        });
        if (table.find("tr").length) {
            container.append(table);
        } else {
            container.append($('<p class="text-muted"></p>').text(labels.nofields || ''));
        }
    }

    /**
     *
     * @param {HTMLElement} box
     * @param {Object} usage
     */
    function updateUsage(box, usage) {
        if (!usage) {
            return;
        }
        box.removeClass("d-none");
        box.text(
            (usage.monthlabel || "") + ": " + usage.used + " / " + usage.limit +
            " (" + usage.percent + "%)"
        );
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
     * @param {HTMLElement} resultBox
     * @param {HTMLElement} fieldsBox
     * @param {HTMLElement} rawBox
     * @param {HTMLElement} detailLink
     * @param {string} message
     */
    function showError(resultBox, fieldsBox, rawBox, detailLink, message) {
        resultBox.removeClass("d-none");
        fieldsBox.html($('<div class="alert alert-danger mb-0"></div>').text(message));
        rawBox.addClass("d-none").text("");
        detailLink.addClass("d-none");
    }

    /**
     *
     * @param {HTMLVideoElement|HTMLCanvasElement|HTMLImageElement} image
     */
    function callOcr(image) {
        return Ajax.call([{
            methodname: "local_moodle_proctor_test_vision_ocr",
            args: {image: image}
        }])[0];
    }

    /**
     *
     * @param {string} dataUrl
     * @param {Object} strings
     * @param {Object} labels
     * @param {HTMLElement} resultBox
     * @param {HTMLElement} usageBox
     * @param {HTMLElement} statusBox
     * @param {HTMLElement} preview
     */
    function runOcr(dataUrl, strings, labels, resultBox, usageBox, statusBox, preview) {
        var btn = $("#proctor-vision-capture");
        var fieldsBox = resultBox.find("[data-role=fields]");
        var rawBox = resultBox.find("[data-role=raw]");
        var detailLink = resultBox.find("[data-role=detail]");

        btn.prop("disabled", true);
        resultBox.removeClass("d-none");
        fieldsBox.empty();
        rawBox.addClass("d-none").text("");
        detailLink.addClass("d-none");
        setStatus(statusBox, strings.analyzing, "info");

        return compressDataUrl(dataUrl, 1280, 0.82).then(function(compressed) {
            preview.attr("src", compressed).removeClass("d-none");
            return callOcr(compressed);
        }).then(function(resp) {
            statusBox.addClass("d-none");
            updateUsage(usageBox, resp && resp.usage);

            if (!resp || !resp.success) {
                var msg = (resp && resp.error) || strings.failed;
                showError(resultBox, fieldsBox, rawBox, detailLink, msg);
                Notification.addNotification({message: msg, type: "error"});
                return;
            }

            Notification.addNotification({message: strings.ok, type: "success"});
            renderRows(fieldsBox, resp, labels);
            var raw = (resp.rawtext || "").trim();
            if (raw) {
                rawBox.removeClass("d-none").text(raw);
            }
            if (resp.logid) {
                detailLink.attr("href", M.cfg.wwwroot + "/local/moodle_proctor/ocr_log.php?id=" + resp.logid)
                    .removeClass("d-none");
            }
        }).catch(function(err) {
            statusBox.addClass("d-none");
            var msg = (err && (err.message || err.error)) || strings.failed;
            showError(resultBox, fieldsBox, rawBox, detailLink, msg);
            Notification.addNotification({message: msg, type: "error"});
        }).always(function() {
            btn.prop("disabled", false);
        });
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
            video: {facingMode: {ideal: "environment"}, width: {ideal: 1280}, height: {ideal: 720}},
            audio: false
        }).then(function(s) {
            stream = s;
            video.srcObject = s;
            return video.play();
        });
    }

    /**
     *
     */
    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(function(t) {
                t.stop();
            });
            stream = null;
        }
    }

    /**
     *
     * @param {Object} strings
     * @param {Object} fieldLabels
     */
    function init(strings, fieldLabels) {
        var video = document.getElementById("proctor-vision-video");
        var preview = $("#proctor-vision-preview");
        var resultBox = $("#proctor-vision-result");
        var usageBox = $("#proctor-vision-usage-live");
        var statusBox = $("#proctor-vision-status");
        var labels = $.extend({
            yes: strings.yes,
            no: strings.no,
            nofields: strings.nofields || '',
            expired: strings.expired || '',
            validexpiry: strings.validexpiry || ''
        }, fieldLabels);

        $("#proctor-vision-start-cam").on("click", function() {
            startCamera(video).catch(function() {
                Notification.addNotification({message: strings.cameraerror, type: "error"});
            });
        });
        $("#proctor-vision-stop-cam").on("click", function() {
            stopCamera();
            video.srcObject = null;
        });

        $("#proctor-vision-capture").on("click", function() {
            if (!video.videoWidth) {
                Notification.addNotification({message: strings.cameraerror, type: "warning"});
                return;
            }
            runOcr(captureFromVideo(video), strings, labels, resultBox, usageBox, statusBox, preview);
        });

        $("#proctor-vision-file").on("change", function(e) {
            var file = e.target.files && e.target.files[0];
            if (!file) {
                return;
            }
            readFileAsDataUrl(file).then(function(dataUrl) {
                return runOcr(dataUrl, strings, labels, resultBox, usageBox, statusBox, preview);
            }).catch(function() {
                Notification.addNotification({message: strings.failed, type: "error"});
            });
        });
    }

    return {init: init};
});
