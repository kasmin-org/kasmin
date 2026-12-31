{{-- Rows of further emergency contacts: $base is the field name in dot notation ("contacts" or "children.<id>"). --}}
@php($name = fn (int $i, string $part) => collect(explode('.', $base))->map(fn ($s, $k) => $k === 0 ? $s : '['.$s.']')->implode('').'['.$i.']['.$part.']')
@for ($i = 0; $i < min(\App\Support\People\EmergencyContacts::MAX, max($rows->count() + 1, $base === 'contacts' ? 2 : 1)); $i++)
    <fieldset class="grid gap-2 rounded-xl border border-kasmin-line p-4 sm:grid-cols-2">
        <legend class="text-sm font-medium">{{ __('forms.contact_n', ['n' => $i + 1]) }}</legend>
        @php($id = str_replace('.', '_', $base).'_'.$i)
        @php($key = $base.'.'.$i)
        <div>
            <input id="{{ $id }}_name" name="{{ $name($i, 'name') }}" value="{{ old($key.'.name', $rows[$i]->name ?? '') }}" maxlength="120" placeholder="{{ __('forms.contact_name') }}" aria-label="{{ __('forms.contact_name') }}" aria-describedby="{{ $id }}_name-error" @error($key.'.name') aria-invalid="true" @enderror class="w-full rounded-lg border border-kasmin-field px-3 py-2">
            @include('public.field-error', ['id' => $id.'_name', 'keys' => $key.'.name'])
        </div>
        <x-relation-input :id="$id.'_relation'" :name="$name($i, 'relation')" :value="old($key.'.relation', $rows[$i]->relation ?? '')" class="self-start" />
        {{-- A stored contact without a phone number (e.g. from the change to one legal guardian) is asked for it. --}}
        @php($phoneMissing = isset($rows[$i]) && trim((string) ($rows[$i]->phone ?? '')) === '')
        <div>
            <input id="{{ $id }}_phone" name="{{ $name($i, 'phone') }}" value="{{ old($key.'.phone', $rows[$i]->phone ?? '') }}" maxlength="40" type="tel" data-required-with="{{ $name($i, 'name') }}" data-required-message="{{ __('forms.contact_phone_missing') }}" placeholder="{{ __('forms.contact_phone') }}" aria-label="{{ __('forms.contact_phone') }}" aria-describedby="{{ $id }}_phone-error" @if ($phoneMissing || $errors->has($key.'.phone')) aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">
            <p id="{{ $id }}_phone-error" class="field-message" data-kind="error" data-field-error @if ($phoneMissing) data-phone-missing @endif>{{ $errors->first($key.'.phone') ?: ($phoneMissing ? __('forms.contact_phone_missing') : '') }}</p>
        </div>
        <div>
            <input id="{{ $id }}_email" name="{{ $name($i, 'email') }}" value="{{ old($key.'.email', $rows[$i]->email ?? '') }}" maxlength="254" type="email" placeholder="{{ __('forms.contact_email') }}" aria-label="{{ __('forms.contact_email') }}" aria-describedby="{{ $id }}_email-error {{ $id }}_email_hint" @error($key.'.email') aria-invalid="true" @enderror class="w-full rounded-lg border border-kasmin-field px-3 py-2">
            @include('public.field-error', ['id' => $id.'_email', 'keys' => $key.'.email'])
            <p id="{{ $id }}_email_hint" class="mt-1 text-xs text-kasmin-muted">{{ __('forms.contact_email_hint') }}</p>
        </div>
        {{-- The note of the administration is not shown here and stays when the contacts are saved again. --}}
    </fieldset>
@endfor
