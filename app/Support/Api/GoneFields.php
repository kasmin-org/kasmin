<?php

namespace App\Support\Api;

use App\Http\Controllers\Api\AccountingReportsController;
use App\Http\Controllers\Api\AccountsController;
use App\Http\Controllers\Api\CostCentersController;
use App\Http\Controllers\Api\EventsController;
use App\Http\Controllers\Api\EventSeriesController;
use App\Http\Controllers\Api\ExpensesController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\FormsController;
use App\Http\Controllers\Api\FundsController;
use App\Http\Controllers\Api\MailController;
use App\Http\Controllers\Api\MembershipTypesController;
use App\Http\Controllers\Api\OutgoingPaymentsController;
use App\Http\Controllers\Api\PeopleController;
use App\Http\Controllers\Api\PeriodsController;
use App\Http\Controllers\Api\PersonFieldsController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SupplierInvoicesController;
use Illuminate\Support\Str;

/**
 * The fields the admin interface no longer has or calls by another name, in one list: a request to REST (and so to MCP, which calls REST) that still
 * sends one is refused with 422 and the field is named as no longer supported, with what to do instead – never ignored, so
 * that an older script does not silently get something else than it asked for (a full price instead of a role discount, a
 * binding registration, another cost centre). The middleware RefuseGoneFields checks every request of the v1 API against it.
 *
 * Each endpoint (controller and method) lists the paths of its fields; "*" stands for every entry of a list
 * (roles.*.role_discount). A field is gone whatever its value. Answers never contain a field of this list (a test checks it).
 */
final class GoneFields
{
    /**
     * Endpoint => path of the field => what to do instead.
     *
     * @return array<string, array<string, string>>
     */
    public static function all(): array
    {
        $event = [
            'safety_confirm_days' => 'use forms_confirm_days',
            'registration_binding' => 'every registration is binding; a role sends new registrations to the waitlist with waitlist_first',
            'reminder_days_before' => 'the setting invoice_reminder_days_before of the invoices applies',
            'announce_at' => 'set the status announced by hand',
            'map_url' => 'the place is the address of the event',
            'meeting_point' => 'write it into the description or the mail',
            'return_point' => 'write it into the description or the mail',
            'waitlist_order' => 'one order for every waitlist: priority first, then the date of the registration',
            'reserve_reminder_on' => 'there is no reminder of reserve places',
            'reserve_auto_release' => 'there is no automatic release of reserve places',
            'roles.*.role_discount' => 'give the role its lower price (price)',
            'roles.*.counts_as_sibling' => 'everybody legal guardians register counts for the sibling discount',
            'roles.*.sibling_order' => 'the oldest child is always the first for the sibling discount',
            'installments.*.cost_center' => 'the cost centre of the event applies (cost_center)',
            'installments.*.paid_add_group' => 'an own automation adds to a group when the status changes',
            'installments.*.paid_remove_group' => 'an own automation removes from a group when the status changes',
        ];
        $personField = [
            'applies_to' => 'a custom field is for everybody; use a form for chosen groups',
            'groups' => 'a custom field is for everybody; use a form for chosen groups',
            'unique' => 'only an automatic number (type auto_number) is unique',
            'reminder_days' => 'Kasmin reminds nobody of expiring dates; a filter or a group with a date rule finds them',
            'edit_area' => 'view_area decides who sees and edits the field',
        ];
        $person = ['locale' => 'Kasmin writes in the language of the installation', 'phone' => 'use mobile, the one mobile number of a person'];
        $mailTemplate = ['text' => 'the plain text is made from html'];
        $mailing = ['combine' => 'groups and an event always add up; filter the people and write to them (people) for fewer'];
        $costCenter = ['sort' => 'cost centres are listed by name', 'active_periods' => 'use active'];

        return [
            EventsController::class.'@store' => $event,
            EventsController::class.'@update' => $event,
            EventsController::class.'@storeTemplate' => $event,
            EventsController::class.'@updateTemplate' => $event,
            EventsController::class.'@updateParticipation' => ['travel' => 'use bus (true or false)', 'skip_reason' => 'nobody is skipped on a waitlist; give priority (priority, priority_reason) or cancel'],
            EventsController::class.'@offer' => ['person' => 'use people, a list'],
            EventSeriesController::class.'@update' => ['confirm' => 'a change of a series is saved without confirmation'],
            PeopleController::class.'@store' => $person + ['guardian1_phone' => 'use guardian1_mobile', 'guardian2_phone' => 'use guardian2_mobile'],
            PeopleController::class.'@update' => $person,
            MembershipTypesController::class.'@store' => ['validity' => 'a role of an event gives a membership for its duration (event_membership_type)'],
            MembershipTypesController::class.'@update' => ['validity' => 'a role of an event gives a membership for its duration (event_membership_type)'],
            PersonFieldsController::class.'@store' => $personField,
            PersonFieldsController::class.'@update' => $personField,
            FormsController::class.'@saveDefinition' => [
                'applies_until_age' => 'use max_age, which includes the age itself',
                'min_age' => 'a form has only a maximum age (max_age)',
                'send_reminders' => 'reminders go for every form that is asked for for events; set track_missing to false for none',
                'mail_templates' => 'a form sends no mail after it is filled in',
                'fields.*.carry_over' => 'every answer is prefilled again',
                'fields.*.scope' => 'a question of an event stands at each child',
                'fields.*.sensitivity' => 'set confidential to true so that the field stays confidential',
                'fields.*.list_use' => 'choose the question as a column of a list',
            ],
            MailController::class.'@createTemplate' => $mailTemplate,
            MailController::class.'@updateTemplate' => $mailTemplate,
            MailController::class.'@preview' => $mailTemplate,
            MailController::class.'@createMailing' => $mailing,
            MailController::class.'@updateMailing' => $mailing,
            SettingsController::class.'@update' => ['use_account_numbers' => 'an account shows its number whenever it has one'],
            FinanceController::class.'@store' => ['lines.*.discount_kind' => 'there is only the sibling discount (discount, discount_label)'],
            ExpensesController::class.'@pay' => ['per_person' => 'a SEPA file has always one transfer per person'],
            SupplierInvoicesController::class.'@payMany' => ['per_supplier' => 'there is always one transfer per invoice'],
            PeriodsController::class.'@copyBudgets' => ['confirm_overwrite' => 'only a period without a budget is filled; change a budget with PUT …/budgets'],
            FundsController::class.'@store' => ['account' => 'a fund has no account of its own'],
            FundsController::class.'@update' => ['account' => 'a fund has no account of its own'],
            AccountsController::class.'@store' => ['default_cost_center' => 'the standard cost centre applies'],
            AccountsController::class.'@update' => ['default_cost_center' => 'the standard cost centre applies'],
            CostCentersController::class.'@store' => $costCenter,
            CostCentersController::class.'@update' => $costCenter,
            CostCentersController::class.'@destroy' => ['delete_bookings' => 'move what names it to another cost centre (move_to)', 'confirm_count' => 'move what names it to another cost centre (move_to)'],
            AccountingReportsController::class.'@show' => ['part' => 'the journal comes whole as xlsx or csv'],
            OutgoingPaymentsController::class.'@book' => ['person' => 'the difference goes on Other receivables until it comes back'],
        ];
    }

    /**
     * The gone fields of an endpoint ("App\Http\Controllers\Api\EventsController@store").
     *
     * @return array<string, string> path => what to do instead
     */
    public static function of(string $action): array
    {
        return self::all()[$action] ?? [];
    }

    /**
     * The gone fields the input contains, each with its message: "roles.0.role_discount" => ["role_discount is no longer supported: …"].
     *
     * @param  array<mixed>  $input
     * @param  array<string, string>  $paths  path => what to do instead
     * @return array<string, list<string>>
     */
    public static function find(array $input, array $paths): array
    {
        $errors = [];
        foreach ($paths as $path => $instead) {
            $field = Str::afterLast($path, '.');
            foreach (self::matches($input, explode('.', $path), []) as $found) {
                $errors[$found] = [self::message($field, $instead)];
            }
        }

        return $errors;
    }

    public static function message(string $field, string $instead): string
    {
        return "{$field} is no longer supported: {$instead}.";
    }

    /**
     * The places of a path in the input, "*" for every entry of a list.
     *
     * @param  list<string>  $segments
     * @param  list<string>  $at  the keys walked so far
     * @return list<string>
     */
    private static function matches(mixed $value, array $segments, array $at): array
    {
        if ($segments === []) {
            return [implode('.', $at)];
        }
        if (! is_array($value)) {
            return [];
        }
        $head = array_shift($segments);
        if ($head !== '*') {
            return array_key_exists($head, $value) ? self::matches($value[$head], $segments, [...$at, $head]) : [];
        }
        $found = [];
        foreach ($value as $key => $entry) {
            $found = [...$found, ...self::matches($entry, $segments, [...$at, (string) $key])];
        }

        return $found;
    }
}
