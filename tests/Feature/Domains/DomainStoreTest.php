<?php

namespace Tests\Feature\Domains;

use App\Enums\Currency;
use App\Enums\DomainAction;
use App\Models\ClientProfile;
use App\Models\DomainOrder;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RegistrarSetting;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\Services\Domains\RegistrarException;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

class DomainStoreTest extends DomainTestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function order(array $changes = [], ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->client)->post(route('domains.order.store'), $changes + $this->details() + [
            'name' => 'example.com', 'action' => 'register', 'years' => 1, 'currency' => 'BDT', 'total' => 150000,
        ]);
    }

    public function test_without_a_search_the_prices_are_shown(): void
    {
        $this->get(route('domains.search'))->assertOk()->assertInertia(fn ($page) => $page->component('store/domains/Search')
            ->where('q', '')->where('is_valid', true)->where('exact', null)->has('others', 0)->has('prices', 2)
            ->where('prices.0', ['tld' => 'com', 'register' => 150000, 'renew' => 180000, 'transfer' => 160000])
            ->where('currency', 'BDT')->where('currencies', ['BDT', 'USD']));
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('sells_domains', true));
    }

    public function test_the_exact_name_comes_first(): void
    {
        $this->get(route('domains.search', ['q' => 'https://www.Example.com.bd/page']))->assertInertia(fn ($page) => $page
            ->where('exact.name', 'example.com.bd')->where('exact.availability', 'likely')
            ->has('others', 1)->where('others.0.name', 'example.com')->where('others.0.availability', 'available')->where('others.0.price.register', 150000));
    }

    public function test_only_a_label_or_another_ending_shows_all_endings(): void
    {
        $this->get(route('domains.search', ['q' => 'example']))->assertInertia(fn ($page) => $page
            ->where('exact', null)->where('is_other_ending', false)->has('others', 2));
        $this->get(route('domains.search', ['q' => 'example.org']))->assertInertia(fn ($page) => $page
            ->where('exact', null)->where('is_other_ending', true)->has('others', 2)->where('others.0.name', 'example.com'));
    }

    #[DataProvider('junk')]
    public function test_junk_is_not_a_domain(string $text): void
    {
        $this->registrar->checkFails = new RegistrarException('Nobody should be asked.');
        $this->get('/domains/search?q='.$text)->assertOk()->assertInertia(fn ($page) => $page
            ->where('is_valid', false)->where('exact', null)->has('others', 0)->has('prices', 2));
    }

    /** @return array<string, array{string}> */
    public static function junk(): array
    {
        return ['signs' => ['%21%3F'], 'one letter' => ['a.com'], 'hyphen' => ['-a-.com'], 'bytes' => ['%FF%FEabc'], 'script' => ['%E0%A6%AC%E0%A6%BE.com'], 'long' => [str_repeat('a', 5000)]];
    }

    public function test_arrays_in_the_address_do_no_harm(): void
    {
        $this->get('/domains/search?q[]=a&currency[]=b')->assertOk();
        $this->actingAs($this->client)->get('/domains/order?name[]=a')->assertNotFound();
        $this->get('/domains/order?name=example.com&action[]=a')->assertNotFound();
        $this->get('/domains/order?name=example.com&years[]=2&currency[]=b')->assertOk();
    }

    public function test_a_taken_domain_can_be_transferred_unless_we_have_it(): void
    {
        $this->registrar->taken = ['other.com'];
        $this->get(route('domains.search', ['q' => 'other.com']))->assertInertia(fn ($page) => $page
            ->where('exact.availability', 'taken')->where('exact.price.transfer', 160000));

        $this->domain();
        $this->get(route('domains.search', ['q' => 'example.com']))->assertInertia(fn ($page) => $page
            ->where('exact.availability', 'taken')->where('exact.price.transfer', null));
    }

    public function test_the_page_works_when_the_registrar_does_not(): void
    {
        Exceptions::fake();
        $this->registrar->checkFails = new RegistrarException('Down.');
        $this->get(route('domains.search', ['q' => 'example.com']))->assertOk()->assertInertia(fn ($page) => $page
            ->where('exact.availability', 'unknown')->where('others.0.availability', 'likely'));
        Exceptions::assertReported(RegistrarException::class);

        $this->order()->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_currency_is_kept_and_endings_without_a_price_are_left_out(): void
    {
        $this->get(route('domains.search', ['q' => 'example', 'currency' => 'USD']))->assertInertia(fn ($page) => $page
            ->where('currency', 'USD')->has('others', 1)->where('others.0.price.register', 1299));
        // They asked for this one, so it is there, without a price.
        $this->get(route('domains.search', ['q' => 'example.com.bd']))->assertInertia(fn ($page) => $page
            ->where('currency', 'USD')->where('exact.name', 'example.com.bd')->where('exact.price', null));
        $this->get(route('home'))->assertSessionHas('currency', 'USD');
    }

    public function test_not_more_than_twenty_endings_are_checked(): void
    {
        foreach (range(10, 34) as $number) {
            Tld::query()->create(['name' => "t{$number}", 'registrar' => 'fake', 'sort_order' => $number])
                ->prices()->create(['currency' => 'BDT', 'register' => 100, 'renew' => 100]);
        }
        $this->get(route('domains.search', ['q' => 'example.t34']))->assertInertia(fn ($page) => $page
            ->where('exact.name', 'example.t34')->has('others', 19)->where('has_more', true));
        $this->get(route('domains.search'))->assertInertia(fn ($page) => $page->has('prices', 27));
    }

    public function test_the_order_page(): void
    {
        Setting::write(['tax_name' => 'VAT', 'tax_rate' => '5']);
        $this->actingAs($this->client)->get(route('domains.order.show', ['name' => 'example.com', 'years' => 3]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('store/domains/Checkout')
                ->where('action', 'register')->where('years', 3)->where('max_years', 10)->where('availability', 'available')
                ->where('quote.subtotal', 450000)->where('quote.tax', 22500)->where('quote.total', 472500)
                ->where('renew_price', 180000)->where('nameservers', ['ns1.demo.test', 'ns2.demo.test']));
        $this->get(route('domains.order.show', ['name' => 'example.com', 'action' => 'transfer', 'years' => 3, 'currency' => 'USD']))
            ->assertInertia(fn ($page) => $page->where('years', 1)->where('max_years', 1)->where('quote.subtotal', 1399)->where('availability', null));
        // Not sold in that currency, and not for so many years.
        $this->get(route('domains.order.show', ['name' => 'example.com.bd', 'years' => 9, 'currency' => 'USD']))
            ->assertInertia(fn ($page) => $page->where('currency', 'BDT')->where('years', 2)->where('availability', 'likely'));
    }

    public function test_what_is_not_for_sale_is_not_found(): void
    {
        $this->actingAs($this->client);
        foreach ([['name' => 'example.org'], ['name' => 'example'], [], ['name' => 'example.com', 'action' => 'renew'], ['name' => 'example.com.bd', 'action' => 'transfer']] as $query) {
            $this->get(route('domains.order.show', $query))->assertNotFound();
        }
        $this->order(['name' => 'example.com.bd', 'action' => 'transfer', 'auth_code' => 'x'])->assertNotFound();
        $this->order(['name' => 'example.org'])->assertNotFound();
        $this->order(['action' => 'renew'])->assertSessionHasErrors('action');
    }

    public function test_a_disabled_registrar_sells_nothing(): void
    {
        RegistrarSetting::query()->update(['is_enabled' => false]);

        $this->get(route('domains.search', ['q' => 'example.com']))->assertOk()->assertInertia(fn ($page) => $page->where('sells_domains', false)->where('exact', null)->has('others', 0));
        $this->get(route('home'))->assertInertia(fn ($page) => $page->where('sells_domains', false));
        $this->actingAs($this->client)->get(route('domains.order.show', ['name' => 'example.com']))->assertNotFound();
        $this->order()->assertNotFound();
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_registration_is_ordered(): void
    {
        Setting::write(['tax_name' => 'VAT', 'tax_rate' => '5']);
        // Without a transfer a code means nothing.
        $response = $this->order(['years' => 2, 'total' => 315000, 'auth_code' => 'ignored'])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame([300000, 15000, 315000], [$invoice->subtotal, $invoice->tax, $invoice->total]);
        $item = DomainOrder::query()->sole();
        $this->assertSame([DomainAction::Register, 'example.com', 2, null], [$item->action, $item->name, $item->years, $item->auth_code]);
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], $item->nameservers);
        $this->assertSame([$this->client->email, '1205'], [$item->contact['email'] ?? null, $item->contact['postcode'] ?? null]);
        $this->assertSame('Dhaka', ClientProfile::query()->sole()->city);
        // Nothing happens before it is paid.
        $this->assertSame([], $this->registrar->calls);
        Notification::assertSentTo($this->client, InvoiceCreated::class);
    }

    public function test_a_transfer_is_ordered_with_its_code(): void
    {
        $this->registrar->taken = ['example.com'];
        $transfer = ['action' => 'transfer', 'currency' => 'USD', 'total' => 1399];
        $this->order($transfer)->assertSessionHasErrors('auth_code');
        $this->order($transfer + ['auth_code' => 'Secret-1', 'years' => 2])->assertSessionHasErrors('order');

        $response = $this->order($transfer + ['auth_code' => 'Secret-1', 'own_nameservers' => '1', 'nameservers' => [' NS1.Other.test. ', 'ns2.other.test', '']])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Secret-1', (string) $response->headers->get('Location'));
        $item = DomainOrder::query()->sole();
        $this->assertSame([DomainAction::Transfer, 'Secret-1', ['ns1.other.test', 'ns2.other.test']], [$item->action, $item->auth_code, $item->nameservers]);
        $this->assertSame(Currency::USD, $item->order->currency);
    }

    public function test_the_customer_never_pays_another_price_than_they_saw(): void
    {
        $this->com->prices()->where('currency', 'BDT')->update(['register' => 170000]);
        $this->order()->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_a_currency_without_a_price_cannot_be_used(): void
    {
        $this->order(['name' => 'example.com.bd', 'currency' => 'USD', 'total' => 100000])->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_same_domain_is_not_ordered_twice(): void
    {
        $this->order()->assertSessionHasNoErrors();
        $this->order(['name' => 'EXAMPLE.com'])->assertSessionHasErrors('order');
        $this->assertSame(1, Order::query()->count());
    }

    public function test_a_domain_of_another_customer_cannot_be_ordered(): void
    {
        $this->domain();
        $this->registrar->taken = ['gone.com'];
        $other = User::factory()->create();

        $this->order(user: $other)->assertSessionHasErrors('order');
        $this->order(['action' => 'transfer', 'auth_code' => 'x', 'total' => 160000], $other)->assertSessionHasErrors('order');
        $this->order(['name' => 'gone.com'], $other)->assertSessionHasErrors('order');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_nameservers_are_checked(): void
    {
        $servers = fn (mixed ...$names) => ['own_nameservers' => '1', 'nameservers' => $names];
        foreach ([$servers(), $servers('ns1.other.test'), $servers('ns1.other.test', 'NS1.other.test.'), $servers('ns1.other.test', '192.0.2.1'), $servers('a b', ['x']), $servers(...array_map(fn (int $i) => "ns{$i}.other.test", range(1, 7))), $servers('ns1.example.com', 'ns2.example.com')] as $wrong) {
            $this->travel(1)->minutes();
            $this->order($wrong)->assertSessionHasErrors('nameservers');
        }
        // The choice was ours, but there are none.
        Setting::write(['nameservers' => '']);
        $this->travel(1)->minutes();
        $this->order()->assertSessionHasErrors('nameservers');
        $this->get(route('domains.order.show', ['name' => 'example.com']))->assertInertia(fn ($page) => $page->where('nameservers', []));
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_owner_needs_a_country_code_and_a_postcode(): void
    {
        foreach (['01700-000000', '+0 1700000000', '+880', 'phone'] as $phone) {
            $this->order(['phone' => $phone])->assertSessionHasErrors('phone');
        }
        $this->order(['postcode' => ''])->assertSessionHasErrors('postcode');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_guests_search_but_log_in_to_order(): void
    {
        $this->get(route('domains.search', ['q' => 'example.com']))->assertOk();
        $this->get(route('domains.order.show', ['name' => 'example.com']))->assertRedirect(route('login'));
        $this->post(route('domains.order.store'), ['name' => 'example.com'])->assertRedirect(route('login'));
    }
}
