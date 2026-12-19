import assert from 'node:assert/strict';
import { test } from 'node:test';
import { enableReorder } from '../public/assets/reorder.mjs';

// Model three equal-height rows. The event handlers read their live DOM order.
function fixture() {
    globalThis.document = new EventTarget();
    globalThis.window = Object.assign(new EventTarget(), { innerHeight: 600 });
    globalThis.cancelAnimationFrame = () => {};
    const listeners = {};
    const calls = [];
    const rows = [];
    const classList = { add() {}, remove() {} };
    const container = {
        children: rows, classList,
        get childElementCount() { return rows.length; },
        getBoundingClientRect: () => ({ top: 100, bottom: 220 }),
        contains: handle => rows.includes(handle.parentElement),
        addEventListener(type, fn) { listeners[type] = fn; },
        setPointerCapture(id) { this.id = id; },
        hasPointerCapture(id) { return this.id === id; },
        releasePointerCapture() { this.id = null; },
        insertBefore(row, before) {
            rows.splice(rows.indexOf(row), 1);
            rows.splice(before ? rows.indexOf(before) : rows.length, 0, row);
        },
    };
    enableReorder(container, row => calls.push(row.name));
    for (const name of ['A', 'B', 'C']) {
        const row = {
            parentElement: container, name, classList, style: { removeProperty() {} },
            get previousElementSibling() { return rows[rows.indexOf(row) - 1] ?? null; },
            get nextElementSibling() { return rows[rows.indexOf(row) + 1] ?? null; },
            getBoundingClientRect() { return { top: 100 + rows.indexOf(row) * 40, height: 40 }; },
        };
        row.handle = {
            parentElement: row, focus() {}, closest() { return this.disabled ? null : this; },
            matches(selector) { return selector === (this.disabled ? ':disabled' : ':enabled'); },
        };
        rows.push(row);
    }
    const send = (type, options = {}) => listeners[type]({
        isPrimary: true, button: 0, pointerId: 1, target: container, preventDefault() {}, ...options,
    });
    return { rows, calls, send, order: () => rows.map(row => row.name).join('') };
}

test('drag updates live order and commits only once on release', () => {
    const { rows, calls, send, order } = fixture();
    send('pointerdown', { target: rows[0].handle, clientY: 120 });
    send('pointermove', { clientY: 200 });
    assert.equal(order(), 'BCA');
    send('pointermove', { clientY: 160 });
    assert.equal(order(), 'BAC');
    assert.deepEqual(calls, []);
    send('pointerup');
    send('lostpointercapture');
    assert.deepEqual(calls, ['A']);
});

test('escape, pointer cancellation and lost capture restore the original order', () => {
    const { rows, calls, send, order } = fixture();
    for (const event of ['Escape', 'pointercancel', 'lostpointercapture']) {
        send('pointerdown', { target: rows[2].handle, clientY: 200 });
        send('pointermove', { clientY: 120 });
        assert.equal(order(), 'CAB');
        if (event === 'Escape') document.dispatchEvent(Object.assign(new Event('keydown'), { key: event }));
        else send(event);
        send('pointerup');
        assert.equal(order(), 'ABC');
    }
    assert.deepEqual(calls, []);
});

test('arrow keys move one row, respecting boundaries and disabled handles', () => {
    const { rows, calls, send, order } = fixture();
    const target = rows[0].handle;
    for (const key of ['ArrowUp', 'ArrowDown', 'ArrowUp']) send('keydown', { target, key });
    target.disabled = true;
    send('keydown', { target, key: 'ArrowDown' });
    send('pointerdown', { target, clientY: 120 });
    send('pointermove', { clientY: 200 });
    send('pointerup');
    assert.equal(order(), 'ABC');
    assert.deepEqual(calls, ['A', 'A']);
});
