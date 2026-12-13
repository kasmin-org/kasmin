{{--
    G2 (GUI review 12/2026): the message of a field stands below it, not only in a box above the form. The field names this
    paragraph in aria-describedby and has aria-invalid="true" while there is a message. The paragraph is always there (empty
    and hidden without a message), so the check in the browser (x-public-form-check) can write into it when a field is left.
    An include, not a component: the embedded form (?embed=1) passes its messages to the view itself, and only includes see
    them. $id: the id of the field; $keys: the keys of the messages that belong to it, the first one with a message is shown.
--}}
@php($message = collect((array) $keys)->map(fn (string $key) => $errors->first($key))->first(fn (string $text) => $text !== '') ?? '')
<p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-red-700 empty:hidden" data-field-error>{{ $message }}</p>
