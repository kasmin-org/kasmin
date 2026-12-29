<?php

namespace App\Models;

/**
 * The blocks of one area of the dashboard: of the general area (without a person) or of the personal area of a person. Read and
 * written only by App\Support\Dashboard\Dashboards, which checks who may.
 *
 * Not in the audit log by itself: what stands in a personal area belongs to the person alone.
 *
 * @property int $id
 * @property int|null $person_id null: the general area
 * @property array<array-key, mixed>|null $blocks
 */
class DashboardLayout extends BaseModel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['blocks' => 'array'];
    }
}
