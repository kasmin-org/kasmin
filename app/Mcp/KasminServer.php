<?php

namespace App\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * MCP endpoint for AI assistants, on top of the REST API v1 with the same token and scopes. The tools only pass the
 * call on: every check sits in the REST API and depends on the token, so REST and MCP decide alike (parity).
 */
#[Name('Kasmin')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
Kasmin manages the members, legal guardians and children, events, waitlists, invoices and automations of a club or another organisation.
Areas of the tools: people with contact data, address, the one legal guardian of a child (who also pays; the other legal guardian is an emergency contact), emergency contacts, memberships, custom fields (e.g. member number), roles, duplicates and groups; events with series, templates, recurring dates, organisers, participants, offers and reserve places, divisions (groups, rooms, duties), lists, statistics and the dashboard; invoices, payments, refunds and the invoice archive; the accounting (accounts, cost centres, funds, periods with allocation keys and closing, bookings, reports); expense claims of team members; the address book of organisations (suppliers and customers) and supplier invoices; fixed assets and their depreciation; deposits for later events (deferrals); the outgoing lines of the bank statements, matched with the payouts; automations and approvals; imports; forms and public forms; mail templates, mailings, the mail log and the letters to print for people without e-mail; privacy (consents, data export, anonymising); settings and webhooks; the audit log. You only see the tools the token allows and the functions that are switched on (whoami lists them); after update_settings reload the list of the tools.
Rules:
- Use the wording "legal guardians", never "parents", and gender-neutral wording. Address everybody formally (German: "Sie"), also children, unless the mail templates of the organisation use another form of address.
- Personal data: request only what the task needs. Health data are only available with the switch "Health data" of the token and while the organisation allows AI processing of all data.
- Changes with effect on many people (imports, automation runs, mails, invoices) follow: dry run or preview → show the result to the human → act only after their approval. Never decide approvals on your own; pass on the human's decision.
- Automations: show the human every change before update_automation. Never weaken an approval (mode) on your own; without the permission approvals:decide these changes are refused.
- Accounting: bookings are never deleted, only reversed - show the lines to the human before create_simple_booking or create_booking. Changing several at once (change_bookings: only the cost centre or an account of income and expense lines, with a reason kept at every booking; change_expense_claims, change_supplier_invoices): call it with dry_run true, show the human what changes and what not, then call it again only after their approval. close_period only after the human has seen close_period_preview; reopen_period needs the explicit confirmation parameter confirm, and delete_cost_center with bookings needs move_to (the cost centre that takes them over): set them only after the human has approved what the refusal or the list shows.
- Deleting and things that cannot be undone (merge_duplicates, anonymise_person, cancel_invoice, issue_invoice, reverse_booking, approve_expense_claim, pay_expense_claims, return_expense_payout, ignore_payment, create_supplier_invoice, pay_supplier_invoice(s), cancel_supplier_invoice, reverse_supplier_payment, write_off_deferrals, delete_event_series, cancel_event, create_fixed_asset, dispose_fixed_asset, book_outgoing_payment, delete_… tools) and everything that sends mails to families (offer_places, release_reserve_places, send_invoice, update_participation with cancelled, accept_public_submission): show the human exactly what will happen and act only after their approval. anonymise_person: always with preview first.
- Roles give rights: assign_role and remove_role only on the explicit wish of the human; they need the permission approvals:decide, and the role administrator is never available.
- Every person with a confirmed e-mail address may log in (get_login says why not). lock_login and unlock_login are an emergency action of administrators: only on the explicit wish of the human, with a reason; they need the permission approvals:decide.
- Money goes where an IBAN says: giving an organisation (supplier) an IBAN or another one needs the permission approvals:decide, and only on the explicit wish of the human. Releasing money (approve_expense_claim, cancel_expense_claim_approval, pay_expense_claims, cancel_cash_payout, pay_supplier_invoice(s), book_outgoing_payment as a payout or supplier payment), marking a refund as done (mark_refund_done, book_outgoing_payment as refund), booking money paid too much (book_outgoing_payment as overpaid) and booking deposits into the result (write_off_deferrals, cancel_event with deposits_into_result) need the permission approvals:decide and only happen on the decision of a human; these tools record what a human has paid. A SEPA file (sepa, or way sepa of pay_expense_claims) needs the permission finance:sepa and only on the explicit wish of the human.
- Files (documents of an event, the PDF of an invoice, lists as PDF, XLSX or CSV, receipts, letters and labels, the event folder) come as an embedded resource with the same rights as REST, up to 8 MB (larger ones via REST). A file goes to the provider of the assistant with everything in it (names, addresses, health data in the event folder and in confidential lists): download one only when the human asks for the file; the data themselves are in the tools that read. Files cannot be uploaded here; webhooks are created in the admin interface.
- Imports: import_preview first, review errors and family suggestions with the human, then import_people with a stable source name and source_id per row (a long import answers status "running": continue_import until it is "imported"); rollback_import if something went wrong. A fee paid in the old system is the column fee_paid_until (a year); invoices still open there come afterwards with take_over_invoice (the payer by source and source_id), after the human has seen the list.
TXT)]
class KasminServer extends Server
{
    /** The list of the tools in pages of 50 (the most the package gives) and not of 15: an assistant is ready after six requests instead of twenty. */
    public int $defaultPaginationLength = 50;

    protected array $tools = [
        Tools\WhoAmI::class,
        // People, legal guardians, memberships, roles
        Tools\SearchPeople::class, Tools\GetPerson::class, Tools\CreatePerson::class, Tools\UpdatePerson::class, Tools\ChangePeople::class,
        Tools\ListGuardians::class, Tools\AddGuardian::class, Tools\EndGuardianship::class,
        Tools\ChangeGuardian::class, Tools\GetEmergencyContacts::class, Tools\SaveEmergencyContacts::class,
        Tools\ListMembershipTypes::class, Tools\CreateMembershipType::class, Tools\UpdateMembershipType::class,
        Tools\ListPersonFields::class, Tools\CreatePersonField::class, Tools\UpdatePersonField::class, Tools\DeletePersonField::class, Tools\AssignPersonNumbers::class,
        Tools\GetPersonFieldValues::class, Tools\SetPersonFieldValues::class,
        Tools\ListPersonCoreFields::class, Tools\UpdatePersonCoreField::class, Tools\FindPlaces::class, Tools\ListPersonFieldSections::class, Tools\CreatePersonFieldSection::class, Tools\UpdatePersonFieldSection::class, Tools\DeletePersonFieldSection::class,
        Tools\ListMemberships::class, Tools\AddMembership::class, Tools\UpdateMembership::class,
        Tools\DeleteMembership::class, Tools\EndMemberships::class, // memberships in bulk (0.34)
        Tools\GetNewsletter::class, Tools\UpdateNewsletter::class, Tools\ListNewsletterSubscribers::class, Tools\GetPersonNewsletter::class, Tools\SetPersonNewsletter::class, // newsletter (0.34)
        Tools\ListRoles::class, Tools\ListPersonRoles::class, Tools\AssignRole::class, Tools\RemoveRole::class,
        Tools\GetLogin::class, Tools\LockLogin::class, Tools\UnlockLogin::class,
        Tools\ListDuplicates::class, Tools\MergeDuplicates::class, Tools\DismissDuplicate::class,
        Tools\ListGroups::class, Tools\GetGroup::class, Tools\CreateGroup::class, Tools\UpdateGroup::class, Tools\DeleteGroup::class, Tools\AddGroupMember::class, Tools\RemoveGroupMember::class,
        // Events
        Tools\ListEvents::class, Tools\GetEvent::class, Tools\CreateEvent::class, Tools\UpdateEvent::class, Tools\CancelEvent::class, Tools\ReinstateEvent::class, Tools\GetEventSchedule::class,
        Tools\ListEventSeries::class, Tools\CreateEventSeries::class, Tools\UpdateEventSeries::class, Tools\DeleteEventSeries::class,
        Tools\ListRecurrences::class, Tools\GetRecurrence::class, Tools\CreateRecurrence::class, Tools\UpdateRecurrence::class, Tools\ApplyToRecurrence::class, Tools\DeleteRecurrence::class, // recurring dates (0.36)
        Tools\GetCalendarAddresses::class, // calendar feeds (0.36)
        Tools\ListEventTemplates::class, Tools\CreateEventTemplate::class, Tools\UpdateEventTemplate::class, Tools\DeleteEventTemplate::class,
        Tools\ListEventDocuments::class, Tools\DownloadEventDocument::class, Tools\DeleteEventDocument::class,
        Tools\ListParticipants::class, Tools\RegisterParticipant::class, Tools\UpdateParticipation::class, Tools\ChangeParticipations::class,
        Tools\OfferPlaces::class, Tools\AssignReservePlace::class, Tools\ReleaseReservePlaces::class,
        Tools\ListDivisions::class, Tools\CreateDivision::class, Tools\DeleteDivision::class, Tools\ProposeDivision::class, Tools\MoveDivisionMember::class,
        Tools\AddDivisionUnit::class, Tools\UpdateDivisionUnit::class, Tools\DeleteDivisionUnit::class,
        Tools\ListOwnLists::class, Tools\CreateOwnList::class, Tools\UpdateOwnList::class, Tools\DeleteOwnList::class, // how own lists are made up
        Tools\ListEventLists::class, Tools\GetEventList::class, Tools\ExportEventList::class, Tools\GetStatistics::class, Tools\GetAgeGroupMembers::class, Tools\GetDashboard::class, Tools\GetDashboardLayout::class, Tools\UpdateDashboardLayout::class,
        Tools\DownloadEventFolder::class, Tools\StartEventFolderJob::class, Tools\GetEventFolderJob::class, Tools\ContinueEventFolderJob::class, Tools\DownloadEventFolderJob::class, // 0.49: event folder in the background; the files over MCP
        // Finance
        Tools\ListInvoices::class, Tools\GetInvoice::class, Tools\DownloadInvoicePdf::class, Tools\ListDocumentTemplates::class, Tools\GetDocumentTemplate::class, Tools\PreviewDocumentTemplate::class, Tools\CreateInvoice::class, Tools\TakeOverInvoice::class, Tools\RecordPayment::class, Tools\IssueInvoice::class, Tools\SendInvoice::class, Tools\CancelInvoice::class,
        Tools\ListPayments::class, Tools\AssignPayment::class, Tools\BookPaymentElsewhere::class, Tools\IgnorePayment::class, Tools\ListRefunds::class, Tools\MarkRefundDone::class, Tools\KeepRefundAsCredit::class, Tools\ListArchivedInvoices::class,
        // Accounting
        Tools\ListAccounts::class, Tools\CreateAccount::class, Tools\UpdateAccount::class, Tools\DeleteAccount::class,
        Tools\ListAccountGroups::class, Tools\CreateAccountGroup::class, Tools\UpdateAccountGroup::class, Tools\DeleteAccountGroup::class,
        Tools\GetOpeningBalance::class, Tools\SetOpeningBalance::class,
        Tools\ListCostCenters::class, Tools\CreateCostCenter::class, Tools\UpdateCostCenter::class, Tools\ChangeCostCenterKind::class,
        Tools\DeleteCostCenter::class,
        Tools\ListFunds::class, Tools\CreateFund::class, Tools\UpdateFund::class, Tools\TransferBetweenFunds::class, Tools\DeleteFund::class,
        Tools\ListPeriods::class, Tools\CheckBookingDate::class, Tools\CreatePeriod::class, Tools\UpdatePeriod::class, Tools\GetAllocationKeys::class, Tools\SaveAllocationKey::class, Tools\GetBudgets::class, Tools\SaveBudgets::class, Tools\CopyBudgets::class, Tools\BookDocuments::class,
        Tools\ClosePeriodPreview::class, Tools\ClosePeriod::class, Tools\ReopenPeriod::class,
        Tools\ListBookings::class, Tools\GetBooking::class, Tools\DownloadReceipt::class, Tools\CreateBooking::class, Tools\ReverseBooking::class, Tools\GetReport::class, Tools\GetReportPack::class, Tools\ExportJournal::class,
        Tools\CreateSimpleBooking::class, Tools\ChangeBookings::class, Tools\UpdateExpenseClaim::class, Tools\ChangeExpenseClaims::class, Tools\UpdateSupplierInvoice::class, Tools\ChangeSupplierInvoices::class, // simple booking, change several
        Tools\ListExpenseClaims::class, Tools\CreateExpenseClaim::class, Tools\ApproveExpenseClaim::class, Tools\CancelExpenseClaimApproval::class, Tools\RejectExpenseClaim::class, Tools\DonateExpenseClaim::class, Tools\PayExpenseClaims::class, Tools\ReturnExpensePayout::class, Tools\CancelCashPayout::class,
        Tools\ListOrganisations::class, Tools\GetOrganisation::class, Tools\CreateOrganisation::class, Tools\UpdateOrganisation::class, Tools\DeleteOrganisation::class,
        Tools\ListSupplierInvoices::class, Tools\CreateSupplierInvoice::class, Tools\PaySupplierInvoice::class, Tools\PaySupplierInvoices::class,
        Tools\CancelSupplierInvoice::class, Tools\ReverseSupplierPayment::class,
        Tools\ListFixedAssets::class, Tools\CreateFixedAsset::class, Tools\UpdateFixedAsset::class, Tools\DeleteFixedAsset::class, Tools\DisposeFixedAsset::class, Tools\UndoAssetDisposal::class,
        Tools\ListDeferrals::class, Tools\HoldDeferrals::class, Tools\WriteOffDeferrals::class,
        Tools\ImportBankStatement::class, Tools\ListOutgoingPayments::class, Tools\ListOutgoingPaymentCandidates::class, Tools\ListPayoutsNotOnStatement::class, Tools\MatchOutgoingPayment::class,
        Tools\BookOutgoingPayment::class, Tools\IgnoreOutgoingPayment::class, Tools\ResetOutgoingPayment::class, Tools\RematchOutgoingPayments::class,
        // Automations and approvals
        Tools\ListAutomations::class, Tools\GetAutomation::class, Tools\CreateAutomation::class, Tools\UpdateAutomation::class, Tools\DeleteAutomation::class, Tools\ProposeLeftOutAgain::class,
        Tools\PreviewAutomation::class, Tools\RequestAutomationRun::class, Tools\ListApprovals::class, Tools\GetAutomationRun::class, Tools\DecideApproval::class,
        // Imports
        Tools\ImportPreview::class, Tools\SuggestImportFamilies::class, Tools\ImportPeople::class, Tools\ContinueImport::class, Tools\ListImports::class, Tools\ListImportPeople::class, Tools\RollbackImport::class,
        // Forms and public forms
        Tools\ListForms::class, Tools\GetFormDefinition::class, Tools\SaveFormDefinition::class, Tools\GetPersonForms::class, Tools\GetPersonForm::class, Tools\UpdatePersonForm::class,
        Tools\ListPublicForms::class, Tools\ListPublicSubmissions::class, Tools\AcceptPublicSubmission::class, Tools\RejectPublicSubmission::class,
        // Mail
        Tools\ListMailTemplates::class, Tools\GetMailTemplate::class, Tools\CreateMailTemplate::class, Tools\UpdateMailTemplate::class, Tools\PreviewMailTemplate::class,
        Tools\ListMailTemplateVersions::class, Tools\RestoreMailTemplateVersion::class,
        Tools\ListMailings::class, Tools\GetMailing::class, Tools\CreateMailing::class, Tools\UpdateMailing::class, Tools\DeleteMailing::class, Tools\AddMailingFile::class, Tools\RemoveMailingFile::class, Tools\PrepareMailing::class, Tools\RequestMailingRelease::class,
        Tools\ListOutgoingMails::class, Tools\ListHeldMails::class, Tools\ApproveHeldMail::class, Tools\DiscardHeldMail::class, Tools\ListBadAddresses::class, Tools\ClearBadAddress::class, Tools\ListLetters::class, Tools\DownloadLettersPart::class, Tools\DownloadLabels::class, Tools\MarkLettersPrinted::class,
        Tools\StartLettersPdf::class, Tools\GetLettersPdf::class, Tools\ContinueLettersPdf::class, Tools\DownloadLettersPdf::class, // 0.46: letters PDF in the background
        Tools\MarkLettersPdfPrinted::class, // 0.46.1: marking the letters of the file, not the download
        Tools\GetMailSender::class,
        Tools\CheckMailSending::class,
        // Privacy, settings, webhooks, audit log
        Tools\ListConsents::class, Tools\ListDeletionRequests::class, Tools\ListUpdateHistory::class, Tools\ExportPersonData::class, Tools\AnonymisePerson::class,
        Tools\GetSettings::class, Tools\UpdateSettings::class, Tools\ListWebhooks::class, Tools\UpdateWebhook::class, Tools\DeleteWebhook::class,
        Tools\ReadAuditLog::class,
    ];
}
