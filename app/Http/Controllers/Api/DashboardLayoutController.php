<?php

namespace App\Http\Controllers\Api;

use App\Support\Api\ApiContext;
use App\Support\Dashboard\Block;
use App\Support\Dashboard\BlockTypes;
use App\Support\Dashboard\Dashboards;
use App\Support\Dashboard\Grid;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * How the dashboard is arranged: the general area, which everybody in the admin interface sees, and the personal area of the owner of the token –
 * never that of somebody else. What the blocks show is not part of it: the figures are GET /dashboard.
 */
class DashboardLayoutController extends ApiController
{
    /**
     * Both areas with their blocks in reading order, and in "types" every kind of block with its size at the start. The grid has 12
     * columns: x and y (from 0) are the place, w and h the size in columns and rows; with fit a block is as high as its content. "hidden" says why
     * the owner of the token does not see a block: right, off (the function is not used) or twice (the general area shows it). Needs people:read. The personal area
     * holds private notes and to-dos: without notes:read it is null.
     */
    public function show(Dashboards $dashboards): JsonResponse
    {
        $this->scope('people:read');
        $types = [];
        foreach (BlockTypes::ALL as $type => $about) {
            $types[] = ['type' => $type, 'name' => __('dashboard.blocks.'.$type.'.name'), 'about' => __('dashboard.blocks.'.$type.'.about'), 'once' => BlockTypes::once($type), 'w' => $about['w'], 'h' => $about['h']];
        }

        return response()->json(['data' => [Dashboards::GENERAL => $this->area($dashboards, Dashboards::GENERAL), Dashboards::PERSONAL => ApiContext::allows('notes:read') ? $this->area($dashboards, Dashboards::PERSONAL) : null], 'types' => $types]);
    }

    /**
     * Sets a whole area: general (settings:write; everybody sees it) or personal (notes:write; the one of the owner of the token). "blocks" is
     * always the whole list, a block that is left out is gone. A block with an id of the area keeps what is not given; without x and y a new
     * block goes where there is room, without h it is as high as its content. Blocks never overlap and have no gaps above them: the answer
     * says where they stand now. {"standard": true} instead of blocks restores the standard.
     */
    #[BodyParameter('blocks', 'All blocks of the area (at most 20), e.g. [{"type": "text", "w": 6, "settings": {"title": "Welcome", "html": "<p>…</p>"}}]: id (of a block that stays), type, x (0 to 11), y, w (3 to 12), h (3 to 60), fit, settings. Settings of every type: title. text: html (simple formatting and links). notes: text. todo: items [{text, done}]. links: items [{label, url}]. birthdays: group (id), days, limit. calendar, registrations: days, limit. counter: count (members, people, group), group, subgroups. news: limit.', type: 'array')]
    #[BodyParameter('standard', 'true: the blocks the area begins with again, instead of "blocks".', type: 'boolean')]
    public function update(Request $request, Dashboards $dashboards, string $area): JsonResponse
    {
        $this->scope($area === Dashboards::GENERAL ? 'settings:write' : 'notes:write');
        abort_unless(in_array($area, Dashboards::AREAS, true), 404);
        $request->validate([
            'standard' => ['sometimes', 'boolean'],
            'blocks' => [Rule::requiredIf(! $request->boolean('standard')), 'array', 'list', 'max:'.Dashboards::MAX_BLOCKS],
            'blocks.*' => ['array'], 'blocks.*.id' => ['sometimes', 'nullable', 'string', 'max:16'], 'blocks.*.type' => ['required', 'string', Rule::in(array_keys(BlockTypes::ALL))],
            'blocks.*.x' => ['sometimes', 'integer:strict', 'between:0,'.(Grid::COLUMNS - 1)], 'blocks.*.y' => ['sometimes', 'integer:strict', 'between:0,'.Grid::MAX_ROW],
            'blocks.*.w' => ['sometimes', 'integer:strict', 'between:'.Grid::MIN_WIDTH.','.Grid::COLUMNS], 'blocks.*.h' => ['sometimes', 'integer:strict', 'between:'.Grid::MIN_HEIGHT.','.Grid::MAX_HEIGHT],
            'blocks.*.fit' => ['sometimes', 'boolean:strict'], 'blocks.*.settings' => ['sometimes', 'array'],
        ]);
        if ($request->boolean('standard')) {
            $dashboards->reset($area);
        } else {
            $dashboards->replace($area, array_values(array_filter((array) $request->input('blocks'), is_array(...))));
        }

        return response()->json(['data' => $this->area($dashboards, $area)]);
    }

    /** @return array<string, mixed> */
    private function area(Dashboards $dashboards, string $area): array
    {
        return ['standard' => ! $dashboards->changed($area), 'blocks' => array_map(fn (Block $block): array => ['id' => $block->id, 'type' => $block->type, 'heading' => BlockTypes::heading($block)] + $block->place()
            + ['hidden' => $dashboards->hidden($area, $block), 'settings' => (object) $block->settings], $dashboards->blocks($area))];
    }
}
