<?php

use App\Http\Controllers\ApiDescriptionController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\StepUpController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\EventListController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\JournalReceiptController;
use App\Http\Controllers\MailImageController;
use App\Http\Controllers\MailPreferencesController;
use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\ParticipationPdfController;
use App\Http\Controllers\PortalCalendarController;
use App\Http\Controllers\PortalChildController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalExpensesController;
use App\Http\Controllers\PortalFieldsController;
use App\Http\Controllers\PortalFormController;
use App\Http\Controllers\PortalNewsletterController;
use App\Http\Controllers\PortalProfileController;
use App\Http\Controllers\PortalTeamController;
use App\Http\Controllers\PrintJobController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\PublicFormController;
use App\Http\Controllers\PublicLogoController;
use App\Http\Controllers\PublicRegistrationController;
use App\Http\Controllers\StatisticsExportController;
use App\Http\Controllers\SupplierInvoiceReceiptController;
use App\Http\Controllers\System\BackupController;
use App\Http\Controllers\System\KeyBackupController;
use App\Http\Controllers\System\SystemPageController;
use App\Http\Controllers\System\UpgradeController;
use App\Http\Controllers\ViewAsController;
use App\Http\Middleware\ReadOnlyPortalPreview;
use App\Http\Middleware\RequireFullLogin;
use App\Http\Middleware\RequireSecondFactor;
use App\Models\Event;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Mail\Placeholders;
use Illuminate\Support\Facades\Route;

// The start page: who is logged in goes on to the portal; everybody else sees the organisation, the way to log in and
// to sign up, and the events that are public.
Route::get('/', function () {
    $person = auth()->user();
    if ($person instanceof Person) {
        // Who works in the admin interface lands there; everybody else in the portal.
        return redirect()->to($person->isAdministrative() ? '/admin' : route('portal'));
    }

    return view('welcome', [
        'organisation' => Placeholders::organisationName(),
        'events' => Event::query()->where('public_page', true)->where('is_template', false)->whereNotIn('status', ['draft', 'archived', 'cancelled'])->where('ends_at', '>=', now())->oldest('starts_at')->limit(12)->get(),
        // Signing up only through a sign-up form that is switched on and open (B16); other forms only if marked.
        'signUp' => ($form = PublicForm::signUp()) !== null && $form->state() === 'open' ? $form : null,
        'forms' => PublicForm::onStartPage(),
    ]);
})->name('start');

Route::get('/install', [InstallController::class, 'show'])->name('install');
Route::post('/install', [InstallController::class, 'store'])->middleware('throttle:install');
// 02f: the set-up script (and the token page) hand the one-time token over in a POST request, never in an address.
Route::post('/install/handover', [InstallController::class, 'handover'])->middleware('throttle:install')->name('install.handover');
// N10 (22): the stages of the installation (each request runs some migrations, the last one creates the content).
Route::post('/install/run', [InstallController::class, 'run'])->middleware('throttle:install-run')->name('install.run');
// N10 (10): whether a mail server typed into step 5 is this server (no warning without encryption then).
Route::get('/install/mail-host', [InstallController::class, 'mailHost'])->middleware('throttle:install-run')->name('install.mail_host');

// What the REST API offers, for people and for programs (X02).
Route::get('/docs/api', [ApiDescriptionController::class, 'page'])->name('api.description');
Route::get('/docs/api.json', [ApiDescriptionController::class, 'json'])->name('api.description.json');

Route::get('/mail-images/{file}', [MailImageController::class, 'show'])->where('file', '[A-Za-z0-9_.-]+')->name('mail.image');
// 247B: the public logo of the organisation (head of the portal and of the public forms), without login.
Route::get('/logo/{file}', [PublicLogoController::class, 'show'])->where('file', '[A-Za-z0-9]{32}\.(png|jpg|webp)')->name('public.logo');
Route::get('/mail/preferences/{person}', [MailPreferencesController::class, 'show'])->middleware('signed')->name('mail.preferences');
Route::post('/mail/preferences/{person}', [MailPreferencesController::class, 'update'])->middleware(['signed', 'throttle:preferences'])->name('mail.preferences.update');
// The link to unsubscribe in every newsletter (R26).
Route::get('/newsletter/unsubscribe/{person}', [NewsletterUnsubscribeController::class, 'show'])->middleware('signed')->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{person}', [NewsletterUnsubscribeController::class, 'update'])->middleware(['signed', 'throttle:unsubscribe'])->name('newsletter.unsubscribe.update');

// Public forms (PF01) and confirmation of the address.
Route::get('/f/{slug}', [PublicFormController::class, 'show'])->where('slug', '[A-Za-z0-9_-]+')->name('public.form');
Route::post('/f/{slug}', [PublicFormController::class, 'store'])->where('slug', '[A-Za-z0-9_-]+')->middleware('throttle:public-form')->name('public.form.store');
Route::get('/events/{publicId}', [PublicEventController::class, 'show'])->name('public.event');
Route::get('/events/{publicId}/image', [PublicEventController::class, 'image'])->name('public.event.image');
Route::get('/event-documents/{document}', [PublicEventController::class, 'document'])->whereNumber('document')->name('event.document');
// Calendars (V14): the public feed, the list of dates for websites (?embed=1) and the personal feed by its secret link.
// The feeds are read by calendar programs, which keep no cookies: no session (a new one for every poll otherwise) and no
// cookie on an answer that caches may keep (public, max-age).
Route::withoutMiddleware(CalendarController::STATELESS)->group(function () {
    Route::get('/calendar.ics', [CalendarController::class, 'feed'])->middleware('throttle:api')->name('public.calendar.ics');
    Route::get('/calendar/{token}.ics', [CalendarController::class, 'personal'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:api')->name('calendar.personal');
});
Route::get('/calendar', [CalendarController::class, 'list'])->name('public.calendar');
Route::get('/address/{token}', [PortalProfileController::class, 'confirmation'])->name('address.confirm');
Route::post('/address/{token}', [PortalProfileController::class, 'confirm'])->middleware('throttle:login-link')->name('address.confirm.store');
Route::get('/register/confirm/{token}', [PublicRegistrationController::class, 'confirmation'])->name('register.confirm');
Route::post('/register/confirm/{token}', [PublicRegistrationController::class, 'confirm'])->middleware('throttle:login-link')->name('register.confirm.store');
Route::get('/confirm/{token}', [PublicFormController::class, 'confirmation'])->name('public.confirm');
Route::post('/confirm/{token}', [PublicFormController::class, 'confirm'])->middleware('throttle:login-link')->name('public.confirm.store');

// Upgrade of the database in the browser, for administrators (no command line needed).
Route::get('/system/upgrade', [UpgradeController::class, 'show'])->name('system.upgrade');
Route::post('/system/upgrade', [UpgradeController::class, 'run'])->middleware('throttle:install')->name('system.upgrade.run');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'send'])->middleware('throttle:login-send')->name('login.send');
    Route::get('/login/code', [LoginController::class, 'showCode'])->name('login.code');
    Route::post('/login/code', [LoginController::class, 'consumeCode'])->middleware('throttle:login-code')->name('login.code.consume');
});
// Links also in a browser where somebody is logged in (02b): the page says whose link it is and offers to switch.
Route::get('/login/link/{token}', [LoginController::class, 'showLink'])->name('login.link');
Route::post('/login/link/{token}', [LoginController::class, 'consumeLink'])->middleware('throttle:login-link')->name('login.link.consume');
Route::post('/login/link/{token}/switch', [LoginController::class, 'switchLink'])->middleware('throttle:login-link')->name('login.link.switch');
// N11 (29): from the last page of the web installer into Kasmin, once; and a login mail to the own address until it is confirmed.
Route::get('/install/open/{token}', [LoginController::class, 'afterInstallation'])->middleware('throttle:login-link')->name('install.open');
Route::post('/login/confirm-address', [LoginController::class, 'sendConfirmation'])->middleware(['auth', 'throttle:login-send'])->name('login.confirm_address');

// Approval links of automations (AT03, AT04): the token is personal, one-time and expiring; GET only shows the plan.
Route::get('/approvals/done', [ApprovalController::class, 'done'])->name('approvals.done');
Route::get('/approvals/{token}', [ApprovalController::class, 'show'])->name('approvals.show');
Route::post('/approvals/{token}', [ApprovalController::class, 'decide'])->middleware('throttle:approvals')->name('approvals.decide');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('/login/confirm', [StepUpController::class, 'show'])->name('step-up');
    Route::post('/login/confirm', [StepUpController::class, 'send'])->middleware('throttle:login-send')->name('step-up.send');
    Route::get('/two-factor', [TwoFactorController::class, 'show'])->name('two-factor');
    Route::post('/two-factor', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
    Route::get('/admin/participations/{participation}/confirmation.pdf', [ParticipationPdfController::class, 'admin'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->whereNumber('participation')->name('admin.participation.confirmation');
    Route::get('/admin/system/phpinfo', [BackupController::class, 'phpinfo'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->name('admin.phpinfo');
    Route::middleware([RequireSecondFactor::class, RequireFullLogin::class])->prefix('admin/system/backups')->group(function () {
        Route::post('/', [BackupController::class, 'create'])->middleware('throttle:install')->name('admin.backups.create');
        Route::post('/decrypt', [BackupController::class, 'decrypt'])->name('admin.backups.decrypt');
        Route::post('/restore', [BackupController::class, 'restore'])->middleware('throttle:install')->name('admin.backups.restore');
        // Save the key (S1), on the backups page since 02e.
        Route::post('/key/code', [KeyBackupController::class, 'code'])->middleware('throttle:login-send')->name('admin.backups.key.code');
        Route::post('/key', [KeyBackupController::class, 'store'])->middleware('throttle:two-factor')->name('admin.backups.key');
        Route::get('/{name}', [BackupController::class, 'download'])->where('name', '[A-Za-z0-9_.-]+')->name('admin.backups.download');
    });
    // System page (0.34): tables to InnoDB (R26), disclaimer (N4).
    Route::middleware([RequireSecondFactor::class, RequireFullLogin::class])->prefix('admin/system')->group(function () {
        Route::post('/tables', [SystemPageController::class, 'convertTables'])->middleware('throttle:install')->name('admin.system.tables');
        Route::post('/disclaimer', [SystemPageController::class, 'acceptDisclaimer'])->name('admin.system.disclaimer');
    });
    Route::get('/admin/invoice-archive/{archived}/pdf', [InvoicePdfController::class, 'archived'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->whereNumber('archived')->name('admin.invoice-archive.pdf');
    Route::get('/admin/invoices/{invoice}/pdf', [InvoicePdfController::class, 'admin'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->name('admin.invoices.pdf');
    // Package 20: the live preview of the editor of templates and the sample PDF of a template (made-up data only).
    Route::get('/admin/document-template-pdf/preview/{token}', [DocumentTemplateController::class, 'preview'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->where('token', '[A-Za-z0-9]{40}')->name('admin.document-templates.preview');
    Route::get('/admin/document-template-pdf/{template}/sample', [DocumentTemplateController::class, 'sample'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->whereNumber('template')->name('admin.document-templates.sample');
    // 0.46: a letters PDF made in the background (private file, only for who may see all its letters).
    Route::get('/admin/print-jobs/{job}/download', [PrintJobController::class, 'download'])->middleware([RequireSecondFactor::class, RequireFullLogin::class])->whereNumber('job')->name('admin.print-jobs.download');
    Route::middleware([RequireSecondFactor::class, RequireFullLogin::class])->group(function () {
        Route::get('/admin/events/{event}/lists/{key}.{format}', [EventListController::class, 'list'])->whereNumber('event')->where('key', '[a-z_]+|\d+')->where('format', 'pdf|xlsx|csv')->name('admin.lists.export');
        Route::get('/admin/reports/events/{event}/age-groups.{format}', [StatisticsExportController::class, 'ageGroups'])->whereNumber('event')->where('format', 'pdf|xlsx|csv')->name('admin.reports.age-groups');
        Route::get('/admin/events/{event}/camp-folder/{person?}', [EventListController::class, 'folder'])->whereNumber(['event', 'person'])->name('admin.lists.folder');
        // 0.49: the camp folder made in the background (private file, only for who may see the safety data of its event).
        Route::get('/admin/camp-folders/{job}/download', [EventListController::class, 'folderJob'])->whereNumber('job')->name('admin.lists.folder-job');
        Route::get('/admin/expense-claims/{claim}/receipt', [ExpenseReceiptController::class, 'show'])->whereNumber('claim')->name('admin.expense-claims.receipt');
        Route::get('/admin/journal-entries/{entry}/receipt', [JournalReceiptController::class, 'show'])->whereNumber('entry')->name('admin.journal-entries.receipt');
        Route::get('/admin/supplier-invoices/{invoice}/receipt', [SupplierInvoiceReceiptController::class, 'show'])->whereNumber('invoice')->name('admin.supplier-invoices.receipt');
    });
    Route::post('/portal/view-as/end', [ViewAsController::class, 'end'])->name('portal.view-as.end');
    Route::middleware([RequireSecondFactor::class, ReadOnlyPortalPreview::class])->prefix('portal')->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('portal');
        Route::middleware(RequireFullLogin::class)->prefix('profile')->group(function () {
            Route::get('/', [PortalProfileController::class, 'edit'])->name('portal.profile');
            Route::post('/mobile', [PortalProfileController::class, 'saveMobile'])->name('portal.profile.mobile');
            Route::post('/email', [PortalProfileController::class, 'changeEmail'])->middleware('throttle:login-send')->name('portal.profile.email');
            Route::post('/address', [PortalProfileController::class, 'saveAddress'])->name('portal.profile.address');
            Route::post('/sessions', [PortalProfileController::class, 'logoutOthers'])->name('portal.profile.sessions');
            Route::post('/links', [PortalProfileController::class, 'revokeLinks'])->name('portal.profile.links');
            Route::post('/newsletter', [PortalNewsletterController::class, 'update'])->name('portal.profile.newsletter');
            Route::post('/calendar', [PortalCalendarController::class, 'store'])->middleware('throttle:login-send')->name('portal.profile.calendar');
            Route::post('/calendar/revoke', [PortalCalendarController::class, 'revoke'])->name('portal.profile.calendar.revoke');
            Route::get('/export', [PortalProfileController::class, 'export'])->middleware('throttle:login-send')->name('portal.profile.export');
            Route::post('/deletion', [PortalProfileController::class, 'requestDeletion'])->middleware('throttle:login-send')->name('portal.profile.deletion');
        });
        Route::get('/team/{event}/{list?}', [PortalTeamController::class, 'show'])->middleware(RequireFullLogin::class)->name('portal.team');
        // Expense claims of team members (E1d.3): money and the IBAN need a full login.
        Route::middleware(RequireFullLogin::class)->prefix('expenses')->group(function () {
            Route::get('/', [PortalExpensesController::class, 'index'])->name('portal.expenses');
            Route::post('/', [PortalExpensesController::class, 'store'])->name('portal.expenses.store');
            Route::post('/iban', [PortalExpensesController::class, 'saveIban'])->name('portal.expenses.iban');
            Route::post('/{claim}/waive', [PortalExpensesController::class, 'waive'])->whereNumber('claim')->name('portal.expenses.waive');
            Route::get('/{claim}/receipt', [PortalExpensesController::class, 'receipt'])->whereNumber('claim')->name('portal.expenses.receipt');
        });
        Route::get('/mails/{uuid}', [PortalController::class, 'mail'])->name('portal.mail');
        Route::get('/invoices/{invoice}.pdf', [InvoicePdfController::class, 'portal'])->name('portal.invoice.pdf');
        Route::get('/children/{child}/participations/{participation}/confirmation.pdf', [ParticipationPdfController::class, 'portal'])->whereNumber('participation')->name('portal.child.confirmation');
        Route::get('/children/new', [PortalChildController::class, 'create'])->middleware(RequireFullLogin::class)->name('portal.child.create');
        Route::post('/children', [PortalChildController::class, 'store'])->middleware(RequireFullLogin::class)->name('portal.child.store');
        Route::get('/children/{child}', [PortalChildController::class, 'show'])->name('portal.child');
        Route::get('/children/{child}/register/{event}/{role}', [PortalChildController::class, 'registerForm'])->middleware(RequireFullLogin::class)->name('portal.child.register.form');
        Route::get('/children/{child}/participations/{participation}/answers', [PortalChildController::class, 'editAnswers'])->middleware(RequireFullLogin::class)->whereNumber('participation')->name('portal.child.answers');
        Route::post('/children/{child}/participations/{participation}/answers', [PortalChildController::class, 'saveAnswers'])->middleware(RequireFullLogin::class)->whereNumber('participation')->name('portal.child.answers.save');
        Route::post('/children/{child}/login', [GuardianController::class, 'childLogin'])->middleware([RequireFullLogin::class, 'throttle:public-form'])->name('portal.child.login');
        Route::post('/children/{child}/address', [PortalChildController::class, 'saveAddress'])->middleware(RequireFullLogin::class)->name('portal.child.address');
        Route::post('/children/{child}/register', [PortalChildController::class, 'register'])->middleware(RequireFullLogin::class)->name('portal.child.register');
        Route::post('/children/{child}/participations/{participation}/cancel', [PortalChildController::class, 'cancel'])->middleware(RequireFullLogin::class)->name('portal.child.cancel');
        Route::post('/children/{child}/participations/{participation}/offer', [PortalChildController::class, 'answerOffer'])->name('portal.child.offer');
        Route::post('/children/{child}/waitlists/{entry}', [PortalChildController::class, 'answerGroupOffer'])->whereNumber('entry')->name('portal.child.waitlist');
        Route::get('/children/{child}/forms/{form}', [PortalFormController::class, 'edit'])->whereNumber('form')->middleware(RequireFullLogin::class)->name('portal.form.edit');
        Route::post('/children/{child}/forms/{form}', [PortalFormController::class, 'update'])->whereNumber('form')->middleware(RequireFullLogin::class)->name('portal.form.update');
        Route::get('/emergency-contacts', [PortalFormController::class, 'emergencyContacts'])->middleware(RequireFullLogin::class)->name('portal.emergency');
        Route::post('/emergency-contacts', [PortalFormController::class, 'saveEmergencyContacts'])->middleware(RequireFullLogin::class)->name('portal.emergency.save');
        // Custom fields the person may change itself (V8): its own and those of its children.
        Route::post('/people/{person}/fields', [PortalFieldsController::class, 'save'])->middleware(RequireFullLogin::class)->name('portal.fields.save');
    });
});
