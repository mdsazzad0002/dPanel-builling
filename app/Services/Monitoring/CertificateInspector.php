<?php

namespace App\Services\Monitoring;

use Carbon\CarbonImmutable;

class CertificateInspector
{
    /** When the certificate at an https:// address expires; null when there is none to read. */
    public function expiresAt(string $url): ?CarbonImmutable
    {
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return null;
        }

        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?: 443;
        // Only reads the certificate; nothing is sent, so an invalid one is fine here.
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'peer_name' => $host,
        ]]);
        $socket = @stream_socket_client("ssl://{$host}:{$port}", $code, $message, 5, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return null;
        }

        $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);
        $details = $certificate ? openssl_x509_parse($certificate) : false;

        return $details ? CarbonImmutable::createFromTimestamp($details['validTo_time_t']) : null;
    }
}
