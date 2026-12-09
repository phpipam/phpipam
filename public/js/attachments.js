/* Location/rack attachments: progressively enhance native multipart forms. */
(function () {
    'use strict';

    function initialize() {
        document.querySelectorAll('form.attachment-delete').forEach(function (form) {
            if (form.dataset.attachmentInitialized) return;
            form.dataset.attachmentInitialized = '1';
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.dataset.confirm)) event.preventDefault();
            });
        });

        document.querySelectorAll('form.attachment-upload').forEach(function (form) {
            if (form.dataset.attachmentInitialized) return;
            form.dataset.attachmentInitialized = '1';

            var input = form.querySelector('input[type="file"]');
            var zone = form.querySelector('.attachment-dropzone');
            var list = form.querySelector('.attachment-selected-files');
            var error = form.querySelector('.attachment-selection-error');
            var submit = form.querySelector('button[type="submit"]');

            function validate(files) {
                if (files.length > 20) return form.dataset.countError;
                if (files.some(function (file) { return file.size > 20 * 1024 * 1024; })) {
                    return form.dataset.sizeError;
                }
                return '';
            }

            function update() {
                var files = Array.from(input.files);
                var message = validate(files);
                input.setCustomValidity(message);
                error.textContent = message;
                submit.disabled = message !== '';
                list.replaceChildren();
                files.forEach(function (file) {
                    var item = document.createElement('li');
                    item.textContent = file.name + ' (' + Math.ceil(file.size / 1024) + ' KB)';
                    list.appendChild(item);
                });
            }

            input.addEventListener('change', update);
            form.addEventListener('reset', function () { window.setTimeout(update, 0); });
            ['dragenter', 'dragover'].forEach(function (name) {
                zone.addEventListener(name, function (event) {
                    event.preventDefault();
                    zone.classList.add('attachment-dragover');
                });
            });
            zone.addEventListener('dragleave', function (event) {
                if (!zone.contains(event.relatedTarget)) zone.classList.remove('attachment-dragover');
            });
            zone.addEventListener('drop', function (event) {
                event.preventDefault();
                zone.classList.remove('attachment-dragover');
                var dropped = Array.from(event.dataTransfer ? event.dataTransfer.files : []);
                if (dropped.length === 0) return;
                var files = Array.from(input.files).concat(dropped);
                var message = validate(files);
                if (message) {
                    // Reject the new drop; keep the previous valid selection intact.
                    error.textContent = message;
                    return;
                }
                try {
                    var transfer = new DataTransfer();
                    files.forEach(function (file) { transfer.items.add(file); });
                    input.files = transfer.files;
                } catch (exception) {
                    error.textContent = form.dataset.dropError;
                    return;
                }
                update();
            });
            update();
        });
    }

    initialize();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    }
}());
