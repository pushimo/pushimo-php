<?php

declare(strict_types=1);

namespace Pushimo\Http;

/** Default transport, built on ext-curl. Reuses one handle (keep-alive) per client. */
final class CurlTransport implements Transport
{
    private ?\CurlHandle $handle = null;

    public function send(Request $request, float $timeout, float $connectTimeout): Response
    {
        $this->handle ??= curl_init();
        $ch = $this->handle;
        curl_reset($ch);

        $headers = [];
        foreach ($request->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }
        $headers[] = 'Expect:';

        $responseHeaders = [];
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT_MS => (int) ceil($timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ceil($connectTimeout * 1000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (\count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $responseHeaders = [];
                }

                return \strlen($line);
            },
        ];
        if (\defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'https,http';
        } else {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS | CURLPROTO_HTTP;
        }
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        } elseif ($request->method === 'GET') {
            $options[CURLOPT_HTTPGET] = true;
        }
        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        if ($body === false || !\is_string($body)) {
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            throw new TransportException(
                $errno === CURLE_OPERATION_TIMEDOUT ? 'The request timed out.' : 'Could not reach Pushimo: ' . $error,
                $errno === CURLE_OPERATION_TIMEDOUT,
            );
        }

        return new Response((int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }

}
