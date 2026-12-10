<?php

namespace App\Support\Http;

use Closure;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/**
 * Fetches a URL that a user (or a page a user pointed at) gave us, without
 * letting it reach anything an outsider could not reach themselves.
 *
 * - only http and https;
 * - the host must resolve to public addresses only (see PublicIp), and the
 *   connection is pinned to exactly those addresses so a second DNS answer
 *   cannot send it somewhere else;
 * - redirects are followed by hand, a few at most, and every hop is checked
 *   the same way;
 * - a timeout and a maximum body size apply.
 *
 * Every failure is a RuntimeException with a message that may be shown to
 * the user.
 */
final class SafeFetcher
{
    private const MAX_REDIRECTS = 5;

    private const TIMEOUT_SECONDS = 20;

    private const CONNECT_TIMEOUT_SECONDS = 10;

    private const REFUSED = 'Deze URL kan niet worden opgehaald.';

    private const TOO_LARGE = 'De pagina is te groot om op te halen.';

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  Returns the IP addresses of a host; DNS when omitted.
     */
    public function __construct(private ?Closure $resolver = null) {}

    /**
     * @param  array<string, string>  $headers
     *
     * @throws RuntimeException
     */
    public function get(string $url, array $headers, int $maxBytes): string
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $uri = $this->parse($url);
            [$response, $body] = $this->send($uri, $this->publicAddressesOf($uri->getHost()), $headers, $maxBytes);

            if ($response->redirect() && $response->header('Location') !== '') {
                $url = $this->resolveRedirect($uri, $response->header('Location'));

                continue;
            }

            if (! $response->successful()) {
                throw new RuntimeException("URL gaf status {$response->status()}.");
            }

            return $body;
        }

        throw new RuntimeException('Deze URL verwijst te vaak door.');
    }

    /**
     * Only plain http(s) URLs with an ordinary host name or IP address, and
     * without credentials. The URL is rebuilt from its parts, so what is
     * checked here is exactly what gets requested.
     */
    private function parse(string $url): Uri
    {
        try {
            $uri = new Uri(trim($url));
        } catch (InvalidArgumentException) {
            throw new RuntimeException(self::REFUSED);
        }

        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $uri->getUserInfo() !== '') {
            throw new RuntimeException(self::REFUSED);
        }

        $host = rtrim($uri->getHost(), '.');

        if (preg_match('/[^\x21-\x7e]/', $host) === 1) {
            $host = function_exists('idn_to_ascii')
                ? (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46)
                : '';
        }

        if ($this->ipLiteral($host) === null && ! $this->isHostName($host)) {
            throw new RuntimeException(self::REFUSED);
        }

        return $uri->withHost($host)->withFragment('');
    }

    /**
     * The address when the host is written as one ("1.2.3.4" or "[2001:db8::1]").
     */
    private function ipLiteral(string $host): ?string
    {
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $address = substr($host, 1, -1);

            return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? $address : null;
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? $host : null;
    }

    /**
     * A DNS name whose last label starts with a letter. That keeps out the
     * odd spellings of an IPv4 address ("127.1", "0x7f.0.0.1", "2130706433")
     * that the HTTP client would otherwise read as an address.
     */
    private function isHostName(string $host): bool
    {
        return strlen($host) <= 253
            && preg_match('/^([a-z0-9_]([a-z0-9_-]{0,61}[a-z0-9_])?\.)*[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/i', $host) === 1;
    }

    /**
     * The addresses to connect to. Empty when the host already is an IP
     * address. Refuses the host when any of its addresses is not public.
     *
     * @return list<string>
     */
    private function publicAddressesOf(string $host): array
    {
        $literal = $this->ipLiteral($host);

        if ($literal !== null) {
            if (! PublicIp::isPublic($literal)) {
                throw new RuntimeException(self::REFUSED);
            }

            return [];
        }

        $addresses = $this->resolver !== null ? ($this->resolver)($host) : $this->lookUp($host);

        if ($addresses === []) {
            throw new RuntimeException('Kon de URL niet ophalen: de host is niet gevonden.');
        }

        foreach ($addresses as $address) {
            if (! PublicIp::isPublic($address)) {
                throw new RuntimeException(self::REFUSED);
            }
        }

        return $addresses;
    }

    /**
     * @return list<string>
     */
    private function lookUp(string $host): array
    {
        $addresses = [];

        // Asked separately: a name server that fails on one type must not hide the other.
        foreach ([DNS_A => 'ip', DNS_AAAA => 'ipv6'] as $type => $field) {
            foreach (@dns_get_record($host, $type) ?: [] as $record) {
                if (isset($record[$field])) {
                    $addresses[] = $record[$field];
                }
            }
        }

        return array_values(array_unique($addresses));
    }

    /**
     * @param  list<string>  $addresses
     * @param  array<string, string>  $headers
     * @return array{0: Response, 1: string}
     */
    private function send(Uri $uri, array $addresses, array $headers, int $maxBytes): array
    {
        $received = '';
        $tooLarge = false;

        $curl = [
            // Counts the body after decompression and stops the download at the limit.
            CURLOPT_WRITEFUNCTION => function ($handle, string $chunk) use (&$received, &$tooLarge, $maxBytes): int {
                if (strlen($received) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;

                    return 0;
                }

                $received .= $chunk;

                return strlen($chunk);
            },
        ];

        if ($addresses !== []) {
            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
            $curl[CURLOPT_RESOLVE] = [$uri->getHost().':'.$port.':'.implode(',', $addresses)];
        }

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->withHeaders($headers)
                ->withoutRedirecting()
                ->withOptions(['curl' => $curl])
                ->get((string) $uri);
        } catch (HttpClientException|TransferException $e) {
            throw new RuntimeException($tooLarge ? self::TOO_LARGE : 'Kon de URL niet ophalen: '.$e->getMessage());
        }

        // A faked client (tests) never calls the write function; its body is on the response.
        $body = $received !== '' ? $received : $response->body();

        if ($tooLarge || strlen($body) > $maxBytes) {
            throw new RuntimeException(self::TOO_LARGE);
        }

        return [$response, $body];
    }

    private function resolveRedirect(Uri $from, string $location): string
    {
        try {
            return (string) UriResolver::resolve($from, new Uri($location));
        } catch (InvalidArgumentException) {
            throw new RuntimeException(self::REFUSED);
        }
    }
}
