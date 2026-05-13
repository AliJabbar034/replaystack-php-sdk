<?php

declare(strict_types=1);

namespace ReplayStack\Sdk\Transport;

/**
 * Default transport implemented on top of ext-curl. No third-party dependencies.
 */
final class CurlTransport implements TransportInterface
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $payload
     */
    public function post(string $url, array $headers, array $payload, float $timeoutSeconds): TransportResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($body === false) {
            throw new \RuntimeException('Failed to encode ReplayStack payload to JSON.');
        }

        $curlHeaders = [];
        foreach ($headers as $name => $value) {
            $curlHeaders[] = $name . ': ' . $value;
        }

        $ch = curl_init();
        if ($ch === false) {
            throw new \RuntimeException('curl_init() failed.');
        }

        try {
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $curlHeaders,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS => max(1, (int) round($timeoutSeconds * 1000)),
                CURLOPT_CONNECTTIMEOUT_MS => max(1, (int) round($timeoutSeconds * 1000)),
                CURLOPT_NOSIGNAL => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_ACCEPT_ENCODING => '',
            ]);

            $response = curl_exec($ch);
            if ($response === false) {
                $err = curl_error($ch) ?: 'curl request failed';
                throw new \RuntimeException("ReplayStack transport error: {$err}");
            }
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            return new TransportResponse($status, is_string($response) ? $response : '');
        } finally {
            curl_close($ch);
        }
    }
}
