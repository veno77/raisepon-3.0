const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'js', 'gpon.js'), 'utf8');

function setup(hasButton = true) {
    const callbacks = {};
    const button = {
        disabled: false,
        addEventListener: (event, handler) => { button.click = handler; },
        getAttribute: () => '42'
    };
    const badge = {};
    const detail = {};
    const elements = {'check-live-status': hasButton ? button : null, 'live-status': badge, 'live-status-detail': detail};
    let request;
    const ready = [];
    function jQuery(value) {
        if (typeof value === 'function') {
            ready.push(value);
        }
        return {on: () => {}, ready: () => {}};
    }
    jQuery.ajax = (options) => {
        request = options;
        const chain = {};
        for (const name of ['done', 'fail', 'always']) {
            chain[name] = (callback) => { callbacks[name] = callback; return chain; };
        }
        return chain;
    };
    const document = {getElementById: (id) => elements[id]};
    const context = {document, window: {}, jQuery, $: jQuery};
    vm.runInNewContext(script, context);
    assert.ok(ready.includes(context.initializeOnuLiveStatus));
    context.initializeOnuLiveStatus();
    return {button, badge, detail, callbacks, getRequest: () => request};
}

test('pages without the live-status button do not initialize it', () => {
    const ui = setup(false);
    assert.equal(ui.button.click, undefined);
    assert.equal(ui.getRequest(), undefined);
});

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

const php = process.env.RASEPON_TEST_PHP || 'php';
const phpAvailable = spawnSync(php, ['-v']).status === 0;
const root = path.join(__dirname, '..');

test('live status endpoint uses authenticated read-only SNMP checks', {skip: !phpAvailable}, async () => {
    const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'raisepon-live-test-'));
    const classes = path.join(dir, 'classes');
    fs.mkdirSync(classes);
    fs.copyFileSync(path.join(root, 'onu_live_status.php'), path.join(dir, 'onu_live_status.php'));
    fs.copyFileSync(path.join(root, 'common.php'), path.join(dir, 'common.php'));
    fs.copyFileSync(path.join(root, 'classes', 'snmp_class.php'), path.join(classes, 'snmp_class.php'));
    fs.writeFileSync(path.join(dir, 'login.php'), `<?php
session_start();
$_SESSION['id'] = 1;
$_SESSION['csrf_token'] = 'test-token';
echo 'ok';
`);
    fs.writeFileSync(path.join(dir, 'dbconnect.php'), `<?php
define('SNMP_VALUE_PLAIN', 1);
define('SNMP_OID_OUTPUT_NUMERIC', 1);
class SNMPException extends Exception {}
class SNMP {
    const VERSION_2C = 1;
    public $valueretrieval, $oid_output_format, $quick_print, $enum_print;
    public function __construct($version, $ip, $community, $timeout, $retries) {}
    public function get($oid) {
        $id = $GLOBALS['fixture_id'];
        $bases = array(
            1 => '1.3.6.1.4.1.8886.18.3.1.3.1.1.17',
            2 => '1.3.6.1.4.1.8886.18.2.1.3.1.1.8',
            3 => '1.3.6.1.4.1.8886.2.3233.3.3.2.1.17'
        );
        if ($id <= 3 && $oid !== $bases[$id] . '.' . type2id(2, 3, 5)) {
            throw new SNMPException('Incorrect status OID or index');
        }
        if ($id === 4) return false;
        if ($id === 5) return 'unexpected';
        if ($id === 8) throw new SNMPException('Simulated SNMP failure');
        return (string) $id;
    }
    public function close() {}
}
class FixtureStatement {
    public function execute($params) { $GLOBALS['fixture_id'] = (int) $params[':id']; }
    public function fetch($mode) {
        $id = $GLOBALS['fixture_id'];
        if ($id === 6) return false;
        return array('IP_ADDRESS' => '127.0.0.1', 'RO' => 'test',
            'SLOT_ID' => $id === 7 ? null : 2, 'PORT_ID' => 3,
            'PON_ONU_ID' => 5, 'PON_TYPE' => $id === 2 ? 'EPON' : ($id === 3 ? 'XGSPON' : 'GPON'));
    }
}
class FixtureDB {
    public function prepare($sql) {
        if (stripos(ltrim($sql), 'SELECT ') !== 0) throw new PDOException('Unexpected write');
        return new FixtureStatement();
    }
}
$db = new FixtureDB();
`);

    const listener = net.createServer();
    await new Promise((resolve) => listener.listen(0, '127.0.0.1', resolve));
    const port = listener.address().port;
    await new Promise((resolve) => listener.close(resolve));
    const server = spawn(php, ['-n', '-d', `session.save_path=${dir}`, '-S', `127.0.0.1:${port}`, '-t', dir], {stdio: 'ignore'});
    const base = `http://127.0.0.1:${port}`;
    try {
        let login;
        for (let attempt = 0; attempt < 50; attempt++) {
            try {
                login = await fetch(base + '/login.php');
                break;
            } catch (error) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
        }
        assert.ok(login, 'PHP test server did not start');
        const cookie = login.headers.get('set-cookie').split(';')[0];
        const headers = {'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': 'test-token', Cookie: cookie};
        async function check(id) {
            const response = await fetch(base + '/onu_live_status.php', {
                method: 'POST', headers, body: new URLSearchParams({customer_id: String(id)})
            });
            return {code: response.status, body: await response.json()};
        }

        const unauthenticated = await fetch(base + '/onu_live_status.php', {
            method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}
        });
        assert.equal(unauthenticated.status, 401);
        const missingCsrf = await fetch(base + '/onu_live_status.php', {
            method: 'POST', headers: {Cookie: cookie}
        });
        assert.equal(missingCsrf.status, 403);
        const wrongMethod = await fetch(base + '/onu_live_status.php', {headers: {Cookie: cookie}});
        assert.equal(wrongMethod.status, 405);

        for (const [id, status] of [[1, 'online'], [2, 'pending'], [3, 'offline']]) {
            const result = await check(id);
            assert.equal(result.code, 200);
            assert.equal(result.body.status, status);
            assert.match(result.body.checked_at, /^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d [+-]\d\d:\d\d$/);
        }
        for (const [id, code] of [[4, 502], [5, 502], [6, 404], [7, 422], [8, 502], [0, 400]]) {
            const result = await check(id);
            assert.equal(result.code, code, `customer ${id}: ${JSON.stringify(result.body)}`);
            assert.equal(result.body.status, 'unknown');
            assert.ok(result.body.message);
        }
    } finally {
        if (server.exitCode === null) {
            server.kill();
            await new Promise((resolve) => server.once('exit', resolve));
        }
        for (const file of ['onu_live_status.php', 'common.php', 'login.php', 'dbconnect.php']) {
            fs.unlinkSync(path.join(dir, file));
        }
        fs.unlinkSync(path.join(classes, 'snmp_class.php'));
        fs.rmdirSync(classes);
        for (const file of fs.readdirSync(dir)) {
            if (/^sess_[A-Za-z0-9,-]+$/.test(file)) fs.unlinkSync(path.join(dir, file));
        }
        fs.rmdirSync(dir);
    }
});
