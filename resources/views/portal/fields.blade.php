{{-- Custom fields of a person in the portal (V8): shown or changed as set per field, under the headings of their sections (P8). Needs $subject. --}}
@php($fieldItems = app(\App\Support\People\PortalFields::class)->for($subject))
@if ($fieldItems !== [])
    <section class="mb-6" data-portal-fields>
        @php($editable = collect($fieldItems)->contains('editable', true))
        @if ($editable)<form method="post" action="{{ route('portal.fields.save', $subject->public_id) }}" class="space-y-3">@csrf @endif
        @php($heading = null)
        @foreach ($fieldItems as $item)
            @if ($item['section'] !== $heading)
                @php($heading = $item['section'])
                <h2 class="mb-2 mt-4 text-lg font-semibold first:mt-0" data-field-section>{{ $heading }}</h2>
            @endif
            @php($f = $item['field'])
            @php($id = 'pf_'.$f->id)
            <div class="rounded-xl border border-kasmin-line p-4">
                @if (! $item['editable'])
                    <p class="text-sm text-kasmin-muted">{{ $f->name }}</p>
                    <p class="font-medium" data-field-value="{{ $f->id }}">{{ $item['text'] !== '' ? $item['text'] : '–' }}</p>
                @else
                    <label for="{{ $id }}" class="mb-1 block font-medium">{{ $f->name }}@if ($f->required)<span class="text-red-700"> *</span>@endif</label>
                    @if ($f->help)<p class="mb-2 text-sm text-kasmin-muted">{{ $f->help }}</p>@endif
                    @php($old = old('fields.'.$f->id, $item['value']))
                    @switch($f->type)
                        @case('choice')
                            <select id="{{ $id }}" name="fields[{{ $f->id }}]" class="w-full rounded-lg border border-kasmin-field bg-white px-3 py-3">
                                <option value="">–</option>
                                @foreach ($f->choiceList() as $choice)<option value="{{ $choice }}" @selected(is_scalar($old) && mb_strtolower((string) $old) === mb_strtolower($choice))>{{ $choice }}</option>@endforeach
                            </select>
                            @break
                        @case('choices')
                            <input type="hidden" name="fields[{{ $f->id }}][]" value="">
                            @foreach ($f->choiceList() as $choice)
                                <label class="flex items-center gap-2 py-1"><input type="checkbox" name="fields[{{ $f->id }}][]" value="{{ $choice }}" @checked(in_array($choice, array_map('strval', (array) $old), true))> {{ $choice }}</label>
                            @endforeach
                            @break
                        @case('date')
                            <input id="{{ $id }}" type="date" name="fields[{{ $f->id }}]" value="{{ is_scalar($old) ? $old : '' }}" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
                            @break
                        @case('number')
                            <input id="{{ $id }}" inputmode="decimal" name="fields[{{ $f->id }}]" value="{{ is_scalar($old) ? $old : '' }}" maxlength="30" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
                            @break
                        @default
                            <input id="{{ $id }}" name="fields[{{ $f->id }}]" value="{{ is_scalar($old) ? $old : '' }}" maxlength="255" class="w-full rounded-lg border border-kasmin-field px-3 py-3">
                    @endswitch
                    @error('fields.'.$f->id)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                @endif
            </div>
        @endforeach
        @if ($editable)
            <button class="w-full rounded-lg bg-kasmin-600 hover:bg-kasmin-700 px-4 py-3 font-semibold text-white">{{ __('portal.save') }}</button>
        </form>
        @endif
    </section>
@endif
