<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\LoginLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LoginLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Setting::write(['login_link_enabled' => '1']);
    }

    private function linkFor(User $user): string
    {
        $url = '';
        $this->post(route('login.link.store'), ['email' => strtoupper($user->email)])->assertSessionHas('status');
        Notification::assertSentTo($user, LoginLink::class, function (LoginLink $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        return $url;
    }

    public function test_a_link_logs_in_once_and_only_after_the_button(): void
    {
        $user = User::factory()->create();
        $url = $this->linkFor($user);
        $this->assertStringContainsString($url, (string) (new LoginLink($url))->toMail($user)->render());

        $this->get($url)->assertOk();
        $this->get($url)->assertOk();
        $this->assertGuest();
        $this->post($url)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'));
        $this->post($url)->assertRedirect(route('login.link.create'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_link_ends_with_time_and_with_a_new_password(): void
    {
        $user = User::factory()->create();
        $url = $this->linkFor($user);
        $user->update(['password' => 'another-password']);
        $this->post($url)->assertSessionHasErrors('email');

        $late = User::factory()->create();
        $url = $this->linkFor($late);
        $this->travel(16)->minutes();
        $this->get($url)->assertRedirect(route('login.link.create'));
        $this->assertGuest();
    }

    public function test_the_second_factor_is_still_asked(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post($this->linkFor($user))->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_nobody_learns_which_addresses_exist_and_staff_get_no_link(): void
    {
        $admin = User::factory()->admin()->create();
        $unknown = $this->post(route('login.link.store'), ['email' => 'nobody@example.com'])->assertRedirect()->getSession()?->get('status');
        $known = $this->post(route('login.link.store'), ['email' => $admin->email])->assertRedirect()->getSession()?->get('status');

        $this->assertSame($unknown, $known);
        Notification::assertNothingSent();
    }

    public function test_it_is_off_until_an_administrator_turns_it_on(): void
    {
        Setting::write(['login_link_enabled' => '0']);

        $this->get(route('login.link.create'))->assertNotFound();
        $this->post(route('login.link.store'), ['email' => 'a@example.com'])->assertNotFound();
    }
}
