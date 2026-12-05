const {test} = require('node:test');
const assert = require('node:assert/strict');
const install = require('../../resources/js/utilities/LiveEventContext');

function harness(context) {
    const callbacks = {};
    install({interceptors: {request: {use(fn) { callbacks.request = fn; }}}},
        {ajaxPrefilter(fn) { callbacks.ajax = fn; }},
        {addEventListener(name, fn) { callbacks[name] = fn; }, createElement() { return {}; }},
        {href: 'https://quaseidolos.com.br/cardapio', origin: 'https://quaseidolos.com.br'}, context);
    return callbacks;
}

test('each event page pins Axios and jQuery refreshes to its own event', () => {
    for (const key of ['gig:1', 'gig:2', 'show:1', 'none']) {
        const page = harness(key);
        assert.equal(page.request({url: '/setlist/tabela'}).headers['X-Live-Event'], key);
        const headers = {};
        page.ajax({url: '/cardapio?page=2'}, {}, {setRequestHeader(k, v) { headers[k] = v; }});
        assert.equal(headers['X-Live-Event'], key);
    }
});

test('native song submissions retain the page event without changing the action or visible controls', () => {
    const page = harness('gig:1');
    const children = [];
    const form = {tagName: 'FORM', method: 'post', action: '/pedido-de-musica/2/enviar',
        querySelector() { return children[0]; }, appendChild(input) { children.push(input); }};
    page.submit({target: form});
    page.submit({target: form});
    assert.deepEqual(children, [{type: 'hidden', name: '_live_event', value: 'gig:1'}]);
    assert.equal(form.action, '/pedido-de-musica/2/enviar');
});

test('event context is never attached to external requests or external forms', () => {
    const page = harness('gig:1');
    assert.equal(page.request({url: 'https://example.com/api'}).headers, undefined);
    page.ajax({url: 'https://example.com/api'}, {}, {setRequestHeader() { assert.fail('external header'); }});
    page.submit({target: {tagName: 'FORM', method: 'post', action: 'https://example.com',
        querySelector() { assert.fail('external form'); }}});
});
