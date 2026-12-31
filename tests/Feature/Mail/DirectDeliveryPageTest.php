<?php

namespace Tests\Feature\Mail;

use App\Filament\Pages\SystemStatusPage;
use App\Filament\Resources\MailAccounts\Pages\CreateMailAccount;
use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Models\ApiToken;
use App\Models\MailAccount;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Dns\DnsResolver;
use App\Support\Install\Defaults;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\Mail\Direct\DkimKey;
use App\Support\Mail\Direct\SmtpConnector;
use App\Support\Mail\Sender;
use App\Support\System\TimeBudget;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\Support\FakeDns;
use Tests\Support\FakeMailServers;
use Tests\TestCase;

/**
 * Sending directly in the administration: the page E-mail sending checks it before it can be chosen, Kasmin signs with DKIM as soon as the DNS has
 * its key and stops when it is gone, and the system status shows the same checks.
 */
class DirectDeliveryPageTest extends TestCase
{
    use RefreshDatabase;

    private FakeDns $dns;

    private FakeMailServers $servers;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->dns = new FakeDns([
            'verein.example' => ['TXT' => ['v=spf1 mx -all'], 'MX' => ['10 server.verein.example']],
            'server.verein.example' => ['A' => ['203.0.113.25']],
            '25.113.0.203.in-addr.arpa' => ['PTR' => ['server.verein.example']],
            'example.org' => ['MX' => ['10 mx.example.org'], 'TXT' => []], 'mx.example.org' => ['A' => ['192.0.2.10']],
            'gmail.com' => ['MX' => ['5 mx.google.example']], 'mx.google.example' => ['A' => ['192.0.2.20']],
        ]);
        $this->servers = new FakeMailServers(['mx.example.org' => 'fine']);
        $this->app->instance(DnsResolver::class, $this->dns);
        $this->app->instance(SmtpConnector::class, $this->servers);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs($this->admin = self::loginAddress($person->id, 'admin@example.org'));
    }

    /** @param  array<string, mixed>  $more */
    private function account(string $delivery, array $more = []): MailAccount
    {
        return MailAccount::query()->create($more + ['name' => 'Standard', 'delivery' => $delivery, 'smtp_host' => 'smtp.example.org', 'smtp_port' => 465, 'smtp_encryption' => 'ssl',
            'from_name' => 'Club', 'from_address' => 'office@verein.example']);
    }

    /** An account that signs already. */
    private function signing(): MailAccount
    {
        $account = $this->account('direct');
        $this->dns->set('k1._domainkey.verein.example', 'TXT', [$account->generateDkimKey('k1')]);
        app(DirectMonitor::class)->refresh($account);
        $this->assertTrue($account->signs());

        return $account;
    }

    public function test_choosing_direct_delivery_checks_it_and_saves_it_when_it_works(): void
    {
        $account = $this->account('smtp');
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->assertFormFieldHidden('dkim_enabled')->assertFormFieldVisible('smtp_host')->assertActionHidden('dkim')
            ->assertDontSeeHtml('data-direct-checks');
        $page->fillForm(['delivery' => 'relay'])->call('save')->assertHasFormErrors(['delivery']);
        $page->fillForm(['delivery' => 'direct'])->assertFormFieldHidden('smtp_host')->assertFormFieldVisible('dkim_enabled')
            ->assertSee('This takes a few seconds')->assertSeeHtml('$wire.checkMail()');
        $page->call('checkMail')->assertDontSeeHtml('$wire.checkMail()')
            ->assertSee('Open. Kasmin sends from 203.0.113.25.')->assertSee('server.verein.example, right in both directions.')
            ->assertSee('The SPF record allows this server (through “mx”).')->assertSee('SPF is right, you can send directly.')
            ->assertSeeHtml('v=DMARC1; p=none');
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(['direct', 'off', true], [$account->refresh()->delivery, $account->dkim_state, $account->directReport()?->canSend()]);
        $this->assertSame(['mx.example.org 192.0.2.10'], $this->servers->called, 'the mail server of the person at the screen, once');
    }

    public function test_direct_delivery_that_does_not_work_cannot_be_chosen(): void
    {
        $account = $this->account('smtp');
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['delivery' => 'direct'])->call('save')
            ->assertHasFormErrors(['delivery'])->assertSee('Neither of them is yet.')->assertSeeHtml('<mark>mx</mark>');
        $this->assertSame('smtp', $account->refresh()->delivery);
        $this->servers->says = [];
        $page->call('checkMail', 'port')->assertSee('Blocked. Your hosting does not allow sending directly.')->assertSeeHtml('data-use-mail-server')->assertDontSeeHtml('data-mail-check="spf"')
            ->set('data.delivery', 'smtp')->assertDontSeeHtml('data-direct-checks')->call('save')->assertHasNoFormErrors();
        // Who sends directly already can still change everything else.
        $account->forceFill(['delivery' => 'direct'])->save();
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['reply_to' => 'board@verein.example'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('board@verein.example', $account->refresh()->reply_to);
    }

    /** The last checks are from the time before the mails went through a mail server. */
    public function test_choosing_direct_delivery_again_checks_again(): void
    {
        $account = $this->account('direct');
        $this->dns->set('verein.example', 'TXT', ['v=spf1 mx -all']);
        app(DirectMonitor::class)->refresh($account);
        $this->assertTrue($account->refresh()->directReport()?->canSend());
        $account->forceFill(['delivery' => 'smtp'])->save();
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['delivery' => 'direct'])->assertSeeHtml('$wire.checkMail()')->call('save')->assertHasFormErrors(['delivery']);
        $this->assertSame('smtp', $account->refresh()->delivery);
    }

    public function test_kasmin_makes_the_key_and_signs_as_soon_as_its_record_is_found(): void
    {
        $account = $this->account('smtp');
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['delivery' => 'direct'])->call('checkMail')
            ->set('data.dkim_enabled', true);
        $key = $account->refresh()->dkimKey();
        $this->assertNotNull($key, 'made at once, so that the record can be entered');
        $this->assertSame(['smtp', 'waiting', DkimKey::proposedSelector()], [$account->delivery, $account->dkim_state, $account->dkim_selector]);
        $page->assertFormSet(['dkim_selector' => DkimKey::proposedSelector()])->assertSeeHtml('data-copy="'.$key->record().'"')->assertSeeHtml('data-copy="'.$key->selector.'._domainkey"')
            ->assertSee('The record is not in the DNS yet.');
        $this->assertStringNotContainsString('PRIVATE KEY', $page->html().json_encode($page->get('data')));
        $page->call('save')->assertHasFormErrors(['delivery']);

        // The selector can be changed; the record is looked for under the new name.
        $page->fillForm(['dkim_selector' => 'not valid!'])->call('save')->assertHasFormErrors(['dkim_selector']);
        $this->dns->set('club1._domainkey.verein.example', 'TXT', [$key->record()]);
        $page->fillForm(['dkim_selector' => 'club1'])->assertSee('Record found and right.')->assertSee('DKIM is right, so you can go on.')
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue($account->refresh()->signs());
        $this->assertSame('club1', $account->dkim_selector);

        // Unticked, the key stays for another time, but nothing is signed.
        $this->dns->set('verein.example', 'TXT', ['v=spf1 mx -all']);
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->assertFormSet(['dkim_enabled' => true])->fillForm(['dkim_enabled' => false])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['off', false], [$account->refresh()->dkim_state, $account->signs()]);
        $page->set('data.dkim_enabled', true)->call('save')->assertHasNoFormErrors();
        $this->assertTrue($account->refresh()->signs());
        $this->assertSame($key->private, $account->dkim_private_key);
    }

    /** Between two keys there is no mail without a signature. */
    public function test_another_name_or_key_signs_only_once_it_is_found_and_the_old_one_until_then(): void
    {
        $account = $this->signing();
        $signs = fn (): ?string => $account->refresh()->directSettings()->dkim?->recordName();
        $old = $account->dkim_private_key;
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['dkim_selector' => 'k2'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('k1._domainkey.verein.example', $signs());
        $this->assertSame(['k2', $old], [$account->dkimKey()?->selector, $account->dkimKey()?->private]);
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->assertFormSet(['dkim_selector' => 'k2'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['k1._domainkey.verein.example', 'k2'], [$signs(), $account->dkim_next_selector]);
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['dkim_selector' => 'k1'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['k1._domainkey.verein.example', null], [$signs(), $account->dkim_next_selector], 'back again');

        $new = DkimKey::proposedSelector();
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->callAction('dkim')->assertFormSet(['dkim_selector' => $new])->assertSee('The record is not in the DNS yet.');
        $this->assertStringNotContainsString('PRIVATE KEY', $page->html().json_encode($page->get('data')));
        $this->assertSame(['k1._domainkey.verein.example', $old], [$signs(), $account->dkim_private_key]);
        $this->assertNotSame($old, $account->dkimKey()?->private);
        $this->dns->set($new.'._domainkey.verein.example', 'TXT', [(string) $account->dkimKey()?->record()]);
        $this->cronJob();
        $this->assertSame([$new.'._domainkey.verein.example', null], [$signs(), $account->dkim_next_key]);
        $this->assertNotSame($old, $account->dkim_private_key);
        $this->assertSame(0, SystemNotification::query()->where('key', DirectMonitor::NOTIFICATION)->count(), 'changed on purpose: no notice');
    }

    public function test_while_a_new_key_waits_the_old_one_is_still_watched(): void
    {
        $account = $this->signing();
        $account->generateDkimKey('k2');
        $this->assertTrue($account->signs());
        $this->dns->set('k1._domainkey.verein.example', 'TXT', []);
        $this->cronJob();
        $this->assertSame([false, 'k2', null], [$account->refresh()->signs(), $account->dkim_selector, $account->dkim_next_key]);
        $this->assertStringContainsString('k1._domainkey', SystemNotification::query()->where('key', DirectMonitor::NOTIFICATION)->sole()->text('message'));
    }

    /** The checks can take a while: a result for what was stored before must not change what is stored now. */
    public function test_a_result_for_an_older_state_of_the_account_changes_nothing(): void
    {
        $account = $this->signing();
        $monitor = app(DirectMonitor::class);
        $report = $monitor->refresh($account);
        MailAccount::query()->findOrFail($account->id)->forceFill(['from_address' => 'office@other.example', 'dkim_state' => 'waiting', 'direct_checks' => null])->save();
        $monitor->keep($account, $report);
        $this->assertSame(['waiting', null, 'office@other.example'], [$account->dkim_state, $account->direct_checks, $account->from_address]);
        $this->assertSame('waiting', $account->fresh()?->dkim_state);
    }

    /** The signature may be what makes it possible, so the record is there before the account is saved. */
    public function test_a_new_account_can_send_directly(): void
    {
        $this->dns->set('verein.example', 'TXT', ['v=spf1 -all']);
        $page = Livewire::test(CreateMailAccount::class)->fillForm(['from_name' => 'Club', 'from_address' => 'office@verein.example', 'delivery' => 'direct'])->call('checkMail')
            ->set('data.dkim_enabled', true)->assertSee('The record is not in the DNS yet.')->call('create')->assertHasFormErrors(['delivery']);
        $this->assertStringNotContainsString('PRIVATE KEY', $page->html());
        $record = 'v=DKIM1'.Str::before(Str::after($page->html(), 'data-copy="v=DKIM1'), '"');
        $this->dns->set(DkimKey::proposedSelector().'._domainkey.verein.example', 'TXT', [$record]);
        $page->call('checkMail', 'dkim')->assertSee('DKIM is right, you can send directly.')->call('create')->assertHasNoFormErrors();
        $account = MailAccount::main();
        $this->assertSame(['direct', 'active', DkimKey::proposedSelector(), $record], [$account?->delivery, $account?->dkim_state, $account?->dkim_selector, $account?->dkimKey()?->record()]);
        $this->assertNull(session('mail_check_key'));
    }

    public function test_only_administrators_check(): void
    {
        $account = $this->account('direct');
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id]);
        $this->admin->roleAssignments()->delete();
        $this->actingAs($this->admin->fresh() ?? $this->admin);
        $page->call('checkMail')->assertForbidden();
        $this->assertSame([], $this->servers->called);
    }

    public function test_a_mail_server_without_login_gets_no_login(): void
    {
        $transport = (new Sender)->transport($this->account('smtp'));
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame(['', ''], [$transport->getUsername(), $transport->getPassword()]);
        $this->assertTrue($transport->getStream() instanceof SocketStream && $transport->getStream()->isTLS(), 'the connection stays encrypted');
    }

    // --- The cron job ---

    private function cronJob(bool $all = false): void
    {
        $this->assertSame(0, Artisan::call('kasmin:mail:check', $all ? ['--all' => true] : []));
    }

    public function test_the_cron_job_finds_the_record_and_notices_when_it_is_gone(): void
    {
        $account = $this->account('direct');
        $record = $account->generateDkimKey('k1');
        $this->cronJob();
        $this->assertSame(['waiting', 'missing'], [$account->refresh()->dkim_state, $account->directReport()?->result('dkim')?->code]);
        $this->servers->called = [];
        $account->forceFill(['direct_checks' => null])->save();
        TimeBudget::until(microtime(true) + 5, fn () => $this->cronJob());
        $this->assertSame([], $this->servers->called, 'too little time left in this call of the cron job');
        $this->cronJob(all: true);
        $this->servers->called = [];

        $this->dns->set('k1._domainkey.verein.example', 'TXT', [$record]);
        $this->cronJob();
        $this->assertTrue($account->refresh()->signs(), 'by itself, without anybody on a page');
        $this->assertSame([], $this->servers->called, 'every hour only the record that is waited for');

        // No answer of the DNS is no reason to stop.
        $this->dns->set('k1._domainkey.verein.example', 'TXT', 'fail');
        $this->cronJob(true);
        $this->assertTrue($account->refresh()->signs());

        $this->dns->set('k1._domainkey.verein.example', 'TXT', []);
        $this->cronJob(true);
        $this->assertFalse($account->refresh()->signs(), 'unsigned rather than with a signature nobody can check');
        $notice = SystemNotification::query()->where('key', DirectMonitor::NOTIFICATION)->sole();
        $this->assertNull($notice->resolved_at);
        $this->assertStringContainsString('k1._domainkey.verein.example', $notice->text('message'));
        $this->assertSame('Open e-mail sending', $notice->links('en')[0]['label'] ?? null);

        $this->dns->set('k1._domainkey.verein.example', 'TXT', [$record]);
        $this->cronJob();
        $this->assertTrue($account->refresh()->signs());
        $this->assertNotNull($notice->refresh()->resolved_at);
    }

    public function test_who_signs_before_the_update_goes_on_signing(): void
    {
        $direct = $this->account('direct');
        $direct->generateDkimKey('k1');
        $relay = $this->account('smtp');
        $relay->generateDkimKey('k2');
        $none = $this->account('direct');
        $migration = require database_path('migrations/2026_12_30_000100_add_checks_of_direct_delivery.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        Schema::dropColumns('mail_accounts', ['dkim_state', 'direct_checks']);
        // Stopped in the middle of an earlier try: the column is there, the values are not.
        Schema::table('mail_accounts', fn (Blueprint $table) => $table->string('dkim_state', 8)->nullable());
        $migration->up();
        $migration->up(); // once more: nothing happens
        $this->assertSame(['active', 'waiting', 'off'], [$direct->refresh()->dkim_state, $relay->refresh()->dkim_state, $none->refresh()->dkim_state]);
        $this->assertTrue($direct->signs());
        $this->assertNotNull($direct->directSettings()->dkim);
    }

    // --- System status ---

    public function test_the_system_status_shows_the_same_checks_and_starts_them(): void
    {
        $account = $this->account('direct');
        $record = $account->generateDkimKey('k1');
        $this->get('/admin/system')->assertOk()->assertSee('Directly to the mail servers of the recipients')->assertSeeHtml('$wire.checkMail()');
        $this->dns->set('k1._domainkey.verein.example', 'TXT', [$record]);
        Livewire::test(SystemStatusPage::class)->call('checkMail')->assertSee('Record found and right.')->assertSee('SPF and DKIM are right.')->assertDontSeeHtml('$wire.checkMail()');
        $this->assertTrue($account->refresh()->signs());
    }

    public function test_the_system_status_looks_up_a_mail_server_without_dkim(): void
    {
        $account = $this->account('smtp');
        $account->generateDkimKey('k1');
        $this->get('/admin/system')->assertOk()->assertSee('(Standard, Mail server)')->assertSee('verein.example has an SPF record.')->assertSee('There is no DMARC record')
            ->assertDontSeeHtml('data-mail-check="dkim"')->assertDontSeeHtml('$wire.checkMail()');
        $this->dns->set('verein.example', 'TXT', []);
        $this->dns->set('_dmarc.verein.example', 'TXT', ['v=DMARC1; p=quarantine']);
        $this->get('/admin/system')->assertOk()->assertSee('There is no SPF record for verein.example.')->assertSee('The provider of your mail server tells you the right record.')->assertDontSeeHtml('v=spf1')->assertSeeHtml('v=DMARC1; p=quarantine')
            ->assertSee('Forged mails go to the spam folder.')->assertDontSee('do not fit it')->assertDontSee('fit it.');
        $this->assertSame([], $this->servers->called);
    }

    // --- REST ---

    public function test_the_api_reads_and_starts_the_checks(): void
    {
        $account = $this->account('direct');
        $record = $account->generateDkimKey('k1');
        $this->dns->set('k1._domainkey.verein.example', 'TXT', [$record]);
        $read = ApiToken::issue($this->admin, 'read', ['mail:read'])['plain'];
        $write = ApiToken::issue($this->admin, 'write', ['mail:read', 'mail:write'])['plain'];
        $this->withToken($read)->getJson('/api/v1/mail-sender')->assertOk()->assertJsonPath('data.delivery', 'direct')->assertJsonPath('data.signs_with_dkim', false)->assertJsonPath('data.direct_delivery', null);
        $this->withToken($read)->postJson('/api/v1/mail-sender/check')->assertForbidden();
        $answer = $this->withToken($write)->postJson('/api/v1/mail-sender/check')->assertOk()->assertJsonPath('data.can_send', true)->assertJsonPath('data.signs_with_dkim', true)
            ->assertJsonPath('data.checks.4.check', 'dkim')->assertJsonPath('data.checks.4.code', 'right')->assertJsonPath('data.checks.4.record_value', $record)->assertJsonPath('data.checks.5.record_value', 'v=DMARC1; p=none');
        $this->assertStringNotContainsString('PRIVATE', (string) $answer->getContent());
        $this->withToken($read)->getJson('/api/v1/mail-sender')->assertOk()->assertJsonPath('data.direct_delivery.can_send', true)->assertJsonCount(6, 'data.direct_delivery.checks');
        $account->refresh()->forceFill(['delivery' => 'smtp'])->save();
        $this->withToken($write)->postJson('/api/v1/mail-sender/check')->assertStatus(409);
    }
}
