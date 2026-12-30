{{-- Step 6 without loading the page again: it checks by itself, the password stays in its field, and the focus goes to what comes next. Without
     JavaScript the buttons send the form, and the step comes back with the result. --}}
<script>
(function () {
    var find = function (selector) { return document.querySelector(selector); }, all = function (selector) { return [].slice.call(document.querySelectorAll(selector)); };
    var form = find('form[data-install-step]'), host = find('#smtp_host'), port = find('#smtp_port'), enc = find('#smtp_encryption'), user = find('#smtp_username'), from = find('#mail_from_address');
    var live = find('[data-mail-live]'), warning = find('[data-mail-warning]'), mismatch = find('[data-port-mismatch]');
    var texts = @js(['sending' => __('install.mail.sending'), 'checking' => __('mail_check.checking'), 'done' => __('install.mail.check_done'), 'again' => __('install.mail.send_again'), 'againIn' => __('install.mail.send_again_in'),
        'often' => __('install.mail.too_often'), 'silent' => __('install.mail.no_answer'), 'reload' => __('install.mail.reload'), 'reloadLink' => __('install.mail.reload_link')]);
    function direct() { return find('[name=delivery][value=direct]').checked; }

    // --- The code belongs to the data it was sent with: with a change another one is needed; changed back, it counts again.
    function now() { return JSON.stringify(all('[data-mail-field]').map(function (f) { return f.type === 'radio' || f.type === 'checkbox' ? f.checked : f.value; })); }
    var kept = now();
    function state() { return find('[data-code-state]').dataset.codeState; }
    function changed() { return now() !== kept; }
    function show() {
        var other = changed(), waiting = state() !== 'none', blocked = !waiting && !other && find('[data-mail-check=port][data-status=error]') && direct();
        all('[data-code-box], [data-mail-proved], [data-next], [data-code-on-its-way], [data-mail-said=ok], [data-mail-said=unsure]').forEach(function (e) { e.hidden = other; });
        all('[data-send], [data-send-box]').forEach(function (e) { e.hidden = blocked || (waiting && !other); });
        find('[data-mail-changed]').hidden = !(other && waiting);
    }
    form.addEventListener('input', function (e) { if (e.target.matches('[data-mail-field]')) { wrong(e.target.name, ''); show(); } });
    form.addEventListener('change', function (e) { if (e.target.matches('[data-mail-field]')) { show(); } });

    // --- What is wrong with a field, right below it.
    function wrong(name, text) {
        var line = find('[data-field-error="' + name + '"]'), field = form.elements[name];
        if (!line) { return; }
        line.textContent = text; line.hidden = !text;
        if (field && field.setAttribute) { text ? field.setAttribute('aria-invalid', 'true') : field.removeAttribute('aria-invalid'); }
    }

    // --- "Send again" waits for a minute.
    var clock = null;
    function count() {
        clearInterval(clock);
        var button = find('[data-send-again]'), until = button ? Date.now() + 1000 * button.dataset.wait : 0;
        function tick() {
            var left = Math.ceil((until - Date.now()) / 1000);
            button.disabled = left > 0; button.textContent = left > 0 ? texts.againIn.replace(':seconds', left) : texts.again;
            if (left <= 0) { clearInterval(clock); }
        }
        if (button) { tick(); clock = setInterval(tick, 1000); }
    }

    // --- While the mouse button is down nothing on the page may move or change: the click would miss its button.
    var pressed = false, waiting = [];
    function released() { setTimeout(function () { pressed = false; waiting.splice(0).forEach(function (work) { work(); }); }, 0); } // after the click itself
    document.addEventListener('pointerdown', function () { pressed = true; }, true);
    ['pointerup', 'pointercancel', 'dragend'].forEach(function (name) { document.addEventListener(name, released, true); });
    window.addEventListener('blur', released);
    function still(work) { pressed ? waiting.push(work) : work(); }

    // --- Requests, one after the other. What is asked for meanwhile comes next; a code comes before a check, which it brings with it. During a
    // check the buttons work, during the sending they do not.
    var busy = '', next = null;
    function run(name, value, options) {
        options = options || {};
        if (busy) {
            if (busy === 'check' && name !== 'check') { next = [name, value, options]; mark(value); } else if (name === 'check' && !next) { next = [name, value, options]; }
            return;
        }
        busy = name === 'check' ? 'check' : 'action';
        if (value === 'send' && direct()) { looked = domain(); } // it looks as well
        var data = new FormData(form), sent = now(), check = name === 'check', buttons = check ? [] : all('#mail-result button, #mail-direct button'), active = document.activeElement; // a button that is switched off loses the focus
        data.delete('action'); data.set(name, value);
        buttons.forEach(function (b) { b.disabled = true; });
        if (check) { find('[data-checking]').hidden = false; } else { mark(value); }
        live.textContent = check ? texts.checking : value === 'send' ? texts.sending : '';
        fetch(form.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }) // form.action would be the buttons of this name
            .then(function (r) {
                if (r.status === 429) { return { problem: texts.often }; }
                if (r.status === 403 || r.status === 419) { return { problem: texts.reload, reload: true }; }
                return r.ok ? r.json() : { problem: texts.silent };
            }).catch(function () { return { problem: texts.silent }; })
            .then(function (answer) {
                answer.reload = answer.reload || (answer.problem && value === 'send'); // the mail may have gone out all the same: loaded again, the page waits for its code
                still(function () {
                busy = '';
                if (answer.redirect) { location.href = answer.redirect; return; }
                buttons.forEach(function (b) { b.disabled = false; });
                find('[data-checking]').hidden = true;
                if (answer.problem) { next = null; fail(answer); return; }
                take(answer, sent, active);
                if (answer.again && !options.again) { run('action', 'send', { again: true }); return; }
                after(name, value, answer, options);
                follow();
            }); });
    }
    function follow() { if (next) { var following = next; next = null; run.apply(null, following); } }
    function mark(value) {
        var button = find(value === 'send' ? '[data-send]' : '[data-next]');
        if (button && !button.hidden) { button.classList.add('ki-busy'); if (value === 'send') { button.textContent = texts.sending; } }
    }
    function fail(answer) {
        var box = document.createElement('div'), button = find('[data-send]');
        button.classList.remove('ki-busy'); button.textContent = @js(__('install.mail.send'));
        all('[data-next]').forEach(function (b) { b.classList.remove('ki-busy'); });
        box.className = 'ki-error text-sm'; box.dataset.mailSaid = 'problem'; box.textContent = answer.problem + ' ';
        if (answer.reload) { var link = document.createElement('a'); link.href = @js(url('/install?step=6')); link.textContent = texts.reloadLink; box.append(link); }
        all('[data-mail-said]').forEach(function (e) { e.remove(); });
        find('[data-code-state]').prepend(box); live.textContent = answer.problem; count(); find('#mail-result').focus();
    }
    // Puts the parts of the answer in their places. What is typed meanwhile stays, and so does the focus.
    function take(answer, sent, active) {
        active = document.activeElement === document.body ? active : document.activeElement;
        var id = active && active.closest('#mail-direct, #mail-result') ? active.id : '', again = active && active.dataset ? active.dataset.checkAgain : null;
        var typed = {}; all('#code, #dkim_selector').forEach(function (f) { typed[f.id] = f.value; });
        var meanwhile = now() !== sent;
        Object.keys(answer.parts).forEach(function (part) { find('#' + part).innerHTML = answer.parts[part]; });
        kept = meanwhile ? sent : now();
        Object.keys(typed).forEach(function (f) { var field = find('#' + f); if (field && typed[f] !== '' && (f === 'code' || meanwhile)) { field.value = typed[f]; } });
        all('[data-blocked]').forEach(function (e) { e.removeAttribute('data-blocked'); }); // show() knows more
        all('[data-field-error]').forEach(function (e) { wrong(e.dataset.fieldError, answer.fields[e.dataset.fieldError] || ''); });
        all('[data-mail-said], [data-mail-proved]').forEach(function (e) { e.removeAttribute('role'); }); // the live region says it
        if (id && find('#' + id)) { find('#' + id).focus({ preventScroll: true }); } else if (again && find('[data-check-again="' + again + '"]')) { find('[data-check-again="' + again + '"]').focus({ preventScroll: true }); }
        count(); show();
    }
    function after(name, value, answer, options) {
        var field = Object.keys(answer.fields)[0], code = find('#code'), summary = find('[data-mail-summary]');
        live.textContent = [answer.text, answer.fields[field], name === 'check' && !answer.text ? texts.done + ' ' + (summary ? summary.textContent : '') : ''].filter(Boolean).join(' ');
        if (name === 'check') { if (options.focus && find(options.focus)) { find(options.focus).focus(); } return; }
        if (field && form.elements[field]) { form.elements[field].focus(); if (field === 'code') { code.select(); } return; }
        if (code && (answer.kind === 'ok' || answer.kind === 'unsure')) { code.focus(); return; }
        find('#mail-result').focus({ preventScroll: true }); find('#mail-result').scrollIntoView({ block: 'nearest' });
    }
    form.addEventListener('submit', function (e) {
        var button = e.submitter, name = button && button.name, value = button && button.value;
        if (!button || button.matches('[data-enter]')) { name = 'action'; value = state() !== 'none' && !changed() ? 'next' : 'send'; }
        if (name === 'action' && value === 'use_server') { e.preventDefault(); find('[name=delivery][value=smtp]').checked = true; way(); show(); host.focus(); return; }
        if (name !== 'check' && value !== 'send' && value !== 'next') { return; } // back, another language: the page changes
        e.preventDefault(); run(name, value);
    });

    // --- Directly: the checks begin by themselves, and again when what they are about has changed.
    var looked = null, filled = false;
    function domain() { return from.value.trim().toLowerCase().split('@')[1] || ''; }
    function look(force) {
        if (!direct() || (!force && looked === domain()) || (from.value !== '' && !from.checkValidity())) { return; }
        looked = domain(); run('check', 'all');
    }
    function way() {
        var proposal = find('[data-sender]');
        if (direct() && from.value === '' && proposal && proposal.dataset.sender) { from.value = proposal.dataset.sender; filled = true; }
        else if (!direct() && filled) { from.value = ''; filled = false; } // a mail server sends only from an address it knows
        look(false);
    }
    all('[data-delivery]').forEach(function (r) { r.addEventListener('change', function () { way(); show(); }); });
    from.addEventListener('input', function () { filled = false; });
    from.addEventListener('change', function () { still(function () { look(false); }); });
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-dkim-switch], [data-dkim-selector]')) { still(function () { run('check', 'dkim'); }); }
    });

    // --- Proposals, port and encryption of the mail server.
    var own = (warning.dataset.own || '').split(' '), known = {}, usual = @js(\App\Support\Mail\MailEncryption::PORTS);
    var portByHand = port.value !== '' && String(usual[enc.value]) !== port.value; // the usual port follows the encryption until it is changed by hand
    function name() { return (host.value || '').trim().toLowerCase().replace(/^\[|\]$/g, '').replace(/\.$/, ''); }
    function warn() {
        var h = name();
        if (enc.value !== 'none' || h === '' || own.indexOf(h) >= 0 || h.indexOf('127.') === 0) { warning.hidden = true; return; }
        if (known[h] !== undefined) { warning.hidden = known[h]; return; }
        // A name typed in is this server when it resolves to an address of this server – asked once per name.
        fetch(warning.dataset.check + '?host=' + encodeURIComponent(h), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); }).then(function (j) { known[h] = j.local === true; if (name() === h) { warning.hidden = known[h]; } })
            .catch(function () { warning.hidden = false; });
    }
    function pair() {
        var p = parseInt(port.value, 10);
        mismatch.hidden = !((enc.value === 'ssl' && (p === 25 || p === 587)) || (enc.value === 'tls' && p === 465));
    }
    all('[data-suggest]').forEach(function (b) { b.addEventListener('click', function () {
        host.value = b.dataset.suggest; wrong('smtp_host', '');
        if (b.dataset.local === '1') { known[name()] = true; }
        if (!portByHand) { enc.value = b.dataset.encryption; port.value = b.dataset.port; }
        show(); warn(); pair(); host.focus();
    }); });
    all('[data-sender], [data-sender-user]').forEach(function (b) { b.addEventListener('click', function () { from.value = b.dataset.sender; filled = false; wrong('mail_from_address', ''); show(); from.focus(); look(false); }); });
    var userChip = find('[data-sender-user]');
    var ownSenders = find('[data-sender]:not([data-sender-user])') !== null;
    function userProposal() { var u = (user.value || '').trim(); userChip.hidden = !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(u); userChip.textContent = u; userChip.dataset.sender = u; find('[data-sender-suggestions]').hidden = !ownSenders && userChip.hidden; }
    user.addEventListener('input', userProposal); userProposal();
    port.addEventListener('input', function () { portByHand = port.value !== ''; pair(); });
    enc.addEventListener('change', function () { if (!portByHand) { port.value = usual[enc.value]; } show(); warn(); pair(); });
    host.addEventListener('change', warn); host.addEventListener('input', function () { warning.hidden = true; });

    // --- When the page opens.
    all('[data-blocked]').forEach(function (e) { e.removeAttribute('data-blocked'); });
    count(); show();
    if (direct()) { looked = domain(); if (find('[data-direct-checks]').dataset.old === '1') { look(true); } }
    if (location.hash === '#mail-result' && find('[data-mail-said=problem]')) { find('#mail-result').focus(); } else if (find('#code')) { find('#code').focus(); }
    window.addEventListener('pageshow', function (e) { if (e.persisted) { location.reload(); } }); // back from the next step: the state of now
})();
</script>
