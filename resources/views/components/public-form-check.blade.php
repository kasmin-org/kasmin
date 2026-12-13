{{--
    G2, G12 (GUI review 12/2026): the public forms check a field when it is left and all fields before sending, in the browser:
    required fields, the e-mail address (with a dot in the domain, App\Support\Input\EmailWithDomain), the mobile number
    (App\Support\People\ContactDetails::MOBILE_PATTERN) and dates. The message stands below the field (its paragraph of
    public.field-error, or a new one), the field gets aria-invalid; sending a form with errors puts the focus on the first one.
    The browser's own bubbles are switched off (noValidate) only by this script: without JavaScript they stay. The server
    checks everything again – this check only saves a round trip. After sending, the first field with a message from the
    server gets the focus.
    Put it inside the <form>. It listens in the capture phase, so a form with errors does not start the proof of work.
--}}
<script>
    (() => {
        const form = document.currentScript.closest('form');
        if (!form) return;
        const t = @js([
            'required' => __('public.field_required'),
            'email' => __('public.email_invalid'),
            'mobile' => __('admin.person.mobile_invalid'),
            'date' => __('public.date_invalid'),
        ]);
        const email = new RegExp(@js(\App\Support\Input\EmailWithDomain::JS_PATTERN), 'u');
        const mobile = /^[0-9+()\/ .-]+$/;
        form.noValidate = true;
        const fields = () => Array.from(form.querySelectorAll('input:not([type=hidden]):not([type=radio]), select, textarea'))
            .filter((el) => el.name && el.name !== 'website' && !el.disabled && !el.hidden && (el.required || ['email', 'tel', 'date'].includes(el.type)));
        const problem = (el) => {
            const value = el.type === 'checkbox' ? '' : el.value.trim();
            if (el.required && (el.type === 'checkbox' ? !el.checked : value === '')) return el.dataset.requiredMessage || t.required;
            if (value === '') return '';
            if (el.type === 'email' && !email.test(value)) return t.email;
            if (el.type === 'tel' && (!mobile.test(value) || value.length > 40)) return t.mobile;
            if (el.type === 'date' && el.validity && el.validity.badInput) return t.date;
            return '';
        };
        const output = (el) => {
            const id = (el.id || el.name) + '-error';
            let p = document.getElementById(id);
            if (!p) {
                p = document.createElement('p');
                p.id = id;
                p.className = 'mt-1 text-sm font-medium text-red-700 empty:hidden';
                p.setAttribute('data-field-error', '');
                (el.closest('label') || el).insertAdjacentElement('afterend', p);
                el.setAttribute('aria-describedby', ((el.getAttribute('aria-describedby') || '') + ' ' + id).trim());
            }
            return p;
        };
        const check = (el) => {
            const text = problem(el);
            output(el).textContent = text;
            if (text) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
            return text === '';
        };
        fields().forEach((el) => {
            el.addEventListener('blur', () => check(el));
            // A field with a message is checked again while it is corrected, so the message goes as soon as it is right.
            el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => { if (el.getAttribute('aria-invalid') === 'true') check(el); });
        });
        form.addEventListener('submit', (event) => {
            const wrong = fields().filter((el) => !check(el));
            if (wrong.length > 0) {
                event.preventDefault();
                event.stopImmediatePropagation();
                wrong[0].focus();
            }
        }, true);
        const first = form.querySelector('[aria-invalid="true"]');
        if (first) first.focus();
    })();
</script>
