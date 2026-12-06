<?php

namespace Tests\Fakes;

use App\Enums\Availability;
use App\Services\Domains\AutomaticRegistrar;
use App\Services\Domains\Contact;
use App\Services\Domains\RegistrarDomain;
use App\Services\Domains\RegistrarException;
use Carbon\CarbonImmutable;

/** A registrar in memory. `$calls` has every change that was asked for. */
class FakeRegistrar implements AutomaticRegistrar
{
    /** @var array<string, RegistrarDomain> what is in our account */
    public array $domains = [];

    /** @var list<string> names that others have */
    public array $taken = [];

    /** @var list<array{0: string, 1: string, 2?: mixed}> */
    public array $calls = [];

    /** Thrown by the next change, before anything is done. */
    public ?RegistrarException $failBefore = null;

    /** Thrown by the next change, after it was done: the answer got lost. */
    public ?RegistrarException $failAfter = null;

    /** Thrown by check(). */
    public ?RegistrarException $checkFails = null;

    public function key(): string
    {
        return 'fake';
    }

    public function name(): string
    {
        return 'Fake registrar';
    }

    public function fields(): array
    {
        return [
            ['name' => 'account', 'label' => 'Account', 'type' => 'text'],
            ['name' => 'api_key', 'label' => 'API key', 'type' => 'secret'],
        ];
    }

    public function canSell(string $tld): bool
    {
        return $tld !== 'us';
    }

    public function check(string $label, array $tlds): array
    {
        if ($this->checkFails !== null) {
            throw $this->checkFails;
        }
        $found = [];
        foreach ($tlds as $tld) {
            $found[$tld] = in_array("{$label}.{$tld}", $this->taken, true) ? Availability::Taken : Availability::Available;
        }

        return $found;
    }

    public function test(): void
    {
        $this->change('test', '', null, fn () => null);
    }

    public function find(string $name): ?RegistrarDomain
    {
        return $this->domains[$name] ?? null;
    }

    public function register(string $name, int $years, array $nameservers, Contact $owner): void
    {
        $this->change('register', $name, $years, fn () => $this->put($name, now()->addYears($years)->toImmutable(), $nameservers));
    }

    public function transfer(string $name, string $authCode, array $nameservers, Contact $owner): void
    {
        $this->change('transfer', $name, $authCode, fn () => $this->domains[$name] = new RegistrarDomain(false, null, $nameservers));
    }

    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
    {
        $this->change('renew', $name, $years, fn () => $this->put($name, $expiresAt->addYears($years), $this->domains[$name]->nameservers));
    }

    public function setNameservers(string $name, array $nameservers): void
    {
        $this->change('nameservers', $name, $nameservers, fn () => null);
    }

    public function setLock(string $name, bool $locked): void
    {
        $this->change('lock', $name, $locked, fn () => null);
    }

    public function authCode(string $name): string
    {
        $this->change('code', $name, null, fn () => null);

        return 'SECRET-CODE';
    }

    /** @param list<string> $nameservers */
    public function put(string $name, CarbonImmutable $expiresAt, array $nameservers = ['ns1.demo.test', 'ns2.demo.test']): void
    {
        $this->domains[$name] = new RegistrarDomain(true, $expiresAt, $nameservers, true);
    }

    private function change(string $what, string $name, mixed $with, callable $do): void
    {
        $this->calls[] = [$what, $name, $with];
        [$before, $after] = [$this->failBefore, $this->failAfter];
        $this->failBefore = $this->failAfter = null;
        if ($before !== null) {
            throw $before;
        }
        $do();
        if ($after !== null) {
            throw $after;
        }
    }
}
