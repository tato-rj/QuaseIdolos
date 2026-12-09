const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const template = fs.readFileSync(path.join(__dirname, '../../resources/views/layouts/components/auto-modals.blade.php'), 'utf8');
const script = template.replace(/<\/?script[^>]*>|^@(?:if|endif).*$/gm, '');

function page(dialogs) {
    const document = {};
    const window = new EventTarget();
    let reloads = 0;
    window.location = {reload() { reloads++; }};
    const shown = [];
    const dismiss = new Map();

    function $(target) {
        if (target === document) return {ready: callback => callback()};
        const items = target === '.modal-autoshow' ? dialogs
            : target === '#guest-live-gigs-modal' ? dialogs.filter(id => id === 'picker') : [target];
        return {
            0: items[0], length: items.length,
            not(element) { return {get: () => items.filter(id => id !== element[0])}; },
            modal(action) { assert.equal(action, 'show'); shown.push(...items); },
            one(event, callback) {
                assert.equal(event, 'hidden.bs.modal');
                dismiss.set(items[0], callback);
                return this;
            }
        };
    }

    vm.runInNewContext(script, {document, window, $});
    return {window, shown, dismiss, reloads: () => reloads};
}

test('history restores recheck live events and membership even when the saved page had no picker', () => {
    for (const dialogs of [[], ['picker']]) {
        const p = page(dialogs);
        p.window.dispatchEvent(Object.assign(new Event('pageshow'), {persisted: false}));
        assert.equal(p.reloads(), 0);
        p.window.dispatchEvent(Object.assign(new Event('pageshow'), {persisted: true}));
        assert.equal(p.reloads(), 1);
    }
});

test('the picker opens first and dismissing it reveals pending dialogs one at a time', () => {
    const p = page(['invitation', 'error', 'picker']);
    assert.deepEqual(p.shown, ['picker']);
    p.dismiss.get('picker')();
    assert.deepEqual(p.shown, ['picker', 'invitation']);
    p.dismiss.get('invitation')();
    assert.deepEqual(p.shown, ['picker', 'invitation', 'error']);
});
