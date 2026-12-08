<?php

namespace App\Filament\Support;

use App\Support\Auth\Permissions;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Access of a resource by the area of its permissions (RO04).
 *
 * Filament asks a resource's canCreate(), canEdit() and canView() before its create, edit and view actions, but its
 * delete actions only ask getDeleteAuthorizationResponse() – a policy, which Kasmin has none of, so every delete button
 * would be allowed. The two response methods below send them to canDelete() and canDeleteAny(), so that a role that may
 * only view never deletes, and the conditions of a resource (e.g. an account without bookings) hold for the button too.
 * A canDelete() of a resource must therefore never call parent::canDelete().
 */
trait AreaAccess
{
    abstract public static function area(): string;

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canViewAny(): bool
    {
        return ! Areas::withoutAccounting(static::class) && ! Areas::switchedOff(static::class) && Permissions::current(static::area());
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::mayEdit();
    }

    public static function canEdit(Model $record): bool
    {
        return static::mayEdit();
    }

    public static function canDelete(Model $record): bool
    {
        return static::mayEdit();
    }

    public static function canDeleteAny(): bool
    {
        return static::mayEdit();
    }

    /** Edit in the area – never on a page of the accounting while "Use accounting" (0.33) or its part (N5) is off. */
    protected static function mayEdit(): bool
    {
        return ! Areas::withoutAccounting(static::class) && ! Areas::switchedOff(static::class) && Permissions::current(static::area(), 'edit');
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return static::canDelete($record) ? Response::allow() : Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return static::canDeleteAny() ? Response::allow() : Response::deny();
    }
}
