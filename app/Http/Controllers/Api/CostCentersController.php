<?php

namespace App\Http\Controllers\Api;

use App\Models\CostCenter;
use App\Models\Fund;
use App\Support\Accounting\CostCenters;
use App\Support\Api\AccountingPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cost centres: what a booking was for. Scopes: finance:read, finance:write. One over all years,
 * active or not; it carries its result into a fund or is allocated to others. The rules are those of the
 * admin interface (CostCenters).
 */
class CostCentersController extends AccountingController
{
    /**
     * All cost centres with kind (carries, allocated), fund, whether they are active, the number of their bookings and
     * why they cannot be deleted.
     */
    public function index(): JsonResponse
    {
        $this->scope('finance:read');
        $this->requireSwitch('cost_centers'); // 409 while switched off

        return response()->json(['data' => CostCenter::query()->with('fund')->orderBy('name')->get()->map(fn (CostCenter $c) => AccountingPresenter::costCenter($c))->values()]);
    }

    /**
     * Creates a cost centre (kind carries or allocated, default carries; fund only for carries, default the general
     * fund). It is active. Needs "Use cost centres" in the accounting settings.
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $this->requireSwitch('cost_centers'); // 409 while switched off
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:cost_centers,name'], 'kind' => ['sometimes', Rule::in(['carries', 'allocated'])],
            'fund' => ['sometimes', 'nullable'],
        ]);
        $carries = ($data['kind'] ?? 'carries') === 'carries';
        $fund = $this->fund($data, $carries);
        $center = CostCenter::query()->create(['name' => $data['name'], 'carries' => $carries, 'fund_id' => $fund?->id]);

        return response()->json(['data' => AccountingPresenter::costCenter($center->refresh())], 201);
    }

    /**
     * Changes name, fund (only of a cost centre that carries its result; empty = general fund) or active (an inactive
     * one is not offered for new bookings and documents; the standard one is always active). Deactivating answers with
     * warnings: money left in its fund, an allocation it receives in an open period.
     */
    public function update(Request $request, string $center): JsonResponse
    {
        $this->scope('finance:write');
        $this->requireSwitch('cost_centers'); // 409 while switched off
        $model = $this->find(CostCenter::class, $center, 'cost_center', true);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120', Rule::unique('cost_centers', 'name')->ignore($model->id)],
            'fund' => ['sometimes', 'nullable'], 'active' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('fund', $data)) {
            $data['fund_id'] = $this->fund($data, $model->carries)?->id;
        }
        $warnings = array_key_exists('active', $data) ? app(CostCenters::class)->setActive($model, (bool) $data['active']) : [];
        $model->update(array_diff_key($data, ['fund' => true, 'active' => true]));

        return response()->json(['data' => AccountingPresenter::costCenter($model->refresh()), 'warnings' => $warnings]);
    }

    /**
     * Changes the kind: carries (its result goes into a fund; its keys in open periods are removed) or allocated (no
     * fund; not while a key of an open period gives it an allocation, and at least one cost centre must carry).
     */
    public function kind(Request $request, string $center): JsonResponse
    {
        $this->scope('finance:write');
        $this->requireSwitch('cost_centers'); // 409 while switched off
        $model = $this->find(CostCenter::class, $center, 'cost_center', true);
        $data = $request->validate(['kind' => ['required', Rule::in(['carries', 'allocated'])], 'fund' => ['sometimes', 'nullable']]);
        $carries = $data['kind'] === 'carries';
        app(CostCenters::class)->setCarries($model, $carries, $this->fund($data, $carries));

        return response()->json(['data' => AccountingPresenter::costCenter($model->refresh())]);
    }

    /**
     * Deletes a cost centre. Bookings are never deleted: whatever names it (bookings, budgets, documents) moves to
     * move_to, which is needed as soon as anything does. Not possible for the standard one, while a key of an open
     * period gives it an allocation, or with bookings in closed periods. A backup is made before.
     */
    public function destroy(Request $request, string $center): JsonResponse
    {
        $this->scope('finance:write');
        $this->requireSwitch('cost_centers'); // 409 while switched off
        $model = $this->find(CostCenter::class, $center, 'cost_center', true);
        $data = $request->validate(['move_to' => ['sometimes', 'nullable']]);
        $target = $this->findOptional(CostCenter::class, $data['move_to'] ?? null, 'move_to');
        $count = app(CostCenters::class)->bookings($model);
        app(CostCenters::class)->delete($model, $target);

        return response()->json(['data' => null, 'bookings' => $count, 'moved_to' => AccountingPresenter::ref($target)]);
    }

    /**
     * The fund of a cost centre: only one that carries its result has one; none means the general fund.
     *
     * @param  array<string, mixed>  $data
     */
    private function fund(array $data, bool $carries): ?Fund
    {
        $fund = $this->findOptional(Fund::class, $data['fund'] ?? null, 'fund');
        abort_if($fund !== null && ! $carries, 422, 'A cost centre that is allocated has no fund.');

        return $fund;
    }
}
