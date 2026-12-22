<?php

namespace App\Support\Audit;

use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * The categories of the audit log: every entry has exactly one, derived from its action when it is written and
 * stored with it. The permission "Audit log" of a role counts for the categories of the areas the role may see (who sees
 * the finance sees the log of the finance); entries of other categories are not shown – in the admin interface, its exports
 * and REST/MCP.
 *
 * Everything about the categories is in this class, so that the list is easy to change: the keys in their order, the
 * area of the permissions each belongs to, which category an action has (exact actions first, then the part before the
 * first dot, then the model of the automatic entries "Model.created/updated/deleted"), and the two refinements below. A test
 * makes sure that every action written anywhere in the code has a category here. An action that is unknown counts as
 * "system".
 */
final class AuditCategories
{
    /** The categories in their order (shown 1–10). */
    public const array CATEGORIES = ['security', 'people', 'events', 'forms', 'health', 'finance', 'mail', 'automations', 'privacy', 'system'];

    /**
     * The area of the permissions (Permissions::AREAS) whose log each category is. Logins, roles and API tokens go with the
     * settings, like the rest of the system.
     */
    public const array AREA = [
        'security' => 'settings', 'people' => 'people', 'events' => 'events', 'forms' => 'forms', 'health' => 'health', 'finance' => 'finance',
        'mail' => 'mailings', 'automations' => 'automations', 'privacy' => 'privacy', 'system' => 'settings',
    ];

    /**
     * The scope an API token needs, in addition to audit:read, to read the log of each category – the read scope of its area,
     * as a role sees the log of the areas it may see. Logins, roles, tokens and the system go with the settings
     * (settings:write); forms are read with people:read over the API.
     */
    public const array SCOPE = [
        'security' => 'settings:write', 'people' => 'people:read', 'events' => 'events:read', 'forms' => 'people:read', 'health' => 'health:read',
        'finance' => 'finance:read', 'mail' => 'mail:read', 'automations' => 'automations:read', 'privacy' => 'people:read', 'system' => 'settings:write',
    ];

    /** Category of an action that is not known. */
    public const string FALLBACK = 'system';

    /** Exact actions; they win over the prefixes. */
    private const array ACTIONS = [
        'logout' => 'security',
        'system.key_downloaded' => 'security', 'system.key_shown' => 'security',
        // Reading and changing health data: the views of forms and lists are only logged for those with confidential data.
        'form.viewed' => 'health', 'list.viewed' => 'health', 'event_folder.exported' => 'health',
        'person.emergency_contacts_changed' => 'health', 'person.emergency_contacts_viewed' => 'health', 'person.emergency_order' => 'health',
    ];

    /** The part of the action before the first dot. */
    private const array PREFIXES = [
        'login' => 'security', 'reconfirm' => 'security', 'api' => 'security', 'address' => 'security',
        'child_login' => 'security', 'role' => 'security', 'portal' => 'security',
        'person' => 'people', 'guardian' => 'people', 'guardianship' => 'people', 'group' => 'people', 'membership' => 'people',
        'import' => 'people', 'payer' => 'people',
        'event' => 'events', 'participation' => 'events', 'registration' => 'events', 'waitlist' => 'events', 'list' => 'events', 'statistics' => 'events',
        'form' => 'forms', 'public_form' => 'forms',
        'accounting' => 'finance', 'bank_line' => 'finance', 'cost_center' => 'finance', 'deferral' => 'finance', 'expense_claim' => 'finance',
        'expense_claims' => 'finance', 'fixed_asset' => 'finance', 'invoice' => 'finance', 'invoice_archive' => 'finance', 'journal' => 'finance',
        'payment' => 'finance', 'period' => 'finance', 'refund' => 'finance', 'supplier_invoice' => 'finance', 'supplier_invoices' => 'finance',
        'supplier_payment' => 'finance',
        'mail' => 'mail', 'newsletter' => 'mail', 'letters' => 'mail', 'labels' => 'people',
        'automation' => 'automations',
        'privacy' => 'privacy',
        'settings' => 'system', 'system' => 'system', 'backup' => 'system', 'table' => 'system',
    ];

    /** Models whose changes are logged by themselves (Auditable: "Invoice.created", "Invoice.updated", "Invoice.deleted"). */
    private const array MODELS = [
        'Role' => 'security', 'RoleAssignment' => 'security',
        'Person' => 'people', 'ContactPoint' => 'people', 'Membership' => 'people', 'MembershipType' => 'people', 'Group' => 'people',
        'GroupWaitlistEntry' => 'people', 'PersonField' => 'people', 'PersonFieldSection' => 'people',
        'Event' => 'events', 'EventSeries' => 'events', 'EventRole' => 'events', 'EventPrice' => 'events', 'EventInstallment' => 'events',
        'EventDocument' => 'events', 'EventTemplate' => 'events', 'Participation' => 'events', 'EventRecurrence' => 'events', 'OwnList' => 'events',
        'Form' => 'forms', 'FormField' => 'forms', 'PublicForm' => 'forms',
        'EmergencyContact' => 'health',
        'Invoice' => 'finance', 'Payment' => 'finance', 'Refund' => 'finance', 'Account' => 'finance', 'AccountGroup' => 'finance', 'Budget' => 'finance', 'CostCenter' => 'finance',
        'AllocationRule' => 'finance', 'Fund' => 'finance', 'Period' => 'finance', 'ExpenseClaim' => 'finance',
        'FixedAsset' => 'finance', 'Supplier' => 'finance', 'Organisation' => 'finance', 'SupplierInvoice' => 'finance', 'SupplierPayment' => 'finance',
        'OutgoingPayment' => 'finance', 'DocumentTemplate' => 'finance', // Templates of invoices and letters
        'MailTemplate' => 'mail', 'Mailing' => 'mail',
        'Automation' => 'automations',
        'Consent' => 'privacy',
        'Webhook' => 'system', 'MailAccount' => 'system', // the mail account (with its sender) belong to the settings
    ];

    /**
     * Actions that are about health data when their entry says so ('confidential' => true in the details): saving a form
     * with confidential fields (the safety sheet), reminding of it, exporting a list with health data.
     */
    public const array CONFIDENTIAL = ['form.saved', 'form.saved_by_api', 'form.confirmed_unchanged', 'form.reminded', 'list.exported'];

    /** An export of a table of the admin interface belongs to the area of its page (details: 'area'). */
    private const array AREAS = [
        'people' => 'people', 'events' => 'events', 'forms' => 'forms', 'finance' => 'finance', 'mailings' => 'mail',
        'automations' => 'automations', 'settings' => 'system', 'privacy' => 'privacy', 'health' => 'health', 'audit' => 'system',
    ];

    /**
     * The category of an entry, as it is stored when it is written.
     *
     * @param  array<string, mixed>|null  $meta  the details of the entry
     */
    public static function of(string $action, ?array $meta = null): string
    {
        if (($meta['confidential'] ?? false) === true && in_array($action, self::CONFIDENTIAL, true)) {
            return 'health';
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
     * The categories the permission "Audit log" of a role counts for: null = all (administrators), else those of the areas
     * the role may see; none without the permission. A role for the own events only reads the log of the registrations of
     * its events (the timeline of a person), so only "events".
     *
     * @return list<string>|null
     */
    public static function ofRole(Role $role): ?array
    {
        if ($role->key === 'administrator') {
            return null;
        }
        $permissions = Permissions::ofRole($role);
        if (! in_array($permissions['audit'] ?? null, ['view', 'edit'], true)) {
            return [];
        }
        $categories = array_values(array_filter(self::CATEGORIES, fn (string $category) => in_array($permissions[self::AREA[$category]] ?? null, ['view', 'edit'], true)));

        return $role->ownEventsOnly() ? array_values(array_intersect($categories, ['events'])) : $categories;
    }

    /**
     * The categories a person sees in the audit log: null = all (administrators), else those its roles with the
     * permission count for together; empty when none.
     *
     * With $ownEvents the roles for the own events count as well: for entries the caller has already limited to the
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
            if ($role->ownEventsOnly() && ! $ownEvents) {
                continue;
            }
            $categories = self::ofRole($role);
            if ($categories === null) {
                return null;
            }
            $chosen = [...$chosen, ...$categories];
        }

        return array_values(array_intersect(self::CATEGORIES, $chosen));
    }

    /**
     * The categories an API token reads: those whose scope (SCOPE) it has; health only while the token may read health data.
     *
     * @param  callable(string): bool  $allows  whether the token has a scope (ApiContext::allows)
     * @return list<string>
     */
    public static function forScopes(callable $allows): array
    {
        return array_values(array_filter(self::CATEGORIES, fn (string $category): bool => $allows(self::SCOPE[$category])));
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
}
