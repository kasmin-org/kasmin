{{--
    G2: after sending, the first field with a message from the server gets the focus. Put it at the end of the <form>; without JavaScript the page starts
    at its top. In a group the focus goes to what is chosen, or to its text when that is missing – never to another choice, which a key would take.
--}}
<script>
    (() => {
        const first = document.currentScript.closest('form')?.querySelector('[aria-invalid="true"]');
        if (!first?.matches('fieldset')) return first?.focus();
        const chosen = first.querySelector('input:checked');
        const text = chosen?.closest('label')?.nextElementSibling?.querySelector('textarea');
        (text?.value === '' ? text : chosen ?? first.querySelector('input:not([type=hidden]), select, textarea'))?.focus();
    })();
</script>
