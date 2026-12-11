const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'js', 'gpon.js'), 'utf8');

function setup(serverResults) {
    const callbacks = [];
    let storageReads = 0;
    let selectedOlt;
    let triggered = false;
    let request;
    const window = {};
    const document = {};
    function $(selector) {
        if (typeof selector === 'function') {
            callbacks.push(selector);
            return;
        }
        return {
            length: 1,
            change() { return this; },
            on() { return this; },
            ready() { return this; },
            attr() { return selector === '#output' && serverResults ? 'true' : undefined; },
            val(value) { selectedOlt = value; return this; },
            trigger() { triggered = true; return this; }
        };
    }
    $.ajax = (options) => {
        request = options;
        return {done() { return this; }};
    };
    const sessionStorage = {
        getItem() {
            storageReads++;
            return JSON.stringify({olt_id: '1', pon_id: '2', online: true, offline: false, pending: true});
        }
    };
    const context = {window, document, sessionStorage, jQuery: $, $};
    vm.runInNewContext(script, context);
    return {context, callbacks, getReads: () => storageReads, getSelected: () => selectedOlt,
        wasTriggered: () => triggered, getRequest: () => request};
}

test('server-rendered results are not overwritten by saved load', () => {
    const ui = setup(true);
    ui.callbacks[0]();
    assert.equal(ui.getReads(), 0);
    assert.equal(ui.wasTriggered(), false);
});

test('normal workbench still restores the last load', () => {
    const ui = setup(false);
    ui.callbacks[0]();
    assert.equal(ui.getReads(), 1);
    assert.equal(ui.getSelected(), '1');
    assert.equal(ui.wasTriggered(), true);
});

test('first automatically selected PON loads device types', () => {
    const callbacks = [];
    const handlers = {};
    let requestedUrl = '';
    const $ = selector => {
        if (typeof selector === 'function') {
            callbacks.push(selector);
            return;
        }
        const api = {
            length: 1,
            val(value) {
                if (selector === '#select-pon' && value === undefined) return '2';
                return this;
            },
            html() { return this; },
            change(handler) { handlers[selector] = handler; return this; },
            on() { return this; },
            ready() { return this; },
            load(url, callback) {
                requestedUrl = url;
                if (selector === '#select-pon') {
                    callback('', 'success');
                    return this;
                }
                if (callback) callback('', 'success');
                return this;
            },
            attr() { return undefined; },
            trigger() { return this; }
        };
        return api;
    };
    $.ajax = () => ({done() { return this; }});
    const sessionStorage = {getItem() { return null; }};
    vm.runInNewContext(script, {window: {}, document: {}, sessionStorage, jQuery: $, $});
    callbacks[0]();
    handlers['#select-olt'].call({value: '1'});
    assert.equal(requestedUrl.includes('pon_id=2'), true);
});

test('edit modal receives the applied search filters', () => {
    const ui = setup(false);
    ui.context.getCustomerSearch('7', 'SEARCH', 'A & B', 'Main', '', 'SERIAL');
    const request = ui.getRequest();
    assert.equal(request.url, 'customers_modal.php');
    assert.equal(request.data.search_name, 'A & B');
    assert.equal(request.data.search_address, 'Main');
    assert.equal(request.data.search_sn, 'SERIAL');
});
