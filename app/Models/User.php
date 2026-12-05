<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Mail\PasswordResetLink;
use App\Support\Career;
use App\Support\Countries;
use App\Support\Invites;
use App\Support\Messaging;
use App\Support\PlainText;
use App\Support\ProfilePhoto;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Mail;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Statamic\Auth\Passwords\PasswordReset;
use Statamic\Facades\Site;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, Notifiable;

    /**
     * Templates print names as they are, and members choose their own (sign-up, Account page, Google or
     * Facebook), so profile texts are stored without HTML whichever way the account is saved.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user) {
            foreach (['name', 'province', 'clan', 'area', 'phone', 'payout_bank', 'payout_account_name', 'payout_account_number'] as $field) {
                if (is_string($user->getAttribute($field))) {
                    $user->setAttribute($field, PlainText::line($user->getAttribute($field)));
                }
            }
            // Work experience and education: the same, row by row, newest first (from My account or the control panel).
            foreach ([Career::WORK, Career::EDUCATION] as $list) {
                if ($user->isDirty($list) && $user->getAttribute($list) !== null) {
                    $user->setAttribute($list, Career::clean($list, $user->getAttribute($list)) ?: null);
                }
            }
        });

        // Joining through a member's invite link (any way of joining): who invited them (App\Support\Invites).
        static::creating(fn (User $user) => Invites::credit($user));

        // Their chats go with the account, and they leave their groups (photos included).
        static::deleting(fn (User $user) => Messaging::forgetMember($user));

        // Their profile photo goes with the account.
        static::deleted(fn (User $user) => ProfilePhoto::forget($user->avatar, $user->id));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'preferences' => 'json',
            'super' => 'boolean',
            'last_login' => 'datetime',
            'show_in_directory' => 'boolean',
            'last_seen_at' => 'datetime',
            'accepts_messages' => 'boolean',
            'messages_disabled' => 'boolean',
            'work_history' => 'array',
            'education' => 'array',
        ];
    }

    /**
     * The "choose a new password" email (App\Mail\PasswordResetLink). Its link is Statamic's: to the reset page of the
     * language the member asked from (or the control panel's), with their email so the page fills it in. Laravel's
     * default one needs a `password.reset` route this site doesn't have. Written in that page's language; from the
     * control panel, in the member's own.
     */
    public function sendPasswordResetNotification($token): void
    {
        $url = PasswordReset::url($token, PasswordReset::BROKER_RESETS);
        $url .= (str_contains($url, '?') ? '&' : '?').http_build_query(['email' => $this->email]);

        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $fromPanel = str_starts_with($path, '/'.trim((string) config('statamic.cp.route', 'cp'), '/').'/');
        $site = (! $fromPanel ? Site::findByUrl($url) : null)
            ?? ($this->preferred_lang ? Site::get($this->preferred_lang) : null)
            ?? Site::default();
        $broker = config('statamic.users.passwords.'.PasswordReset::BROKER_RESETS, 'users');

        Mail::to($this->email)->locale($site->lang())->send(new PasswordResetLink(
            (string) $this->name,
            $url,
            (int) config("auth.passwords.{$broker}.expire", 60),
        ));
    }

    /**
     * The id other members' browsers receive for this member on a live (presence) channel.
     * It is different on every channel, so the id seen next to a name in a post's comment box
     * can't be used to follow an unlisted member on the site-wide "online" channel.
     */
    public function getAuthIdentifierForBroadcasting(): string
    {
        return static::presenceKey($this->getKey(), (string) request()->input('channel_name'));
    }

    /** Where they live, as listed members show it: their province in Laos, or their country elsewhere. */
    public function placeName(string $site): ?string
    {
        return $this->country && $this->country !== Countries::LAOS
            ? (Countries::name($this->country, $site) ?? $this->country)
            : ($this->province ?: null);
    }

    /** This member's id on the site-wide "online" channel, used by the Members page for the green dots. */
    public function onlineKey(): string
    {
        return static::presenceKey($this->getKey(), 'presence-online');
    }

    public static function presenceKey(int|string $id, string $channel): string
    {
        return substr(hash_hmac('sha256', $id.'|'.$channel, config('app.key')), 0, 20);
    }
}
