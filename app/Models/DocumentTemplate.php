<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Documents\Blocks;
use App\Support\Documents\Page;
use Illuminate\Support\Carbon;

/**
 * Package 20: a template of invoices or letters – its page settings and its blocks (see App\Support\Documents). Which
 * template is used for what (membership fees, events, reminders, credit notes, letters) is set in the invoice settings.
 *
 * @property int $id
 * @property string $name
 * @property string $kind invoice or letter
 * @property string $design the design it was made from
 * @property array<string, mixed>|null $page
 * @property array<array-key, mixed>|null $blocks
 * @property Carbon|null $edited_at when it was last changed by a person; null for a standard template as Kasmin made it
 * @property int|null $created_by_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @phpstan-import-type PageSettings from Page
 */
class DocumentTemplate extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    /** @var list<string> the audit log notes that the page or the blocks changed, not the whole layout */
    public array $auditRedacted = ['page', 'blocks'];

    protected function casts(): array
    {
        return ['page' => 'array', 'blocks' => 'array', 'edited_at' => 'datetime'];
    }

    /** @return PageSettings */
    public function pageSettings(): array
    {
        return Page::normalise($this->page);
    }

    /** @return list<array{type: string, data: array<string, mixed>}> */
    public function blockList(): array
    {
        return Blocks::normalise($this->blocks, $this->kind);
    }

    /** Whether one of its blocks is of this type. */
    public function uses(string $type): bool
    {
        return collect($this->blockList())->contains(fn (array $block) => $block['type'] === $type);
    }
}
