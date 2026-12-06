<?php

namespace Tests\Feature\Domains;

use App\Enums\DomainAction;
use App\Enums\DomainStatus;
use App\Models\RegistrarSetting;
use App\Models\Setting;
use App\Models\Tld;
use App\Models\TldPrice;
use App\Services\Domains\RegistrarException;
use App\Services\Domains\RegistrarManager;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;

class DomainSettingTest extends DomainTestCase
{
    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function input(array $changes = []): array
    {
        return $changes + [
            'name' => 'net', 'registrar' => 'fake', 'max_years' => '5', 'is_active' => 'on', 'sort_order' => '3',
            'prices' => [
                'BDT' => ['register' => '1500.5', 'renew' => '1800', 'transfer' => ''],
                'USD' => ['register' => '', 'renew' => '', 'transfer' => ''],
            ],
        ];
    }

    public function test_only_administrators_get_in(): void
    {
        $tld = $this->com->id;
        $requests = [
            ['get', '/admin/tlds'], ['get', '/admin/tlds/create'], ['post', '/admin/tlds'], ['get', "/admin/tlds/{$tld}/edit"], ['put', "/admin/tlds/{$tld}"], ['delete', "/admin/tlds/{$tld}"],
            ['get', '/admin/domain-settings'], ['put', '/admin/domain-settings'], ['put', '/admin/domain-settings/registrars/fake'], ['post', '/admin/domain-settings/registrars/fake/test'],
        ];
        foreach ($requests as [$method, $url]) {
            $this->{$method}($url)->assertRedirect('/login');
        }
        foreach ($requests as [$method, $url]) {
            $this->actingAs($this->client)->{$method}($url)->assertForbidden();
        }
        $this->assertModelExists($this->com);
        $this->assertSame([], $this->registrar->calls);
    }

    public function test_an_ending_is_stored_clean_with_exact_prices(): void
    {
        $this->actingAs($this->admin)->post('/admin/tlds', $this->input(['name' => ' .Net.BD ']))->assertSessionHasNoErrors()->assertRedirect('/admin/tlds');

        $tld = Tld::query()->where('name', 'net.bd')->firstOrFail();
        $this->assertSame(['fake', 5, true, 3], [$tld->registrar, $tld->max_years, $tld->is_active, $tld->sort_order]);
        $price = $tld->prices()->sole();
        $this->assertSame(['BDT', 150050, 180000, null], [$price->currency->value, $price->register, $price->renew, $price->transfer]);

        $this->get("/admin/tlds/{$tld->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/tlds/Edit')
            ->where('tld.prices.BDT', ['register' => '1500.50', 'renew' => '1800.00', 'transfer' => ''])
            ->where('tld.is_used', false));
        $this->get('/admin/tlds/create')->assertInertia(fn (AssertableInertia $page) => $page->where('tld', null)->has('registrars', 2));
    }

    public function test_an_update_replaces_the_prices_and_keeps_the_name(): void
    {
        $this->actingAs($this->admin)->put("/admin/tlds/{$this->com->id}", $this->input(['name' => 'org', 'is_active' => null, 'prices' => [
            'BDT' => ['register' => '', 'renew' => '', 'transfer' => ''],
            'USD' => ['register' => '13', 'renew' => '15', 'transfer' => '14'],
        ]]))->assertSessionHasNoErrors()->assertRedirect('/admin/tlds');

        $this->com->refresh();
        $this->assertSame(['com', false], [$this->com->name, $this->com->is_active]);
        $price = $this->com->prices()->sole();
        $this->assertSame(['USD', 1300, 1500, 1400], [$price->currency->value, $price->register, $price->renew, $price->transfer]);
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('wrongEndings')]
    public function test_a_wrong_ending_is_refused(array $changes, string $error): void
    {
        $this->actingAs($this->admin)->post('/admin/tlds', $this->input($changes))->assertSessionHasErrors($error);
        $this->assertSame(2, Tld::query()->count());
        $this->assertSame(3, TldPrice::query()->count());
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function wrongEndings(): array
    {
        $prices = fn (?string $register, ?string $renew, ?string $transfer = null): array => ['prices' => ['USD' => ['register' => $register, 'renew' => $renew, 'transfer' => $transfer]]];

        return [
            'no name' => [['name' => '.'], 'name'],
            'not a name' => [['name' => 'co m'], 'name'],
            'two dots' => [['name' => 'com..bd'], 'name'],
            'a list as name' => [['name' => ['com']], 'name'],
            'already there' => [['name' => '.COM'], 'name'],
            'unknown registrar' => [['registrar' => 'nobody'], 'registrar'],
            'no years' => [['max_years' => '0'], 'max_years'],
            'too many years' => [['max_years' => '11'], 'max_years'],
            'for sale without a price' => [['prices' => []], 'prices'],
            'register without renew' => [$prices('10', null), 'prices.USD.renew'],
            'renew without register' => [$prices(null, '10'), 'prices.USD.register'],
            'only transfer' => [$prices(null, null, '10'), 'prices.USD.register'],
            'free' => [$prices('0', '10'), 'prices.USD.register'],
            'free transfer' => [$prices('10', '10', '0.00'), 'prices.USD.transfer'],
            'not an amount' => [$prices('1,000', '10'), 'prices.USD.register'],
            'unknown currency' => [['prices' => ['EUR' => ['register' => '1', 'renew' => '1']]], 'prices'],
        ];
    }

    public function test_an_ending_that_is_off_needs_no_price(): void
    {
        $this->actingAs($this->admin)->post('/admin/tlds', $this->input(['is_active' => null, 'prices' => []]))->assertSessionHasNoErrors();
        $this->assertFalse(Tld::query()->where('name', 'net')->firstOrFail()->is_active);
    }

    public function test_an_ending_the_registrar_cannot_sell_goes_by_hand(): void
    {
        $this->actingAs($this->admin)->post('/admin/tlds', $this->input(['name' => 'us']))->assertSessionHasErrors('registrar');
        $this->assertStringContainsString('Choose "By hand"', (string) session('errors')->first('registrar'));

        $this->post('/admin/tlds', $this->input(['name' => 'us', 'registrar' => 'manual']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tlds', ['name' => 'us', 'registrar' => 'manual']);
    }

    public function test_the_list_tells_when_a_registrar_is_off(): void
    {
        RegistrarSetting::query()->whereKey('fake')->update(['is_enabled' => false]);

        $this->actingAs($this->admin)->get('/admin/tlds')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/tlds/Index')
            ->where('tlds.0.name', 'com')->where('tlds.0.registrar', 'Fake registrar')->where('tlds.0.registrar_is_on', false)
            ->where('tlds.1.name', 'com.bd')->where('tlds.1.registrar_is_on', true)
            ->where('tlds.1.prices', [['currency' => 'BDT', 'register' => 100000, 'renew' => 100000, 'transfer' => null]]));
    }

    public function test_an_ending_goes_only_when_no_domain_needs_it(): void
    {
        $domain = $this->domain(['status' => DomainStatus::Expired]);
        $this->actingAs($this->admin)->delete("/admin/tlds/{$this->com->id}")->assertRedirect("/admin/tlds/{$this->com->id}/edit");
        $this->assertModelExists($this->com);
        $this->get("/admin/tlds/{$this->com->id}/edit")->assertInertia(fn (AssertableInertia $page) => $page->where('tld.is_used', true));

        $domain->update(['status' => DomainStatus::Closed, 'claim' => null]);
        $this->delete("/admin/tlds/{$this->com->id}")->assertRedirect('/admin/tlds');
        $this->assertModelMissing($this->com);
        $this->assertNull($domain->refresh()->tld_id);
        $this->assertSame(1, TldPrice::query()->count());
    }

    public function test_an_ending_stays_while_an_order_waits_for_its_payment(): void
    {
        $order = $this->domainOrder($this->domain(['status' => DomainStatus::Closed]), DomainAction::Register, ['domain_id' => null], 'pending');
        $this->actingAs($this->admin)->delete("/admin/tlds/{$this->com->id}");
        $this->assertModelExists($this->com);

        $order->order->update(['status' => 'cancelled']);
        $this->delete("/admin/tlds/{$this->com->id}");
        $this->assertModelMissing($this->com);
    }

    public function test_a_currency_that_domains_renew_in_keeps_its_prices(): void
    {
        $domain = $this->domain();
        $input = $this->input(['prices' => ['USD' => ['register' => '13', 'renew' => '15']]]);
        $this->actingAs($this->admin)->put("/admin/tlds/{$this->com->id}", $input)->assertSessionHasErrors('prices.BDT.renew');
        $this->assertSame(2, $this->com->prices()->count());

        $domain->update(['status' => DomainStatus::Closed, 'claim' => null]);
        $this->put("/admin/tlds/{$this->com->id}", $input)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->com->prices()->count());
    }

    public function test_default_nameservers_are_cleaned_and_can_be_empty(): void
    {
        $this->actingAs($this->admin)->put('/admin/domain-settings', ['nameservers' => " NS1.Example.com. \r\n\r\nns2.example.com\r\nns1.example.com"])->assertSessionHasNoErrors();
        $this->assertSame("ns1.example.com\nns2.example.com", Setting::read('nameservers'));

        foreach (['ns1.example.com', "ns1.example.com\nns1.example.com", "ns1.example.com\nnot_a_name", implode("\n", array_map(fn (int $i) => "ns{$i}.example.com", range(1, 7)))] as $wrong) {
            $this->put('/admin/domain-settings', ['nameservers' => $wrong])->assertSessionHasErrors('nameservers');
        }
        $this->assertSame("ns1.example.com\nns2.example.com", Setting::read('nameservers'));

        $this->put('/admin/domain-settings', ['nameservers' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Setting::read('nameservers'));
    }

    public function test_a_secret_never_goes_to_the_browser_and_is_kept_or_replaced(): void
    {
        $save = fn (array $config) => $this->actingAs($this->admin)->put('/admin/domain-settings/registrars/fake', ['is_enabled' => '1', 'is_sandbox' => '1', 'config' => $config]);
        $setting = fn () => app(RegistrarManager::class)->setting('fake');

        $save(['account' => '', 'api_key' => ''])->assertSessionHasErrors(['config.account', 'config.api_key']);
        $save(['account' => '42', 'api_key' => 'first-secret'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('first-secret', (string) RegistrarSetting::query()->whereKey('fake')->toBase()->value('config'));

        $this->get('/admin/domain-settings')->assertDontSee('first-secret')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/DomainSettings')
            ->where('nameservers', "ns1.demo.test\nns2.demo.test")
            ->where('registrars.0.is_automatic', false)
            ->where('registrars.1.is_sandbox', true)
            ->where('registrars.1.fields.0.value', '42')
            ->where('registrars.1.fields.1.value', '')
            ->where('registrars.1.fields.1.is_set', true));

        $save(['account' => '43', 'api_key' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['43', 'first-secret'], [$setting()->value('account'), $setting()->value('api_key')]);

        $save(['account' => '43', 'api_key' => 'second-secret'])->assertSessionHasNoErrors();
        $this->assertSame('second-secret', $setting()->value('api_key'));
    }

    public function test_a_registrar_can_be_switched_off(): void
    {
        $this->actingAs($this->admin)->put('/admin/domain-settings/registrars/manual', ['is_sandbox' => '1'])->assertSessionHasNoErrors();

        $setting = app(RegistrarManager::class)->setting('manual');
        $this->assertSame([false, false], [$setting->is_enabled, $setting->is_sandbox]);
        $this->put('/admin/domain-settings/registrars/nobody')->assertNotFound();
    }

    public function test_the_connection_test_uses_the_saved_details(): void
    {
        $url = '/admin/domain-settings/registrars/fake/test';
        $this->actingAs($this->admin)->post($url)->assertSessionHasErrors('test');
        $this->assertSame([], $this->registrar->calls);

        RegistrarSetting::query()->findOrFail('fake')->update(['config' => ['account' => '42', 'api_key' => 'secret']]);
        $this->post($url)->assertSessionHasNoErrors()->assertRedirect('/admin/domain-settings');
        $this->assertSame([['test', '', null]], $this->registrar->calls);

        $this->registrar->failBefore = new RegistrarException('The API key is wrong.', refused: true);
        $this->post($url)->assertSessionHasErrors(['test' => 'The API key is wrong.']);
    }

    public function test_only_an_automatic_registrar_can_be_tested(): void
    {
        $this->actingAs($this->admin)->post('/admin/domain-settings/registrars/manual/test')->assertNotFound();
        $this->post('/admin/domain-settings/registrars/nobody/test')->assertNotFound();
    }
}
