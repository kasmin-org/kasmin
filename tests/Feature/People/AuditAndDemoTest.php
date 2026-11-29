<?php

namespace Tests\Feature\People;

use App\Models\AuditEvent;
use App\Models\EmergencyContact;
use App\Models\Person;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class AuditAndDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_changes_are_audited_with_old_and_new_values(): void
    {
        $person = Person::factory()->create(['first_name' => 'Alex']);
        $person->update(['first_name' => 'Sam']);

        $event = AuditEvent::query()->where('action', 'Person.updated')->firstOrFail();
        $this->assertEquals(['old' => 'Alex', 'new' => 'Sam'], $event->changes['first_name'] ?? null);
    }

    public function test_audit_log_is_append_only(): void
    {
        Person::factory()->create();
        $event = AuditEvent::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $event->update(['action' => 'tampered']);
    }

    public function test_demo_data_is_generated_in_both_languages(): void
    {
        $this->artisan('kasmin:demo', ['--locale' => 'de', '--families' => 3, '--staff' => 2])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->artisan('kasmin:demo', ['--locale' => 'en', '--families' => 2, '--staff' => 1, '--seed' => 7])->assertSuccessful(); // @phpstan-ignore method.nonObject

        $this->assertFalse(Schema::hasTable('households'), 'no stored families any more');
        $children = Person::query()->whereHas('guardians')->get();
        $this->assertGreaterThan(0, $children->count());
        $this->assertSame(5, count(array_unique(Families::keys($children->pluck('id')->all()))), 'one family per demo family');
        foreach ($children as $child) {
            $this->assertContains($child->payer_id, Guardianships::guardianIds($child->id), 'a legal guardian pays');
            $this->assertTrue($child->hasAddress());
        }
        $this->assertTrue(Person::query()->whereHas('wards')->get()->every(fn (Person $guardian) => $guardian->hasAddress()));
        $this->assertTrue(EmergencyContact::query()->where('name', 'like', 'Großeltern %')->exists());
        $this->assertTrue(EmergencyContact::query()->where('name', 'like', 'Grandparent %')->exists());
    }
}
