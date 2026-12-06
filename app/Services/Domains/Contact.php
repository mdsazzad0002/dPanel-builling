<?php

namespace App\Services\Domains;

use App\Support\PhoneNumber;

/** The owner of a domain, as registrars want it. */
final readonly class Contact
{
    public function __construct(
        public string $name,
        public string $email,
        public ?string $company,
        public PhoneNumber $phone,
        public string $address,
        public string $city,
        public ?string $state,
        public string $postcode,
        public string $country,
    ) {}

    /** @param array<string, string|null> $details a name, an email and the fields of a ClientProfile */
    public static function from(array $details): self
    {
        $text = fn (string $key) => trim((string) ($details[$key] ?? ''));

        return new self(
            $text('name'),
            $text('email'),
            $text('company') ?: null,
            PhoneNumber::parse($text('phone')) ?? throw new RegistrarException('The phone number of the customer has no country code.', true),
            $text('address'),
            $text('city'),
            $text('state') ?: null,
            $text('postcode'),
            $text('country'),
        );
    }
}
