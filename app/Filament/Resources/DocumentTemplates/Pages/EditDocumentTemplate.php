<?php

namespace App\Filament\Resources\DocumentTemplates\Pages;

use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Filament\Support\ReturnsToView;
use App\Models\DocumentTemplate;
use App\Support\Documents\Blocks;
use App\Support\Documents\Data;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\DocumentTemplates;
use App\Support\Documents\Preview;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

/**
 * Package 20, editor variant A: on the left the page settings and the blocks, on the right the real PDF made of what is in
 * the form (not yet saved) with sample data. The page asks for a new PDF a moment after the last change (Alpine watches the
 * form, debounced); making it takes a few hundred milliseconds of one request, as an invoice does.
 */
class EditDocumentTemplate extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = DocumentTemplateResource::class;

    protected string $view = 'filament.document-templates.edit';

    protected Width|string|null $maxContentWidth = Width::Full;

    /** Address of the PDF of the preview; empty until it is made. */
    public string $previewUrl = '';

    public ?string $previewToken = null;

    /** @var list<array{level: string, message: string}> */
    public array $previewProblems = [];

    public ?string $previewError = null;

    /** open, paid, credit_note (invoices) – the sample shown. */
    public string $previewVariant = 'open';

    public string $previewCurrency = 'EUR';

    public function template(): DocumentTemplate
    {
        /** @var DocumentTemplate $template */
        $template = $this->getRecord();

        return $template;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['edited_at'] = now();
        $data['blocks'] = array_values(is_array($data['blocks'] ?? null) ? $data['blocks'] : []);

        return $data;
    }

    protected function afterSave(): void
    {
        $this->refreshPreview();
    }

    public function updatedPreviewVariant(): void
    {
        $this->refreshPreview();
    }

    public function updatedPreviewCurrency(): void
    {
        $this->refreshPreview();
    }

    /** Makes the PDF of the preview from the form as it is now (also with fields that would not pass the checks yet). */
    public function refreshPreview(): void
    {
        $state = $this->state();
        $kind = $this->template()->kind;
        $template = new DocumentTemplate(['name' => Data::str($state, 'name'), 'kind' => $kind, 'design' => $this->template()->design,
            'page' => is_array($state['page'] ?? null) ? $state['page'] : [], 'blocks' => self::forPreview($state['blocks'] ?? [])]);
        $variant = in_array($this->previewVariant, ['open', 'paid', 'credit_note'], true) ? $this->previewVariant : 'open';
        $renderer = new DocumentRenderer;
        $person = (int) auth()->id();
        try {
            $pdf = $renderer->one($template, DocumentContext::sample($kind, $variant, null, $this->previewCurrency), $template->name);
            Preview::forget($person, $this->previewToken);
            $this->previewToken = Preview::store($person, $pdf);
            $this->previewUrl = route('admin.document-templates.preview', $this->previewToken);
            $this->previewError = null;
        } catch (\Throwable $e) {
            report($e);
            $this->previewError = (string) __('documents.preview_failed');
        }
        $problems = DocumentTemplates::problems($template);
        foreach ($renderer->problems as $problem) {
            $problems[] = ['level' => 'error', 'message' => $problem];
        }
        $this->previewProblems = array_values(array_unique($problems, SORT_REGULAR));
    }

    /**
     * The blocks of the form for the preview: an image just uploaded (not saved yet) is left out until the template is saved.
     *
     * @return list<mixed>
     */
    private static function forPreview(mixed $blocks): array
    {
        $result = [];
        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'image' && is_array($block['data'] ?? null)) {
                $file = $block['data']['file'] ?? null;
                $first = is_array($file) ? reset($file) : $file;
                $block['data']['file'] = is_string($first) ? $first : null; // a TemporaryUploadedFile is not saved yet
            }
            $result[] = $block;
        }

        return $result;
    }

    /** Whether one of the blocks prints on a pre-printed Austrian slip (the editor shows the warning above the preview). */
    public function usesPaySlip(): bool
    {
        $state = $this->state();

        return collect(Blocks::normalise(array_values(is_array($state['blocks'] ?? null) ? $state['blocks'] : []), $this->template()->kind))
            ->contains(fn (array $block) => $block['type'] === 'payslip_at');
    }

    /** @return array<array-key, mixed> the form as it is now, before the checks */
    private function state(): array
    {
        $state = $this->form->getRawState();

        return is_array($state) ? $state : $state->toArray();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')->label(__('documents.sample_pdf'))->icon('heroicon-o-document-arrow-down')->color('gray')
                ->url(fn () => route('admin.document-templates.sample', $this->template()), shouldOpenInNewTab: true),
        ];
    }
}
