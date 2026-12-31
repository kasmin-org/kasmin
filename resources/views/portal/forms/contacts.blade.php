{{--
    Emergency contacts on the health form as a numbered list: 1. the legal guardian filling in (fixed, from its
    profile), then further contacts with name, relation (suggestions + free text), phone and optional e-mail address. Without
    JavaScript "Add another contact" sends the form back with one more empty row; with JavaScript it shows a prepared row.
    An adult filling in its own form starts with its own contacts at 1.
--}}
@php($fixed = ! $child->is($filler))
@php($rows = array_values(array_map(fn ($r) => is_array($r) ? $r : [], (array) $contacts)))
{{-- Rows up to the last one with something in it (sent back after an error or "Add more", empty prepared rows included). --}}
@php($used = collect($rows)->keys()->filter(fn ($i) => collect(['name', 'phone', 'email'])->contains(fn ($part) => trim((string) ($rows[$i][$part] ?? '')) !== ''))->map(fn ($i) => $i + 1)->max() ?? 0)
@php($max = max(\App\Support\People\EmergencyContacts::MAX, $used))
@php($visible = min($max, max($used + 1, $contactRows)))
@php($phones = (string) $filler->mobile)
<section class="rounded-xl border border-kasmin-line p-4" data-emergency-contacts>
    <input type="hidden" name="contacts_shown" value="1">
    {{-- Rows shown now: "Add more" without JavaScript comes back with one more. --}}
    <input type="hidden" name="contacts_visible" value="{{ $visible }}">
    <h2 class="mb-1 font-semibold">{{ __('forms.emergency_contacts') }}</h2>
    <p class="mb-3 text-sm text-kasmin-muted">{{ __($fixed ? 'forms.contacts_intro' : 'forms.emergency_own_intro') }}</p>
    @error('contacts')<p class="mb-2 text-sm text-red-700">{{ $message }}</p>@enderror
    <ol class="space-y-3">
        @if ($fixed)
            <li class="rounded-xl bg-kasmin-page p-3 text-sm" data-contact-fixed>
                <p class="font-medium">1. {{ $filler->fullName() }} ({{ __('forms.legal_guardian') }})</p>
                <p>{{ $phones !== '' ? $phones : __('forms.no_phone') }}@if ($filler->primaryEmail()) · {{ $filler->primaryEmail() }}@endif</p>
                <p class="mt-1 text-kasmin-muted">{{ __('forms.contacts_fixed_hint') }} <a class="underline" href="{{ route('portal.profile') }}">{{ __('forms.contacts_profile_link') }}</a></p>
            </li>
        @endif
        @for ($i = 0; $i < $max; $i++)
            @php($row = isset($rows[$i]) && $i < $used ? $rows[$i] : null)
            @php($base = 'contacts['.$i.']')
            <li @if ($i >= $visible) hidden @endif data-contact-row>
                <fieldset class="grid gap-2 rounded-xl border border-kasmin-line p-3 sm:grid-cols-2">
                    <legend class="px-1 text-sm font-medium">{{ $i + ($fixed ? 2 : 1) }}.</legend>
                    @php($message = fn (string $part) => $errors->first('contacts.'.$i.'.'.$part))
                    <div>
                        <input id="contact_{{ $i }}_name" name="{{ $base }}[name]" value="{{ $row['name'] ?? '' }}" maxlength="120" placeholder="{{ __('forms.contact_name') }}" aria-label="{{ __('forms.contact_name') }}" aria-describedby="contact_{{ $i }}_name-error" @if ($message('name') !== '') aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">
                        @include('public.field-error', ['id' => 'contact_'.$i.'_name', 'keys' => 'contacts.'.$i.'.name'])
                    </div>
                    <x-relation-input :id="'contact_'.$i.'_relation'" :name="$base.'[relation]'" :value="$row['relation'] ?? ''" class="self-start" />
                    {{-- A contact with a name needs its number: said when the field is left. --}}
                    <div>
                        <input id="contact_{{ $i }}_phone" name="{{ $base }}[phone]" value="{{ $row['phone'] ?? '' }}" maxlength="40" type="tel" data-required-with="{{ $base }}[name]" data-required-message="{{ __('forms.contact_phone_missing') }}" placeholder="{{ __('forms.contact_phone') }}" aria-label="{{ __('forms.contact_phone') }}" aria-describedby="contact_{{ $i }}_phone-error" @if ($message('phone') !== '') aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">
                        @include('public.field-error', ['id' => 'contact_'.$i.'_phone', 'keys' => 'contacts.'.$i.'.phone'])
                    </div>
                    <div>
                        <input id="contact_{{ $i }}_email" name="{{ $base }}[email]" value="{{ $row['email'] ?? '' }}" maxlength="254" type="email" placeholder="{{ __('forms.contact_email') }}" aria-label="{{ __('forms.contact_email') }}" aria-describedby="contact_{{ $i }}_email-error contact_{{ $i }}_email_hint" @if ($message('email') !== '') aria-invalid="true" @endif class="w-full rounded-lg border border-kasmin-field px-3 py-2">
                        @include('public.field-error', ['id' => 'contact_'.$i.'_email', 'keys' => 'contacts.'.$i.'.email'])
                        <p id="contact_{{ $i }}_email_hint" class="mt-1 text-xs text-kasmin-muted">{{ __('forms.contact_email_hint') }}</p>
                    </div>
                    {{-- The note of the administration is never sent to the portal; it stays when the form is confirmed. --}}
                    @if ($fixed && $severalChildren)
                        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="{{ $base }}[all]" value="1" @checked($row === null || ! empty($row['all']))> {{ __('forms.contact_for_all') }}</label>
                    @elseif ($fixed)
                        <input type="hidden" name="{{ $base }}[all]" value="{{ $row === null || ! empty($row['all']) ? 1 : 0 }}">
                    @endif
                </fieldset>
            </li>
        @endfor
    </ol>
    @if ($visible < $max)
        <button type="submit" name="add_contact" value="1" formnovalidate class="mt-3 rounded-lg border border-kasmin-600 px-4 py-2 text-sm font-semibold text-kasmin-link" data-add-contact
            onclick="var r=this.parentNode.querySelector('[data-contact-row][hidden]');if(!r){return true;}r.hidden=false;r.querySelector('input').focus();if(!this.parentNode.querySelector('[data-contact-row][hidden]')){this.hidden=true;}return false;">+ {{ __('forms.contact_add') }}</button>
    @endif
</section>
