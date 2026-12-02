<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Single source of truth for "which companies may the current actor see?".
 *
 * ids() returns null when the actor is unrestricted (no authenticated user — console,
 * scheduler, seeders — or a user with all_companies / companies.view_all), otherwise the
 * list of visible company ids (possibly empty, meaning "nothing").
 *
 * Queued jobs have no session, so a job that produces user-facing data (exports, imports)
 * must wrap its work in actingAs($user, fn) or it would run unrestricted and leak every
 * company's rows into the file.
 */
final class CompanyVisibility
{
    private static bool $overridden = false;

    private static ?User $actor = null;

    /** Run $callback with visibility evaluated for $user instead of the session user. */
    public static function actingAs(?User $user, callable $callback): mixed
    {
        $prevOverridden = self::$overridden;
        $prevActor = self::$actor;

        self::$overridden = true;
        self::$actor = $user;

        try {
            return $callback();
        } finally {
            self::$overridden = $prevOverridden;
            self::$actor = $prevActor;
        }
    }

    /** Run $callback with no company restriction (system-level work inside a web request). */
    public static function unrestricted(callable $callback): mixed
    {
        return self::actingAs(null, $callback);
    }

    public static function actor(): ?User
    {
        if (self::$overridden) {
            return self::$actor;
        }

        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /** @return int[]|null null = unrestricted */
    public static function ids(): ?array
    {
        return self::actor()?->visibleCompanyIds();
    }

    /**
     * Location (toll plaza / site) ids the actor may see, or null when unrestricted. Applied
     * in addition to ids(): a location-restricted user sees only assets AT those locations.
     *
     * @return int[]|null
     */
    public static function locationIds(): ?array
    {
        return self::actor()?->visibleLocationIds();
    }

    /** True when the actor is narrowed by company OR by location. */
    public static function isRestricted(): bool
    {
        return self::ids() !== null || self::locationIds() !== null;
    }

    public static function canSeeLocation(?int $locationId): bool
    {
        $ids = self::locationIds();

        return $ids === null || ($locationId !== null && in_array($locationId, $ids, true));
    }

    public static function canSee(?int $companyId): bool
    {
        $ids = self::ids();

        return $ids === null || ($companyId !== null && in_array($companyId, $ids, true));
    }
}
