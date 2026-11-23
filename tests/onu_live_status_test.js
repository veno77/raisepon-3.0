const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'js', 'onu_live_status.js'), 'utf8');

function setup() {
    const callbacks = {};
    const button = {
        disabled: false,
        addEventListener: (event, handler) => { button.click = handler; },
        getAttribute: () => '42'
    };
    const badge = {};
    const detail = {};
    const elements = {'check-live-status': button, 'live-status': badge, 'live-status-detail': detail};
    let request;
    const jQuery = {
        ajax: (options) => {
            request = options;
            const chain = {};
            for (const name of ['done', 'fail', 'always']) {
                chain[name] = (callback) => { callbacks[name] = callback; return chain; };
            }
            return chain;
        }
    };
    vm.runInNewContext(script, {document: {getElementById: (id) => elements[id]}, jQuery});
    return {button, badge, detail, callbacks, getRequest: () => request};
}

test('live check displays each returned status', () => {
    for (const [status, label] of [['online', 'Online'], ['pending', 'Pending'], ['offline', 'Offline']]) {
        const ui = setup();
        ui.button.click();
        assert.equal(ui.button.disabled, true);
        assert.equal(ui.badge.textContent, 'Live: Checking...');
        assert.equal(ui.getRequest().url, 'onu_live_status.php');
        assert.equal(ui.getRequest().type, 'POST');
        assert.equal(ui.getRequest().data.customer_id, '42');
        ui.callbacks.done({status, message: '', checked_at: '2026-11-23 12:00:00 +02:00'});
        ui.callbacks.always();
        assert.equal(ui.badge.textContent, 'Live: ' + label);
        assert.equal(ui.badge.className, 'rp-badge rp-badge-' + status);
        assert.equal(ui.detail.textContent, 'Checked: 2026-11-23 12:00:00 +02:00');
        assert.equal(ui.button.disabled, false);
    }
});

test('failed or invalid responses display unknown and allow retry', () => {
    const ui = setup();
    ui.button.click();
    ui.callbacks.fail({responseJSON: {message: 'Unable to read status from the OLT.', checked_at: 'now'}});
    ui.callbacks.always();
    assert.equal(ui.badge.textContent, 'Live: Unknown');
    assert.equal(ui.detail.textContent, 'Checked: now — Unable to read status from the OLT.');
    assert.equal(ui.button.disabled, false);

    ui.button.click();
    ui.callbacks.fail({});
    ui.callbacks.always();
    assert.equal(ui.detail.textContent, 'Live check failed. Please try again.');
    assert.equal(ui.button.disabled, false);

    ui.button.click();
    ui.callbacks.done({status: 'unexpected', checked_at: 'now'});
    ui.callbacks.always();
    assert.equal(ui.badge.textContent, 'Live: Unknown');
    assert.equal(ui.detail.textContent, 'Checked: now — Invalid response from server.');

    ui.button.click();
    ui.callbacks.done(null);
    ui.callbacks.always();
    assert.equal(ui.badge.textContent, 'Live: Unknown');
    assert.equal(ui.detail.textContent, 'Invalid response from server.');
});
