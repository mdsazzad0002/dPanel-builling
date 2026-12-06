<?php

namespace App\Services\Domains;

use Carbon\CarbonImmutable;

/** A domain as the registrar has it now. */
final readonly class RegistrarDomain
{
    /**
     * @param  bool  $isActive  false while it is being registered or transferred
     * @param  list<string>  $nameservers
     * @param  bool|null  $isLocked  null when the registrar does not say
     */
    public function __construct(
        public bool $isActive,
        public ?CarbonImmutable $expiresAt,
        public array $nameservers = [],
        public ?bool $isLocked = null,
        public ?CarbonImmutable $registeredAt = null,
    ) {}
}
