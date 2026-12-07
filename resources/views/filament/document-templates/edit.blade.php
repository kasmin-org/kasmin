{{--
    Package 20, editor variant A: the form on the left, the real PDF of the form with sample data on the right. Alpine watches
    the data of the form and asks for a new PDF 800 ms after the last change; the frame shows it. On a phone the preview
    comes below the form.
--}}
<x-filament-panels::page>
    <div class="kasmin-doc-editor" style="display: grid; gap: 1.5rem; grid-template-columns: minmax(0, 1fr);"
         x-data="{ timer: null }"
         x-init="$nextTick(() => $wire.refreshPreview()); $wire.$watch('data', () => { clearTimeout(timer); timer = setTimeout(() => $wire.refreshPreview(), 800) })">
        <style>
            @media (min-width: 1280px) { .kasmin-doc-editor { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important; } .kasmin-doc-preview { position: sticky; top: 4.5rem; align-self: start; } }
        </style>
        <div>
            {{ $this->content }}
        </div>
        <section class="kasmin-doc-preview" aria-labelledby="kasmin-doc-preview-title" data-document-preview>
            <x-filament::section>
                <x-slot name="heading"><span id="kasmin-doc-preview-title">{{ __('documents.preview') }}</span></x-slot>
                <x-slot name="description">{{ __('documents.preview_hint') }}</x-slot>
                @if ($this->usesPaySlip())
                    <div role="alert" style="border: 2px solid #b45309; background: #fffbeb; color: #78350f; border-radius: .5rem; padding: .75rem 1rem; margin-bottom: 1rem;" data-payslip-warning>
                        <strong>{{ __('documents.payslip_warning_title') }}</strong>
                        <p style="margin: .25rem 0 0;">{{ __('documents.payslip_warning') }}</p>
                    </div>
                @endif
                <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: end; margin-bottom: .75rem;">
                    @if ($this->template()->kind === 'invoice')
                        <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem;">
                            {{ __('documents.preview_variant') }}
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="previewVariant">
                                    @foreach (__('documents.variants') as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                        <label style="display: flex; flex-direction: column; gap: .25rem; font-size: .875rem;">
                            {{ __('documents.preview_currency') }}
                            <x-filament::input.wrapper>
                                <x-filament::input.select wire:model.live="previewCurrency">
                                    <option value="EUR">EUR</option>
                                    <option value="CHF">CHF</option>
                                </x-filament::input.select>
                            </x-filament::input.wrapper>
                        </label>
                    @endif
                    <x-filament::button color="gray" size="sm" icon="heroicon-o-arrow-path" wire:click="refreshPreview" wire:loading.attr="disabled" wire:target="refreshPreview">
                        {{ __('documents.preview_refresh') }}
                    </x-filament::button>
                    @if ($previewUrl !== '')
                        <x-filament::link :href="$previewUrl" target="_blank" rel="noopener" icon="heroicon-o-arrow-top-right-on-square">
                            {{ __('documents.preview_open') }}<span class="sr-only"> {{ __('system.notifications.new_tab') }}</span>
                        </x-filament::link>
                    @endif
                    <span wire:loading wire:target="refreshPreview" role="status" style="font-size: .875rem; color: #6b7280;">{{ __('documents.preview_loading') }}</span>
                </div>
                @if (array_filter($previewProblems, fn (array $p) => $p['message'] !== __('documents.payslip_warning')) !== [])
                    <ul style="list-style: none; padding: 0; margin: 0 0 .75rem; display: grid; gap: .375rem;" data-document-problems aria-label="{{ __('documents.problems_title') }}">
                        @foreach (array_filter($previewProblems, fn (array $p) => $p['message'] !== __('documents.payslip_warning')) as $problem)
                            @php($colors = ['error' => ['#b91c1c', '#fef2f2'], 'warning' => ['#92400e', '#fffbeb'], 'info' => ['#1e40af', '#eff6ff']][$problem['level']] ?? ['#374151', '#f9fafb'])
                            <li style="border-left: 4px solid {{ $colors[0] }}; background: {{ $colors[1] }}; color: {{ $colors[0] }}; padding: .375rem .75rem; font-size: .875rem; border-radius: .25rem;">
                                <strong>{{ __('documents.levels.'.$problem['level']) }}:</strong> {{ $problem['message'] }}
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($previewError)
                    <p role="alert" style="color: #b91c1c;">{{ $previewError }}</p>
                @endif
                @if ($previewUrl !== '')
                    <iframe src="{{ $previewUrl }}#pagemode=none&amp;view=FitH" title="{{ __('documents.preview_frame') }}" style="width: 100%; height: 80vh; min-height: 480px; border: 1px solid #d1d5db; border-radius: .5rem; background: #fff;"></iframe>
                @endif
                <details style="margin-top: .75rem; font-size: .875rem;">
                    <summary style="cursor: pointer;">{{ __('documents.placeholders_title') }}</summary>
                    <p style="margin: .5rem 0;">{{ __('documents.placeholders_hint') }}</p>
                    <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .125rem .75rem;">
                        @foreach (\App\Support\Documents\DocumentContext::PLACEHOLDERS as $topic => $names)
                            @if ($topic !== 'invoice' || $this->template()->kind === 'invoice')
                                @if ($topic !== 'letter' || $this->template()->kind === 'letter')
                                    @foreach ($names as $name)
                                        <dt><code>@{{ {{ $topic.'.'.$name }} }}</code></dt>
                                        <dd style="margin: 0;">{{ __('documents.placeholders.'.$topic.'.'.$name) }}</dd>
                                    @endforeach
                                @endif
                            @endif
                        @endforeach
                    </dl>
                </details>
            </x-filament::section>
        </section>
    </div>
</x-filament-panels::page>
