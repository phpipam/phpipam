/* Run with Node.js and jsdom installed in NODE_PATH; no production JS dependency. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { JSDOM } = require('jsdom');

const uploadForm = `
<form class="attachment-upload" data-count-error="Too many files" data-size-error="File too large" data-drop-error="Use the picker">
  <div class="attachment-dropzone"><input type="file" multiple></div>
  <ul class="attachment-selected-files"></ul>
  <p class="attachment-selection-error"></p>
  <button type="submit">Upload</button>
</form>`;
const dom = new JSDOM(uploadForm + uploadForm + '<form class="attachment-delete" data-confirm="Delete this attachment?"></form>', { runScripts: 'outside-only' });
const { window } = dom;
window.DataTransfer = class {
    constructor() {
        this.files = [];
        this.items = { add: file => this.files.push(file) };
    }
};
const forms = [...window.document.querySelectorAll('.attachment-upload')];
for (const form of forms) {
    let files = [];
    Object.defineProperty(form.querySelector('input'), 'files', {
        get: () => files,
        set: value => { files = Array.from(value); },
        configurable: true
    });
}
const script = fs.readFileSync(path.join(__dirname, '../../public/js/attachments.js'), 'utf8');
window.eval(script);
window.eval(script); // Repeated/partial-page loads must not bind duplicate handlers.
const input = forms[0].querySelector('input');
const zone = forms[0].querySelector('.attachment-dropzone');
const list = forms[0].querySelector('ul');
const error = forms[0].querySelector('.attachment-selection-error');
const submit = forms[0].querySelector('button');
function drop(files) {
    const event = new window.Event('drop', { bubbles: true, cancelable: true });
    Object.defineProperty(event, 'dataTransfer', { value: { files } });
    zone.dispatchEvent(event);
    assert(event.defaultPrevented);
}
input.files = [{ name: '<img src=x onerror=alert(1)>.png', size: 100 }];
input.dispatchEvent(new window.Event('change'));
assert.equal(list.children.length, 1);
assert.equal(list.querySelector('img'), null);
assert(list.textContent.includes('<img src=x onerror=alert(1)>.png'));
drop([{ name: 'plan.pdf', size: 2048 }]);
assert.equal(input.files.length, 2);
assert.equal(list.children.length, 2);
assert.equal(forms[1].querySelector('ul').children.length, 0);
drop(Array.from({ length: 20 }, () => ({ name: 'extra.pdf', size: 1 })));
assert.equal(input.files.length, 2);
assert.equal(error.textContent, 'Too many files');
drop([{ name: 'large.pdf', size: 20 * 1024 * 1024 + 1 }]);
assert.equal(input.files.length, 2);
assert.equal(error.textContent, 'File too large');
input.files = Array.from({ length: 21 }, () => ({ name: 'extra.pdf', size: 1 }));
input.dispatchEvent(new window.Event('change'));
assert(input.validity.customError);
assert(submit.disabled);
input.files = [{ name: 'replacement.pdf', size: 1 }];
input.dispatchEvent(new window.Event('change'));
assert.equal(list.children.length, 1);
assert(!input.validity.customError);
assert(!submit.disabled);
window.DataTransfer = undefined;
drop([{ name: 'no-support.pdf', size: 1 }]);
assert.equal(input.files.length, 1);
assert.equal(error.textContent, 'Use the picker');

let confirmations = 0;
window.confirm = () => { confirmations++; return false; };
const deletion = window.document.querySelector('.attachment-delete');
let event = new window.Event('submit', { cancelable: true });
deletion.dispatchEvent(event);
assert(event.defaultPrevented);
assert.equal(confirmations, 1);
window.confirm = () => true;
event = new window.Event('submit', { cancelable: true });
deletion.dispatchEvent(event);
assert(!event.defaultPrevented);
dom.window.close();
console.log('PASS: file picker, appended drops, selected filenames, safe text rendering, per-form isolation, size/count limits, fallback and delete confirmation');
