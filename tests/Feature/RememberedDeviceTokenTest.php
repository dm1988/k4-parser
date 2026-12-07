<?php

namespace Tests\Feature;

use App\Models\RememberToken;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RememberedDeviceTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_browser_is_remembered_separately_and_signing_out_ends_only_that_browser(): void
    {
        $user = User::factory()->create();
        $laptop = $this->signInRemembered($user);
        $phone = $this->signInRemembered($user);

        $this->assertNotSame($laptop, $phone);
        $this->assertSame(2, $user->rememberTokens()->count());
        $this->assertNull($user->fresh()?->getRememberToken());

        $this->asNewBrowser($laptop)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->post(route('logout'))->assertRedirect('/');

        $this->assertSame(1, $user->rememberTokens()->count());
        $this->asNewBrowser($laptop)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->asNewBrowser($phone)->get(route('dashboard'))->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->rememberTokens()->sole()->last_used_at);
    }

    public function test_signing_out_of_a_live_session_ends_the_token_named_by_that_browsers_cookie(): void
    {
        $user = User::factory()->create();
        $laptop = $this->signInRemembered($user);
        $phone = $this->signInRemembered($user);

        $this->app['auth']->forgetGuards();
        $this->withCookie($this->recallerName(), $phone)->post(route('logout'))->assertRedirect('/');

        $this->assertSame(1, $user->rememberTokens()->count());
        $this->asNewBrowser($phone)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->asNewBrowser($laptop)->get(route('dashboard'))->assertOk();
    }

    public function test_a_password_change_an_expired_token_or_another_users_token_restores_no_one(): void
    {
        $user = User::factory()->create();
        $laptop = $this->signInRemembered($user);
        $phone = $this->signInRemembered($user);

        $user->forceFill(['password' => Hash::make('a-new-password')])->save();

        $this->assertSame(0, $user->rememberTokens()->count());
        $this->asNewBrowser($laptop)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->asNewBrowser($phone)->get(route('dashboard'))->assertRedirect(route('login'));

        $other = User::factory()->create();
        $expired = $this->signInRemembered($other);
        $other->rememberTokens()->update(['expires_at' => now()->subMinute()]);
        $this->asNewBrowser($expired)->get(route('dashboard'))->assertRedirect(route('login'));

        $stolen = $this->signInRemembered($other);
        [, $token, $hash] = explode('|', $stolen);
        $this->asNewBrowser($user->id.'|'.$token.'|'.$hash)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_signing_in_without_remember_me_stores_no_token_and_expired_tokens_are_pruned(): void
    {
        $user = User::factory()->create();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();

        $this->assertSame(0, RememberToken::query()->count());

        $current = RememberToken::factory()->for($user)->create();
        RememberToken::factory()->for($user)->expired()->create();

        $this->artisan('model:prune', ['--model' => [RememberToken::class]])->assertSuccessful();

        $this->assertSame([$current->id], RememberToken::query()->pluck('id')->all());
    }

    /**
     * Signs in with "Remember me" in a fresh browser and returns its decrypted remember cookie.
     */
    private function signInRemembered(User $user): string
    {
        $this->asNewBrowser();
        $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
        $cookie = $response->getCookie($this->recallerName());

        $this->assertNotNull($cookie);

        return (string) $cookie->getValue();
    }

    /**
     * Starts the next request as a browser with no session, carrying only the given remember cookie.
     */
    private function asNewBrowser(?string $rememberCookie = null): static
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->defaultCookies = [];

        return $rememberCookie === null ? $this : $this->withCookie($this->recallerName(), $rememberCookie);
    }

    private function recallerName(): string
    {
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        return $guard->getRecallerName();
    }
}
