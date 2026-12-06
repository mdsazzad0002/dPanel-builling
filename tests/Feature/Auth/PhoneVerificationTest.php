<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    private string $code = '';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::write([
            'require_phone_verification' => '1',
            'sms_driver' => 'http',
            'sms_http_url' => 'https://sms.example.com/send',
            'sms_http_method' => 'POST',
            'sms_http_params' => Crypt::encryptString('api_key=K&to={digits}&text={message}'),
            'sms_http_success' => 'OK',
        ]);
    }

    private function fakeGateway(string $answer = 'OK'): void
    {
        Http::fake(function (Request $request) use ($answer) {
            $this->assertSame('8801712345678', $request['to']);
            $this->assertSame('K', $request['api_key']);
            $this->code = substr($request['text'], 0, 6);

            return Http::response($answer);
        });
    }

    public function test_a_client_verifies_their_phone_and_gets_in(): void
    {
        $this->fakeGateway();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('phone.edit'));
        $this->post(route('phone.send'), ['phone' => '00880 1712-345678'])->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->phone);
        $this->post(route('phone.verify'), ['code' => $this->code])->assertRedirect(route('dashboard'));

        $this->assertSame('+8801712345678', $user->refresh()->phone);
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->post(route('phone.verify'), ['code' => $this->code])->assertSessionHasErrors('code');
    }

    public function test_a_code_stops_working_after_five_wrong_tries(): void
    {
        $this->fakeGateway();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '+8801712345678']);
        $wrong = $this->code === '000000' ? '000001' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('phone.verify'), ['code' => $wrong])->assertSessionHasErrors('code');
        }
        $this->post(route('phone.verify'), ['code' => $this->code])->assertSessionHasErrors('code');
        $this->assertNull($user->refresh()->phone_verified_at);
    }

    public function test_a_code_expires(): void
    {
        $this->fakeGateway();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('phone.send'), ['phone' => '+8801712345678']);

        $this->travel(11)->minutes();
        $this->post(route('phone.verify'), ['code' => $this->code])->assertSessionHasErrors('code');
    }

    public function test_codes_cannot_be_sent_in_a_row(): void
    {
        $this->fakeGateway();
        $this->actingAs(User::factory()->create());

        $this->post(route('phone.send'), ['phone' => '+8801712345678'])->assertSessionHasNoErrors();
        $this->post(route('phone.send'), ['phone' => '+8801712345678'])->assertSessionHasErrors('phone');
        Http::assertSentCount(1);
    }

    public function test_bad_numbers_and_refused_messages_are_reported(): void
    {
        $this->fakeGateway('ERROR: balance');
        $this->actingAs(User::factory()->create());

        $this->post(route('phone.send'), ['phone' => '01712345678'])->assertSessionHasErrors('phone');
        Http::assertNothingSent();
        $this->post(route('phone.send'), ['phone' => '+8801712345678'])->assertSessionHasErrors('phone');
        $this->get(route('phone.edit'))->assertInertia(fn ($page) => $page->where('pendingPhone', null));
    }

    public function test_twilio_gets_the_message(): void
    {
        Setting::write(['sms_driver' => 'twilio', 'twilio_sid' => 'AC1', 'twilio_token' => Crypt::encryptString('T'), 'twilio_from' => '+15005550006']);
        Http::fake(['api.twilio.com/*' => Http::response([], 201)]);

        $this->actingAs(User::factory()->create())->post(route('phone.send'), ['phone' => '+8801712345678'])->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC1/Messages.json'
            && $request['To'] === '+8801712345678' && $request->hasHeader('Authorization', 'Basic '.base64_encode('AC1:T')));
    }

    public function test_nobody_is_locked_out_without_a_gateway(): void
    {
        Setting::write(['sms_driver' => null]);

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk();
    }

    public function test_admins_are_not_asked(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())->get(route('dashboard'))->assertOk();
    }
}
