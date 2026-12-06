<?php

namespace Tests\Feature\Admin;

use App\Models\Setting;
use App\Models\User;
use App\Support\LoginSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginSettingTest extends TestCase
{
    use RefreshDatabase;

    private const OFF = ['require_email_verification' => false, 'require_phone_verification' => false, 'google_enabled' => false, 'facebook_enabled' => false];

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.require_staff_2fa' => false]);
    }

    public function test_only_admins_can_change_them(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.login-settings.edit'))->assertForbidden();
        $this->put(route('admin.login-settings.update'), self::OFF)->assertForbidden();
    }

    public function test_secrets_are_encrypted_kept_and_never_shown(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $google = [...self::OFF, 'google_enabled' => true, 'google_client_id' => 'id'];

        $this->put(route('admin.login-settings.update'), $google)->assertSessionHasErrors('google_client_secret');
        $this->put(route('admin.login-settings.update'), [...$google, 'google_client_secret' => 'top-secret'])->assertSessionHasNoErrors();
        $this->put(route('admin.login-settings.update'), [...$google, 'google_client_secret' => ''])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('top-secret', (string) Setting::read('google_client_secret'));
        $this->assertSame('top-secret', LoginSettings::secret('google_client_secret'));
        $this->get(route('admin.login-settings.edit'))->assertOk()->assertDontSee('top-secret')
            ->assertInertia(fn ($page) => $page->where('saved.google_client_secret', true)->where('switches.google_enabled', true));
    }

    public function test_phone_verification_needs_a_gateway(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $on = [...self::OFF, 'require_phone_verification' => true];

        $this->put(route('admin.login-settings.update'), $on)->assertSessionHasErrors('sms_driver');
        $http = [...$on, 'sms_driver' => 'http', 'sms_http_url' => 'https://sms.example.com', 'sms_http_method' => 'GET'];
        $this->put(route('admin.login-settings.update'), [...$http, 'sms_http_params' => 'to={phone}'])->assertSessionHasErrors('sms_http_params');
        $this->put(route('admin.login-settings.update'), [...$http, 'sms_http_params' => 'to={phone}&m={message}'])->assertSessionHasNoErrors();
        $this->assertTrue(LoginSettings::requiresPhone());
    }
}
