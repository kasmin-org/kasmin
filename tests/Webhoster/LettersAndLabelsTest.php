<?php

namespace Tests\Webhoster;

use App\Models\ApiToken;
use App\Models\Person;
use App\Support\Finance\Invoices;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Settings;

/** The letters PDF of the print queue at its synchronous maximum (40 letters, each with its invoice) and labels. */
class LettersAndLabelsTest extends WebhosterTestCase
{
    public function test_forty_letters_with_invoices_and_two_hundred_labels(): void
    {
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        Settings::set('organisation_address', "Club house\nRiver road 2\n1234 Hilltown");
        $admin = $this->admin();
        $ids = $this->people(200, fn (int $n) => ['first_name' => 'Post'.$n, 'last_name' => 'Family'.intdiv($n, 2), 'birth_date' => '1980-01-01',
            'street' => 'Garden lane '.$n, 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
        $invoices = app(Invoices::class);
        foreach (array_slice($ids, 0, Letters::$perPdf) as $n => $id) {
            $person = Person::query()->findOrFail($id);
            $invoice = $invoices->issue($invoices->single($person, [['description' => 'Membership fee 2027', 'amount_cents' => 4500], ['description' => 'Summer camp, deposit', 'amount_cents' => 10000 + $n]]));
            $this->assertTrue($invoices->send($invoice));
        }
        $this->assertSame(40, Letters::waiting()->count());
        $token = ApiToken::issue($admin, 'print', ['people:read', 'mail:read'])['plain'];

        $pdf = $this->measure('Letters PDF: 40 letters with their invoices (REST)', fn () => $this->withToken($token)->get('/api/v1/letters/pdf')->assertOk());
        $this->assertSame('40', $pdf->headers->get('X-Letters-Total'));
        $this->measure('Labels: 200 people, 3x8 (REST)', fn () => $this->withToken($token)->get('/api/v1/labels?people='.Person::query()->whereIn('id', $ids)->pluck('public_id')->implode(','))->assertOk());
        $this->measure('Labels of the 40 letters (REST)', fn () => $this->withToken($token)->get('/api/v1/labels?letters=1')->assertOk());
        $this->assertSame(200, Labels::$perPdf);
    }
}
