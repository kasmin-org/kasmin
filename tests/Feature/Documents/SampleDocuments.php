<?php

namespace Tests\Feature\Documents;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * Package 20: the same invoices, credit note and letter for the tests of the templates – with the same data every time, so
 * that the HTML of the standard templates can be compared with the HTML the fixed PDFs had before the update.
 */
trait SampleDocuments
{
    protected Person $payer;

    protected function sampleSetUp(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Summer Club');
        Settings::set('organisation_address', "Club house\nRiver road 2\n1234 Hilltown");
        Settings::set('organisation_email', 'office@example.org');
        Settings::set('organisation_website', 'https://example.org');
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('organisation_bic', 'BKAUATWW');
        Settings::set('organisation_legal_footer', "Summer Club · Register no. 123456789\nBank: Example Bank");
        $this->payer = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Krause', 'birth_date' => '1950-04-01', 'locale' => 'en',
            'street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
    }

    /** An issued invoice with an event, a discount of its own line, a member discount and a part already paid. */
    protected function sampleInvoice(): Invoice
    {
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-10 10:00', 'ends_at' => '2027-07-20 12:00']);
        $invoice = app(Invoices::class)->single($this->payer, [
            ['description' => 'Summer camp 2027 – Ann Krause', 'amount_cents' => 40000],
            ['description' => 'Summer camp 2027 – Ben Krause', 'amount_cents' => 37500],
        ]);
        $invoice->forceFill(['event_id' => $event->id])->save();
        $invoice->lines()->orderByDesc('sort')->firstOrFail()->forceFill(['discount_cents' => 2500, 'discount_label' => 'sibling discount (child no. 2)', 'member_discount_cents' => 1000, 'member_discount_label' => 'member discount'])->save();
        $invoice = app(Invoices::class)->issue($invoice->refresh());
        app(Payments::class)->record($invoice, 10000, Carbon::parse('2027-03-01'));

        return $invoice->refresh()->load('lines', 'event');
    }

    /** A paid invoice (the payment confirmation shows it with the stamp). */
    protected function samplePaidInvoice(): Invoice
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Membership fee 2027', 'amount_cents' => 4500]]));
        app(Payments::class)->record($invoice, 4500, Carbon::parse('2027-03-01'));

        return $invoice->refresh()->load('lines');
    }

    /** The credit note of a cancelled invoice. */
    protected function sampleCreditNote(): Invoice
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Hike in May', 'amount_cents' => 2500]]));

        return app(Invoices::class)->cancel($invoice, 'Hike cancelled')->load('lines', 'corrects');
    }

    /** A letter on "To print" with an invoice enclosed. */
    protected function sampleLetter(): OutgoingMail
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->payer, [['description' => 'Membership fee 2027', 'amount_cents' => 4500]]));
        app(Invoices::class)->send($invoice);

        return OutgoingMail::query()->where('channel', 'post')->latest('id')->firstOrFail();
    }
}
