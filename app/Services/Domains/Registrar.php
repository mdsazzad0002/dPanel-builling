<?php

namespace App\Services\Domains;

use App\Enums\Availability;

/**
 * A place where domains are registered. To add one, write a class that
 * implements this (or AutomaticRegistrar) and list it in config/billing.php;
 * the settings form and the choice for each ending follow by themselves.
 * With only this interface, the staff do the work by hand.
 */
interface Registrar
{
    /** Stored with every domain, so it never changes. */
    public function key(): string;

    public function name(): string;

    /**
     * What an administrator has to fill in. A `secret` never goes back to the browser.
     *
     * @return list<array{name: string, label: string, type: 'text'|'secret'}>
     */
    public function fields(): array;

    /** Some endings need extra facts about the owner that we do not ask for. */
    public function canSell(string $tld): bool;

    /**
     * @param  list<string>  $tlds
     * @return array<string, Availability> by ending
     *
     * @throws RegistrarException
     */
    public function check(string $label, array $tlds): array;
}
