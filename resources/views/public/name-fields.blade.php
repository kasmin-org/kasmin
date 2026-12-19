{{-- First and last name of a public form and of the sign-up (G2, G9), by their own names (N8). --}}
<div class="grid gap-4 sm:grid-cols-2">
    @include('public.input', ['name' => 'first_name', 'label' => \App\Support\People\CoreFields::label('first_name'), 'core' => 'first_name', 'required' => true, 'max' => 120, 'autocomplete' => 'given-name'])
    @include('public.input', ['name' => 'last_name', 'label' => \App\Support\People\CoreFields::label('last_name'), 'core' => 'last_name', 'required' => true, 'max' => 120, 'autocomplete' => 'family-name'])
</div>
