<?php

namespace Tests\Feature\Domains;

use App\Models\Setting;
use App\Models\Tld;
use App\Services\Domains\Contact;
use App\Services\Domains\DomainName;
use App\Services\Domains\Nameservers;
use App\Services\Domains\RegistrarException;
use App\Support\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;

class DomainNameTest extends DomainTestCase
{
    #[DataProvider('names')]
    public function test_it_reads_what_people_type(string $text, ?string $label, ?string $ending): void
    {
        $name = DomainName::parse($text, [$this->com, $this->bd]);

        $this->assertSame([$label, $ending], [$name?->label, $name?->tld?->name]);
    }

    /** @return array<string, array{string, string|null, string|null}> */
    public static function names(): array
    {
        $long = str_repeat('a', 63);

        return [
            'only a label' => ['example', 'example', null],
            'whole name' => ['example.com', 'example', 'com'],
            'capitals, spaces and a last dot' => [" ExAmple.COM. \n", 'example', 'com'],
            'address' => ['https://www.example.com:8080/page?a=b.com#c', 'example', 'com'],
            'ending of two parts' => ['example.com.bd', 'example', 'com.bd'],
            'ending that is not sold' => ['example.org', 'example', null],
            'www is a name too' => ['www.com', 'www', 'com'],
            'digits' => ['123.com', '123', 'com'],
            'hyphens' => ['my-own--name.com', 'my-own--name', 'com'],
            'longest label' => ["{$long}.com", $long, 'com'],
            'label too long' => ["{$long}a.com", null, null],
            'one letter' => ['a.com', null, null],
            'subdomain' => ['shop.example.com', null, null],
            'hyphen first' => ['-example.com', null, null],
            'hyphen last' => ['example-.com', null, null],
            'punycode' => ['xn--e1afmkfd.com', null, null],
            'other script' => ['বাংলা.com', null, null],
            'space inside' => ['my name.com', null, null],
            'new line inside' => ["example\n.com", null, null],
            'header' => ["example.com\r\nBcc: x", null, null],
            'underscore' => ['my_name.com', null, null],
            'html' => ['<b>example</b>.com', null, null],
            'email' => ['me@example.com', null, null],
            'only an ending' => ['.com', null, null],
            'nothing' => ['', null, null],
        ];
    }

    public function test_the_longest_ending_wins_in_any_order(): void
    {
        $short = new Tld(['name' => 'bd']);
        foreach ([[$short, $this->bd], [$this->bd, $short]] as $tlds) {
            $this->assertSame('example', DomainName::parse('example.com.bd', $tlds)?->label);
            $this->assertSame('com.bd', DomainName::parse('com.bd', $tlds)?->toString());
        }
    }

    public function test_an_order_needs_the_exact_whole_name(): void
    {
        $this->assertSame('example.com', DomainName::full(' Example.COM ', [$this->com])?->toString());
        foreach (['example', 'example.org', 'www.example.com', 'https://example.com', 'example.com.', 'example.com/a', 'a.example.com', ''] as $text) {
            $this->assertNull(DomainName::full($text, [$this->com]), $text);
        }
    }

    public function test_nameservers_are_cleaned(): void
    {
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], Nameservers::clean([' NS1.demo.test. ', '', null, ['x'], 7, 'ns1.demo.test', 'ns2.demo.test']));
        $this->assertSame(['ns1.demo.test', 'ns2.demo.test'], Nameservers::default());

        Setting::write(['nameservers' => null]);
        $this->assertSame([], Nameservers::default());
    }

    /** @param list<string> $names */
    #[DataProvider('nameservers')]
    public function test_nameservers_must_be_possible(array $names, bool $isValid): void
    {
        $this->assertSame($isValid, Nameservers::areValid($names));
    }

    /** @return array<string, array{list<string>, bool}> */
    public static function nameservers(): array
    {
        $many = fn (int $count) => array_map(fn (int $i) => "ns{$i}.demo.test", range(1, $count));

        return [
            'two' => [$many(2), true],
            'six' => [$many(6), true],
            'punycode ending' => [['ns1.demo.xn--p1ai', 'ns2.demo.xn--p1ai'], true],
            'none' => [[], false],
            'one' => [$many(1), false],
            'seven' => [$many(7), false],
            'ip address' => [['ns1.demo.test', '192.0.2.1'], false],
            'no dot' => [['ns1.demo.test', 'localhost'], false],
            'empty part' => [['ns1.demo.test', 'ns2..test'], false],
            'hyphen first' => [['ns1.demo.test', '-ns2.demo.test'], false],
            'new line' => [['ns1.demo.test', "ns2.demo.test\n"], false],
            'second parameter' => [['ns1.demo.test', 'ns2.demo.test&ns=evil.test'], false],
            'too long' => [['ns1.demo.test', str_repeat('abcdefghi.', 25).'test'], false],
        ];
    }

    #[DataProvider('phones')]
    public function test_a_phone_number_is_split_after_its_country_code(string $phone, ?string $code, ?string $number): void
    {
        $parsed = PhoneNumber::parse($phone);

        $this->assertSame([$code, $number], [$parsed?->countryCode, $parsed?->number]);
    }

    /** @return array<string, array{string, string|null, string|null}> */
    public static function phones(): array
    {
        return [
            'Bangladesh' => ['+880 1700-000000', '880', '1700000000'],
            'Bangladesh with the local 0' => [' +880 (0)1700-000000', '880', '1700000000'],
            'United States' => ['+1 (202) 555-0100', '1', '2025550100'],
            'United Kingdom' => ['+44 (0)20 7946 0000', '44', '2079460000'],
            'Kazakhstan' => ['+7 701 000 0000', '7', '7010000000'],
            'Finland' => ['+358 40 0000000', '358', '400000000'],
            'Italy keeps its 0' => ['+39 06 0000 0000', '39', '0600000000'],
            'longest' => ['+880123456789012', '880', '123456789012'],
            'too long' => ['+8801234567890123', null, null],
            'too short' => ['+880123', null, null],
            'local' => ['01700-000000', null, null],
            'no plus' => ['8801700000000', null, null],
            'country code with a 0' => ['+0880 1700000000', null, null],
            'plus later' => ['0+8801700000000', null, null],
            'only a plus' => ['+', null, null],
            'nothing' => ['', null, null],
        ];
    }

    public function test_the_owner_needs_a_country_code_in_the_phone_number(): void
    {
        $owner = Contact::from(['company' => ' ', 'state' => null] + $this->owner());
        $this->assertSame(['Test Person', 'owner@example.test', null, '880', null, 'BD'], [$owner->name, $owner->email, $owner->company, $owner->phone->countryCode, $owner->state, $owner->country]);

        try {
            Contact::from(['phone' => '01700-000000'] + $this->owner());
            $this->fail('It was not refused.');
        } catch (RegistrarException $e) {
            $this->assertTrue($e->refused);
            $this->assertStringNotContainsString('01700', $e->getMessage());
        }
    }
}
