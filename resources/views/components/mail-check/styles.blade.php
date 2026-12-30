{{-- The styles of the checks for direct delivery, once per page. Without Tailwind, so that they look the same in the administration, the system
     status and the installer; the colours come from the tokens of the page. --}}
@once
<style>
    .mc { --mc-bad: var(--kasmin-bad, var(--ks-error-edge, #b91c1c)); --mc-warn: var(--kasmin-warn, #b45309); --mc-good: var(--kasmin-good, var(--ks-primary, #15803d)); --mc-info: #2f6db5; --mc-muted: var(--kasmin-muted, var(--ks-muted, #4b5563));
        --mc-line: rgb(128 128 128 / .3); --mc-field: var(--kasmin-field, var(--ks-field, #6f7a70)); font-size: .9375rem; line-height: 1.5; container-type: inline-size; }
    .dark .mc { --mc-info: #7fb2ee; }
    .mc-list { border: 1px solid var(--mc-line); border-radius: .625rem; }
    .mc-row { display: grid; grid-template-columns: 1.5rem 8.5rem minmax(0, 1fr) auto; gap: .25rem .875rem; padding: .875rem 1rem; }
    .mc-list > .mc-row + .mc-row { border-top: 1px solid var(--mc-line); }
    .mc-row.mc-plain { grid-template-columns: 1.5rem minmax(0, 1fr) auto; padding: 0; }
    .mc-icon { display: inline-grid; place-items: center; width: 1.5rem; height: 1.5rem; border-radius: 50%; color: #fff; font-size: .875rem; font-weight: 700; line-height: 1; background: var(--mc-info); }
    .mc-icon[data-status='ok'] { background: var(--mc-good); }
    .mc-icon[data-status='warning'] { background: var(--mc-warn); }
    .mc-icon[data-status='error'] { background: var(--mc-bad); }
    .dark .mc-icon { color: #111; }
    .mc-title { font-weight: 600; min-width: 0; overflow-wrap: anywhere; hyphens: auto; }
    .mc p { margin-block: 0; }
    .mc .mc-body > * + * { margin-top: .5rem; }
    .mc-label { display: block; color: var(--mc-muted); font-size: .8125rem; font-weight: 600; margin-bottom: .125rem; }
    .mc-note { color: var(--mc-muted); font-size: .875rem; overflow-wrap: anywhere; }
    .mc-value { display: flex; align-items: flex-start; gap: .5rem; }
    .mc-value > code, .mc-found { flex: 1 1 auto; min-width: 0; display: block; padding: .5rem .75rem; border-radius: .5rem; background: rgb(128 128 128 / .12); font-family: ui-monospace, monospace; font-size: .8125rem; overflow-wrap: anywhere; }
    .mc-value > code { background: rgb(29 160 41 / .1); }
    .mc-value mark { background: rgb(29 160 41 / .25); color: inherit; font-weight: 700; padding: .125rem .25rem; border-radius: .25rem; text-decoration: underline; text-underline-offset: .2em; }
    .mc-button { min-height: 2.25rem; padding: .375rem .875rem; border: 1px solid var(--mc-field); border-radius: .5rem; background: transparent; color: inherit; font: inherit; font-size: .875rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .mc-button:hover { background: rgb(128 128 128 / .12); }
    .mc-button:disabled { opacity: .6; cursor: progress; }
    .mc-summary { padding: .75rem 1rem; border-inline-start: 4px solid var(--mc-good); background: rgb(128 128 128 / .1); border-radius: .375rem; }
    .mc-summary[data-status='error'] { border-color: var(--mc-bad); }
    .mc-foot { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem 1rem; }
    .mc-hidden { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    /* In a narrow place – the card of the installer, a phone – the text gets the whole width below its title. */
    @container (max-width: 46rem) {
        .mc-row { grid-template-columns: 1.5rem minmax(0, 1fr) auto; }
        .mc-row:not(.mc-plain) > :is(.mc-icon, .mc-title) { align-self: center; }
        .mc-row:not(.mc-plain) > .mc-body { grid-area: 2 / 2 / auto / -1; }
        .mc-row > .mc-action { grid-area: 1 / 3; }
    }
    @container (max-width: 30rem) {
        .mc-row:not(.mc-plain) > .mc-body { grid-column: 1 / -1; }
        .mc-row.mc-plain > .mc-body { grid-column: 2 / -1; }
        .mc-row.mc-plain > .mc-action { grid-area: 2 / 2; }
        .mc-value { flex-direction: column; align-items: stretch; }
    }
    @media (max-width: 48rem) { .mc-button { min-height: 2.75rem; } }
    @media (scripting: none) { .mc-copy { display: none; } }
</style>
@endonce
