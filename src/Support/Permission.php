<?php

namespace D3Creative\BotsVsPeople\Support;

/**
 * Who can see the reports: supers, and roles given the utility's permission
 * ("Bots vs People" under Utilities in a role's permissions).
 *
 * Goes through Statamic's User::current() rather than auth()->user(): with
 * database users the guard returns the host's Eloquent model, which has no
 * isSuper() or hasPermission().
 */
final class Permission
{
    public const VIEW = 'access bots-vs-people utility';

    public static function canView(): bool
    {
        try {
            $user = \Statamic\Facades\User::current();

            return $user !== null && ($user->isSuper() || $user->hasPermission(self::VIEW));
        } catch (\Throwable $e) {
            return false;
        }
    }
}
