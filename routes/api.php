<?php

use App\Http\Controllers\Api\AccountGroupsController;
use App\Http\Controllers\Api\AccountingReportsController;
use App\Http\Controllers\Api\AccountsController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\AutomationsController;
use App\Http\Controllers\Api\BankStatementsController;
use App\Http\Controllers\Api\BookingsController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\CostCentersController;
use App\Http\Controllers\Api\DashboardLayoutController;
use App\Http\Controllers\Api\DeferralsController;
use App\Http\Controllers\Api\DivisionsController;
use App\Http\Controllers\Api\DocumentTemplatesController;
use App\Http\Controllers\Api\DuplicatesController;
use App\Http\Controllers\Api\EventListsController;
use App\Http\Controllers\Api\EventPartsController;
use App\Http\Controllers\Api\EventsController;
use App\Http\Controllers\Api\EventSeriesController;
use App\Http\Controllers\Api\ExpensesController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\FixedAssetsController;
use App\Http\Controllers\Api\FormsController;
use App\Http\Controllers\Api\FundsController;
use App\Http\Controllers\Api\GroupsController;
use App\Http\Controllers\Api\GuardiansController;
use App\Http\Controllers\Api\HeldMailsController;
use App\Http\Controllers\Api\ImportsController;
use App\Http\Controllers\Api\LettersController;
use App\Http\Controllers\Api\LoginsController;
use App\Http\Controllers\Api\MailController;
use App\Http\Controllers\Api\MailLogController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MembershipsController;
use App\Http\Controllers\Api\MembershipTypesController;
use App\Http\Controllers\Api\NewsletterController;
use App\Http\Controllers\Api\OpeningBalanceController;
use App\Http\Controllers\Api\OrganisationsController;
use App\Http\Controllers\Api\OutgoingPaymentsController;
use App\Http\Controllers\Api\OwnListsController;
use App\Http\Controllers\Api\PeopleController;
use App\Http\Controllers\Api\PeriodsController;
use App\Http\Controllers\Api\PersonFieldsController;
use App\Http\Controllers\Api\PlacesController;
use App\Http\Controllers\Api\PrivacyController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\PublicFormsController;
use App\Http\Controllers\Api\RecurrencesController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\RolesController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SupplierInvoicesController;
use App\Http\Controllers\Api\UnclearPaymentsController;
use App\Http\Controllers\Api\UpdateHistoryController;
use App\Http\Controllers\Api\WebhooksController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\Idempotency;
use App\Http\Middleware\RefuseGoneFields;
use App\Http\Middleware\RequiresAccounting;
use App\Http\Middleware\RequiresChildren;
use App\Http\Middleware\RequiresLetters;
use App\Http\Middleware\RequiresWebhooks;
use Illuminate\Support\Facades\Route;

// REST API v1. Bearer token with scopes; see docs/api/rest.md and /api/openapi.json.
// Public events and forms for own websites, without a token.
Route::prefix('v1/public')->group(function () {
    Route::get('/events', [PublicController::class, 'events'])->middleware('throttle:api');
    Route::get('/forms/{slug}', [PublicController::class, 'form'])->middleware('throttle:api');
    Route::post('/forms/{slug}', [PublicController::class, 'submit'])->middleware('throttle:public-form');
});

// A field the admin interface no longer has is refused with 422 (RefuseGoneFields, the list in GoneFields).
Route::prefix('v1')->middleware([AuthenticateApiToken::class, 'throttle:api', RefuseGoneFields::class, Idempotency::class])->group(function () {
    Route::get('/me', [MeController::class, 'show']);

    Route::get('/people', [PeopleController::class, 'index']);
    Route::post('/people', [PeopleController::class, 'store']);
    Route::post('/people/change', [PeopleController::class, 'change']);
    Route::get('/people/{person}', [PeopleController::class, 'show']);
    Route::patch('/people/{person}', [PeopleController::class, 'update']);
    Route::get('/people/{person}/guardians', [GuardiansController::class, 'index'])->middleware(RequiresChildren::class);
    Route::post('/people/{person}/guardians', [GuardiansController::class, 'store'])->middleware(RequiresChildren::class);
    Route::delete('/people/{person}/guardians/{guardian}', [GuardiansController::class, 'destroy'])->middleware(RequiresChildren::class);
    Route::put('/people/{person}/guardian', [GuardiansController::class, 'change'])->middleware(RequiresChildren::class);
    Route::get('/people/{person}/emergency-contacts', [GuardiansController::class, 'emergencyContacts']);
    Route::put('/people/{person}/emergency-contacts', [GuardiansController::class, 'saveEmergencyContacts']);
    Route::get('/people/{person}/memberships', [MembershipsController::class, 'index']);
    Route::post('/people/{person}/memberships', [MembershipsController::class, 'store']);
    Route::patch('/people/{person}/memberships/{membership}', [MembershipsController::class, 'update'])->whereNumber('membership');
    Route::delete('/people/{person}/memberships/{membership}', [MembershipsController::class, 'destroy'])->whereNumber('membership');
    Route::post('/memberships/end', [MembershipsController::class, 'endAll']);
    Route::get('/newsletter', [NewsletterController::class, 'show']);
    Route::patch('/newsletter', [NewsletterController::class, 'update']);
    Route::get('/newsletter/subscribers', [NewsletterController::class, 'subscribers']);
    Route::get('/people/{person}/newsletter', [NewsletterController::class, 'ofPerson']);
    Route::put('/people/{person}/newsletter', [NewsletterController::class, 'setPerson']);
    Route::get('/roles', [RolesController::class, 'index']);
    Route::get('/people/{person}/roles', [RolesController::class, 'ofPerson']);
    Route::post('/people/{person}/roles', [RolesController::class, 'store']);
    Route::delete('/people/{person}/roles/{assignment}', [RolesController::class, 'destroy'])->whereNumber('assignment');
    // The login of a person (0.34): status and emergency lock.
    Route::get('/people/{person}/login', [LoginsController::class, 'show']);
    Route::post('/people/{person}/login/lock', [LoginsController::class, 'lock']);
    Route::post('/people/{person}/login/unlock', [LoginsController::class, 'unlock']);
    Route::get('/duplicates', [DuplicatesController::class, 'index']);
    Route::post('/duplicates/merge', [DuplicatesController::class, 'merge']);
    Route::post('/duplicates/dismiss', [DuplicatesController::class, 'dismiss']);

    Route::get('/membership-types', [MembershipTypesController::class, 'index']);
    Route::post('/membership-types', [MembershipTypesController::class, 'store']);
    Route::patch('/membership-types/{type}', [MembershipTypesController::class, 'update']);
    // Own fields of people (0.34).
    Route::get('/places', [PlacesController::class, 'index']); // Postal code ↔ place
    Route::get('/person-fields', [PersonFieldsController::class, 'index']);
    Route::post('/person-fields', [PersonFieldsController::class, 'store']);
    Route::patch('/person-fields/{field}', [PersonFieldsController::class, 'update']);
    Route::delete('/person-fields/{field}', [PersonFieldsController::class, 'destroy']);
    Route::post('/person-fields/{field}/numbers', [PersonFieldsController::class, 'numbers']);
    Route::get('/person-core-fields', [PersonFieldsController::class, 'coreIndex']); // The fixed fields
    Route::patch('/person-core-fields/{key}', [PersonFieldsController::class, 'coreUpdate']);
    Route::get('/person-field-sections', [PersonFieldsController::class, 'sections']);
    Route::post('/person-field-sections', [PersonFieldsController::class, 'storeSection']);
    Route::patch('/person-field-sections/{section}', [PersonFieldsController::class, 'updateSection']);
    Route::delete('/person-field-sections/{section}', [PersonFieldsController::class, 'destroySection']);
    Route::get('/people/{person}/fields', [PersonFieldsController::class, 'values']);
    Route::patch('/people/{person}/fields', [PersonFieldsController::class, 'setValues']);

    Route::get('/events', [EventsController::class, 'index']);
    Route::post('/events', [EventsController::class, 'store']);
    Route::get('/events/{event}', [EventsController::class, 'show']);
    Route::patch('/events/{event}', [EventsController::class, 'update']);
    Route::post('/events/{event}/cancel', [EventsController::class, 'cancel']);
    Route::post('/events/{event}/reinstate', [EventsController::class, 'reinstate']);
    Route::get('/events/{event}/participations', [EventsController::class, 'participations']);
    Route::post('/events/{event}/registrations', [EventsController::class, 'register']);
    Route::post('/events/{event}/participations/change', [EventsController::class, 'changeParticipations']);
    Route::patch('/participations/{participation}', [EventsController::class, 'updateParticipation'])->whereNumber('participation');
    Route::post('/participations/{participation}/reserve-place', [EventsController::class, 'reservePlace'])->whereNumber('participation');
    Route::post('/events/{event}/offers', [EventsController::class, 'offer']);
    Route::post('/events/{event}/reserve-places/release', [EventsController::class, 'releaseReserve']);
    Route::get('/events/{event}/schedule', [EventsController::class, 'schedule']);
    Route::get('/event-series', [EventSeriesController::class, 'index']);
    Route::post('/event-series', [EventSeriesController::class, 'store']);
    Route::patch('/event-series/{series}', [EventSeriesController::class, 'update'])->whereNumber('series');
    Route::delete('/event-series/{series}', [EventSeriesController::class, 'destroy'])->whereNumber('series');
    Route::get('/event-templates', [EventsController::class, 'templates']);
    Route::post('/event-templates', [EventsController::class, 'storeTemplate']);
    Route::patch('/event-templates/{template}', [EventsController::class, 'updateTemplate']);
    Route::delete('/event-templates/{template}', [EventsController::class, 'destroyTemplate']);
    Route::get('/events/{event}/documents', [EventPartsController::class, 'documents']);
    Route::post('/events/{event}/documents', [EventPartsController::class, 'storeDocument']);
    Route::get('/event-documents/{document}/download', [EventPartsController::class, 'downloadDocument'])->whereNumber('document');
    Route::delete('/event-documents/{document}', [EventPartsController::class, 'destroyDocument'])->whereNumber('document');

    Route::get('/events/{event}/divisions', [DivisionsController::class, 'index']);
    Route::post('/events/{event}/divisions', [DivisionsController::class, 'store']);
    Route::delete('/divisions/{division}', [DivisionsController::class, 'destroy'])->whereNumber('division');
    Route::post('/divisions/{division}/propose', [DivisionsController::class, 'propose'])->whereNumber('division');
    Route::put('/divisions/{division}/members/{participation}', [DivisionsController::class, 'move'])->whereNumber(['division', 'participation']);
    Route::post('/divisions/{division}/units', [DivisionsController::class, 'addUnit'])->whereNumber('division');
    Route::patch('/units/{unit}', [DivisionsController::class, 'updateUnit'])->whereNumber('unit');
    Route::delete('/units/{unit}', [DivisionsController::class, 'destroyUnit'])->whereNumber('unit');
    // Recurring dates (0.36).
    Route::get('/recurrences', [RecurrencesController::class, 'index']);
    Route::post('/recurrences', [RecurrencesController::class, 'store']);
    Route::get('/recurrences/{recurrence}', [RecurrencesController::class, 'show'])->whereNumber('recurrence');
    Route::patch('/recurrences/{recurrence}', [RecurrencesController::class, 'update'])->whereNumber('recurrence');
    Route::post('/recurrences/{recurrence}/apply', [RecurrencesController::class, 'apply'])->whereNumber('recurrence');
    Route::delete('/recurrences/{recurrence}', [RecurrencesController::class, 'destroy'])->whereNumber('recurrence');
    // Calendar feeds (0.36).
    Route::get('/calendar', [CalendarController::class, 'addresses']);
    Route::get('/events/{event}/lists', [EventListsController::class, 'index']);
    Route::get('/events/{event}/lists/{key}', [EventListsController::class, 'show']);
    Route::get('/events/{event}/lists/{key}/export', [EventListsController::class, 'export']);
    Route::get('/own-lists', [OwnListsController::class, 'index']);
    Route::post('/own-lists', [OwnListsController::class, 'store']);
    Route::patch('/own-lists/{list}', [OwnListsController::class, 'update']);
    Route::delete('/own-lists/{list}', [OwnListsController::class, 'destroy']);
    Route::get('/events/{event}/folder', [EventListsController::class, 'eventFolder']);
    // 0.49: the event folder of a larger camp in the background, in blocks of 30 participants, joined into one file.
    Route::post('/events/{event}/folder/jobs', [EventListsController::class, 'startEventFolder']);
    Route::get('/event-folder/jobs/{job}', [EventListsController::class, 'eventFolderJob'])->whereNumber('job');
    Route::post('/event-folder/jobs/{job}/continue', [EventListsController::class, 'continueEventFolder'])->whereNumber('job');
    Route::get('/event-folder/jobs/{job}/download', [EventListsController::class, 'downloadEventFolder'])->whereNumber('job');

    // Templates of invoices and letters (read and preview; changed in the editor of the admin interface).
    Route::get('/document-templates', [DocumentTemplatesController::class, 'index']);
    Route::get('/document-templates/{id}', [DocumentTemplatesController::class, 'show'])->whereNumber('id');
    Route::get('/document-templates/{id}/preview', [DocumentTemplatesController::class, 'preview'])->whereNumber('id');

    Route::get('/invoices', [FinanceController::class, 'index']);
    Route::post('/invoices', [FinanceController::class, 'store']);
    Route::post('/invoices/opening', [FinanceController::class, 'takeOver']); // Like "Take over open invoice" in the admin interface
    Route::get('/invoices/{invoice}', [FinanceController::class, 'show'])->whereNumber('invoice');
    Route::get('/invoices/{invoice}/pdf', [FinanceController::class, 'pdf'])->whereNumber('invoice');
    Route::post('/invoices/{invoice}/payments', [FinanceController::class, 'pay'])->whereNumber('invoice');
    Route::post('/invoices/{invoice}/issue', [FinanceController::class, 'issue'])->whereNumber('invoice');
    Route::post('/invoices/{invoice}/send', [FinanceController::class, 'send'])->whereNumber('invoice');
    Route::post('/invoices/{invoice}/cancel', [FinanceController::class, 'cancel'])->whereNumber('invoice');
    Route::get('/payments', [FinanceController::class, 'payments']);
    Route::post('/bank-statements', [BankStatementsController::class, 'store']); // Like "Import bank statement" in the admin interface
    Route::post('/payments/{payment}/assign', [FinanceController::class, 'assignPayment'])->whereNumber('payment');
    Route::post('/payments/{payment}/book-elsewhere', [UnclearPaymentsController::class, 'bookElsewhere'])->whereNumber('payment')->middleware(RequiresAccounting::class);
    Route::post('/payments/{payment}/ignore', [UnclearPaymentsController::class, 'ignore'])->whereNumber('payment'); // Like "Ignore" in the admin interface
    Route::get('/refunds', [FinanceController::class, 'refunds']);
    Route::post('/refunds/{refund}/done', [FinanceController::class, 'refundDone'])->whereNumber('refund');
    Route::post('/refunds/{refund}/keep', [FinanceController::class, 'refundKeep'])->whereNumber('refund');
    Route::get('/invoice-archive', [FinanceController::class, 'archive']);
    // The address book: organisations as suppliers and customers, also without the accounting.
    Route::get('/organisations', [OrganisationsController::class, 'index']);
    Route::post('/organisations', [OrganisationsController::class, 'store']);
    Route::get('/organisations/{organisation}', [OrganisationsController::class, 'show']);
    Route::patch('/organisations/{organisation}', [OrganisationsController::class, 'update']);
    Route::delete('/organisations/{organisation}', [OrganisationsController::class, 'destroy']);
    // Expense claims belong to the accounting (0.33): refused while it is switched off.
    Route::middleware(RequiresAccounting::class.':expenses')->group(function () {
        Route::get('/expense-claims', [ExpensesController::class, 'index']);
        Route::post('/expense-claims', [ExpensesController::class, 'store']);
        Route::post('/expense-claims/pay', [ExpensesController::class, 'pay']);
        Route::post('/expense-claims/change', [ExpensesController::class, 'change']); // Change several
        Route::patch('/expense-claims/{claim}', [ExpensesController::class, 'update'])->whereNumber('claim');
        Route::post('/expense-claims/{claim}/approve', [ExpensesController::class, 'approve'])->whereNumber('claim');
        Route::post('/expense-claims/{claim}/reject', [ExpensesController::class, 'reject'])->whereNumber('claim');
        Route::post('/expense-claims/{claim}/cancel-approval', [ExpensesController::class, 'cancelApproval'])->whereNumber('claim'); // BH4
        Route::post('/expense-claims/{claim}/donate', [ExpensesController::class, 'donate'])->whereNumber('claim');
        Route::post('/expense-claims/{claim}/return', [ExpensesController::class, 'returnPayout'])->whereNumber('claim');
        Route::post('/expense-claims/{claim}/cancel-cash-payout', [ExpensesController::class, 'cancelCashPayout'])->whereNumber('claim'); // BK8
    });

    // Accounting: references by id or exact name, amounts as decimals.
    // While "Use accounting" is off (0.33) every endpoint of the accounting answers 409, the budgets also while "Use budgets" is off (0.39).
    Route::prefix('accounting')->middleware(RequiresAccounting::class)->group(function () {
        Route::get('/accounts', [AccountsController::class, 'index']);
        Route::post('/accounts', [AccountsController::class, 'store']);
        Route::patch('/accounts/{account}', [AccountsController::class, 'update']);
        Route::delete('/accounts/{account}', [AccountsController::class, 'destroy']);
        // The groups of the chart and the opening balance sheet.
        Route::get('/account-groups', [AccountGroupsController::class, 'index']);
        Route::post('/account-groups', [AccountGroupsController::class, 'store']);
        Route::patch('/account-groups/{group}', [AccountGroupsController::class, 'update']);
        Route::delete('/account-groups/{group}', [AccountGroupsController::class, 'destroy']);
        Route::get('/opening-balance', [OpeningBalanceController::class, 'show']);
        Route::put('/opening-balance', [OpeningBalanceController::class, 'update']);
        Route::get('/cost-centers', [CostCentersController::class, 'index'])->middleware(RequiresAccounting::class.':cost_centers');
        Route::post('/cost-centers', [CostCentersController::class, 'store'])->middleware(RequiresAccounting::class.':cost_centers');
        Route::patch('/cost-centers/{center}', [CostCentersController::class, 'update'])->middleware(RequiresAccounting::class.':cost_centers');
        Route::post('/cost-centers/{center}/kind', [CostCentersController::class, 'kind'])->middleware(RequiresAccounting::class.':cost_centers');
        Route::delete('/cost-centers/{center}', [CostCentersController::class, 'destroy'])->middleware(RequiresAccounting::class.':cost_centers');
        Route::get('/funds', [FundsController::class, 'index'])->middleware(RequiresAccounting::class.':funds');
        Route::post('/funds', [FundsController::class, 'store'])->middleware(RequiresAccounting::class.':funds');
        Route::patch('/funds/{fund}', [FundsController::class, 'update'])->middleware(RequiresAccounting::class.':funds');
        Route::post('/funds/{fund}/transfers', [FundsController::class, 'transfer'])->middleware(RequiresAccounting::class.':funds');
        Route::delete('/funds/{fund}', [FundsController::class, 'destroy'])->middleware(RequiresAccounting::class.':funds');
        Route::get('/periods', [PeriodsController::class, 'index']);
        Route::get('/booking-date', [PeriodsController::class, 'bookingDate']);
        Route::post('/periods', [PeriodsController::class, 'store']);
        Route::patch('/periods/{period}', [PeriodsController::class, 'update']);
        Route::get('/periods/{period}/allocation-keys', [PeriodsController::class, 'keys']);
        Route::put('/periods/{period}/allocation-keys/{center}', [PeriodsController::class, 'saveKey']);
        Route::get('/periods/{period}/budgets', [PeriodsController::class, 'budgets'])->middleware(RequiresAccounting::class.':budgets');
        Route::post('/book-documents', [PeriodsController::class, 'bookDocuments']);
        Route::put('/periods/{period}/budgets', [PeriodsController::class, 'saveBudgets'])->middleware(RequiresAccounting::class.':budgets');
        Route::post('/periods/{period}/budgets/copy', [PeriodsController::class, 'copyBudgets'])->middleware(RequiresAccounting::class.':budgets');
        Route::get('/periods/{period}/closing', [PeriodsController::class, 'closing']);
        Route::post('/periods/{period}/close', [PeriodsController::class, 'close']);
        Route::post('/periods/{period}/reopen', [PeriodsController::class, 'reopen']);
        Route::get('/bookings', [BookingsController::class, 'index']);
        Route::post('/bookings', [BookingsController::class, 'store']);
        Route::post('/bookings/simple', [BookingsController::class, 'simple']); // Income or expense without debit and credit
        Route::post('/bookings/change', [BookingsController::class, 'change']); // Change several: cost centre or account afterwards
        Route::get('/bookings/{booking}', [BookingsController::class, 'show'])->whereNumber('booking');
        Route::get('/bookings/{booking}/receipt', [BookingsController::class, 'receipt'])->whereNumber('booking');
        Route::post('/bookings/{booking}/reverse', [BookingsController::class, 'reverse'])->whereNumber('booking');
        Route::get('/reports/{report}', [AccountingReportsController::class, 'show']);
        Route::get('/report-pack', [AccountingReportsController::class, 'pack']);
        Route::get('/journal-export', [AccountingReportsController::class, 'export']);
        Route::get('/supplier-invoices', [SupplierInvoicesController::class, 'index']);
        Route::post('/supplier-invoices', [SupplierInvoicesController::class, 'store']);
        Route::post('/supplier-invoices/pay', [SupplierInvoicesController::class, 'payMany']);
        Route::post('/supplier-invoices/change', [SupplierInvoicesController::class, 'change']); // Change several: the due date
        Route::patch('/supplier-invoices/{invoice}', [SupplierInvoicesController::class, 'update'])->whereNumber('invoice');
        Route::post('/supplier-invoices/{invoice}/payments', [SupplierInvoicesController::class, 'pay'])->whereNumber('invoice');
        Route::post('/supplier-invoices/{invoice}/cancel', [SupplierInvoicesController::class, 'cancel'])->whereNumber('invoice');
        Route::post('/supplier-payments/{payment}/reverse', [SupplierInvoicesController::class, 'reverse'])->whereNumber('payment');
        // What only a balance sheet needs: fixed assets, and amounts that wait for a later period.
        Route::middleware(RequiresAccounting::class.':balance_sheet')->group(function () {
            Route::get('/assets', [FixedAssetsController::class, 'index']);
            Route::post('/assets', [FixedAssetsController::class, 'store']);
            Route::patch('/assets/{asset}', [FixedAssetsController::class, 'update'])->whereNumber('asset');
            Route::delete('/assets/{asset}', [FixedAssetsController::class, 'destroy'])->whereNumber('asset');
            Route::post('/assets/{asset}/dispose', [FixedAssetsController::class, 'dispose'])->whereNumber('asset');
            Route::post('/assets/{asset}/undo-disposal', [FixedAssetsController::class, 'undo'])->whereNumber('asset');
            Route::get('/deferrals', [DeferralsController::class, 'index']);
            Route::post('/deferrals/{event}/hold', [DeferralsController::class, 'hold']);
            Route::post('/deferrals/{event}/write-off', [DeferralsController::class, 'writeOff']);
        });
        Route::get('/outgoing-payments', [OutgoingPaymentsController::class, 'index']);
        Route::post('/outgoing-payments/match', [OutgoingPaymentsController::class, 'rematch']);
        Route::get('/outgoing-payments/not-on-statement', [OutgoingPaymentsController::class, 'unconfirmed']);
        Route::get('/outgoing-payments/{line}/candidates', [OutgoingPaymentsController::class, 'candidates'])->whereNumber('line');
        Route::post('/outgoing-payments/{line}/match', [OutgoingPaymentsController::class, 'match'])->whereNumber('line');
        Route::post('/outgoing-payments/{line}/book', [OutgoingPaymentsController::class, 'book'])->whereNumber('line');
        Route::post('/outgoing-payments/{line}/ignore', [OutgoingPaymentsController::class, 'ignore'])->whereNumber('line');
        Route::post('/outgoing-payments/{line}/reset', [OutgoingPaymentsController::class, 'reset'])->whereNumber('line');
    });

    Route::get('/automations', [AutomationsController::class, 'index']);
    Route::post('/automations', [AutomationsController::class, 'store']);
    Route::get('/automations/{automation}', [AutomationsController::class, 'show']);
    Route::patch('/automations/{automation}', [AutomationsController::class, 'update']);
    Route::delete('/automations/{automation}', [AutomationsController::class, 'destroy']);
    Route::post('/automations/{automation}/preview', [AutomationsController::class, 'preview']);
    Route::post('/automations/{automation}/run', [AutomationsController::class, 'run']);
    Route::post('/automations/{automation}/left-out/propose-again', [AutomationsController::class, 'proposeLeftOutAgain']);
    Route::get('/automation-runs', [AutomationsController::class, 'runs']);
    Route::get('/automation-runs/{run}', [AutomationsController::class, 'showRun'])->whereNumber('run');
    Route::post('/automation-runs/{run}/decision', [AutomationsController::class, 'decide'])->whereNumber('run');

    Route::get('/imports', [ImportsController::class, 'index']);
    Route::post('/imports/people/preview', [ImportsController::class, 'preview']);
    Route::post('/imports/people/families', [ImportsController::class, 'families']);
    Route::post('/imports/people', [ImportsController::class, 'store']);
    Route::post('/imports/{batch}/continue', [ImportsController::class, 'continue'])->whereNumber('batch');
    Route::post('/imports/{batch}/rollback', [ImportsController::class, 'rollback'])->whereNumber('batch');
    Route::get('/imports/{batch}/people', [ImportsController::class, 'people'])->whereNumber('batch');

    Route::get('/groups', [GroupsController::class, 'index']);
    Route::post('/groups', [GroupsController::class, 'store']);
    Route::get('/groups/{group}', [GroupsController::class, 'show'])->whereNumber('group');
    Route::patch('/groups/{group}', [GroupsController::class, 'update'])->whereNumber('group');
    Route::delete('/groups/{group}', [GroupsController::class, 'destroy'])->whereNumber('group');
    Route::post('/groups/{group}/members', [GroupsController::class, 'addMember'])->whereNumber('group');
    Route::delete('/groups/{group}/members/{person}', [GroupsController::class, 'removeMember'])->whereNumber('group');

    Route::get('/forms', [FormsController::class, 'index']);
    Route::get('/forms/{form}/definition', [FormsController::class, 'definition']);
    Route::put('/forms/{form}/definition', [FormsController::class, 'saveDefinition']);
    Route::get('/people/{person}/forms', [FormsController::class, 'status']);
    Route::get('/people/{person}/forms/{form}', [FormsController::class, 'show']);
    Route::patch('/people/{person}/forms/{form}', [FormsController::class, 'update']);

    Route::get('/mail-templates', [MailController::class, 'templates']);
    Route::post('/mail-templates', [MailController::class, 'createTemplate']);
    Route::get('/mail-templates/{template}', [MailController::class, 'template']);
    Route::patch('/mail-templates/{template}', [MailController::class, 'updateTemplate']);
    Route::post('/mail-templates/{template}/preview', [MailController::class, 'preview']);
    Route::get('/mail-templates/{template}/versions', [MailLogController::class, 'versions']);
    Route::post('/mail-templates/{template}/versions/{version}/restore', [MailLogController::class, 'restoreVersion'])->whereNumber('version');
    Route::get('/mailings', [MailController::class, 'mailings']);
    Route::post('/mailings', [MailController::class, 'createMailing']);
    Route::get('/mailings/{mailing}', [MailController::class, 'mailing'])->whereNumber('mailing');
    Route::patch('/mailings/{mailing}', [MailController::class, 'updateMailing'])->whereNumber('mailing');
    Route::delete('/mailings/{mailing}', [MailController::class, 'destroyMailing'])->whereNumber('mailing');
    Route::post('/mailings/{mailing}/files', [MailController::class, 'attachFile'])->whereNumber('mailing');
    Route::delete('/mailings/{mailing}/files/{file}', [MailController::class, 'detachFile'])->whereNumber('mailing')->where('file', '[A-Za-z0-9._-]+');
    Route::post('/mailings/{mailing}/prepare', [MailController::class, 'prepareMailing'])->whereNumber('mailing');
    Route::post('/mailings/{mailing}/release', [MailController::class, 'releaseMailing'])->whereNumber('mailing');
    Route::get('/outgoing-mails', [MailLogController::class, 'outgoing']);
    // What a token "Send mails only after approval" would send.
    Route::get('/held-mails', [HeldMailsController::class, 'index']);
    Route::post('/held-mails/{mail}/approve', [HeldMailsController::class, 'approve'])->whereNumber('mail');
    Route::post('/held-mails/{mail}/discard', [HeldMailsController::class, 'discard'])->whereNumber('mail');
    // Letters for people without e-mail: the print queue and address labels; refused while "Use letters by post" is off.
    Route::middleware(RequiresLetters::class)->group(function () {
        Route::get('/letters', [LettersController::class, 'index']);
        Route::get('/letters/pdf', [LettersController::class, 'pdf']);
        // 0.46: more than 40 letters in the background, in blocks of 40, joined into one file.
        Route::post('/letters/jobs', [LettersController::class, 'startJob']);
        Route::get('/letters/jobs/{job}', [LettersController::class, 'job'])->whereNumber('job');
        Route::post('/letters/jobs/{job}/continue', [LettersController::class, 'continueJob'])->whereNumber('job');
        Route::get('/letters/jobs/{job}/download', [LettersController::class, 'downloadJob'])->whereNumber('job');
        // 0.46.1: marking the letters of the file is a call of its own, never the download.
        Route::post('/letters/jobs/{job}/printed', [LettersController::class, 'markJobPrinted'])->whereNumber('job');
        Route::post('/letters/printed', [LettersController::class, 'printed']);
        Route::get('/labels', [LettersController::class, 'labels']);
    });
    Route::get('/bad-addresses', [MailLogController::class, 'badAddresses']);
    Route::post('/bad-addresses/{address}/clear', [MailLogController::class, 'clearBadAddress'])->whereNumber('address');
    // Who sends: read only. The sender is part of the mail account, which only administrators change in the interface.
    Route::get('/mail-sender', [MailLogController::class, 'sender']);
    Route::post('/mail-sender/check', [MailLogController::class, 'checkSending']);

    Route::get('/public-forms', [PublicFormsController::class, 'index']);
    Route::get('/public-submissions', [PublicFormsController::class, 'submissions']);
    Route::post('/public-submissions/{submission}/accept', [PublicFormsController::class, 'accept'])->whereNumber('submission');
    Route::post('/public-submissions/{submission}/reject', [PublicFormsController::class, 'reject'])->whereNumber('submission');

    Route::get('/consents', [PrivacyController::class, 'consents']);
    Route::get('/deletion-requests', [PrivacyController::class, 'deletionRequests']);
    Route::get('/people/{person}/export', [PrivacyController::class, 'export']);
    Route::post('/people/{person}/anonymise', [PrivacyController::class, 'anonymise']);

    Route::get('/statistics', [ReportsController::class, 'statistics']);
    Route::get('/statistics/age-groups', [ReportsController::class, 'ageGroups']);
    Route::get('/dashboard', [ReportsController::class, 'dashboard']);
    Route::get('/dashboard/layout', [DashboardLayoutController::class, 'show']);
    Route::put('/dashboard/layout/{area}', [DashboardLayoutController::class, 'update']);

    // While "Use webhooks" is off: 409 and no MCP tools.
    Route::middleware(RequiresWebhooks::class)->group(function () {
        Route::get('/webhooks', [WebhooksController::class, 'index']);
        Route::post('/webhooks', [WebhooksController::class, 'store']);
        Route::patch('/webhooks/{webhook}', [WebhooksController::class, 'update'])->whereNumber('webhook');
        Route::post('/webhooks/{webhook}/secret', [WebhooksController::class, 'newSecret'])->whereNumber('webhook');
        Route::delete('/webhooks/{webhook}', [WebhooksController::class, 'destroy'])->whereNumber('webhook');
    });

    Route::get('/settings', [SettingsController::class, 'index']);
    Route::patch('/settings', [SettingsController::class, 'update']);

    Route::get('/audit', [AuditController::class, 'index']);
    Route::get('/system/updates', [UpdateHistoryController::class, 'index']);
});
