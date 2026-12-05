// Keep background requests and native form posts tied to their rendered page.
function installLiveEventContext(axios, $, document, location, context)
{
    if (typeof context !== 'string')
        return;

    function isLocal(url, base) {
        return new URL(url || location.href, new URL(base || location.href, location.href)).origin === location.origin;
    }

    axios.interceptors.request.use(function(config) {
        if (isLocal(config.url, config.baseURL)) {
            config.headers = config.headers || {};
            config.headers['X-Live-Event'] = context;
        }
        return config;
    });

    $.ajaxPrefilter(function(options, original, xhr) {
        if (isLocal(options.url))
            xhr.setRequestHeader('X-Live-Event', context);
    });

    document.addEventListener('submit', function(event) {
        const form = event.target;
        const action = event.submitter && event.submitter.getAttribute('formaction') || form.action;
        const method = event.submitter && event.submitter.getAttribute('formmethod') || form.method;
        if (form.tagName !== 'FORM' || method.toLowerCase() === 'get' || ! isLocal(action))
            return;

        if (! form.querySelector('input[name="_live_event"]')) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_live_event';
            input.value = context;
            form.appendChild(input);
        }
    }, true);
}

module.exports = installLiveEventContext;
