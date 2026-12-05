<?php

namespace Tests\Feature;

use App\Livewire\Account;
use App\Livewire\CreateAccount;
use App\Mail\PasswordResetLink;
use App\Models\User;
use App\Support\Invites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Statamic\Auth\Passwords\PasswordReset;
use Statamic\Facades\Antlers;
use Tests\TestCase;

/**
 * Invite friends (App\Support\Invites): each member's link, remembered when a friend opens it, and recorded on the
 * friend's new account. And "Forgot your password?": the reset email in the language of the page it was asked from.
 */
class InvitesTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PasswordReset::resetFormUrl(null);

        parent::tearDown();
    }

    private function member(string $name = 'Ntxawg Vaj'): User
    {
        return User::create(['name' => $name, 'email' => uniqid().'@example.com', 'password' => 'secret-pass']);
    }

    /** A request as a visitor's browser would send it, cookies already read (no encryption in between). */
    private function visit(string $url, array $cookies = []): void
    {
        $this->app->instance('request', Request::create($url, 'GET', [], $cookies));
    }

    public function test_a_member_gets_one_invite_link_and_sees_how_many_joined_with_it(): void
    {
        $inviter = $this->member();

        $first = Livewire::actingAs($inviter)->test(Account::class)->viewData('inviteLink');
        $code = $inviter->fresh()->invite_code;
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
        $this->assertStringEndsWith('/join?ref='.$code, $first);

        // The same code every time.
        $this->assertSame($first, Livewire::actingAs($inviter)->test(Account::class)->viewData('inviteLink'));

        foreach (['Nkauj Ntxhi', 'Tub Rog'] as $name) {
            $this->member($name)->forceFill(['invited_by' => $inviter->id])->save();
        }
        Livewire::actingAs($inviter)->test(Account::class)
            ->assertViewHas('invitedCount', 2)
            ->assertSee(trans_choice('site.invite.joined', 2, ['count' => 2]))
            ->assertSee('id="invite"', false);
    }

    public function test_opening_an_invite_link_is_remembered_but_not_for_members(): void
    {
        $code = Invites::code($this->member());

        $this->get('/lo/join?ref='.strtolower($code))->assertCookie(Invites::COOKIE, $code);
        // One app for the whole test: what the last request queued would go out again.
        $this->app['cookie']->flushQueuedCookies();
        $this->get('/lo/join?ref=no')->assertCookieMissing(Invites::COOKIE);

        $this->actingAs($this->member('Tub Rog'))->get('/lo/join?ref='.$code)->assertCookieMissing(Invites::COOKIE);
    }

    public function test_a_friend_who_joins_with_the_link_has_the_inviter_recorded(): void
    {
        $inviter = $this->member();
        $code = Invites::code($inviter);

        Livewire::withCookies([Invites::COOKIE => $code])->test(CreateAccount::class)
            ->set('name', 'Nkauj Ntxhi')
            ->set('contact', 'nkauj@example.com')
            ->set('password', 'secret-pass-1')
            ->set('passwordConfirmation', 'secret-pass-1')
            ->call('submit')
            ->assertHasNoErrors();

        $friend = User::where('email', 'nkauj@example.com')->firstOrFail();
        $this->assertSame($inviter->id, (int) $friend->invited_by);
        $this->assertSame(1, Invites::joined($inviter));
    }

    public function test_the_link_in_the_address_counts_too_and_unknown_codes_do_nothing(): void
    {
        $inviter = $this->member();
        $code = Invites::code($inviter);

        $this->visit('/join?ref='.$code);
        $this->assertSame($inviter->id, (int) $this->member('Nkauj Ntxhi')->invited_by);

        $this->visit('/join?ref=ZZZZZZZZ');
        $this->assertNull($this->member('Tub Rog')->invited_by);
    }

    public function test_the_team_adding_a_member_is_not_an_invite(): void
    {
        $code = Invites::code($this->member());

        $this->visit('/cp/users/create', [Invites::COOKIE => $code]);
        Auth::login($this->member('Team member'));

        $this->assertNull($this->member('Nkauj Ntxhi')->invited_by);
    }

    public function test_the_join_page_says_who_invited_them(): void
    {
        $code = Invites::code($this->member('Npaim & Tsa'));
        $template = '{{ invited_by }}{{ trans key="site.invite.invited_you" :name="inviter_name" }}{{ /invited_by }}';

        $this->visit('/join', [Invites::COOKIE => $code]);
        $this->assertSame(__('site.invite.invited_you', ['name' => 'Npaim &amp; Tsa']), trim((string) Antlers::parse($template)));

        Auth::login($this->member('Tub Rog'));
        $this->assertSame('', trim((string) Antlers::parse($template)));
    }

    public function test_the_reset_email_is_in_the_language_of_the_page_and_fills_in_the_email(): void
    {
        Mail::fake();
        $user = $this->member();
        PasswordReset::resetFormUrl(url('/lo/reset-password'));

        Password::broker(config('statamic.users.passwords.'.PasswordReset::BROKER_RESETS))->sendResetLink(['email' => $user->email]);

        Mail::assertSent(PasswordResetLink::class, function (PasswordResetLink $mail) use ($user) {
            $this->assertTrue($mail->hasTo($user->email));
            $this->assertSame('lo', $mail->locale);
            $this->assertStringContainsString('/lo/reset-password?token=', $mail->url);
            $this->assertStringContainsString('&email='.urlencode($user->email), $mail->url);
            $this->assertSame(60, $mail->minutes);

            $html = $mail->render();
            $this->assertStringContainsString('ຕັ້ງລະຫັດຜ່ານໃໝ່', $html);
            $this->assertStringContainsString('ສະບາຍດີ Ntxawg Vaj', $html);

            return true;
        });
    }

    public function test_a_reset_asked_from_the_control_panel_uses_the_members_language(): void
    {
        Mail::fake();
        $user = $this->member();
        $user->forceFill(['preferred_lang' => 'en'])->save();
        PasswordReset::resetFormUrl(url('/cp/auth/password/reset'));

        Password::broker(config('statamic.users.passwords.'.PasswordReset::BROKER_RESETS))->sendResetLink(['email' => $user->email]);

        Mail::assertSent(PasswordResetLink::class, fn (PasswordResetLink $mail) => $mail->locale === 'en');
    }
}
