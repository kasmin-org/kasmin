<?php

namespace App\Http\Controllers;

use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Models\DocumentTemplate;
use App\Models\Person;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\Preview;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Package 20: the PDFs of the editor of templates – the live preview (made by the editor, kept for its person) and a sample
 * PDF of a saved template. Both contain made-up sample data only.
 */
class DocumentTemplateController extends Controller
{
    public function preview(Request $request, string $token): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && DocumentTemplateResource::canViewAny(), 403);
        $pdf = Preview::get($user->id, $token);
        abort_if($pdf === null, 404);

        return self::inline($pdf, 'preview.pdf');
    }

    public function sample(Request $request, DocumentTemplate $template): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && DocumentTemplateResource::canViewAny(), 403);
        $variant = $request->query('variant');
        $variant = is_string($variant) && in_array($variant, ['open', 'paid', 'credit_note'], true) ? $variant : 'open';
        $pdf = app(DocumentRenderer::class)->one($template, DocumentContext::sample($template->kind, $variant), $template->name);

        return self::inline($pdf, preg_replace('/[^A-Za-z0-9_.-]+/', '-', $template->name).'.pdf');
    }

    public static function inline(string $pdf, string $name): Response
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'Content-Disposition' => 'inline; filename="'.$name.'"']);
    }
}
