<?php

namespace Tests\Feature\System;

use App\Filament\Pages\ImportPeoplePage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\ArchivedInvoices\Pages\ListArchivedInvoices;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Filament\Resources\Forms\Pages\ListForms;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\MailTemplates\Pages\EditMailTemplate;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Files\StoredFiles;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\MailException;
use App\Support\Mail\MailImages;
use App\Support\Mail\Sender;
use App\Support\Settings;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Security review of the uploads (12/2026): the browser sends the path of a stored file of an upload field (Livewire state).
 * A changed path, e.g. to a backup on the same private disk, must never be saved, previewed with a signed address, served,
 * mailed, read by an import or deleted. Every upload field goes through the same check (App\Filament\Support\Uploads), and
 * what reads or deletes a stored file checks it again (App\Support\Files\StoredFiles).
 */
class UploadPathTamperingTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private const string BACKUP = 'backups/kasmin-daily-20271201-020000.sql.gz';

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Filament::setCurrentPanel('admin');
        Storage::fake('local');
        Storage::disk('local')->put(self::BACKUP, 'all the data');
    }

    private function login(string $role): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create(['first_name' => 'Team', 'last_name' => ucfirst($role), 'birth_date' => '1990-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $person = self::loginAddress($person->id, uniqid().'@example.org');
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);

        return $person;
    }

    private function event(): Event
    {
        $event = Event::query()->create(['title' => 'Summer camp', 'status' => 'open', 'public_page' => true, 'starts_at' => now()->addDays(30), 'ends_at' => now()->addDays(37)]);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 10]);

        return $event;
    }

    /**
     * What the preview of the upload field offers for the files in its state (the browser asks for it).
     *
     * @param  Testable<Component>  $page
     */
    private function previews(Testable $page, string $statePath): mixed
    {
        $livewire = $page->instance();
        $this->assertInstanceOf(HasSchemas::class, $livewire);
        $field = $livewire->getSchema('form')?->getComponent(fn ($c) => $c instanceof FileUpload && $c->getStatePath() === $statePath, withHidden: true);
        $this->assertInstanceOf(FileUpload::class, $field, $statePath);
        $page->call('callSchemaComponentMethod', $field->getKey(), 'getUploadedFiles');

        return data_get($page->effects, 'returns.0'); // @phpstan-ignore property.notFound
    }

    private function backupIsThere(): void
    {
        $this->assertSame('all the data', Storage::disk('local')->get(self::BACKUP), 'the backup is neither deleted nor changed');
    }

    public function test_the_preview_of_an_upload_gives_no_address_of_another_file_of_the_server(): void
    {
        $this->login('camp_leader');
        $event = $this->event();
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->set('data.image_path', ['x' => self::BACKUP]);
        $this->assertSame(['x' => null], $this->previews($page, 'data.image_path'), 'no signed address of the backup');

        // A path saved before this check (or by hand) is not offered either.
        $event->forceFill(['image_path' => self::BACKUP])->saveQuietly();
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()]);
        $this->assertSame([], array_filter((array) $this->previews($page, 'data.image_path'), fn (mixed $file): bool => $file !== null));

        // An image of the event is shown as before.
        Storage::disk('local')->put('event-images/camp.png', 'png');
        $event->forceFill(['image_path' => 'event-images/camp.png'])->saveQuietly();
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()]);
        $this->assertNotNull(collect((array) $this->previews($page, 'data.image_path'))->first());
    }

    public function test_an_event_image_cannot_point_to_another_file_and_the_public_page_serves_only_event_images(): void
    {
        $this->login('event_organiser');
        $event = $this->event();
        $event->forceFill(['organiser_id' => auth()->id()])->saveQuietly();
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->set('data.image_path', ['x' => self::BACKUP])->call('save')->assertHasFormErrors(['image_path']);
        $this->assertNull($event->refresh()->image_path);

        // Defence in depth: a path saved before is not served on the public page of the event.
        $event->forceFill(['image_path' => self::BACKUP])->saveQuietly();
        auth()->logout();
        $this->get(route('public.event.image', $event->public_id))->assertNotFound();
        Storage::disk('local')->put('event-images/camp.png', 'png');
        $event->forceFill(['image_path' => 'event-images/camp.png'])->saveQuietly();
        $this->get(route('public.event.image', $event->public_id))->assertOk();
    }

    public function test_an_event_document_cannot_point_to_another_file_and_deleting_it_deletes_no_other_file(): void
    {
        $this->login('camp_leader');
        $event = $this->event();
        Storage::disk('local')->put(EventDocument::DIRECTORY.'/packing.pdf', '%PDF');
        $document = $event->documents()->create(['title' => 'Packing list', 'visibility' => 'public', 'path' => EventDocument::DIRECTORY.'/packing.pdf']);
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()]);
        $page->set('data.documents.record-'.$document->id.'.path', ['x' => self::BACKUP])->call('save')->assertHasFormErrors();
        $this->assertSame(EventDocument::DIRECTORY.'/packing.pdf', $document->refresh()->path);
        // The own file of the document stays valid.
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->call('save')->assertHasNoFormErrors();

        // Saved before (or by hand): neither served nor deleted with the document.
        $document->forceFill(['path' => self::BACKUP])->saveQuietly();
        auth()->logout();
        $this->get(route('event.document', $document->id))->assertNotFound();
        $document->delete();
        $this->backupIsThere();
    }

    public function test_a_mail_attachment_cannot_point_to_another_file_and_no_mail_carries_one(): void
    {
        $person = $this->login('board');
        $template = MailTemplate::query()->create(['key' => 'own_note', 'audience' => 'guardians', 'name' => 'Own note', 'is_standard' => false]);
        $template->setContent('Note', '<p>Hello</p>');
        Livewire::test(EditMailTemplate::class, ['record' => $template->id])->set('data.attachments', ['x' => self::BACKUP])->call('save')->assertHasFormErrors(['attachments']);
        $this->assertSame([], (array) $template->refresh()->attachments);
        Livewire::test(CreateMailing::class)->set('data.attachments', ['x' => self::BACKUP])->call('create')->assertHasFormErrors(['attachments']);

        // Saved before: the mail is not sent with it.
        $template->forceFill(['attachments' => [self::BACKUP]])->saveQuietly();
        $mail = app(Composer::class)->queue($template, $person);
        $this->assertNotNull($mail);
        $this->expectException(MailException::class); // a mail never goes out without the file it promises, nor with another one
        app(Sender::class)->build($mail, null, null);
    }

    public function test_the_imports_read_and_delete_only_their_own_upload(): void
    {
        $this->login('board');
        Livewire::test(ImportPeoplePage::class)->set('data.type', 'file')->set('data.source', 'club')->set('data.file', ['x' => self::BACKUP])->call('read');
        $this->backupIsThere();

        $this->login('treasurer');
        Livewire::test(ListPayments::class)->mountAction('import')->fillForm([
            'file' => ['x' => self::BACKUP], 'date' => 1, 'amount' => 2, 'reference' => 3, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y',
        ])->callMountedAction()->assertHasFormErrors(['file']);
        $this->backupIsThere();
        Livewire::test(ListArchivedInvoices::class)->mountAction('import')->fillForm(['table' => ['x' => self::BACKUP], 'zip' => ['y' => self::BACKUP]])
            ->callMountedAction()->assertHasFormErrors(['table', 'zip']);
        $this->backupIsThere();
    }

    public function test_receipts_name_only_files_uploaded_with_them(): void
    {
        $this->login('treasurer');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'birth_date' => '1990-01-01']);
        // The receipt of somebody else's claim is a file of the same folder.
        $other = ExpenseClaims::RECEIPTS.'/'.str_repeat('a', 40).'.pdf';
        Storage::disk('local')->put($other, '%PDF other');
        Livewire::test(ManageExpenseClaims::class)->callAction('enter', [
            'person_id' => $kim->id, 'date' => now()->toDateString(), 'amount_cents' => '25.00', 'purpose' => 'Train ticket', 'receipt' => ['x' => $other],
        ])->assertHasFormErrors(['receipt']);
        // The receipt of a supplier invoice (entered and changed in action forms without a record of the field) likewise.
        $this->assertTrue(SupplierInvoiceResource::receiptUpload()->shouldPreventFilePathTampering());
    }

    public function test_the_logo_of_the_mails_names_only_an_uploaded_image_and_the_form_import_only_an_upload(): void
    {
        $this->login('administrator');
        $page = Livewire::test(OrganisationSettingsPage::class)->set('data.mail_logo', ['x' => self::BACKUP]);
        $this->assertSame(['x' => null], $this->previews($page, 'data.mail_logo'));
        $page->call('save')->assertHasFormErrors(['mail_logo']);
        $this->assertSame('', (string) Settings::get('mail_logo'));

        // The logo saved stays valid when the page is saved again.
        $logo = MailImages::DIRECTORY.'/'.str_repeat('b', 32).'.png';
        Storage::disk('local')->put($logo, 'png');
        Settings::set('mail_logo', $logo);
        Livewire::test(OrganisationSettingsPage::class)->call('save')->assertHasNoFormErrors();
        $this->assertSame($logo, Settings::get('mail_logo'));

        $page = Livewire::test(ListForms::class)->mountAction('import')->fillForm(['file' => ['x' => self::BACKUP]]);
        $page->callMountedAction()->assertHasFormErrors(['file']);
    }

    public function test_a_new_upload_is_saved_and_stays_valid_when_saved_again(): void
    {
        $this->login('board');
        $event = $this->event();
        $page = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->set('data.image_path', UploadedFile::fake()->image('camp.png', 20, 20))
            ->set('data.documents', ['new' => ['title' => 'Packing list', 'visibility' => 'public', 'path' => []]])
            ->set('data.documents.new.path', UploadedFile::fake()->create('packing.pdf', 10, 'application/pdf'))
            ->call('save')->assertHasNoFormErrors();
        $image = (string) $event->refresh()->image_path;
        $document = $event->documents()->sole();
        $this->assertStringStartsWith(Event::IMAGE_DIRECTORY.'/', $image);
        $this->assertStringStartsWith(EventDocument::DIRECTORY.'/', $document->path);
        app()->forgetScopedInstances(); // a new request
        $page->call('save')->assertHasNoFormErrors(); // the same page again
        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])->call('save')->assertHasNoFormErrors(); // opened again
        $this->assertSame([$image, $document->path], [$event->refresh()->image_path, $event->documents()->sole()->path]);

        $template = MailTemplate::query()->create(['key' => 'own_note', 'audience' => 'guardians', 'name' => 'Own note', 'is_standard' => false]);
        $template->setContent('Note', '<p>Hello</p>');
        $page = Livewire::test(EditMailTemplate::class, ['record' => $template->id])
            ->set('data.attachments', UploadedFile::fake()->create('list.pdf', 10, 'application/pdf'))->call('save')->assertHasNoFormErrors();
        $attachments = (array) $template->refresh()->attachments;
        $this->assertCount(1, $attachments);
        app()->forgetScopedInstances();
        $page->call('save')->assertHasNoFormErrors();
        Livewire::test(EditMailTemplate::class, ['record' => $template->id])->call('save')->assertHasNoFormErrors();
        $this->assertSame($attachments, $template->refresh()->attachments);
    }

    public function test_every_upload_field_prevents_file_path_tampering(): void
    {
        $this->assertTrue(FileUpload::make('any')->shouldPreventFilePathTampering(), 'the default of every upload field (also new ones)');
    }

    public function test_a_stored_file_lies_inside_its_folder(): void
    {
        foreach (['event-images/a.png', 'receipts/2027/a b.pdf', 'bank-imports/Umsätze Juli.csv'] as $path) {
            $this->assertTrue(StoredFiles::isIn($path, ['event-images', 'receipts', 'bank-imports']), $path);
        }
        foreach (['', 'event-images', 'event-images/', '/event-images/a.png', 'event-images/../backups/a.sql.gz', 'event-images/./a.png', 'event-images//a.png',
            'event-images/..', 'event-images\\..\\a', "event-images/a\0.png", 'backups/a.sql.gz', 'event-images-old/a.png', '../.env', null, ['event-images/a.png']] as $path) {
            $this->assertFalse(StoredFiles::isIn($path, 'event-images'), (string) json_encode($path));
        }

        // A symbolic link out of the folder is not served; deleting removes only files of the folder.
        Storage::disk('local')->put('event-images/real.png', 'png');
        $this->assertTrue(StoredFiles::usable('event-images/real.png', 'event-images'));
        $this->assertFalse(StoredFiles::usable('event-images/missing.png', 'event-images'));
        symlink(Storage::disk('local')->path(self::BACKUP), Storage::disk('local')->path('event-images/link.png'));
        $this->assertFalse(StoredFiles::usable('event-images/link.png', 'event-images'));
        $this->assertFalse(StoredFiles::delete(self::BACKUP, 'event-images'));
        $this->backupIsThere();
        $this->assertTrue(StoredFiles::delete('event-images/real.png', 'event-images'));
        $this->assertFalse(Storage::disk('local')->exists('event-images/real.png'));
    }
}
