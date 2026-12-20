<?php

namespace Tests\Feature\Events;

use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\ParticipationsRelationManager;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\RegistrationException;
use App\Support\Events\Registrations;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * By hand a registration only gets the statuses registered, confirmed, attended and no-show (since 0.66): the waitlist, an
 * offer of a place and a cancellation have actions of their own, which keep places, deadlines and mails right.
 */
class StatusByHandTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->event = Event::query()->create(['title' => 'Holiday camp', 'status' => 'open', 'starts_at' => now()->addDays(30), 'ends_at' => now()->addDays(37)]);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 1]);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
    }

    private function registration(string $first, string $status): Participation
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Child']);

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $person->id, 'role_key' => 'child', 'status' => $status, 'registered_at' => now()]);
    }

    public function test_the_form_offers_the_four_statuses_and_none_for_the_waitlist(): void
    {
        $ann = $this->registration('Ann', 'registered');
        $ben = $this->registration('Ben', 'waitlist');
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $table = Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class]);
        $table->assertTableActionHidden('edit', $ben);
        foreach (['waitlist', 'offered', 'requested', 'declined'] as $status) {
            Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
                ->callTableAction('edit', $ann, ['status' => $status])->assertHasTableActionErrors(['status' => 'in']);
        }
        Livewire::test(ParticipationsRelationManager::class, ['ownerRecord' => $this->event, 'pageClass' => EditEvent::class])
            ->callTableAction('edit', $ann, ['status' => 'attended'])->assertHasNoTableActionErrors();
        $this->assertSame(['attended', 'waitlist'], [$ann->refresh()->status, $ben->refresh()->status]);
    }

    public function test_the_rule_is_the_same_by_rest_and_in_the_service(): void
    {
        $ann = $this->registration('Ann', 'registered');
        $ben = $this->registration('Ben', 'waitlist');
        try {
            app(Registrations::class)->setStatus($ben, 'registered');
            $this->fail('from the waitlist by hand');
        } catch (RegistrationException $e) {
            $this->assertSame('status_by_hand', $e->reason);
        }
        $token = ApiToken::issue($this->admin, 'test', ['events:read', 'events:write'])['plain'];
        $this->withToken($token)->patchJson('/api/v1/participations/'.$ann->id, ['status' => 'offered'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->withToken($token)->patchJson('/api/v1/participations/'.$ben->id, ['status' => 'registered'])->assertUnprocessable();
        $this->withToken($token)->patchJson('/api/v1/participations/'.$ann->id, ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(['confirmed', 'waitlist'], [$ann->refresh()->status, $ben->refresh()->status]);
    }
}
