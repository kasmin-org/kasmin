{{-- N11 (26 to 28): step 5 checks the mail server without loading the page again, so the password stays in its field, and "Continue"
     without a check asks first. Without JavaScript the buttons send the form, and the step comes back with the result. --}}
<dialog class="ki-dialog" aria-labelledby="mail-dialog-title" data-mail-dialog>
    <h3 id="mail-dialog-title" class="mb-2 text-lg font-semibold">{{ __('install.mail.dialog_title') }}</h3>
    <p class="mb-3 text-sm" data-dialog-text>{{ __('install.mail.dialog_text') }}</p>
    <div class="mb-3" data-dialog-result></div>
    <div class="flex flex-wrap gap-3">
        <button type="button" class="ki-btn" data-dialog-check>{{ __('install.mail.check_now') }}</button>
        <button type="submit" name="action" value="next" class="ki-btn" data-dialog-next hidden>{{ __('setup.common.next') }}</button>
        <button type="submit" name="action" value="next_unchecked" class="ki-btn ki-secondary" data-dialog-skip>{{ __('install.mail.continue_unchecked') }}</button>
        <button type="button" class="ki-btn ki-secondary" data-dialog-cancel>{{ __('install.mail.cancel') }}</button>
    </div>
</dialog>
<script>
(function () {
    var find = function (name) { return document.querySelector('[data-' + name + ']'); };
    var check = find('check-mail'), next = find('next'), result = find('mail-result'), dialog = find('mail-dialog'), form = check.form, home = result.parentNode, after = result.nextSibling;
    var texts = @js(['running' => __('install.mail.check_running'), 'again' => __('install.mail.check_again'), 'details' => __('mail.technical_details'), 'failed' => __('install.mail.check_no_answer'), 'reload' => __('install.mail.check_reload'), 'often' => __('install.mail.check_too_often')]);
    var fields = [].slice.call(document.querySelectorAll('[data-mail-field]')), worked = null;
    function now() { return JSON.stringify(fields.map(function (f) { return f.value; })); }
    function later() { return find('mail-choice][value=later').checked; }
    function passed() { return worked !== null && worked === now(); }
    if (find('mail-checked')) { worked = now(); }

    // The one place for the message: next to the buttons, or in the dialog while it is open.
    function say(kind, message, details) {
        var box = document.createElement(details ? 'div' : 'p');
        box.className = 'text-sm ki-' + (kind === 'ok' ? 'ok' : kind === 'problem' ? 'error' : 'warning');
        box.setAttribute('role', kind === 'problem' ? 'alert' : 'status');
        box.dataset[kind === 'ok' ? 'mailChecked' : kind === 'problem' ? 'mailProblem' : 'mailChanged'] = '';
        if (!details) { box.textContent = (kind === 'ok' ? '✓ ' : '') + message; } else {
            var line = document.createElement('p'), more = document.createElement('details'), title = document.createElement('summary'), text = document.createElement('p');
            line.textContent = message; title.textContent = texts.details; title.className = 'cursor-pointer'; more.className = 'mt-1';
            text.textContent = details; text.className = 'mt-1 font-mono text-xs'; text.style.overflowWrap = 'anywhere';
            more.append(title, text); box.append(line, more);
        }
        result.replaceChildren(box);
    }
    function buttons() {
        check.hidden = later(); result.hidden = later();
        check.classList.toggle('ki-secondary', passed()); next.classList.toggle('ki-secondary', !passed() && !later());
    }
    function show() { result.scrollIntoView({ block: 'center' }); result.focus({ preventScroll: true }); }
    document.addEventListener('mail-changed', function () {
        if (worked !== null && !passed()) { say('changed', texts.again); } else if (passed() && !find('mail-checked')) { say('ok', @js(__('install.mail.checked_kept'))); }
        buttons();
    });

    function run(button) {
        var asked = now(), data = new FormData(form), label = button.textContent;
        data.set('action', 'check');
        button.disabled = true; button.textContent = texts.running; result.setAttribute('aria-busy', 'true');
        return fetch(form.getAttribute('action'), { // form.action would be the buttons with the name "action"
            method: 'POST', body: data, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (r.status === 429) { return { ok: false, message: texts.often }; }
                return r.json().then(function (j) { return j.errors ? { ok: false, message: Object.values(j.errors).map(function (e) { return e[0]; }).join(' ') } : typeof j.ok === 'boolean' ? j : { ok: false, message: texts.reload }; },
                    function () { return { ok: false, message: r.status === 403 || r.status === 419 ? texts.reload : texts.failed }; });
            }).catch(function () { return { ok: false, message: texts.failed }; })
            .then(function (j) {
                worked = j.ok ? asked : null;
                say(j.ok ? 'ok' : 'problem', j.message, j.details);
                button.disabled = false; button.textContent = label; result.removeAttribute('aria-busy');
                buttons();

                return j.ok;
            });
    }
    check.addEventListener('click', function (e) { e.preventDefault(); if (form.reportValidity()) { run(check).then(show); } });

    var ask = find('dialog-check'), go = find('dialog-next'), skip = find('dialog-skip');
    function stage(ok) { ask.hidden = ok; skip.hidden = ok; go.hidden = !ok; find('dialog-text').hidden = ok; (ok ? go : ask).focus(); }
    form.addEventListener('submit', function (e) {
        var button = e.submitter;
        if (!button || button.value !== 'next' || button === go || later() || passed()) { return; }
        e.preventDefault();
        find('dialog-result').append(result); dialog.showModal(); stage(false);
    });
    ask.addEventListener('click', function () { if (form.reportValidity()) { run(ask).then(stage); } });
    find('dialog-cancel').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('close', function () { home.insertBefore(result, after); if (result.firstElementChild) { show(); } else { next.focus(); } });
    if (location.hash === '#mail-result') { show(); }
})();
</script>
