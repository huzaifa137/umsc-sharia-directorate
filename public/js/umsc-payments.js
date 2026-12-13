/* UMSC payment dialog: collects the application fee by Airtel / MTN mobile money (UMSC360) before a new
   application is submitted. Used by the form wizard (public/js/umsc-form-kit.js):

       UMSCPayment.collect({ module, amount, token, initiateUrl, statusUrl, unclaimedUrl, payerName })
           -> Promise that resolves with the verified payment reference, or rejects if the officer closes the dialog.

   The amount shown is informational; the server always charges the fee configured in Payments > Fees.
   The server is the authority: it re-verifies the reference with UMSC360 when the application is saved. */
(function () {
    'use strict';

    var POLL_MS = 5000;
    var GIVE_UP_MS = 8 * 60 * 1000;     // UMSC360 fails an unanswered prompt after about 5 to 6 minutes
    var PROMPT_MS = 6 * 60 * 1000;

    function T(s) { return typeof window.UMSC_T === 'function' ? window.UMSC_T(s) : s; }
    function money(n) { return 'UGX ' + Number(n || 0).toLocaleString('en-UG'); }

    // Mirrors Umsc360Client::normalizePhone (the server checks again).
    function detect(raw) {
        var d = String(raw || '').replace(/[^\d+]/g, '').replace(/^\+/, '');
        if (d.indexOf('256') === 0) d = '0' + d.slice(3);
        if (!/^0\d{9}$/.test(d)) return null;
        var p = d.slice(0, 3);
        if (['070', '074', '075', '020'].indexOf(p) > -1) return { phone: d, network: 'airtel' };
        if (['076', '077', '078', '079'].indexOf(p) > -1) return { phone: d, network: 'mtn' };
        return null;
    }

    function pretty(phone) { return phone.replace(/^(\d{4})(\d{3})(\d{3})$/, '$1 $2 $3'); }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        return e;
    }

    function request(url, opts, token) {
        opts = opts || {};
        opts.credentials = 'same-origin';
        opts.headers = Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token || '' }, opts.headers || {});
        opts.loader = false;
        return fetch(url, opts).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) { return { res: res, json: json }; });
        });
    }

    function collect(o) {
        return new Promise(function (resolve, reject) {
            var state = { phone: '', name: o.payerName || '', ref: null, timer: null, tick: null, startedAt: 0, closed: false, busy: false };

            var backdrop = el('div', 'pay-backdrop');
            backdrop.setAttribute('role', 'dialog');
            backdrop.setAttribute('aria-modal', 'true');
            backdrop.setAttribute('aria-labelledby', 'pay-title');

            var card = el('div', 'pay-card');
            var close = el('button', 'pay-x', '\u00d7');
            close.type = 'button';
            close.setAttribute('aria-label', T('Close'));

            var head = el('div', 'pay-head');
            head.appendChild(el('i', 'bx bx-wallet'));
            var ht = el('div');
            var title = el('h3', null, T('Pay the application fee'));
            title.id = 'pay-title';
            ht.appendChild(title);
            ht.appendChild(el('p', null, T('Mobile money: Airtel or MTN')));
            head.appendChild(ht);

            var amount = el('div', 'pay-amount');
            amount.appendChild(el('small', null, T('Amount due')));
            amount.appendChild(el('b', null, money(o.amount)));

            var body = el('div', 'pay-body');
            var live = el('div', 'pay-sr');
            live.setAttribute('aria-live', 'polite');

            card.appendChild(close); card.appendChild(head); card.appendChild(amount); card.appendChild(body); card.appendChild(live);
            backdrop.appendChild(card);
            document.body.appendChild(backdrop);
            document.body.classList.add('pay-open');

            function announce(t) { live.textContent = t; }

            function stop() {
                if (state.timer) clearTimeout(state.timer);
                if (state.tick) clearInterval(state.tick);
                state.timer = state.tick = null;
            }

            function teardown() {
                state.closed = true; stop();
                document.removeEventListener('keydown', onKey, true);
                document.body.classList.remove('pay-open');
                if (backdrop.parentNode) backdrop.parentNode.removeChild(backdrop);
            }

            function cancel() {
                if (state.closed) return;
                teardown();
                reject(new Error('cancelled'));
            }

            function done(ref) {
                if (state.closed) return;
                teardown();
                resolve(ref);
            }

            function onKey(e) { if (e.key === 'Escape' && !state.busy) { e.stopPropagation(); cancel(); } }
            document.addEventListener('keydown', onKey, true);
            close.addEventListener('click', cancel);

            function clear() { while (body.firstChild) body.removeChild(body.firstChild); }

            function button(label, cls, fn) {
                var b = el('button', 'pay-btn ' + (cls || ''), label);
                b.type = 'button';
                b.addEventListener('click', fn);
                return b;
            }

            /* ---------------- state: form ---------------- */
            function showForm(message) {
                stop(); clear(); state.busy = false;

                var f = el('div', 'pay-form');
                var l1 = el('label', null, T('Payer\u2019s name'));
                var name = el('input'); name.type = 'text'; name.maxLength = 100; name.value = state.name; name.autocomplete = 'off';
                l1.appendChild(name);

                var l2 = el('label', null, T('Mobile money number'));
                var row = el('div', 'pay-phone');
                var phone = el('input'); phone.type = 'tel'; phone.inputMode = 'tel'; phone.placeholder = '07XX XXX XXX'; phone.value = state.phone; phone.autocomplete = 'off'; phone.maxLength = 16;
                var chip = el('span', 'pay-chip');
                row.appendChild(phone); row.appendChild(chip);
                l2.appendChild(row);

                var err = el('div', 'pay-err'); err.hidden = !message; err.textContent = message || '';
                var hint = el('p', 'pay-hint', T('A payment prompt is sent to this number. The payer approves it by entering their mobile money PIN.'));

                var send = button(T('Send payment prompt'), 'pay-btn--primary', function () { submit(); });

                function sync() {
                    var d = detect(phone.value);
                    chip.className = 'pay-chip' + (d ? ' pay-chip--' + d.network : '');
                    chip.textContent = d ? (d.network === 'mtn' ? 'MTN' : 'Airtel') : '';
                    send.disabled = !(d && name.value.trim().length >= 2);
                }
                function submit() {
                    var d = detect(phone.value);
                    if (!d) { err.textContent = T('Enter a valid Airtel (070, 074, 075, 020) or MTN (076, 077, 078, 079) number.'); err.hidden = false; return; }
                    state.name = name.value.trim(); state.phone = d.phone;
                    initiate();
                }
                name.addEventListener('input', sync); phone.addEventListener('input', sync);
                [name, phone].forEach(function (i) { i.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !send.disabled) submit(); }); });

                f.appendChild(l1); f.appendChild(l2); f.appendChild(err); f.appendChild(hint);
                f.appendChild(send);
                body.appendChild(f);
                sync();
                setTimeout(function () { (state.name ? phone : name).focus(); }, 30);
            }

            /* ---------------- state: waiting ---------------- */
            function showWaiting(p) {
                clear();
                var w = el('div', 'pay-wait');
                w.appendChild(el('div', 'pay-spin'));
                w.appendChild(el('h4', null, T('Waiting for approval')));
                var net = p.network === 'mtn' ? 'MTN' : 'Airtel';
                w.appendChild(el('p', null, T('A prompt was sent to') + ' ' + pretty(p.phone_number.replace(/^\+256/, '0')) + ' (' + net + '). ' + T('Ask the payer to approve it with their PIN.')));
                if (p.prompt_sent === false) {
                    w.appendChild(el('p', 'pay-note', T('The prompt may be delayed. Keep this window open and do not pay again.')));
                }
                var clock = el('div', 'pay-clock');
                w.appendChild(clock);
                var row = el('div', 'pay-actions');
                row.appendChild(button(T('Check now'), '', function () { poll(true); }));
                row.appendChild(button(T('Close'), 'pay-btn--ghost', cancel));
                w.appendChild(row);
                w.appendChild(el('p', 'pay-hint', T('If you close this window the payment stays pending. If it is approved, you can use it from this same page.')));
                body.appendChild(w);

                state.startedAt = Date.now();
                function paint() {
                    var left = Math.max(0, PROMPT_MS - (Date.now() - state.startedAt));
                    var m = Math.floor(left / 60000), s = Math.floor((left % 60000) / 1000);
                    clock.textContent = T('Prompt expires in') + ' ' + m + ':' + (s < 10 ? '0' : '') + s;
                }
                paint();
                state.tick = setInterval(paint, 1000);
                announce(T('Waiting for the payer to approve the prompt.'));
                schedule();
            }

            /* ---------------- state: success ---------------- */
            function showSuccess(p) {
                stop(); clear();
                var s = el('div', 'pay-ok');
                s.appendChild(el('i', 'bx bx-check-circle'));
                s.appendChild(el('h4', null, T('Payment received')));
                s.appendChild(el('p', null, money(p.amount) + ' \u00b7 ' + T('Ref') + ' ' + p.reference));
                s.appendChild(el('p', 'pay-hint', T('Submitting your application...')));
                body.appendChild(s);
                announce(T('Payment received.'));
                setTimeout(function () { done(p.reference); }, 1100);
            }

            /* ---------------- state: failed ---------------- */
            function showFailed(p, text) {
                stop(); clear();
                var f = el('div', 'pay-fail');
                f.appendChild(el('i', 'bx bx-x-circle'));
                f.appendChild(el('h4', null, T('Payment not completed')));
                f.appendChild(el('p', null, text || explain(p)));
                var row = el('div', 'pay-actions');
                row.appendChild(button(T('Try again'), 'pay-btn--primary', function () { showForm(); }));
                row.appendChild(button(T('Close'), 'pay-btn--ghost', cancel));
                f.appendChild(row);
                body.appendChild(f);
                announce(T('Payment not completed.'));
            }

            function explain(p) {
                var c = String((p && p.failure_code) || '');
                var map = {
                    TIMEOUT: 'The payer did not approve the prompt in time.',
                    DP00800001000: 'The PIN entered was the wrong length.',
                    DP00800001002: 'The wrong PIN was entered.',
                    DP00800001007: 'Insufficient funds on the mobile money account.',
                    DP00800001010: 'This number is not allowed to send payments.',
                    DP00800001029: 'The prompt expired before it was approved.',
                    LOW_BALANCE_OR_PAYEE_LIMIT_REACHED_OR_NOT_ALLOWED: 'Insufficient funds, or the payer is not allowed to pay this amount.',
                    COULD_NOT_PERFORM_TRANSACTION: 'The payer did not approve the payment, or MTN could not complete it.',
                    PAYER_LIMIT_REACHED: 'The payer has reached their mobile money limit.',
                    SENDER_ACCOUNT_NOT_ACTIVE: 'The payer\u2019s mobile money account is not active.',
                    PAYER_NOT_FOUND: 'This number is not registered for MTN Mobile Money.',
                    AMOUNT_MISMATCH: 'The amount received did not match the fee. Please contact the Director.'
                };
                return T(map[c] || (p && p.failure_reason) || 'The payment did not go through. No application was submitted.');
            }

            /* ---------------- state: an earlier verified payment is waiting ---------------- */
            function showRecovered(p) {
                clear();
                var r = el('div', 'pay-recover');
                r.appendChild(el('h4', null, T('A payment is already waiting')));
                r.appendChild(el('p', null, money(p.amount) + ' ' + T('from') + ' ' + p.payer_name + ' (' + pretty(p.phone_number.replace(/^\+256/, '0')) + '), ' + T('Ref') + ' ' + p.reference + '. ' + T('It has not been used for any application yet.')));
                var row = el('div', 'pay-actions');
                row.appendChild(button(T('Use this payment'), 'pay-btn--primary', function () { done(p.reference); }));
                row.appendChild(button(T('Pay again'), '', function () { showForm(); }));
                r.appendChild(row);
                body.appendChild(r);
            }

            /* ---------------- talking to the server ---------------- */
            function initiate() {
                state.busy = true; clear();
                var w = el('div', 'pay-wait');
                w.appendChild(el('div', 'pay-spin'));
                w.appendChild(el('h4', null, T('Sending the prompt...')));
                body.appendChild(w);

                request(o.initiateUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ module: o.module, payer_name: state.name, phone_number: state.phone })
                }, o.token).then(function (r) {
                    state.busy = false;
                    if (state.closed) return;
                    if (r.res.ok && r.json.success) return handle(r.json.payment);
                    var msg = r.json.message || T('The payment could not be started. Please try again.');
                    if (r.json.errors) { var k = Object.keys(r.json.errors)[0]; if (k) msg = r.json.errors[k][0]; }
                    if (r.res.status === 419) msg = T('Your session expired. Refresh the page; your draft is saved.');
                    showForm(msg);
                }).catch(function () {
                    state.busy = false;
                    if (!state.closed) showForm(T('Could not reach the server. Check the connection and try again.'));
                });
            }

            function handle(p) {
                state.ref = p.reference;
                if (p.status === 'success') return showSuccess(p);
                if (p.status === 'failed') return showFailed(p);
                if (!state.tick) showWaiting(p);
            }

            function schedule() {
                if (state.timer) clearTimeout(state.timer);
                state.timer = setTimeout(function () { poll(false); }, POLL_MS);
            }

            function poll(manual) {
                if (state.closed || !state.ref) return;
                if (Date.now() - state.startedAt > GIVE_UP_MS) {
                    return showFailed(null, T('We have not received a confirmation. If the payer approved it, close this window and submit again in a minute: the payment will be found.'));
                }
                request(o.statusUrl + '/' + encodeURIComponent(state.ref), { method: 'GET' }, o.token).then(function (r) {
                    if (state.closed) return;
                    if (r.res.ok && r.json.success) {
                        var p = r.json.payment;
                        if (p.status === 'success') return showSuccess(p);
                        if (p.status === 'failed') return showFailed(p);
                    }
                    schedule();
                }).catch(function () { if (!state.closed) schedule(); });
            }

            /* ---------------- start: look for an unused verified payment first ---------------- */
            showForm();
            if (o.unclaimedUrl) {
                request(o.unclaimedUrl + '?module=' + encodeURIComponent(o.module), { method: 'GET' }, o.token).then(function (r) {
                    if (!state.closed && !state.ref && !state.busy && r.json && r.json.payment && r.json.payment.status === 'success') showRecovered(r.json.payment);
                }).catch(function () { /* optional step */ });
            }
        });
    }

    window.UMSCPayment = { collect: collect, detect: detect };
})();
