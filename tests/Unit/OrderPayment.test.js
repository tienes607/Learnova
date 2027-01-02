import assert from 'node:assert/strict';
import { test } from 'node:test';
import { initOrderPayment } from '../../resources/js/order-payment.js';

function fixture(seconds, watch) {
    const timer = { dataset: { seconds }, classList: { toggle() {} } };
    const message = {};
    const panel = {
        isConnected: true,
        dataset: { statusUrl: '/orders/demo/payment', order: 'pending', payment: 'processing', watch },
        querySelector: selector => selector === '[role="timer"]' ? timer : message,
    };
    const scheduled = new Map();
    const visits = [];
    globalThis.document = { hidden: false };
    globalThis.window = {
        setTimeout: (callback, ms) => scheduled.set(ms, callback),
        location: { replace: url => visits.push(url) },
    };
    initOrderPayment(panel);
    return { timer, message, panel, scheduled, visits };
}

test('the checkout countdown uses elapsed time and reloads at expiry without starting a charge', t => {
    let now = 0;
    t.mock.method(Date, 'now', () => now);
    const { timer, scheduled, visits } = fixture(3600, '0');
    assert.equal(timer.textContent, '60:00');
    assert.equal(scheduled.size, 1);
    now = 3599000;
    scheduled.get(1000)();
    assert.equal(timer.textContent, '00:01');
    now += 1000;
    scheduled.get(1000)();
    assert.deepEqual(visits, ['/orders/demo/payment']);
});

test('a hidden tab waits, a failed read retries, and a confirmed result reloads the clean order URL', async () => {
    const { scheduled, visits } = fixture(100, '1');
    let calls = 0;
    window.fetch = async (url, options) => {
        assert.equal(url, '/orders/demo/payment');
        assert.equal(options.method ?? 'GET', 'GET');
        assert.equal(options.headers.Accept, 'application/json');
        if (++calls === 1) throw new Error('Offline');
        return { ok: true, json: async () => ({ order: 'paid', payment: 'success' }) };
    };
    document.hidden = true;
    await scheduled.get(3000)();
    assert.equal(calls, 0);
    document.hidden = false;
    await scheduled.get(5000)();
    assert.deepEqual(visits, []);
    await scheduled.get(5000)();
    assert.deepEqual(visits, ['/orders/demo/payment']);
});

test('polling ends after two minutes while the manual check stays available', async t => {
    let now = 0;
    t.mock.method(Date, 'now', () => now);
    const { scheduled, message } = fixture(3600, '1');
    now = 120000;
    await scheduled.get(3000)();
    assert.match(message.textContent, /kiểm tra thủ công/);
    assert.equal(scheduled.has(5000), false);
});
