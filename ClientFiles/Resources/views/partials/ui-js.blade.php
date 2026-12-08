{{-- SPDX-License-Identifier: AGPL-3.0-or-later --}}
{{-- Shared script helpers: requests, plain error messages, the toast. Printed once per page. --}}
@if (\Modules\ClientFiles\Http\Controllers\ClientFilesController::once('js'))
@php $cf_t = [
        'session' => __('Your session has expired. Reload the page and sign in again.'),
        'forbidden' => __('You do not have access to change this.'),
        'missing' => __('This no longer exists. Reload the page to see the latest.'),
        'invalid' => __('That was not accepted. Check what you entered and try again.'),
        'network' => __('Could not reach the help desk. Check your connection and try again.'),
        'server' => __('Something went wrong on the server. Try again, and tell your administrator if it keeps happening.'),
        'close' => __('Close message'),
]; @endphp
<script {!! \Helper::cspNonceAttr() !!}>
window.CfUi = (function () {
    var token = @json(csrf_token());
    var T = @json($cf_t);

    function errorText(status, j) {
        var m = (j && (j.msg || j.message)) || '';
        if (status === 401 || status === 419) { return T.session; }
        if (status === 403) { return m && m !== 'Forbidden' && m !== 'This action is unauthorized.' ? m : T.forbidden; }
        if (status === 404) { return T.missing; }
        if (status === 422) { return m && m.indexOf('Invalid ') !== 0 ? m : T.invalid; }
        if (!status) { return T.network; }
        return T.server;
    }

    // POST form data; resolves with the JSON body, rejects with Error(plain message).
    function send(url, data) {
        var body = new URLSearchParams(Object.assign({_token: token}, data || {}));
        return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: body})
            .catch(function () { throw new Error(T.network); })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) { throw new Error(errorText(r.status, j)); }
                    return j;
                });
            });
    }

    function get(url) {
        return fetch(url, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .catch(function () { throw new Error(T.network); })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) { throw new Error(errorText(r.status, j)); }
                    return j;
                });
            });
    }

    var box = null, timer = null;
    // toast(message, {error: bool, action: {label, run}, keep: bool})
    function toast(msg, opt) {
        opt = opt || {};
        if (!box) {
            box = document.createElement('div');
            box.className = 'cf-toast cf-ui';
            box.hidden = true;
            document.body.appendChild(box);
        }
        clearTimeout(timer);
        box.innerHTML = '';
        box.className = 'cf-toast cf-ui' + (opt.error ? ' cf-toast-error' : '');
        box.setAttribute('role', opt.error ? 'alert' : 'status');
        var icon = document.createElement('span');
        icon.className = 'glyphicon ' + (opt.error ? 'glyphicon-exclamation-sign' : 'glyphicon-ok');
        icon.style.color = opt.error ? '#c0143c' : '#00805a';
        icon.setAttribute('aria-hidden', 'true');
        var text = document.createElement('span');
        text.className = 'cf-toast-msg';
        text.textContent = msg;
        box.appendChild(icon);
        box.appendChild(text);
        if (opt.action) {
            var a = document.createElement('button');
            a.type = 'button';
            a.className = 'cf-link-btn';
            a.textContent = opt.action.label;
            a.onclick = function () { hide(); opt.action.run(); };
            box.appendChild(a);
        }
        var x = document.createElement('button');
        x.type = 'button';
        x.className = 'cf-icon-btn';
        x.setAttribute('aria-label', T.close);
        x.innerHTML = '<span class="glyphicon glyphicon-remove" aria-hidden="true"></span>';
        x.onclick = hide;
        box.appendChild(x);
        box.hidden = false;
        if (!opt.error && !opt.keep) { timer = setTimeout(hide, opt.action ? 10000 : 4000); }
    }
    function hide() { if (box) { box.hidden = true; } }
    function fail(e) { toast(e && e.message ? e.message : T.server, {error: true}); }

    // A message (and optional undo) to show after the page reloads.
    function later(msg, undo) {
        try { sessionStorage.setItem('cf-flash', JSON.stringify({m: msg, u: undo || null, t: Date.now()})); } catch (e) {}
    }
    function reload(msg, undo) {
        if (msg) { later(msg, undo); }
        try { sessionStorage.setItem('cf-scroll', JSON.stringify({p: location.pathname, y: window.scrollY})); } catch (e) {}
        location.reload();
    }
    // Restore the scroll position after reload(), and show the saved message.
    function pending() {
        try {
            var s = JSON.parse(sessionStorage.getItem('cf-scroll') || 'null');
            sessionStorage.removeItem('cf-scroll');
            if (s && s.p === location.pathname) { window.scrollTo(0, s.y); }
            var f = JSON.parse(sessionStorage.getItem('cf-flash') || 'null');
            sessionStorage.removeItem('cf-flash');
            if (f && Date.now() - f.t < 60000) { return f; }
        } catch (e) {}
        return null;
    }

    return {send: send, get: get, toast: toast, fail: fail, reload: reload, later: later, pending: pending};
})();
</script>
@endif
