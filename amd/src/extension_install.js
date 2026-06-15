// @license GPL-3.0-or-later
define([], function() {
    'use strict';

    return {
        init: function() {
            var statusBox = document.getElementById('proctor-extension-status');
            var statusText = document.getElementById('proctor-extension-status-text');
            var openBtn = document.getElementById('proctor-open-extensions');

            if (openBtn) {
                openBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    window.location.href = 'chrome://extensions/';
                });
            }

            document.addEventListener('moodle-proctor-extension-ok', function() {
                if (statusBox && statusText) {
                    statusBox.classList.remove('d-none', 'alert-secondary');
                    statusBox.classList.add('alert-success');
                    statusText.textContent = statusBox.getAttribute('data-detected-msg') || 'Extension detected';
                }
            });

            document.dispatchEvent(new CustomEvent('moodle-proctor-ping'));
        }
    };
});
