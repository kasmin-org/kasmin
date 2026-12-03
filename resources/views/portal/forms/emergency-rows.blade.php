{{-- Rows of further emergency contacts: $base is the field name in dot notation ("contacts" or "children.<id>"). --}}
@php($name = fn (int $i, string $part) => collect(explode('.', $base))->map(fn ($s, $k) => $k === 0 ? $s : '['.$s.']')->implode('').'['.$i.']['.$part.']')
@for ($i = 0; $i < min(\App\Support\People\EmergencyContacts::MAX, max($rows->count() + 1, $base === 'contacts' ? 2 : 1)); $i++)
    <fieldset class="grid gap-2 rounded-xl border border-kasmin-100 p-4 sm:grid-cols-2">
        <legend class="text-sm font-medium">{{ __('forms.contact_n', ['n' => $i + 1]) }}</legend>
        <input name="{{ $name($i, 'name') }}" value="{{ old($base.'.'.$i.'.name', $rows[$i]->name ?? '') }}" maxlength="120" placeholder="{{ __('forms.contact_name') }}" aria-label="{{ __('forms.contact_name') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
        <x-relation-input :id="str_replace('.', '_', $base).'_'.$i.'_relation'" :name="$name($i, 'relation')" :value="old($base.'.'.$i.'.relation', $rows[$i]->relation ?? '')" />
        <input name="{{ $name($i, 'phone') }}" value="{{ old($base.'.'.$i.'.phone', $rows[$i]->phone ?? '') }}" maxlength="40" type="tel" placeholder="{{ __('forms.contact_phone') }}" aria-label="{{ __('forms.contact_phone') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
        <div>
            <input name="{{ $name($i, 'email') }}" value="{{ old($base.'.'.$i.'.email', $rows[$i]->email ?? '') }}" maxlength="254" type="email" placeholder="{{ __('forms.contact_email') }}" aria-label="{{ __('forms.contact_email') }}" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
            <p class="mt-1 text-xs text-kasmin-700">{{ __('forms.contact_email_hint') }}</p>
        </div>
        {{-- The note is kept when the contacts are saved again (the administration may have written one). --}}
        <input name="{{ $name($i, 'note') }}" value="{{ old($base.'.'.$i.'.note', $rows[$i]->note ?? '') }}" maxlength="250" placeholder="{{ __('forms.contact_note') }}" aria-label="{{ __('forms.contact_note') }}" class="rounded-lg border border-kasmin-200 px-3 py-2 sm:col-span-2">
        @foreach (['name', 'phone', 'email', 'note'] as $part)
            @error($base.'.'.$i.'.'.$part)<p class="text-sm text-red-700 sm:col-span-2">{{ $message }}</p>@enderror
        @endforeach
    </fieldset>
@endfor
