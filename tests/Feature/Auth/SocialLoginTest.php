<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['google', 'facebook'] as $provider) {
            Setting::write([
                "{$provider}_enabled" => '1',
                "{$provider}_client_id" => 'id',
                "{$provider}_client_secret" => Crypt::encryptString('secret'),
            ]);
        }
    }

    /** @param array<string, mixed> $attributes */
    private function comeBack(string $provider, array $attributes = [], string $intent = 'login'): TestResponse
    {
        Socialite::fake($provider, SocialUser::fake(['id' => 'p-1', 'name' => 'Rahim', 'email' => 'rahim@example.com', 'email_verified' => true, ...$attributes]));

        return $this->withSession(['social.intent' => $intent])->get(route('social.callback', [$provider, 'code' => 'x']));
    }

    public function test_the_login_page_offers_only_enabled_providers(): void
    {
        Setting::write(['facebook_enabled' => '0']);

        $this->get(route('login'))->assertInertia(fn ($page) => $page->has('providers', 1)->where('providers.0.key', 'google'));
        $this->get(route('social.login', 'facebook'))->assertNotFound();
        $this->get('/auth/github/login')->assertNotFound();
    }

    public function test_the_login_button_leads_to_the_provider_with_a_state(): void
    {
        $target = $this->get(route('social.login', 'google'))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://accounts.google.com/', $target);
        $this->assertStringContainsString('state=', $target);
        $this->assertStringContainsString(urlencode(route('social.callback', 'google')), $target);
    }

    public function test_a_callback_with_a_wrong_state_is_refused(): void
    {
        $this->withSession(['social.intent' => 'login', 'state' => 'right'])
            ->get(route('social.callback', ['google', 'code' => 'x', 'state' => 'wrong']))
            ->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();
    }

    public function test_a_new_person_gets_a_client_account_and_can_come_back(): void
    {
        $this->comeBack('google')->assertRedirect(route('dashboard'));

        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('client', $user->role->value);
        $this->assertFalse($user->hasPassword());
        $this->assertTrue($user->hasVerifiedEmail());
        $this->get(route('security.edit'))->assertOk();

        $this->post(route('logout'));
        // The provider's id counts, not the address.
        $this->comeBack('google', ['email' => 'new@example.com'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::query()->count());
    }

    public function test_facebook_does_not_verify_the_email(): void
    {
        $this->comeBack('facebook')->assertRedirect(route('dashboard'));

        $this->assertFalse(User::query()->sole()->hasVerifiedEmail());
    }

    public function test_facebook_without_an_email_creates_nothing(): void
    {
        $this->comeBack('facebook', ['email' => null])->assertSessionHasErrors('social');

        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
    }

    public function test_an_existing_account_is_only_linked_when_both_sides_verified_the_email(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'rahim@example.com']);

        $this->comeBack('google')->assertRedirect(route('login'))->assertSessionHasErrors('social');
        $this->assertGuest();

        $user->markEmailAsVerified();
        $this->comeBack('facebook')->assertSessionHasErrors('social');
        $this->comeBack('google', ['email_verified' => false])->assertSessionHasErrors('social');
        $this->assertGuest();

        $this->comeBack('google')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_admin_is_never_linked_by_email(): void
    {
        User::factory()->admin()->create(['email' => 'rahim@example.com']);

        $this->comeBack('google')->assertSessionHasErrors('social');
        $this->assertGuest();
    }

    public function test_two_factor_authentication_is_still_asked(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $user->socialAccounts()->create(['provider' => 'google', 'provider_id' => 'p-1']);

        $this->comeBack('google')->assertRedirect(route('two-factor.login'))->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_connecting_needs_the_password_and_a_free_provider_account(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('social.connect', 'google'))->assertRedirect(route('password.confirm'));

        $this->comeBack('google', intent: 'connect')->assertRedirect(route('security.edit'))->assertSessionHasNoErrors();
        $this->assertSame(1, $user->socialAccounts()->count());

        $other = User::factory()->create();
        $this->actingAs($other);
        $this->comeBack('google', intent: 'connect')->assertSessionHasErrors('social');
        $this->assertSame(0, $other->socialAccounts()->count());
    }

    public function test_the_last_way_to_log_in_cannot_be_removed(): void
    {
        $this->comeBack('google');
        $user = User::query()->sole();

        $this->delete(route('social.disconnect', 'google'))->assertSessionHasErrors('social');
        $this->assertSame(1, $user->socialAccounts()->count());

        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasNoErrors();
        $this->assertTrue($user->refresh()->hasPassword());
        $this->actingAs($user)->delete(route('social.disconnect', 'google'))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->socialAccounts()->count());
    }

    public function test_someone_without_a_password_confirms_with_the_provider(): void
    {
        $this->comeBack('google');
        $user = User::query()->sole();
        $this->travel(4)->hours();

        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
        $this->put(route('user-password.update'), ['password' => 'new-password', 'password_confirmation' => 'new-password'])->assertSessionHasErrors('current_password');
        $this->delete(route('profile.destroy'))->assertSessionHasErrors('password');

        $this->comeBack('google', ['id' => 'someone-else'], 'confirm')->assertSessionHasErrors('social');
        $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

        $this->comeBack('google', intent: 'confirm')->assertRedirect(route('security.edit'));
        $this->get(route('security.edit'))->assertOk();
        $this->assertNotNull($user->fresh());
    }

    public function test_an_account_without_a_password_refuses_password_logins(): void
    {
        $this->comeBack('google');
        $this->post(route('logout'));

        $this->post(route('login.store'), ['email' => 'rahim@example.com', 'password' => 'anything'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
