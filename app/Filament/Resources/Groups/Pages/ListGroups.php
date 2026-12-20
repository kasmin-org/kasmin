<?php

namespace App\Filament\Resources\Groups\Pages;

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Support\ListTools;
use App\Models\Group;
use App\Support\LocalTime;
use App\Support\People\GroupTree;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Session;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The groups as a tree (N11, 42), its branches to open and close; the closed ones stay closed for the session.
 *
 * @phpstan-import-type Branch from GroupTree
 */
class ListGroups extends ListRecords
{
    use ListTools {
        exportTable as private exportShown;
    }

    protected static string $resource = GroupResource::class;

    /** @var list<int> ids of the groups whose subgroups are not shown */
    #[Session]
    public array $closed = [];

    /** @var array<int, Branch>|null all groups, read anew for every query of the list */
    private ?array $tree = null;

    /** @var array<int, array{0: int, 1: int}>|null who joined and who left each group in the last 30 days, read once per request */
    private ?array $changes = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('branches')->color('gray')->link()->visible(fn (): bool => $this->showsTree() && $this->withSubgroups() !== [])
                ->label(fn (): string => (string) __($this->closed === [] ? 'admin.group.close_all' : 'admin.group.open_all'))
                ->action(function (): void {
                    $this->closed = $this->closed === [] ? $this->withSubgroups() : [];
                    $this->resetPage();
                }),
            ...$this->listTools(),
            CreateAction::make(),
        ];
    }

    /** The tree is shown until somebody searches, filters or sorts: then every group stands alone, with the groups above it. */
    public function showsTree(): bool
    {
        return blank($this->getTableSearch()) && $this->getTableSortColumn() === null && $this->getTable()->getActiveFiltersCount() === 0;
    }

    public function toggleBranch(int $group): void
    {
        $this->closed = in_array($group, $this->closed, true) ? array_values(array_diff($this->closed, [$group])) : [...$this->closed, $group];
    }

    /**
     * The groups in the order of the tree, without those below a closed one.
     *
     * @param  Builder<Group>  $query
     * @return Builder<Group>
     */
    public function asTree(Builder $query): Builder
    {
        $this->tree = GroupTree::all();
        if ($this->tree === [] || ! $this->showsTree()) {
            return $query;
        }
        $hidden = $places = [];
        foreach (array_keys($this->tree) as $place => $id) {
            $places[] = $id;
            $places[] = $place;
            if (array_intersect($this->tree[$id]['above'], $this->closed) !== []) {
                $hidden[] = $id;
            }
        }

        return $query->whereKeyNot($hidden)->orderByRaw('case id'.str_repeat(' when ? then ?', count($this->tree)).' end', $places);
    }

    /**
     * The cell "last 30 days", e.g. "+2 / −1": who joined and who left. Read for all groups with two queries when the first
     * row asks, not with two queries for every row of the list.
     */
    public function changes(Group $group): string
    {
        if ($this->changes === null) {
            $today = LocalTime::today();
            $count = fn (QueryBuilder $memberships): array => $memberships->groupBy('group_id')->selectRaw('group_id, count(*) as changes')->pluck('changes', 'group_id')->map(fn (mixed $number): int => is_numeric($number) ? (int) $number : 0)->all();
            $joined = $count(DB::table('group_memberships')->where('starts_on', '>=', $today->copy()->subDays(30)->toDateString()));
            $left = $count(DB::table('group_memberships')->whereBetween('ends_on', [$today->copy()->subDays(31)->toDateString(), $today->copy()->subDay()->toDateString()]));
            $this->changes = [];
            foreach (array_unique([...array_keys($joined), ...array_keys($left)]) as $id) {
                $this->changes[(int) $id] = [$joined[$id] ?? 0, $left[$id] ?? 0];
            }
        }
        [$in, $out] = $this->changes[$group->id] ?? [0, 0];

        return '+'.$in.' / −'.$out;
    }

    /** The cell with the name: indented in the tree, else with the groups above. */
    public function groupName(Group $group): View
    {
        $tree = $this->tree ??= GroupTree::all();
        $branch = $tree[$group->id] ?? ['above' => [], 'subgroups' => 0];

        return view('filament.group-name', [
            'id' => $group->id, 'name' => $group->name, 'url' => GroupResource::getUrl('edit', ['record' => $group]), 'tree' => $this->showsTree(),
            'level' => count($branch['above']), 'above' => implode('', array_map(fn (int $id): string => $tree[$id]['name'].GroupTree::SEPARATOR, $branch['above'])),
            'subgroups' => $branch['subgroups'], 'branches' => $this->withSubgroups() !== [], 'open' => ! in_array($group->id, $this->closed, true),
        ]);
    }

    /** An export has all groups, also those below closed ones. */
    protected function exportTable(string $format): ?StreamedResponse
    {
        $closed = $this->closed;
        $this->closed = [];
        try {
            return $this->exportShown($format);
        } finally {
            $this->closed = $closed;
        }
    }

    /** @return list<int> */
    private function withSubgroups(): array
    {
        return array_keys(array_filter($this->tree ??= GroupTree::all(), fn (array $branch): bool => $branch['subgroups'] > 0));
    }
}
