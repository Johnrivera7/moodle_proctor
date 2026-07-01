define(["jquery", "core/ajax", "core/notification", "core/str"], function($, Ajax, Notification, Str) {
    "use strict";

    var stream = null;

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

    function captureFromVideo(video) {
        var canvas = document.createElement("canvas");
        canvas.width = video.videoWidth || 1280;
        canvas.height = video.videoHeight || 720;
        canvas.getContext("2d").drawImage(video, 0, 0);
        return canvas.toDataURL("image/jpeg", 0.88);
    }

    function renderRows(container, resp) {
        container.empty();
        var fields = [
            ["rutdisplay", resp.rutdisplay],
            ["rutvalid", resp.rutvalid ? "1" : ""],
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
        var labels = container.data("labels") || {};
        var table = $('<table class="generaltable"><thead><tr><th></th><th></th></tr></thead><tbody></tbody></table>');
        fields.forEach(function(pair) {
            var key = pair[0];
            var val = pair[1];
            if (key === "rutvalid") {
                val = resp.rutvalid ? labels.yes || "Yes" : labels.no || "No";
            }
            val = (val || "").toString().trim();
            if (!val) {
                return;
            }
            table.find("tbody").append(
                $("<tr></tr>").append($("<td></td>").text(labels[key] || key))
                    .append($("<td></td>").text(val))
            );
        });
        container.append(table);
    }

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

    function runOcr(dataUrl, strings, resultBox, usageBox, preview) {
        $("#proctor-vision-run").prop("disabled", true);
        resultBox.addClass("d-none");
        Notification.removeAll();

        return compressDataUrl(dataUrl, 1600, 0.88).then(function(compressed) {
            preview.attr("src", compressed).removeClass("d-none");
            return Ajax.call([{
                methodname: "local_moodle_proctor_test_vision_ocr",
                args: {image: compressed}
            }])[0];
        }).then(function(resp) {
            updateUsage(usageBox, resp.usage);
            if (!resp || !resp.success) {
                var msg = (resp && resp.error) || strings.failed;
                Notification.addNotification({message: msg, type: "error"});
                if (resp && resp.errorcode === "vision_limit_exceeded") {
                    resultBox.removeClass("d-none").html(
                        $('<div class="alert alert-danger"></div>').text(msg)
                    );
                }
                return;
            }
            Notification.addNotification({message: strings.ok, type: "success"});
            resultBox.removeClass("d-none");
            renderRows(resultBox.find("[data-role=fields]"), resp);
            var raw = (resp.rawtext || "").trim();
            if (raw) {
                resultBox.find("[data-role=raw]").removeClass("d-none").text(raw);
            } else {
                resultBox.find("[data-role=raw]").addClass("d-none");
            }
            if (resp.logid) {
                resultBox.find("[data-role=detail]").attr(
                    "href",
                    M.cfg.wwwroot + "/local/moodle_proctor/ocr_log.php?id=" + resp.logid
                ).removeClass("d-none");
            }
        }).catch(function(err) {
            Notification.addNotification({
                message: (err && err.message) || strings.failed,
                type: "error"
            });
        }).finally(function() {
            $("#proctor-vision-run").prop("disabled", false);
        });
    }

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

    function stopCamera() {
        if (stream) {
            stream.getTracks().forEach(function(t) {
                t.stop();
            });
            stream = null;
        }
    }

    function init(strings, fieldLabels) {
        var video = document.getElementById("proctor-vision-video");
        var preview = $("#proctor-vision-preview");
        var resultBox = $("#proctor-vision-result");
        var usageBox = $("#proctor-vision-usage-live");
        resultBox.find("[data-role=fields]").data("labels", $.extend({yes: strings.yes, no: strings.no}, fieldLabels));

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
            runOcr(captureFromVideo(video), strings, resultBox, usageBox, preview);
        });

        $("#proctor-vision-file").on("change", function(e) {
            var file = e.target.files && e.target.files[0];
            if (!file) {
                return;
            }
            readFileAsDataUrl(file).then(function(dataUrl) {
                return runOcr(dataUrl, strings, resultBox, usageBox, preview);
            });
        });
    }

    return {init: init};
});
