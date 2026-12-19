/**
 * The texts of choices in the portal and the public forms (N11, 47): "Yes, namely:" shows its text field while it is chosen. A hidden one is switched
 * off, so that the page does not send a text that nobody sees. Without JavaScript every text field is there
 * (resources/views/portal/forms/choices.blade.php).
 */
const chosen = (box) => [...box.querySelectorAll('select, input:checked')].map((field) => field.value);

const show = (box) => {
    const values = chosen(box);
    box.querySelectorAll('[data-choice-text]').forEach((row) => {
        const wanted = values.includes(row.dataset.choiceText);
        row.hidden = !wanted;
        row.querySelector('textarea').disabled = !wanted;
    });
};

const all = () => document.querySelectorAll('[data-choices]').forEach(show);

document.addEventListener('change', (event) => {
    const box = event.target.closest?.('[data-choices]');
    if (box) show(box);
});
all();
// The browser fills in a page again when somebody comes back to it.
window.addEventListener('pageshow', all);
