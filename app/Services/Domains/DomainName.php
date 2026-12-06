<?php

namespace App\Services\Domains;

use App\Models\Tld;

/** What somebody typed, split into the part they choose and an ending that we sell. */
final readonly class DomainName
{
    private function __construct(public string $label, public ?Tld $tld) {}

    /**
     * Takes `example`, `example.com` and `https://www.example.com/page`. Only
     * a-z, 0-9 and hyphens: names in other scripts are not sold.
     *
     * @param  iterable<Tld>  $tlds
     * @return self|null null when it cannot be a domain name
     */
    public static function parse(string $text, iterable $tlds): ?self
    {
        $name = strtolower(trim($text));
        if (preg_match('/\s/', $name) === 1) {
            return null;
        }
        $name = (string) preg_replace('~^[a-z]+://~', '', $name);
        $name = rtrim((string) preg_replace('~[/?#:].*$~', '', $name), '.');
        $name = (string) preg_replace('~^www\.(?=[^.]+\.)~', '', $name);

        $found = null;
        foreach ($tlds as $tld) {
            if (str_ends_with($name, '.'.$tld->name) && strlen($tld->name) > strlen($found->name ?? '')) {
                $found = $tld;
            }
        }
        // With an ending that we do not sell, the first part is what they want.
        $label = $found !== null ? substr($name, 0, -strlen($found->name) - 1) : explode('.', $name)[0];
        $isValid = preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/D', $label) === 1 && ! str_starts_with(substr($label, 2), '--') && strlen($label) > 1;

        return $isValid ? new self($label, $found) : null;
    }

    /**
     * Null unless it is a whole name with one of these endings.
     *
     * @param  iterable<Tld>  $tlds
     */
    public static function full(string $text, iterable $tlds): ?self
    {
        $name = self::parse($text, $tlds);

        return $name?->tld !== null && $name->toString() === strtolower(trim($text)) ? $name : null;
    }

    public function toString(): string
    {
        return $this->label.'.'.$this->tld?->name;
    }
}
