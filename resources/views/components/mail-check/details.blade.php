{{-- What a check found: the sentence, the record in the DNS, how it should be, notes. --}}
@props(['result', 'records' => true])
@php $proposal = $records && $result->code !== 'right' ? $result->proposal : null; @endphp
<p>@if (in_array($result->status, ['warning', 'error'], true))<strong>{{ $result->sentence() }}</strong>@else{{ $result->sentence() }}@endif {{ $result->advice() }} <a href="{{ $result->docs() }}" target="_blank" rel="noopener" style="text-decoration:underline" aria-label="{{ __('mail_check.docs_what', ['what' => $result->title()]) }}">{{ __('mail_check.docs') }}</a></p>
@if ($result->found !== null && ! ($result->check === 'dkim' && $result->code === 'right'))
    <div>
        <span class="mc-label">{{ __('mail_check.now') }}</span>
        @foreach (explode("\n", $result->found) as $line)<code class="mc-found" @if (! $loop->first) style="margin-top:.25rem" @endif data-found>{{ $line }}</code>@endforeach
    </div>
@endif
@if ($proposal !== null)
    @if ($result->found === null)<x-mail-check.value :label="__('mail_check.record_name')" :value="$proposal->shortName()" data-record-name />@endif
    <x-mail-check.value :label="__($result->found === null ? 'mail_check.new_record' : ($proposal->changed() ? 'mail_check.should_marked' : 'mail_check.should'))" :record="$proposal" data-proposal />
@endif
@foreach ($result->hints() as $hint)<p class="mc-note">{{ $hint }}</p>@endforeach
{{-- Only where a change is to be made: what is right needs no waiting. The name of the server is not in the DNS of the domain. --}}
@if ($result->delayed && $result->check !== 'name' && in_array($result->status, ['warning', 'error'], true))<p class="mc-note" data-delayed>{{ __('mail_check.delayed') }}</p>@endif
