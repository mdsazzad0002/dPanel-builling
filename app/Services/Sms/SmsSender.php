<?php

namespace App\Services\Sms;

use App\Models\Setting;
use App\Support\LoginSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsSender
{
    /**
     * @param  string  $phone  E.164, such as +8801712345678
     *
     * @throws SmsException
     */
    public function send(string $phone, string $message): void
    {
        $driver = LoginSettings::smsDriver();
        if ($driver === 'log') {
            Log::info("SMS to {$phone}: {$message}");

            return;
        }

        try {
            $response = match ($driver) {
                'twilio' => $this->twilio($phone, $message),
                'http' => $this->http($phone, $message),
                null => throw new SmsException('No SMS gateway is set up.'),
            };
        } catch (ConnectionException) {
            // The original message has the URL, and with it the API key.
            throw new SmsException('The SMS gateway could not be reached.');
        }

        if (! $response->successful()) {
            throw new SmsException("The SMS gateway answered with HTTP {$response->status()}.");
        }
        // Many gateways answer 200 to a message they refused.
        $expected = $driver === 'http' ? Setting::read('sms_http_success') : null;
        if ($expected !== null && ! str_contains($response->body(), $expected)) {
            throw new SmsException('The SMS gateway did not accept the message.');
        }
    }

    private function twilio(string $phone, string $message): Response
    {
        $sid = (string) Setting::read('twilio_sid');

        return Http::asForm()->timeout(15)
            ->withBasicAuth($sid, (string) LoginSettings::secret('twilio_token'))
            ->post('https://api.twilio.com/2010-04-01/Accounts/'.rawurlencode($sid).'/Messages.json', [
                'From' => (string) Setting::read('twilio_from'),
                'To' => $phone,
                'Body' => $message,
            ]);
    }

    private function http(string $phone, string $message): Response
    {
        parse_str((string) LoginSettings::secret('sms_http_params'), $params);
        // Filled in after parsing, so a message cannot add parameters.
        array_walk_recursive($params, function (mixed &$value) use ($phone, $message): void {
            $value = strtr((string) $value, ['{phone}' => $phone, '{digits}' => ltrim($phone, '+'), '{message}' => $message]);
        });
        $url = (string) Setting::read('sms_http_url');
        $request = Http::timeout(15)->withoutRedirecting();

        $query = http_build_query($params);

        return Setting::read('sms_http_method') === 'GET'
            ? $request->get($url, $query)
            : $request->withBody($query, 'application/x-www-form-urlencoded')->post($url);
    }
}
