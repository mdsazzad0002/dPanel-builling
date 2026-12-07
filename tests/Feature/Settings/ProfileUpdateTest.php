<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('profile.edit'));

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_is_stored_in_lowercase_so_the_user_can_still_log_in()
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Test@Example.com',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('test@example.com', $user->refresh()->email);

        $this->post(route('logout'));

        $this->post(route('login.store'), [
            'email' => 'Test@Example.com',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_email_must_be_unique_regardless_of_case()
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => 'Taken@Example.com',
            ]);

        $response
            ->assertSessionHasErrors('email')
            ->assertRedirect(route('profile.edit'));
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_nobody_can_delete_their_own_account(): void
    {
        foreach (['client', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)->delete('/settings/profile', ['password' => 'password'])->assertMethodNotAllowed();
            $this->assertModelExists($user);
        }
    }

    public function test_billing_details_can_be_added_and_changed(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $details = ['company' => 'Shop Ltd', 'phone' => '+880 1700-000000', 'address' => '1 Test Road', 'city' => 'Dhaka', 'state' => null, 'postcode' => '1205', 'country' => 'BD', 'tax_number' => null];
        $other->profile()->create($details);
        $this->actingAs($user);

        $this->put(route('profile.billing'), $details)->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));
        $this->put(route('profile.billing'), ['company' => '', 'city' => 'Khulna', 'user_id' => $other->id] + $details)->assertSessionHasNoErrors();

        $this->get(route('profile.edit'))->assertInertia(fn ($page) => $page->where('profile', ['company' => null, 'city' => 'Khulna'] + $details));
        $this->assertSame('Dhaka', $other->profile()->sole()->city);
    }

    public function test_wrong_billing_details_are_refused(): void
    {
        $this->put(route('profile.billing'))->assertRedirect(route('login'));

        $user = User::factory()->create();
        $this->actingAs($user)->put(route('profile.billing'), ['phone' => 'abc', 'country' => 'XX'])->assertSessionHasErrors(['phone', 'address', 'city', 'country']);
        $this->assertNull($user->profile()->first());
    }
}
