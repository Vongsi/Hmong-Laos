<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Statamic\Facades\Site;

/**
 * Members invite friends with their own link (/join?ref=CODE, "Invite friends" on My account). A visitor who opens
 * one is remembered for a while (App\Http\Middleware\RememberInvite), so it still counts if they look around first
 * and join later; the Join page says who invited them. When they join (any way: email, WhatsApp, Facebook, Google),
 * their account records who invited them (users.invited_by), which the team sees in the control panel.
 */
final class Invites
{
    const COOKIE = 'invited_with';

    const DAYS = 30;

    /** Letters and digits that can't be mistaken for each other when read out or typed. */
    const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    const LENGTH = 8;

    /** A code as it can appear in an invite link, upper-cased, or null. */
    public static function normalize(mixed $code): ?string
    {
        return is_string($code) && preg_match('/^[A-Za-z0-9]{6,16}$/', $code) ? strtoupper($code) : null;
    }

    /** The member's code, made the first time they need one. */
    public static function code(User $user): string
    {
        if (! $user->invite_code) {
            do {
                $code = '';
                for ($i = 0; $i < self::LENGTH; $i++) {
                    $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
                }
            } while (User::where('invite_code', $code)->exists());
            $user->forceFill(['invite_code' => $code])->save();
        }

        return $user->invite_code;
    }

    /** Their invite link, to the Join page in this language. */
    public static function link(User $user, string $site): string
    {
        return rtrim((string) Site::get($site)->absoluteUrl(), '/').'/join?ref='.self::code($user);
    }

    /** How many members joined with their link. */
    public static function joined(User $user): int
    {
        return User::where('invited_by', $user->id)->count();
    }

    /** Remembers the code of an invite link the visitor opened (newest wins), unless they're already a member. */
    public static function remember(Request $request): void
    {
        $code = self::normalize($request->query('ref'));
        if ($code && $request->isMethod('GET') && ! Auth::check()) {
            Cookie::queue(self::COOKIE, $code, 60 * 24 * self::DAYS);
        }
    }

    /** Who invited this visitor: the code in the address, or one remembered from an earlier visit. */
    public static function inviter(?Request $request = null): ?User
    {
        $request ??= request();
        $code = self::normalize($request->query('ref')) ?? self::normalize($request->cookie(self::COOKIE));

        return $code ? User::where('invite_code', $code)->first() : null;
    }

    /**
     * For an account being created: who invited them. Only when nobody is signed in, so it's someone joining, not the
     * team adding a member in the control panel.
     */
    public static function credit(User $user): void
    {
        if ($user->invited_by || Auth::check() || ! app()->bound('request')) {
            return;
        }
        if ($inviter = self::inviter()) {
            $user->invited_by = $inviter->id;
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }
}
