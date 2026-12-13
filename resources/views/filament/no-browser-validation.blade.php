{{--
    G3 (GUI review 12/2026): the forms of the administration are checked by Kasmin, not by the browser. Without this, an
    empty required field showed only the browser's bubble – in the language of the browser, for the first field only, gone
    after a few seconds. With "novalidate" every message stands at its field at once and stays. Livewire may set the
    attributes of a form again when it updates the page, so every new or changed form gets it again.
--}}
<script>
    (() => {
        const mark = (root) => {
            const forms = root instanceof HTMLFormElement ? [root] : [...(root.querySelectorAll?.('form') ?? [])]
            for (const form of forms) {
                if (! form.noValidate) {
                    form.noValidate = true
                }
            }
        }
        const start = () => {
            mark(document)
            new MutationObserver((changes) => {
                for (const change of changes) {
                    if (change.type === 'attributes') {
                        mark(change.target)
                    }
                    for (const node of change.addedNodes) {
                        if (node.nodeType === Node.ELEMENT_NODE) {
                            mark(node)
                        }
                    }
                }
            }).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['novalidate'] })
        }
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start()
    })()
</script>
