import assert from 'node:assert/strict';
import { test } from 'node:test';
import { prepareLogo } from '../public/assets/logo-upload.mjs';

function mockImage(width, height, sizes) {
    const draws = [];
    const bitmap = { width, height, close() { this.closed = true; } };
    globalThis.createImageBitmap = async () => bitmap;
    globalThis.document = {
        createElement(tag) {
            assert.equal(tag, 'canvas');
            return {
                getContext: () => ({
                    drawImage(image, x, y, w, h) {
                        assert.equal(image, bitmap);
                        assert.equal(x + y, 0);
                        draws.push([w, h]);
                    },
                }),
                toBlob(callback, type) {
                    const size = sizes.shift();
                    callback(size ? { type, size } : null);
                },
            };
        },
    };
    return { bitmap, draws };
}

test('a high-resolution PNG keeps its aspect ratio and is drawn without a background fill', async () => {
    const { bitmap, draws } = mockImage(7330, 4121, [340432]);
    const file = { type: 'image/png', size: 395020 };
    const result = await prepareLogo(file, 2097152);
    assert.deepEqual(draws, [[2048, 1151]]);
    assert.deepEqual(result, { width: 2048, height: 1151, blob: { type: file.type, size: 340432 } });
    assert.ok(bitmap.closed);
});

test('small files pass through unchanged and portrait images fit the host upload limit', async () => {
    const small = mockImage(512, 300, []);
    assert.equal(await prepareLogo({ type: 'image/png', size: 100 }, 1000), null);
    assert.deepEqual(small.draws, []);
    assert.ok(small.bitmap.closed);
    const portrait = mockImage(2500, 5000, [1300, 850]);
    const result = await prepareLogo({ type: 'image/webp', size: 2000 }, 1000);
    assert.deepEqual(portrait.draws, [[1024, 2048], [819, 1638]]);
    assert.equal(result.blob.size, 850);
    assert.ok(portrait.bitmap.closed);
});

test('encoding failure releases the decoded image for the original-file fallback', async () => {
    const { bitmap } = mockImage(3000, 2000, [null]);
    await assert.rejects(prepareLogo({ type: 'image/jpeg', size: 256 }, 1000), /Logo/);
    assert.ok(bitmap.closed);
});
