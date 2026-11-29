{{-- The address of a person (R2): the own one in the profile, a child's one on its page. --}}
@php($input = 'w-full rounded-lg border border-kasmin-200 px-3 py-3')
<form method="post" action="{{ $action }}" class="mb-6 space-y-2" data-address-form>@csrf
    <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.street') }}</span><input name="street" value="{{ old('street', $subject->street) }}" maxlength="200" autocomplete="street-address" class="{{ $input }}"></label>
    <div class="grid gap-2 sm:grid-cols-3">
        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.postal_code') }}</span><input name="postal_code" value="{{ old('postal_code', $subject->postal_code) }}" maxlength="16" autocomplete="postal-code" class="{{ $input }}"></label>
        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.city') }}</span><input name="city" value="{{ old('city', $subject->city) }}" maxlength="120" autocomplete="address-level2" class="{{ $input }}"></label>
        <label class="block"><span class="mb-1 block text-sm font-medium">{{ __('admin.person.country') }}</span><input name="country" value="{{ old('country', $subject->country) }}" maxlength="2" autocomplete="country" class="{{ $input }}"></label>
    </div>
    <button class="w-full rounded-lg bg-kasmin-600 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
</form>
