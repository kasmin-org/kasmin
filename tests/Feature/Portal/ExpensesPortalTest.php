<?php

namespace Tests\Feature\Portal;

use App\Models\ExpenseClaim;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/** Expense claims in the portal: team members submit with a photo from the phone and see only their own. */
class ExpensesPortalTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $kim;

    private Person $robin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(Periods::class)->create('This year', now()->subMonths(6)->toDateString(), now()->addMonths(6)->toDateString());
        Storage::fake('local');
        $this->kim = $this->member('Kim', 'Kale');
        $this->robin = $this->member('Robin', 'Rowe');
    }

    private function member(string $first, string $last, bool $team = true): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => $last, 'birth_date' => '1995-01-01']);
        $email = strtolower($first).'@example.org';
        $person->contactPoints()->create(['type' => 'email', 'value' => $email]);
        if ($team) {
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'team')->value('id')]);
        }

        return Person::query()->find($person->id) ?? self::loginAddress($person->id, $email);
    }

    private function person(Person $user): Person
    {
        return $user;
    }

    public function test_a_team_member_submits_a_receipt_from_the_phone_and_sees_its_status(): void
    {
        $this->actingAs($this->kim)->get('/portal')->assertOk()->assertSeeHtml('data-expenses-link');
        $page = $this->actingAs($this->kim)->get('/portal/expenses')->assertOk();
        $page->assertSeeHtml('enctype="multipart/form-data"')->assertSeeHtml('accept="image/*,application/pdf"')->assertSee('No IBAN saved yet.')
            // The account and the cost centre are chosen by the treasurer at the approval, not by whoever paid.
            ->assertDontSeeHtml('name="account_id"')->assertDontSeeHtml('name="cost_center_id"');

        $this->actingAs($this->kim)->post('/portal/expenses', [
            'date' => now()->subDay()->toDateString(), 'amount' => '61.70', 'purpose' => 'Craft material',
            'receipt' => UploadedFile::fake()->image('IMG_0001.jpg', 1200, 1600), 'account_id' => '999', 'cost_center_id' => '999',
        ])->assertRedirect(route('portal.expenses'))->assertSessionHas('status', 'Your expense claim has been submitted.');

        $claim = ExpenseClaim::query()->sole();
        $this->assertSame([6170, 'submitted', $this->kim->id, $this->kim->id], [$claim->amount_cents, $claim->status, $claim->person_id, $claim->submitted_by_id]);
        $this->assertNotSame(999, $claim->account_id, 'what the page sends besides is ignored');
        $this->assertNotSame(999, $claim->cost_center_id);
        Storage::disk('local')->assertExists((string) $claim->receipt_path);
        $this->actingAs($this->kim)->get('/portal/expenses')->assertSee('Craft material')->assertSee('61,70')->assertSee('submitted');
        $this->actingAs($this->kim)->get(route('portal.expenses.receipt', $claim->id))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        // Without a receipt nothing is submitted, unless there is none (mileage).
        $this->actingAs($this->kim)->post('/portal/expenses', ['date' => now()->toDateString(), 'amount' => '96.60', 'purpose' => 'Mileage: 230 km', 'no_receipt' => '1'])->assertSessionHasNoErrors();
        $this->assertNull(ExpenseClaim::query()->where('purpose', 'Mileage: 230 km')->sole()->receipt_path);
        $this->actingAs($this->kim)->post('/portal/expenses', ['date' => now()->toDateString(), 'amount' => '5', 'purpose' => 'Glue'])->assertSessionHasErrors('receipt');
        $this->assertSame(2, ExpenseClaim::query()->count());
    }

    public function test_everybody_sees_only_their_own_claims_and_receipts(): void
    {
        $claims = app(ExpenseClaims::class);
        $own = $claims->submit($this->person($this->kim), ['date' => now()->toDateString(), 'amount_cents' => 1000, 'purpose' => 'Kims tape', 'receipt' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]);
        $other = $claims->submit($this->person($this->robin), ['date' => now()->toDateString(), 'amount_cents' => 2000, 'purpose' => 'Robins paint', 'receipt' => UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]);

        $this->actingAs($this->kim)->get('/portal/expenses')->assertOk()->assertSee('Kims tape')->assertDontSee('Robins paint');
        $this->actingAs($this->kim)->get(route('portal.expenses.receipt', $other->id))->assertNotFound();
        $this->actingAs($this->kim)->post(route('portal.expenses.waive', $other->id))->assertNotFound();
        $this->assertFalse($other->refresh()->waived);
        $this->actingAs($this->kim)->post(route('portal.expenses.waive', $own->id))->assertRedirect(route('portal.expenses'));
        $this->assertTrue($own->refresh()->waived);
        $this->actingAs($this->kim)->get('/portal/expenses')->assertSeeHtml('data-waived')->assertDontSee('Waive the refund (donation)');

        // Not for people without a role in the team, and not with a login link from a mail only.
        $guardian = $this->member('Alex', 'Ash', team: false);
        $this->actingAs($guardian)->get('/portal')->assertOk()->assertDontSeeHtml('data-expenses-link');
        $this->actingAs($guardian)->get('/portal/expenses')->assertNotFound();
        $this->actingAs($this->kim)->withSession(['login_scope' => 'limited'])->get('/portal/expenses')->assertRedirect(route('step-up'));
    }

    public function test_the_iban_is_checked_and_shown_masked(): void
    {
        $this->actingAs($this->kim)->post('/portal/expenses/iban', ['iban' => 'AT48 3200 0000 1234 5865'])->assertSessionHasErrors('iban');
        $this->actingAs($this->kim)->post('/portal/expenses/iban', ['iban' => 'AT48 3200 0000 1234 5864'])->assertSessionHas('status', 'The IBAN has been saved.');
        $this->assertSame('AT483200000012345864', $this->person($this->kim)->refresh()->payout_iban);
        $this->actingAs($this->kim)->get('/portal/expenses')->assertSee('AT** **** **** **** 5864')->assertDontSee('AT483200000012345864')->assertDontSee('3200 0000');
    }
}
