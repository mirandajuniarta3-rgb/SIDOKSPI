(() => {
    'use strict';
    const writes = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);
    let active = null, overlay = null, focusBefore = null;
    const categoryPage = /(?:^|\/)kategori(?:\/|$)/.test(location.pathname);

    function mutation(url, method) {
        try {
            const target = new URL(url, location.href);
            return target.origin === location.origin &&
                writes.has(String(method).toUpperCase()) &&
                /(?:^|\/)(?:dokumen|sk|kategori|file-explorer)(?:\/|$)/.test(target.pathname);
        } catch { return false; }
    }

    function describe(url, method) {
        const path = new URL(url, location.href).pathname;
        const verb = String(method).toUpperCase();
        const object = /(?:^|\/)kategori(?:\/|$)/.test(path) ? 'kategori' : 'berkas';
        if (/(?:\/archive|\/arsip)(?:\/|$)/.test(path)) return 'Mengarsipkan berkas…';
        if (verb === 'DELETE') return 'Menghapus ' + object + '…';
        if (verb === 'PUT' || verb === 'PATCH') return 'Memperbarui ' + object + '…';
        // Some category writes use POST with Laravel method spoofing.
        return 'Menyimpan ' + object + '…';
    }

    function formOperation(form, submitter) {
        if (!(form instanceof HTMLFormElement)) return null;
        const target = submitter?.getAttribute('formtarget') || form.getAttribute('target') || '_self';
        if (target !== '_self') return null;
        const url = submitter?.getAttribute('formaction') || form.action;
        const method = submitter?.getAttribute('formmethod') || form.method;
        if (!mutation(url, method)) return null;
        const override = form.querySelector('input[name="_method"]')?.value;
        return {url, method: override || method};
    }

    function buildOverlay() {
        const el = document.createElement('dialog');
        el.className = 'sid-mutation-overlay';
        el.setAttribute('aria-labelledby', 'sid-mutation-title');
        el.setAttribute('aria-describedby', 'sid-mutation-description');
        el.setAttribute('aria-modal', 'true');
        el.innerHTML = '<span class="sid-mutation-spinner" aria-hidden="true"></span>' +
            '<h2 id="sid-mutation-title" role="status" aria-live="polite"></h2>' +
            '<p id="sid-mutation-description">Mohon tunggu sampai proses selesai. Jangan tutup atau muat ulang halaman.</p>';
        el.addEventListener('cancel', event => event.preventDefault());
        document.body.append(el);
        return el;
    }

    function begin(label, mode) {
        if (active) return null;
        const token = {mode};
        active = token;
        focusBefore = document.activeElement;
        try {
            overlay ||= buildOverlay();
            overlay.querySelector('h2').textContent = label;
            document.documentElement.classList.add('sid-mutation-busy');
            if (typeof overlay.showModal === 'function') overlay.showModal();
            else throw new Error('Dialog unsupported');
        } catch {
            overlay?.setAttribute('open', '');
            overlay?.classList.add('sid-mutation-fallback');
        }
        return token;
    }

    function finish(token, restoreFocus = true) {
        if (!token || token !== active) return;
        active = null;
        if (overlay?.open && typeof overlay.close === 'function') overlay.close();
        overlay?.removeAttribute('open');
        overlay?.classList.remove('sid-mutation-fallback');
        document.documentElement.classList.remove('sid-mutation-busy');
        if (restoreFocus && focusBefore?.isConnected && focusBefore !== document.activeElement) {
            try { focusBefore.focus({preventScroll:true}); } catch { /* no focus restoration needed */ }
        }
        focusBefore = null;
    }

    function block(event) {
        event.preventDefault();
        event.stopImmediatePropagation();
    }

    // Modal is opened only after HTML validation and accepted confirmations.
    // Keep form controls enabled so Laravel receives the complete payload.
    document.addEventListener('submit', event => {
        if (active && formOperation(event.target, event.submitter)) block(event);
    }, true);
    window.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const operation = formOperation(event.target, event.submitter);
        if (!operation) return;
        if (active) { block(event); return; }
        begin(describe(operation.url, operation.method), 'navigation');
    });

    // The existing archive/delete dialog and category confirmations can submit
    // via the native method, which deliberately bypasses the submit event.
    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function (...args) {
        const operation = formOperation(this);
        if (!operation) return nativeSubmit.apply(this, args);
        if (active) return;
        const token = begin(describe(operation.url, operation.method), 'navigation');
        try { return nativeSubmit.apply(this, args); }
        catch (error) { finish(token); throw error; }
    };

    // In-place category edits/status changes use a write request instead of a
    // page navigation. Track only these same-origin requests; searches and
    // scanner bridge traffic are never captured.
    if (categoryPage && typeof window.fetch === 'function') {
        const nativeFetch = window.fetch;
        window.fetch = async function (input, options) {
            const url = input instanceof Request ? input.url : String(input);
            const method = options?.method || (input instanceof Request ? input.method : 'GET');
            if (!mutation(url, method)) return nativeFetch.apply(this, arguments);
            if (active) throw new DOMException('Permintaan lain sedang diproses.', 'AbortError');
            const token = begin(describe(url, method), 'request');
            try {
                const response = await nativeFetch.apply(this, arguments);
                // Wait for the JSON/HTML response, not merely its headers.
                // Leave the original body untouched for the existing handler.
                await response.clone().arrayBuffer();
                return response;
            } finally { finish(token); }
        };
    }

    if (categoryPage && typeof XMLHttpRequest !== 'undefined') {
        const open = XMLHttpRequest.prototype.open;
        const send = XMLHttpRequest.prototype.send;
        const requests = new WeakMap();
        XMLHttpRequest.prototype.open = function (method, url, ...args) {
            const result = open.call(this, method, url, ...args);
            if (mutation(url, method)) requests.set(this, {url, method});
            else requests.delete(this);
            return result;
        };
        XMLHttpRequest.prototype.send = function (...args) {
            const operation = requests.get(this);
            if (!operation) return send.apply(this, args);
            if (active) throw new DOMException('Permintaan lain sedang diproses.', 'AbortError');
            const token = begin(describe(operation.url, operation.method), 'request');
            const done = () => finish(token);
            this.addEventListener('loadend', done, {once:true});
            try { return send.apply(this, args); }
            catch (error) { this.removeEventListener('loadend', done); finish(token); throw error; }
        };
    }

    // Also protect against double-clicks, keyboard activation and legacy
    // non-modal implementations. A bfcache restoration must not retain a lock.
    document.addEventListener('click', event => { if (active) block(event); }, true);
    document.addEventListener('keydown', event => { if (active) block(event); }, true);
    document.addEventListener('pointerdown', event => { if (active) block(event); }, true);
    window.addEventListener('pageshow', event => { if (event.persisted) finish(active, false); });
})();
