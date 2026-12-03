{{--
    Emergency contacts on the safety sheet (package 02c) as a numbered list: 1. the legal guardian filling in (fixed, from its
    profile), then further contacts with name, relation (suggestions + free text), phone and optional e-mail address. Without
    JavaScript "Add another contact" sends the form back with one more empty row; with JavaScript it shows a prepared row.
    An adult filling in its own sheet starts with its own contacts at 1.
--}}
@php($fixed = ! $child->is($filler))
@php($rows = array_values(array_map(fn ($r) => is_array($r) ? $r : [], (array) $contacts)))
{{-- Rows up to the last one with something in it (sent back after an error or "Add more", empty prepared rows included). --}}
@php($used = collect($rows)->keys()->filter(fn ($i) => collect(['name', 'phone', 'email'])->contains(fn ($part) => trim((string) ($rows[$i][$part] ?? '')) !== ''))->map(fn ($i) => $i + 1)->max() ?? 0)
@php($max = max(\App\Support\People\EmergencyContacts::MAX, $used))
@php($visible = min($max, max($used + 1, $contactRows)))
@php($phones = $filler->contactPoints()->where('type', 'phone')->orderByDesc('is_primary')->pluck('value')->implode(', '))
<section class="rounded-xl border border-kasmin-100 p-4" data-emergency-contacts>
    <input type="hidden" name="contacts_shown" value="1">
    {{-- Rows shown now: "Add more" without JavaScript comes back with one more. --}}
    <input type="hidden" name="contacts_visible" value="{{ $visible }}">
    <h2 class="mb-1 font-semibold">{{ __('forms.emergency_contacts') }}</h2>
    <p class="mb-3 text-sm text-kasmin-700">{{ __($fixed ? 'forms.contacts_intro' : 'forms.emergency_own_intro') }}</p>
    @error('contacts')<p class="mb-2 text-sm text-red-700">{{ $message }}</p>@enderror
    <ol class="space-y-3">
        @if ($fixed)
            <li class="rounded-xl bg-kasmin-50 p-3 text-sm" data-contact-fixed>
                <p class="font-medium">1. {{ $filler->fullName() }} ({{ __('forms.legal_guardian') }})</p>
                <p>{{ $phones !== '' ? $phones : __('forms.no_phone') }}@if ($filler->primaryEmail()) · {{ $filler->primaryEmail() }}@endif</p>
                <p class="mt-1 text-kasmin-700">{{ __('forms.contacts_fixed_hint') }} <a class="underline" href="{{ route('portal.profile') }}">{{ __('forms.contacts_profile_link') }}</a></p>
            </li>
        @endif
        @for ($i = 0; $i < $max; $i++)
            @php($row = isset($rows[$i]) && $i < $used ? $rows[$i] : null)
            @php($base = 'contacts['.$i.']')
            <li @if ($i >= $visible) hidden @endif data-contact-row>
                <fieldset class="grid gap-2 rounded-xl border border-kasmin-100 p-3 sm:grid-cols-2">
                    <legend class="px-1 text-sm font-medium">{{ $i + ($fixed ? 2 : 1) }}.</legend>
                    <input name="{{ $base }}[name]" value="{{ $row['name'] ?? '' }}" maxlength="120" placeholder="{{ __('forms.contact_name') }}" aria-label="{{ __('forms.contact_name') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
                    <x-relation-input :id="'contact_'.$i.'_relation'" :name="$base.'[relation]'" :value="$row['relation'] ?? ''" />
                    <input name="{{ $base }}[phone]" value="{{ $row['phone'] ?? '' }}" maxlength="40" type="tel" placeholder="{{ __('forms.contact_phone') }}" aria-label="{{ __('forms.contact_phone') }}" class="rounded-lg border border-kasmin-200 px-3 py-2">
                    <div>
                        <input id="contact_{{ $i }}_email" name="{{ $base }}[email]" value="{{ $row['email'] ?? '' }}" maxlength="254" type="email" placeholder="{{ __('forms.contact_email') }}" aria-label="{{ __('forms.contact_email') }}" aria-describedby="contact_{{ $i }}_email_hint" class="w-full rounded-lg border border-kasmin-200 px-3 py-2">
                        <p id="contact_{{ $i }}_email_hint" class="mt-1 text-xs text-kasmin-700">{{ __('forms.contact_email_hint') }}</p>
                    </div>
                    {{-- A note of the administration stays when the sheet is confirmed. --}}
                    <input type="hidden" name="{{ $base }}[note]" value="{{ $row['note'] ?? '' }}">
                    @if ($fixed && $severalChildren)
                        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="{{ $base }}[all]" value="1" @checked($row === null || ! empty($row['all']))> {{ __('forms.contact_for_all') }}</label>
                    @elseif ($fixed)
                        <input type="hidden" name="{{ $base }}[all]" value="{{ $row === null || ! empty($row['all']) ? 1 : 0 }}">
                    @endif
                    @foreach (['name', 'phone', 'email'] as $part)
                        @error('contacts.'.$i.'.'.$part)<p class="text-sm text-red-700 sm:col-span-2">{{ $message }}</p>@enderror
                    @endforeach
                </fieldset>
            </li>
        @endfor
    </ol>
    @if ($visible < $max)
        <button type="submit" name="add_contact" value="1" formnovalidate class="mt-3 rounded-lg border border-kasmin-600 px-4 py-2 text-sm font-semibold text-kasmin-700" data-add-contact
            onclick="var r=this.parentNode.querySelector('[data-contact-row][hidden]');if(!r){return true;}r.hidden=false;r.querySelector('input').focus();if(!this.parentNode.querySelector('[data-contact-row][hidden]')){this.hidden=true;}return false;">+ {{ __('forms.contact_add') }}</button>
    @endif
</section>
