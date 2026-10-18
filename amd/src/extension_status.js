// @license GPL-3.0-or-later
/**
 * Shows whether the Moodle Proctor browser extension is installed (course block).
 * The extension marks <html data-moodle-proctor-extension> and answers "moodle-proctor-ping".
 *
 * @module local_moodle_proctor/extension_status
 */
define([], function() {
    'use strict';

    return {
        init: function() {
            var box = document.querySelector('[data-proctor-extension-status]');
            if (!box) {
                return;
            }
            var text = box.querySelector('[data-proctor-extension-text]');
            var dot = box.querySelector('[data-proctor-extension-dot]');
            var install = document.querySelector('[data-proctor-extension-install]');
            var found = false;

            /**
             *
             * @param {boolean} detected
             */
            function show(detected) {
                text.textContent = box.getAttribute(detected ? 'data-detected' : 'data-missing');
                dot.className = detected ? 'text-success' : 'text-warning';
                if (install) {
                    install.classList.toggle('d-none', detected);
                }
            }

            document.addEventListener('moodle-proctor-extension-ok', function() {
                found = true;
                show(true);
            });
            if (document.documentElement.dataset.moodleProctorExtension) {
                found = true;
                show(true);
                return;
            }
            document.dispatchEvent(new CustomEvent('moodle-proctor-ping'));
            setTimeout(function() {
                if (!found && !document.documentElement.dataset.moodleProctorExtension) {
                    show(false);
                }
            }, 1500);
        }
    };
});
