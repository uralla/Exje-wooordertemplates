'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const listeners = {};
const noop = {addEventListener() {}};
const toggle = {
    disabled: true, textContent: 'Написать покупателю',
    'aria-expanded': 'false',
    addEventListener(event, callback) { listeners[event] = callback; },
    setAttribute(name, value) { this[name] = value; }
};
const root = {
    hidden: true, dataset: {templates: '{}'},
    querySelector() { return noop; }, addEventListener() {}
};
vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname, '../assets/order.js'), 'utf8'), {
    document: {getElementById(id) { return id === 'exje-order-mail' ? root : toggle; }},
    fetch() { assert.fail('Opening or closing the composer must not send a request'); }
});
assert.equal(toggle.disabled, false);
listeners.click();
assert.equal(root.hidden, false);
assert.equal(toggle['aria-expanded'], 'true');
assert.equal(toggle.textContent, 'Свернуть письмо');
listeners.click();
assert.equal(root.hidden, true);
assert.equal(toggle['aria-expanded'], 'false');
assert.equal(toggle.textContent, 'Написать покупателю');
console.log('OK: real button opens and closes composer without sending');
