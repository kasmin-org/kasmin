<?php

namespace Tests\Feature\People;

use App\Filament\Pages\DuplicatesPage;
use App\Filament\Resources\People\Pages\EditPerson;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Logins;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Review of package N3 (one e-mail address and one mobile number, countries): the fixes, one test each.
 */
class ContactDetailsReviewTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person, 'ada@example.org', young: false);
    }

    /**
     * A confirmed address is changed in the portal only – also by the person itself: there the new address is confirmed and
     * the old one told. In the person form a session in wrong hands could otherwise move the login to another mailbox.
     */
    public function test_review_n3_the_person_itself_changes_its_confirmed_address_only_in_the_portal(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(EditPerson::class, ['record' => $this->admin->getRouteKey()])
            ->set('data.email', 'mallory@example.org')->call('save')->assertHasFormErrors(['email']);
        try {
            $this->admin->fill(['email' => 'mallory@example.org'])->save();
            $this->fail('the model refuses it, too');
        } catch (ValidationException) {
        }
        $this->assertSame('ada@example.org', $this->admin->refresh()->email);
        // Its own name and number it changes in the form as before.
        Livewire::test(EditPerson::class, ['record' => $this->admin->getRouteKey()])
            ->set('data.mobile', '+43 660 1')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['ada@example.org', '+43 660 1'], [$this->admin->refresh()->email, $this->admin->mobile]);
    }

    /** A refused address leaves the whole request undone (REST, MCP, forms): no half-changed person. */
    public function test_review_n3_a_refused_address_changes_nothing_else(): void
    {
        $token = ApiToken::issue($this->admin, 'sync', ['people:read', 'people:write'])['plain'];
        $staff = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Oak', 'birth_date' => '1985-01-01']);
        $staff->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        // A token never gives somebody with a role for the admin interface a new address (403) – and the name stays, too.
        $this->withToken($token)->patchJson("/api/v1/people/{$staff->public_id}", ['first_name' => 'Mallory', 'email' => 'mallory@example.org'])->assertForbidden();
        $this->assertSame(['Sam', null], [$staff->refresh()->first_name, $staff->email]);
    }

    /**
     * A country stored before N3 that is no valid code (e.g. "UK") stays visible – and the rest of the person can still be
     * saved without choosing a country first (form and REST); a new invalid code is still refused.
     */
    public function test_review_n3_a_stored_invalid_country_does_not_block_saving_the_person(): void
    {
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Oak', 'birth_date' => '1985-01-01']);
        DB::table('people')->where('id', $robin->id)->update(['country' => 'UK']);
        $this->actingAs($this->admin);
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])
            ->assertSet('data.country', 'UK')->set('data.first_name', 'Rob')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Rob', 'UK'], [$robin->refresh()->first_name, $robin->country]);
        Livewire::test(EditPerson::class, ['record' => $robin->getRouteKey()])->set('data.country', 'XX')->call('save')->assertHasFormErrors(['country']);

        $token = ApiToken::issue($this->admin, 'sync', ['people:read', 'people:write'])['plain'];
        $this->withToken($token)->patchJson("/api/v1/people/{$robin->public_id}", ['first_name' => 'Robin', 'country' => 'UK'])->assertOk();
        $this->withToken($token)->patchJson("/api/v1/people/{$robin->public_id}", ['country' => 'XX'])->assertUnprocessable()->assertJsonValidationErrors('country');
        $this->assertSame(['Robin', 'UK'], [$robin->refresh()->first_name, $robin->country]);
    }

    /** An address in another Unicode form (a combining umlaut) is the same address – stored and looked up in NFC. */
    public function test_review_n3_an_address_in_another_unicode_form_is_the_same_address(): void
    {
        $composed = "j\u{00FC}rgen@example.org";
        $decomposed = "ju\u{0308}rgen@example.org";
        $jo = Person::factory()->create(['first_name' => 'Jo', 'last_name' => 'Ash']);
        $jo->fill(['email' => $composed])->save();
        $this->assertTrue(Logins::find($decomposed)?->is($jo));
        $this->assertTrue(Logins::takenByOther($decomposed, null));
        $other = Person::factory()->create(['first_name' => 'Al', 'last_name' => 'Fir']);
        try {
            $other->fill(['email' => $decomposed])->save();
            $this->fail('the address of another person in another form');
        } catch (ValidationException) {
        }
        $this->assertNull($other->refresh()->email);
        $lou = Person::factory()->create(['first_name' => 'Lou', 'last_name' => 'Oak']);
        $lou->fill(['email' => "Lou\u{0308}@Example.org"])->save();
        $this->assertSame("lo\u{00FC}@example.org", DB::table('contact_points')->where('person_id', $lou->id)->value('value'), 'stored in NFC');
    }

    /**
     * The merge dialog chooses no address in advance: with the defaults of the other fields, a kept record without an address
     * (or the second record kept) took the address of the other one – a sign-up with the name of a person, made by somebody
     * else, became the login of that person with one click on "Merge".
     */
    public function test_review_n3_the_merge_dialog_never_takes_the_other_address_by_default(): void
    {
        $this->actingAs($this->admin);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $signUp = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '1990-01-01']);
        $signUp->fill(['email' => 'mallory@example.org'])->save();
        Livewire::test(DuplicatesPage::class)
            ->callAction('merge', data: ['keep' => 'first'], arguments: ['first' => $kim->id, 'second' => $signUp->id])->assertHasNoActionErrors();
        $this->assertNull(Person::query()->find($signUp->id));
        $this->assertNull($kim->refresh()->email);
        $this->assertNull(Logins::find('mallory@example.org'));
        $this->assertStringContainsString('mallory@example.org', (string) $kim->notes);

        // The second record kept: its own address stays.
        $lee = Person::factory()->create(['first_name' => 'Lee', 'last_name' => 'Oak', 'birth_date' => '1990-01-01']);
        $lee->fill(['email' => 'mallory.two@example.org'])->save();
        $leeKept = Person::factory()->create(['first_name' => 'Lee', 'last_name' => 'Oak', 'birth_date' => '1990-01-01']);
        $leeKept->fill(['email' => 'lee@example.org'])->save();
        Livewire::test(DuplicatesPage::class)
            ->callAction('merge', data: ['keep' => 'second'], arguments: ['first' => $lee->id, 'second' => $leeKept->id])->assertHasNoActionErrors();
        $this->assertSame('lee@example.org', $leeKept->refresh()->email);

        // Chosen on purpose, it comes along (not confirmed).
        $ola = Person::factory()->create(['first_name' => 'Ola', 'last_name' => 'Fir', 'birth_date' => '1990-01-01']);
        $olaToo = Person::factory()->create(['first_name' => 'Ola', 'last_name' => 'Fir', 'birth_date' => '1990-01-01']);
        $olaToo->fill(['email' => 'ola@example.org'])->save();
        Livewire::test(DuplicatesPage::class)
            ->callAction('merge', data: ['keep' => 'first', 'field_email' => 'second'], arguments: ['first' => $ola->id, 'second' => $olaToo->id])->assertHasNoActionErrors();
        $this->assertSame('ola@example.org', $ola->refresh()->email);
    }
}
