<?php

namespace App\Support\Audit;

use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * The categories of the audit log (Q6): every entry has exactly one, derived from its action when it is written and
 * stored with it. The permission "Audit log" of a role counts for all categories or for the ones chosen; entries of other
 * categories are not shown – in the admin interface, its exports and REST/MCP.
 *
 * Everything about the categories is in this class, so that the list is easy to change: the keys in their order, which
 * category an action has (exact actions first, then the part before the first dot, then the model of the automatic
 * entries "Model.created/updated/deleted"), and the two refinements below. A test makes sure that every action written
 * anywhere in the code has a category here. An action that is unknown (e.g. of an older version) counts as "system".
 */
final class AuditCategories
{
    /** The categories in their order (shown 1–10). */
    public const array CATEGORIES = ['security', 'people', 'events', 'forms', 'safety', 'finance', 'mail', 'automations', 'privacy', 'system'];

    /** Category of an action that is not known. */
    public const string FALLBACK = 'system';

    /** Exact actions; they win over the prefixes. */
    private const array ACTIONS = [
        'logout' => 'security',
        'system.key_downloaded' => 'security', 'system.key_shown' => 'security',
        // Reading and changing safety data: the views of forms and lists are only logged for those with confidential data.
        'form.viewed' => 'safety', 'list.viewed' => 'safety', 'camp_folder.exported' => 'safety',
        'person.emergency_contacts_changed' => 'safety', 'person.emergency_contacts_viewed' => 'safety', 'person.emergency_order' => 'safety',
    ];

    /** The part of the action before the first dot. */
    private const array PREFIXES = [
        'login' => 'security', 'two_factor' => 'security', 'reconfirm' => 'security', 'api' => 'security', 'address' => 'security',
        'child_login' => 'security', 'role' => 'security', 'portal' => 'security', 'calendar' => 'security',
        'person' => 'people', 'guardian' => 'people', 'guardianship' => 'people', 'group' => 'people', 'membership' => 'people',
        'import' => 'people', 'payer' => 'people',
        'event' => 'events', 'participation' => 'events', 'registration' => 'events', 'waitlist' => 'events', 'list' => 'events', 'statistics' => 'events',
        'form' => 'forms', 'public_form' => 'forms',
        'safety_sheet' => 'safety',
        'accounting' => 'finance', 'bank_line' => 'finance', 'cost_center' => 'finance', 'deferral' => 'finance', 'expense_claim' => 'finance',
        'expense_claims' => 'finance', 'fixed_asset' => 'finance', 'invoice' => 'finance', 'invoice_archive' => 'finance', 'journal' => 'finance',
        'payment' => 'finance', 'period' => 'finance', 'refund' => 'finance', 'supplier_invoice' => 'finance', 'supplier_invoices' => 'finance',
        'supplier_payment' => 'finance',
        'mail' => 'mail', 'newsletter' => 'mail', 'letters' => 'mail', 'labels' => 'people',
        'automation' => 'automations',
        'privacy' => 'privacy',
        'settings' => 'system', 'system' => 'system', 'backup' => 'system', 'config' => 'system', 'table' => 'system',
    ];

    /** Models whose changes are logged by themselves (Auditable: "Invoice.created", "Invoice.updated", "Invoice.deleted"). */
    private const array MODELS = [
        'Role' => 'security', 'RoleAssignment' => 'security', 'GroupRoleAssignment' => 'security', 'User' => 'security', // User: logins up to 0.33
        'Person' => 'people', 'ContactPoint' => 'people', 'Membership' => 'people', 'MembershipType' => 'people', 'Group' => 'people',
        'GroupWaitlistEntry' => 'people', 'PersonField' => 'people', 'PersonFieldSection' => 'people',
        'Event' => 'events', 'EventSeries' => 'events', 'EventRole' => 'events', 'EventPrice' => 'events', 'EventInstallment' => 'events',
        'EventDocument' => 'events', 'EventTemplate' => 'events', 'RegistrationRound' => 'events', 'Participation' => 'events', 'EventRecurrence' => 'events',
        'Form' => 'forms', 'FormField' => 'forms', 'PublicForm' => 'forms',
        'EmergencyContact' => 'safety',
        'Invoice' => 'finance', 'Payment' => 'finance', 'Refund' => 'finance', 'Account' => 'finance', 'AccountGroup' => 'finance', 'Budget' => 'finance', 'CostCenter' => 'finance',
        'AllocationRule' => 'finance', 'Fund' => 'finance', 'Period' => 'finance', 'Advance' => 'finance', 'ExpenseClaim' => 'finance',
        'FixedAsset' => 'finance', 'Supplier' => 'finance', 'Organisation' => 'finance', 'SupplierInvoice' => 'finance', 'SupplierPayment' => 'finance',
        'OutgoingPayment' => 'finance', 'EventFlatRate' => 'finance', 'DocumentTemplate' => 'finance', // package 20: templates of invoices and letters
        'MailAccount' => 'mail', 'MailTemplate' => 'mail', 'Mailing' => 'mail', 'SenderProfile' => 'mail',
        'Automation' => 'automations',
        'Consent' => 'privacy',
        'Webhook' => 'system',
    ];

    /**
     * Actions that are about safety data when their entry says so ('confidential' => true in the details): saving a form
     * with confidential fields (the safety sheet), sending its summary, exporting a list with health data.
     */
    public const array CONFIDENTIAL = ['form.saved', 'form.saved_by_api', 'form.confirmed_unchanged', 'form.summary_sent', 'list.exported'];

    /** An export of a table of the admin interface belongs to the area of its page (details: 'area'). */
    private const array AREAS = [
        'people' => 'people', 'events' => 'events', 'forms' => 'forms', 'finance' => 'finance', 'mailings' => 'mail', 'mail_settings' => 'mail',
        'automations' => 'automations', 'settings' => 'system', 'privacy' => 'privacy', 'safety' => 'safety', 'audit' => 'system',
    ];

    /**
     * The category of an entry, as it is stored when it is written.
     *
     * @param  array<string, mixed>|null  $meta  the details of the entry
     */
    public static function of(string $action, ?array $meta = null): string
    {
        if (($meta['confidential'] ?? false) === true && in_array($action, self::CONFIDENTIAL, true)) {
            return 'safety';
        }
        if ($action === 'table.exported' && is_string($meta['area'] ?? null) && isset(self::AREAS[$meta['area']])) {
            return self::AREAS[$meta['area']];
        }

        return self::defined($action) ?? self::FALLBACK;
    }

    /** The category the list gives an action, or null when it gives none. */
    public static function defined(string $action): ?string
    {
        if (isset(self::ACTIONS[$action])) {
            return self::ACTIONS[$action];
        }
        $parts = explode('.', $action, 2);
        if (count($parts) === 2 && in_array($parts[1], ['created', 'updated', 'deleted'], true) && isset(self::MODELS[$parts[0]])) {
            return self::MODELS[$parts[0]];
        }

        return self::PREFIXES[$parts[0]] ?? null;
    }

    /**
     * Actions of each category, for the backfill of the migration: category => exact actions and prefixes ("login.").
     *
     * @return array<string, list<string>>
     */
    public static function patterns(): array
    {
        $patterns = [];
        foreach (self::PREFIXES as $prefix => $category) {
            $patterns[$category][] = $prefix.'.';
        }
        foreach (self::MODELS as $model => $category) {
            foreach (['created', 'updated', 'deleted'] as $event) {
                $patterns[$category][] = $model.'.'.$event;
            }
        }
        foreach (self::ACTIONS as $action => $category) {
            $patterns[$category][] = $action;
        }

        return $patterns;
    }

    /** @return array<string, string> key => label, in their order */
    public static function options(): array
    {
        $labels = [];
        foreach (self::CATEGORIES as $i => $key) {
            $labels[$key] = ($i + 1).' '.self::label($key);
        }

        return $labels;
    }

    public static function label(string $key): string
    {
        return (string) __('privacy.categories.'.$key);
    }

    /**
     * The categories a person sees in the audit log: null = all (administrators, and every role whose permission counts
     * for all), else the ones its roles with the permission choose together; empty when none.
     *
     * With $ownEvents the roles for the own events count as well (P40): for entries the caller has already limited to the
     * own events of the person, e.g. the registrations in the timeline of a person page.
     *
     * @return list<string>|null
     */
    public static function visibleTo(Person $person, bool $ownEvents = false): ?array
    {
        if ($person->isAdministrator()) {
            return null;
        }
        $chosen = [];
        foreach (Role::query()->whereIn('key', $person->activeRoleKeys())->get() as $role) {
            // As Permissions::allows: a role that counts for the own events only does not open the audit log.
            if (($role->ownEventsOnly() && ! $ownEvents) || ! in_array(Permissions::ofRole($role)['audit'] ?? null, ['view', 'edit'], true)) {
                continue;
            }
            $categories = $role->auditCategories();
            if ($categories === null) {
                return null;
            }
            $chosen = [...$chosen, ...$categories];
        }

        return array_values(array_intersect(self::CATEGORIES, $chosen));
    }

    /**
     * Only the entries the person may see (default: the person logged in); nobody logged in sees none.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  bool  $ownEvents  the query holds only entries of the own events of the person (see visibleTo)
     * @return Builder<TModel>
     */
    public static function visible(Builder $query, ?Person $person = null, bool $ownEvents = false): Builder
    {
        $user = Auth::user();
        $person ??= $user instanceof Person ? $user : null;
        $categories = $person !== null ? self::visibleTo($person, $ownEvents) : [];
        if ($categories === null) {
            return $query;
        }

        return $categories === [] ? $query->whereRaw('1 = 0') : $query->whereIn($query->qualifyColumn('category'), $categories);
    }

    /**
     * The categories a role chooses for its permission "Audit log", from the form or a migration: null = all.
     *
     * @param  array<array-key, mixed>|null  $chosen
     * @return list<string>|null
     */
    public static function clean(?array $chosen): ?array
    {
        return $chosen === null ? null : array_values(array_intersect(self::CATEGORIES, array_map(strval(...), $chosen)));
    }
}
