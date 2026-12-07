<?php

namespace App\Support;

use App\Exceptions\DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Implements archive access logic used by the Laravel application.
 */
final class ArchiveAccess
{
    /**
     * Handles listing for archive access. Receives $request.
     */
    public static function listing(Request $request): void
    {
        if ($request->is('api/admin/*', 'api/bookings', 'api/payments')
            && in_array($request->query('trashed'), ['only', 'with'], true)
            && ! $request->is('api/admin/reviews')
            && ! $request->user()?->isSuperAdmin()) {
            throw DomainException::forbidden('Only a Super Administrator may view the archive.');
        }
    }

    /**
     * Handles record for archive access. Receives $record, $request.
     */
    public static function record(Model $record, ?Request $request = null): void
    {
        $request ??= request();
        if ($record->trashed() && ! $request->user()?->isSuperAdmin()) {
            throw DomainException::forbidden('Only a Super Administrator may view archived records.');
        }
    }

    /**
     * Restores an archived archive access record. Receives $request.
     */
    public static function restore(Request $request): void
    {
        if (! $request->user()?->isSuperAdmin()) {
            throw DomainException::forbidden('Only a Super Administrator may restore archived records.');
        }
    }
}
