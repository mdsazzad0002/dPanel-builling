<?php

namespace App\Services\Domains;

use App\Enums\Availability;
use Carbon\CarbonImmutable;
use Closure;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Query;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SensitiveParameter;

/** ResellerClub and the other brands of LogicBoxes. https://manage.resellerclub.com/kb/answer/744 */
class ResellerClubRegistrar implements AutomaticRegistrar
{
    /** These want their own kind of contact, or facts such as a passport or company number. Also for com.au, co.uk and so on. */
    private const NOT_SOLD = [
        'ca', 'cn', 'co', 'de', 'es', 'eu', 'fr', 'it', 'mx', 'nl', 'nz', 'ru', 'su', 'uk', 'us', 'au', 'asia', 'br',
        'ar', 'cl', 'dk', 'fi', 'hk', 'hu', 'ie', 'jp', 'kr', 'lt', 'my', 'no', 'pt', 'ro', 're', 'se', 'sg', 'tw', 'vn', 'za',
        'aero', 'bank', 'cat', 'coop', 'insurance', 'jobs', 'law', 'museum', 'ngo', 'nyc', 'ong', 'pro', 'tel', 'travel', 'xxx',
    ];

    // The longest job is a registration for a new customer: 4 x READ, 2 x PREPARE and 1 x CHANGE,
    // after at most 5 seconds for a lock. Together that stays below the 75 seconds of FulfilDomainOrder.
    private const READ_SECONDS = 6;

    private const PREPARE_SECONDS = 7;

    private const CHANGE_SECONDS = 28;

    private const SEARCH_SECONDS = 10;

    /** What we send and the API may repeat in an error. */
    private const PRIVATE = ['auth-userid', 'api-key', 'auth-code', 'passwd', 'username', 'email', 'name', 'company', 'address-line-1', 'address-line-2', 'address-line-3', 'city', 'state', 'zipcode', 'phone'];

    public function __construct(private readonly RegistrarManager $registrars) {}

    public function key(): string
    {
        return 'resellerclub';
    }

    public function name(): string
    {
        return 'ResellerClub / LogicBoxes';
    }

    public function fields(): array
    {
        return [
            ['name' => 'reseller_id', 'label' => 'Reseller ID', 'type' => 'text'],
            ['name' => 'api_key', 'label' => 'API key', 'type' => 'secret'],
        ];
    }

    public function canSell(string $tld): bool
    {
        return ! in_array(Str::afterLast(strtolower($tld), '.'), self::NOT_SOLD, true);
    }

    public function check(string $label, array $tlds): array
    {
        if ($tlds === []) {
            return [];
        }
        $answer = $this->call('GET', 'domains/available', ['domain-name' => $label, 'tlds' => $tlds], self::SEARCH_SECONDS);
        $answer = is_array($answer) ? array_change_key_case($answer) : throw $this->unusable('domains/available');

        $found = [];
        foreach ($tlds as $tld) {
            $domain = $answer[strtolower("{$label}.{$tld}")] ?? null;
            $found[$tld] = match (is_array($domain) ? $this->word($domain, 'status') : '') {
                'available' => Availability::Available,
                'regthroughus', 'regthroughothers' => Availability::Taken,
                default => Availability::Unknown,
            };
        }

        return $found;
    }

    public function test(): void
    {
        // Also shows that we understand the answer for a domain that is not there.
        $this->orderId('example.com');
    }

    public function find(string $name): ?RegistrarDomain
    {
        $order = $this->orderId($name);
        if ($order === null) {
            return null;
        }
        $details = $this->details($order);

        $nameservers = [];
        for ($i = 1; $i <= 13; $i++) {
            $nameservers[] = $details["ns{$i}"] ?? null;
        }
        $locks = $details['orderstatus'] ?? null;

        return new RegistrarDomain(
            $this->word($details, 'currentstatus') === 'active',
            $this->time($details['endtime'] ?? null),
            Nameservers::clean($nameservers),
            $locks === null ? null : in_array('transferlock', array_map(fn ($lock) => is_string($lock) ? strtolower($lock) : '', Arr::flatten((array) $locks)), true),
            $this->time($details['creationtime'] ?? null),
        );
    }

    public function register(string $name, int $years, array $nameservers, Contact $owner): void
    {
        $this->change('domains/register', ['domain-name' => $name, 'years' => $years, 'ns' => $nameservers, ...$this->owner($owner)]);
    }

    public function transfer(string $name, #[SensitiveParameter] string $authCode, array $nameservers, Contact $owner): void
    {
        $this->change('domains/transfer', ['domain-name' => $name, 'auth-code' => $authCode, 'ns' => $nameservers, ...$this->owner($owner)]);
    }

    public function renew(string $name, int $years, CarbonImmutable $expiresAt): void
    {
        $this->change('domains/renew', [
            'order-id' => $this->existing($name),
            'years' => $years,
            'exp-date' => $expiresAt->getTimestamp(),
            'invoice-option' => 'NoInvoice',
        ]);
    }

    public function setNameservers(string $name, array $nameservers): void
    {
        $this->change('domains/modify-ns', ['order-id' => $this->existing($name), 'ns' => $nameservers]);
    }

    public function setLock(string $name, bool $locked): void
    {
        $this->change($locked ? 'domains/enable-theft-protection' : 'domains/disable-theft-protection', ['order-id' => $this->existing($name)]);
    }

    public function authCode(string $name): string
    {
        $code = $this->details($this->existing($name))['domsecret'] ?? null;

        return is_string($code) && $code !== '' ? $code : throw new RegistrarException('ResellerClub gave no transfer code for this domain.');
    }

    /** Null only when the API says that the domain is not in the account: the caller may then buy it. */
    private function orderId(string $name): ?string
    {
        // "Website doesn't exist for example.com"
        $pattern = "/\bwebsite (does not|doesn.{0,6}t) exist for\W{0,3}".preg_quote($name, '/').'(?![a-z0-9-]|\.[a-z0-9])/iu';
        $id = $this->call('GET', 'domains/orderid', ['domain-name' => $name], self::READ_SECONDS, fn (string $error) => preg_match($pattern, $error) === 1);

        return $id === null ? null : $this->id($id, 'domains/orderid');
    }

    private function existing(string $name): string
    {
        return $this->orderId($name) ?? throw new RegistrarException('This domain is not in our account at ResellerClub.', true);
    }

    /** @return array<mixed> */
    private function details(string $orderId): array
    {
        $details = $this->call('GET', 'domains/details', ['order-id' => $orderId, 'options' => 'All'], self::READ_SECONDS);

        return is_array($details) && $this->word($details, 'currentstatus') !== '' ? $details : throw $this->unusable('domains/details');
    }

    /** @return array<string, string> the customer and the contacts, made there when needed */
    private function owner(Contact $owner): array
    {
        $address = [
            'name' => $owner->name,
            'company' => $owner->company ?? 'N/A',
            'city' => $owner->city,
            'state' => $owner->state ?? 'N/A',
            'country' => $owner->country,
            'zipcode' => $owner->postcode ?: '00000',
            'phone-cc' => $owner->phone->countryCode,
            'phone' => $owner->phone->number,
        ];
        // A line has at most 64 characters there.
        foreach (explode("\n", wordwrap(Str::squish($owner->address), 64), 3) as $i => $line) {
            $address['address-line-'.($i + 1)] = str_replace("\n", ' ', $line);
        }

        // Any clear error here means "try to make one"; if it was something else, that gives the same error.
        $customer = $this->call('GET', 'customers/details', ['username' => $owner->email], self::READ_SECONDS, fn () => true);
        $customerId = $customer === null
            ? $this->id($this->call('POST', 'customers/signup', ['username' => $owner->email, 'passwd' => $this->password(), 'lang-pref' => 'en', ...$address], self::PREPARE_SECONDS), 'customers/signup')
            : $this->id(is_array($customer) ? $customer['customerid'] ?? null : null, 'customers/details');

        $contactId = $this->id($this->call('POST', 'contacts/add', ['customer-id' => $customerId, 'type' => 'Contact', 'email' => $owner->email, ...$address], self::PREPARE_SECONDS), 'contacts/add');

        return [
            'customer-id' => $customerId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
            'invoice-option' => 'NoInvoice',
            'protect-privacy' => 'false',
        ];
    }

    /** They want 9 to 16 characters with each of these kinds. Nobody needs it: customers do not log in there. */
    private function password(): string
    {
        $kinds = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '!@$#%_+?'];
        $password = '';
        for ($i = 0; $i < 16; $i++) {
            $kind = $kinds[$i % 4];
            $password .= $kind[random_int(0, strlen($kind) - 1)];
        }

        return $password;
    }

    /** @param array<string, string|int|list<string>> $params */
    private function change(string $action, #[SensitiveParameter] array $params): void
    {
        $answer = $this->call('POST', $action, $params, self::CHANGE_SECONDS);
        if (! is_array($answer) || $this->word($answer, 'status').$this->word($answer, 'actionstatus') === '') {
            throw $this->unusable($action);
        }
    }

    /**
     * @param  array<string, string|int|list<string>>  $params
     * @param  (Closure(string): bool)|null  $isNone  is this error the answer "there is none"?
     * @return mixed the decoded answer, often a bare number; null when there is none
     */
    private function call(string $method, string $action, #[SensitiveParameter] array $params, int $seconds, ?Closure $isNone = null): mixed
    {
        $setting = $this->registrars->setting($this->key());
        $params += ['auth-userid' => $setting->value('reseller_id'), 'api-key' => $setting->value('api_key')];
        if ($params['auth-userid'] === '' || $params['api-key'] === '') {
            throw new RegistrarException('The reseller ID or the API key of ResellerClub is missing.', true);
        }

        $url = ($setting->is_sandbox ? 'https://test.httpapi.com/api/' : 'https://httpapi.com/api/').$action.'.json';
        // Writes a list as ns=a&ns=b, as they want it.
        $query = Query::build($params);
        $http = Http::acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout($seconds);
        try {
            /** @var Response $response */
            $response = $method === 'GET' ? $http->get("{$url}?{$query}") : $http->withBody($query, 'application/x-www-form-urlencoded')->post($url);
        } catch (HttpClientException|TransferException) {
            // Its message holds the URL, and so the API key.
            throw new RegistrarException("No answer from ResellerClub ({$action}).");
        }

        $answer = $response->json();
        $error = is_array($answer) ? $this->error($answer, $method === 'POST') : null;
        if (is_array($answer) && $error !== null) {
            // They send some errors, also "doesn't exist", with HTTP 500.
            if ($isNone !== null && $isNone($error)) {
                return null;
            }
            // With an entityid there is an order, which may still go on.
            $refused = $response->status() < 500 && ! $response->redirect() && $response->status() !== 429 && empty($answer['entityid']);
            throw new RegistrarException("ResellerClub gave an error ({$action}): ".$this->withoutPrivate($error, $params), $refused);
        }

        return $response->successful() && $answer !== null ? $answer : throw $this->unusable($action, $response->status());
    }

    /**
     * @param  array<mixed>  $answer
     * @param  bool  $isChange  in the details of a domain, `actionstatus` is about something older
     */
    private function error(array $answer, bool $isChange): ?string
    {
        $bad = ['error', 'failed'];
        if (! in_array($this->word($answer, 'status'), $bad, true) && ! ($isChange && in_array($this->word($answer, 'actionstatus'), $bad, true))) {
            return null;
        }
        foreach (['message', 'error', 'actionstatusdesc'] as $key) {
            if (is_string($answer[$key] ?? null) && trim($answer[$key]) !== '') {
                return trim($answer[$key]);
            }
        }

        return 'no reason given';
    }

    /** @param array<string, string|int|list<string>> $params */
    private function withoutPrivate(string $error, #[SensitiveParameter] array $params): string
    {
        $values = array_filter(array_map(strval(...), array_filter(Arr::only($params, self::PRIVATE), is_scalar(...))), fn (string $value) => $value !== '' && $value !== 'N/A');
        // The longest first: a name can be a part of an address.
        usort($values, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        $error = (string) preg_replace(['~https?://\S+~i', '~[^\s@<>"\']+@[^\s@<>"\']+~'], '***', mb_scrub($error));
        foreach ($values as $value) {
            foreach (array_unique([$value, e($value), urlencode($value), rawurlencode($value)]) as $form) {
                // A short one, such as a city "Y", only as a whole word.
                $error = strlen($form) > 3
                    ? str_ireplace($form, '***', $error)
                    : (string) preg_replace('/(?<![\pL\pN])'.preg_quote($form, '/').'(?![\pL\pN])/iu', '***', $error);
            }
        }

        return Str::limit($error, 300);
    }

    private function unusable(string $action, int $status = 200): RegistrarException
    {
        return new RegistrarException("ResellerClub gave no usable answer ({$action}, HTTP {$status}).".($status === 403 ? ' Is the IP address of this server allowed there?' : ''));
    }

    private function id(mixed $value, string $action): string
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9]\d*$/D', (string) $value) === 1 ? (string) $value : throw $this->unusable($action);
    }

    /** @param array<mixed> $answer */
    private function word(array $answer, string $key): string
    {
        return is_string($answer[$key] ?? null) ? strtolower(trim($answer[$key])) : '';
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return is_numeric($value) && (int) $value > 0 ? CarbonImmutable::createFromTimestamp((int) $value, date_default_timezone_get()) : null;
    }
}
