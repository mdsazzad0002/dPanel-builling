<?php

namespace Tests\Feature\Domains;

use App\Enums\Availability;
use App\Models\RegistrarSetting;
use App\Services\Domains\Contact;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\ResellerClubRegistrar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

class ResellerClubTest extends DomainTestCase
{
    private const NOT_THERE = ['status' => 'ERROR', 'message' => "Website doesn't exist for example.com"];

    private ResellerClubRegistrar $club;

    protected function setUp(): void
    {
        parent::setUp();
        RegistrarSetting::query()->create(['key' => 'resellerclub', 'is_enabled' => true, 'is_sandbox' => true, 'config' => ['reseller_id' => '765432', 'api_key' => 'KEY-abc123']]);
        $this->club = app(ResellerClubRegistrar::class);
    }

    public function test_check_repeats_the_endings_and_reads_each_status(): void
    {
        $this->answers(['domains/available' => [
            'Example.COM' => ['status' => 'available'],
            'example.net' => ['status' => 'regthroughothers'],
            'example.org' => ['status' => 'regthroughus'],
            'example.info' => ['status' => 'unknown'],
        ]]);

        $this->assertSame([
            'com' => Availability::Available, 'net' => Availability::Taken, 'org' => Availability::Taken,
            'info' => Availability::Unknown, 'co.in' => Availability::Unknown,
        ], $this->club->check('example', ['com', 'net', 'org', 'info', 'co.in']));

        $this->assertSame(
            ['GET https://test.httpapi.com/api/domains/available.json?domain-name=example&tlds=com&tlds=net&tlds=org&tlds=info&tlds=co.in&auth-userid=765432&api-key=KEY-abc123'],
            Http::recorded()->map(fn (array $pair) => $pair[0]->method().' '.$pair[0]->url())->all(),
        );
    }

    public function test_the_live_address_is_used_outside_the_sandbox(): void
    {
        RegistrarSetting::query()->whereKey('resellerclub')->update(['is_sandbox' => false]);
        $this->answers(['domains/orderid' => self::NOT_THERE]);

        $this->club->test();

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://httpapi.com/api/domains/orderid.json?'));
    }

    public function test_find_reads_the_domain(): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => [
            'currentstatus' => 'Active', 'creationtime' => '1700000000', 'endtime' => '1800000000', 'orderstatus' => ['transferlock'],
            'ns2' => 'NS2.demo.test', 'ns1' => 'ns1.demo.test', 'domsecret' => 'x', 'actionstatus' => 'Failed',
        ]]);

        $found = $this->club->find('example.com');

        $this->assertTrue($found?->isActive);
        $this->assertSame(1800000000, $found->expiresAt?->getTimestamp());
        $this->assertSame(1700000000, $found->registeredAt?->getTimestamp());
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $found->nameservers);
        $this->assertTrue($found->isLocked);
        $this->assertSame(['order-id' => '123', 'options' => 'All'], $this->sent('domains/details'));
    }

    #[DataProvider('otherStatuses')]
    public function test_only_active_is_active(string $status): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => ['currentstatus' => $status, 'orderstatus' => []]]);

        $found = $this->club->find('example.com');

        $this->assertFalse($found?->isActive);
        $this->assertNull($found->expiresAt);
        $this->assertFalse($found->isLocked);
    }

    /** @return list<array{string}> */
    public static function otherStatuses(): array
    {
        return [['InActive'], ['Suspended'], ['Pending Delete Restorable'], ['Deleted'], ['Archived']];
    }

    public function test_the_lock_is_unknown_when_they_do_not_say(): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => ['currentstatus' => 'Active']]);

        $this->assertNull($this->club->find('example.com')?->isLocked);
    }

    #[DataProvider('notThere')]
    public function test_find_is_null_when_the_domain_is_not_in_the_account(string $message, int $http): void
    {
        $this->answers(['domains/orderid' => Http::response(['status' => 'ERROR', 'message' => $message], $http)]);

        $this->assertNull($this->club->find('example.com'));
    }

    /** @return list<array{string, int}> */
    public static function notThere(): array
    {
        return [["Website doesn't exist for example.com", 200], ["Website doesn't exist for example.com", 500], ['Website does not exist for Example.com.', 400], ['Website doesn&#39;t exist for example.com', 500]];
    }

    /** @param array<mixed>|string|int|null $body */
    #[DataProvider('unclear')]
    public function test_find_never_says_null_when_it_is_not_sure(array|string|int|null $body, int $http, bool $refused): void
    {
        $this->answers(['domains/orderid' => Http::response($body, $http)]);

        $this->assertSame($refused, $this->problem(fn () => $this->club->find('example.com'))->refused);
    }

    /** @return array<string, array{array<mixed>|string|int|null, int, bool}> */
    public static function unclear(): array
    {
        return [
            'credentials' => [['status' => 'ERROR', 'message' => 'Invalid credentials, or your User account maybe inactive'], 200, true],
            'user does not exist' => [['status' => 'ERROR', 'message' => "User doesn't exist"], 401, true],
            'another domain' => [['status' => 'ERROR', 'message' => "Website doesn't exist for example.com.bd"], 200, true],
            'server error' => [['status' => 'ERROR', 'message' => 'Please try again'], 500, false],
            'too many' => [['status' => 'ERROR', 'message' => 'Too many requests'], 429, false],
            'page that only says so' => ["<html>Website doesn't exist for example.com</html>", 200, false],
            'blocked' => ['<html>Forbidden</html>', 403, false],
            'not found page' => ['', 404, false],
            'empty' => ['', 200, false],
            'null' => ['null', 200, false],
            'zero' => ['0', 200, false],
            'empty list' => [[], 200, false],
            'number with an error code' => ['123', 502, false],
            'redirect' => ['', 302, false],
        ];
    }

    public function test_find_does_not_trust_unreadable_details(): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => []]);

        $this->assertFalse($this->problem(fn () => $this->club->find('example.com'))->refused);
    }

    public function test_register_for_a_new_customer(): void
    {
        $this->answers([
            'customers/details' => Http::response(['status' => 'ERROR', 'message' => 'Customer not found'], 500),
            'customers/signup' => 11, 'contacts/add' => 22, 'domains/register' => ['status' => 'Success', 'entityid' => '33'],
        ]);

        $this->club->register('example.com', 2, ['ns1.demo.test', 'ns2.demo.test'], Contact::from(['address' => '1 [0] Road & Son', 'postcode' => ''] + $this->owner()));

        $address = [
            'name' => 'Test Person', 'company' => 'N/A', 'city' => 'Dhaka', 'state' => 'N/A', 'country' => 'BD', 'zipcode' => '00000',
            'phone-cc' => '880', 'phone' => '1700000000', 'address-line-1' => '1 [0] Road & Son',
        ];
        $signup = $this->sent('customers/signup');
        $password = $signup['passwd'];
        $this->assertIsString($password);
        $this->assertMatchesRegularExpression('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z\d]).{9,16}$/D', $password);
        $this->assertEquals(['username' => 'owner@example.test', 'passwd' => $password, 'lang-pref' => 'en'] + $address, $signup);
        $this->assertEquals(['customer-id' => '11', 'type' => 'Contact', 'email' => 'owner@example.test'] + $address, $this->sent('contacts/add'));

        $request = $this->request('domains/register');
        $this->assertSame('POST', $request->method());
        $this->assertSame('https://test.httpapi.com/api/domains/register.json', $request->url());
        $this->assertTrue($request->hasHeader('Content-Type', 'application/x-www-form-urlencoded'));
        $this->assertSame(
            'domain-name=example.com&years=2&ns=ns1.demo.test&ns=ns2.demo.test&customer-id=11&reg-contact-id=22&admin-contact-id=22&tech-contact-id=22&billing-contact-id=22'
            .'&invoice-option=NoInvoice&protect-privacy=false&auth-userid=765432&api-key=KEY-abc123',
            $request->body(),
        );
    }

    public function test_transfer_for_a_known_customer_with_a_long_address(): void
    {
        $this->answers(['customers/details' => ['customerid' => '11'], 'contacts/add' => '22', 'domains/transfer' => ['status' => 'AdminApproved']]);
        $address = trim(str_repeat("Some Long Road\n", 7));

        $this->club->transfer('example.com', 'a+b&c=d', ['ns1.demo.test'], Contact::from(['address' => $address, 'company' => 'Demo Ltd'] + $this->owner()));

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'customers/signup'));
        $contact = $this->sent('contacts/add');
        $this->assertSame('Demo Ltd', $contact['company']);
        $this->assertSame('Some Long Road Some Long Road Some Long Road Some Long Road Some', $contact['address-line-1']);
        $this->assertSame('Long Road Some Long Road Some Long Road', $contact['address-line-2']);
        $this->assertSame('a+b&c=d', $this->sent('domains/transfer')['auth-code']);
    }

    public function test_no_customer_is_made_when_the_search_for_one_gets_no_answer(): void
    {
        $this->answers(['customers/details' => Http::response('', 503)]);

        $this->assertFalse($this->problem(fn () => $this->register())->refused);
        Http::assertSentCount(1);
    }

    public function test_renew_nameservers_and_lock(): void
    {
        $done = ['status' => 'Success'];
        $this->answers([
            'domains/orderid' => 123, 'domains/renew' => ['actionstatus' => 'Success'], 'domains/modify-ns' => $done,
            'domains/enable-theft-protection' => $done, 'domains/disable-theft-protection' => $done,
        ]);

        $this->club->renew('example.com', 3, CarbonImmutable::createFromTimestamp(1800000000, 'Asia/Dhaka'));
        $this->club->setNameservers('example.com', ['a.demo.test', 'b.demo.test']);
        $this->club->setLock('example.com', true);
        $this->club->setLock('example.com', false);

        $this->assertSame(['order-id' => '123', 'years' => '3', 'exp-date' => '1800000000', 'invoice-option' => 'NoInvoice'], $this->sent('domains/renew'));
        $this->assertSame(['order-id' => '123', 'ns' => ['a.demo.test', 'b.demo.test']], $this->sent('domains/modify-ns'));
        $this->assertSame(['order-id' => '123'], $this->sent('domains/enable-theft-protection'));
        $this->assertSame(['order-id' => '123'], $this->sent('domains/disable-theft-protection'));
    }

    public function test_a_change_of_a_domain_that_is_not_there_is_refused(): void
    {
        $this->answers(['domains/orderid' => self::NOT_THERE]);

        $this->assertTrue($this->problem(fn () => $this->club->setLock('example.com', true))->refused);
    }

    public function test_the_auth_code(): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => ['currentstatus' => 'Active', 'domsecret' => 'S3cret']]);
        $this->assertSame('S3cret', $this->club->authCode('example.com'));
    }

    public function test_an_empty_auth_code_is_an_error(): void
    {
        $this->answers(['domains/orderid' => 123, 'domains/details' => ['currentstatus' => 'Active', 'domsecret' => '']]);
        $this->problem(fn () => $this->club->authCode('example.com'));
    }

    /** @param array<string, string> $answer */
    #[DataProvider('errors')]
    public function test_each_kind_of_error_of_a_change(array $answer, int $http, bool $refused): void
    {
        $this->answers(['customers/details' => ['customerid' => '11'], 'contacts/add' => 22, 'domains/register' => Http::response($answer, $http)]);

        $problem = $this->problem(fn () => $this->register());

        $this->assertSame($refused, $problem->refused);
        $this->assertStringContainsString('Low balance', $problem->getMessage());
    }

    /** @return array<string, array{array<string, string>, int, bool}> */
    public static function errors(): array
    {
        return [
            'ERROR' => [['status' => 'ERROR', 'message' => 'Low balance'], 200, true],
            'error' => [['status' => 'error', 'error' => 'Low balance'], 200, true],
            'Failed' => [['status' => 'Failed', 'actionstatusdesc' => 'Low balance'], 200, true],
            'FAILED' => [['status' => 'FAILED', 'actionstatusdesc' => 'Low balance'], 400, true],
            'only the action' => [['actionstatus' => 'Failed', 'actionstatusdesc' => 'Low balance'], 200, true],
            'with an order' => [['status' => 'Failed', 'actionstatusdesc' => 'Low balance', 'entityid' => '33'], 200, false],
            'HTTP 500' => [['status' => 'ERROR', 'message' => 'Low balance'], 500, false],
        ];
    }

    /** @param array<string, string>|string $answer */
    #[DataProvider('unreadable')]
    public function test_an_unreadable_answer_to_a_change_may_have_worked(array|string $answer, int $http): void
    {
        $this->answers(['customers/details' => ['customerid' => '11'], 'contacts/add' => 22, 'domains/register' => Http::response($answer, $http)]);

        $this->assertFalse($this->problem(fn () => $this->register())->refused);
    }

    /** @return list<array{array<string, string>|string, int}> */
    public static function unreadable(): array
    {
        return [['<html>', 200], ['', 200], ['{}', 200], ['true', 200], ['', 504], [['status' => 'Success'], 502]];
    }

    public function test_a_lost_connection_tells_nothing_secret(): void
    {
        Http::fake(fn (Request $request) => throw new ConnectionException('cURL error 28 for '.$request->url()));

        $calls = [fn () => $this->club->test(), fn () => $this->club->check('example', ['com']), fn () => $this->club->find('example.com'), fn () => $this->register()];
        foreach ($calls as $call) {
            $problem = $this->problem($call);
            $this->assertFalse($problem->refused);
            $this->assertNull($problem->getPrevious());
            $this->assertSafe((string) $problem);
        }
    }

    public function test_an_error_that_repeats_what_we_sent_is_cleaned(): void
    {
        $this->answers(['customers/details' => ['customerid' => '11'], 'contacts/add' => 22, 'domains/transfer' => fn (Request $request) => Http::response([
            'status' => 'ERROR', 'message' => 'Bad code aB&lt;1 or aB%3C1 or AB<1 at https://httpapi.com/x?'.$request->body().' by 765432 KEY-abc123.',
        ])]);
        $problem = $this->problem(fn () => $this->club->transfer('example.com', 'aB<1', ['ns1.demo.test'], Contact::from($this->owner())));

        $this->assertTrue($problem->refused);
        $this->assertSame('ResellerClub gave an error (domains/transfer): Bad code *** or *** or *** at *** by *** ***.', $problem->getMessage());
        $this->assertStringNotContainsStringIgnoringCase('aB<1', (string) $problem);
    }

    public function test_an_error_about_the_contact_has_no_personal_data(): void
    {
        $this->answers(['customers/details' => ['customerid' => '11'], 'contacts/add' => [
            'status' => 'ERROR', 'message' => 'Invalid phone 1700000000 of Test Person, owner@example.test, 1 Test Road, Dhaka 1205',
        ]]);
        $problem = $this->problem(fn () => $this->register());

        $this->assertStringContainsString('Invalid phone ***', $problem->getMessage());
        $this->assertSafe((string) $problem);
    }

    public function test_nothing_is_sent_without_credentials(): void
    {
        RegistrarSetting::query()->whereKey('resellerclub')->delete();
        Http::fake();

        $this->assertTrue($this->problem(fn () => $this->club->test())->refused);
        Http::assertNothingSent();
    }

    public function test_wrong_credentials_fail_the_test(): void
    {
        $this->answers(['domains/orderid' => ['status' => 'ERROR', 'message' => 'Invalid credentials']]);

        $this->assertStringContainsString('Invalid credentials', $this->problem(fn () => $this->club->test())->getMessage());
    }

    public function test_endings_that_need_more_facts_are_not_sold(): void
    {
        foreach (['us', 'co.uk', 'com.au', 'de', 'co', 'asia', 'pro', '.CA'] as $tld) {
            $this->assertFalse($this->club->canSell($tld), $tld);
        }
        foreach (['com', 'net', 'org', 'info', 'xyz', 'co.in', 'uk.com'] as $tld) {
            $this->assertTrue($this->club->canSell($tld), $tld);
        }
    }

    private function register(): void
    {
        $this->club->register('example.com', 1, ['ns1.demo.test', 'ns2.demo.test'], Contact::from($this->owner()));
    }

    /** @param array<string, mixed> $answers by action */
    private function answers(array $answers): void
    {
        $fakes = [];
        foreach ($answers as $action => $answer) {
            $fakes["*httpapi.com/api/{$action}.json*"] = is_int($answer) || is_array($answer) ? Http::response((string) json_encode($answer)) : $answer;
        }
        Http::fake($fakes);
    }

    private function request(string $action): Request
    {
        $pair = Http::recorded(fn (Request $request) => str_contains($request->url(), "/api/{$action}.json"))->first();
        $this->assertNotNull($pair, "{$action} was not called.");

        return $pair[0];
    }

    /** @return array<string, string|list<string>> without the credentials, which must be there */
    private function sent(string $action): array
    {
        $request = $this->request($action);
        $values = [];
        foreach (explode('&', $request->method() === 'GET' ? (string) parse_url($request->url(), PHP_URL_QUERY) : $request->body()) as $part) {
            [$key, $value] = array_map(urldecode(...), explode('=', $part, 2));
            $values[$key] = isset($values[$key]) ? [...(array) $values[$key], $value] : $value;
        }
        $this->assertSame(['765432', 'KEY-abc123'], [$values['auth-userid'] ?? null, $values['api-key'] ?? null]);
        unset($values['auth-userid'], $values['api-key']);

        return $values;
    }

    /** @param callable(): mixed $call */
    private function problem(callable $call): RegistrarException
    {
        try {
            $call();
        } catch (RegistrarException $e) {
            return $e;
        }
        $this->fail('There was no RegistrarException.');
    }

    private function assertSafe(string $text): void
    {
        foreach (['765432', 'KEY-abc123', 'httpapi.com', 'owner@example', 'Test Person', 'Test Road', '1700000000', 'Dhaka'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }
}
