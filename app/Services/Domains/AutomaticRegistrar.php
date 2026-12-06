<?php

namespace App\Services\Domains;

use Carbon\CarbonImmutable;

/**
 * Has an API. Every method throws a RegistrarException when it did not work;
 * `refused` tells if the registrar said no, or if we do not know what happened.
 */
interface AutomaticRegistrar extends Registrar
{
    /** Are the credentials right? Changes nothing. */
    public function test(): void;

    /** The domain as it is in our own account there; null when it is not in it. */
    public function find(string $name): ?RegistrarDomain;

    /** @param list<string> $nameservers */
    public function register(string $name, int $years, array $nameservers, Contact $owner): void;

    /** @param list<string> $nameservers */
    public function transfer(string $name, string $authCode, array $nameservers, Contact $owner): void;

    /** @param CarbonImmutable $expiresAt the end date before the renewal, so that a repeat cannot add years twice */
    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void;

    /** @param list<string> $nameservers */
    public function setNameservers(string $name, array $nameservers): void;

    /** A locked domain cannot be moved to another registrar. */
    public function setLock(string $name, bool $locked): void;

    /** The code that lets the owner move it to another registrar. */
    public function authCode(string $name): string;
}
