<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

use App\Constants;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Asks a domain's own registry when it expires, over RDAP, the public service that replaced WHOIS.
 *
 * @phpstan-type Answer array{domain: string|null, expires: int|null, note: string}
 */
final class Registry
{
    /** The list, kept by IANA, of the registry that answers for each ending. */
    private const LIST = 'https://data.iana.org/rdap/dns.json';
    private const TIMEOUT = 8;

    /** @var array<string, string> ending => address; empty while it is not known */
    private array $servers = [];
    private bool $asked = false;

    public function __construct(private readonly HttpClientInterface $client)
    {
    }

    /**
     * @param array<string, string> $servers the list as it was kept, or nothing to ask for it again
     */
    public function use(array $servers): void
    {
        $this->servers = $servers;
        $this->asked = false;
    }

    /**
     * @return array<string, string>
     */
    public function servers(): array
    {
        if ($this->servers !== [] || $this->asked) {
            return $this->servers;
        }

        $this->asked = true;
        // Another list is only for tests.
        $list = getenv('CUSTOMER_DOMAINS_REGISTRIES');
        $services = $this->get(\is_string($list) && $list !== '' ? $list : self::LIST)['body']['services'] ?? [];

        foreach (\is_array($services) ? $services : [] as $service) {
            [$endings, $addresses] = \is_array($service) ? [self::texts($service[0] ?? []), self::texts($service[1] ?? [])] : [[], []];
            $secure = array_values(array_filter($addresses, static fn (string $address): bool => str_starts_with($address, 'https://')));
            $address = $secure[0] ?? $addresses[0] ?? null;

            if ($address === null) {
                continue;
            }

            foreach ($endings as $ending) {
                $this->servers[strtolower($ending)] = rtrim($address, '/') . '/';
            }
        }

        return $this->servers;
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $list): array
    {
        return \is_array($list) ? array_values(array_filter($list, static fn (mixed $one): bool => \is_string($one))) : [];
    }

    /**
     * The note is empty, or the reason there is no date: "unpublished" (the registry keeps it private), "unknown" (no
     * such domain) or "unreachable".
     *
     * @param string $name the domain itself, or any name under it
     * @return Answer
     */
    public function read(string $name): array
    {
        $servers = $this->servers();

        if ($servers === []) {
            return self::nothing('unreachable');
        }

        $labels = explode('.', $name);
        $server = $servers[end($labels)] ?? null;

        if ($server === null) {
            return self::nothing('unpublished');
        }

        $found = self::nothing('unknown');

        // shop.example.co.uk: first co.uk, which is nobody's domain, then example.co.uk. Some registries answer for co.uk
        // too, without a date, so an answer like that is only taken when no longer name has one.
        for ($take = 2; $take <= min(\count($labels), 4); $take++) {
            $domain = implode('.', \array_slice($labels, -$take));
            $answer = $this->get($server . 'domain/' . $domain);

            if ($answer['status'] === 200 && ($answer['body']['objectClassName'] ?? '') === 'domain') {
                $expires = self::expiry($answer['body']);
                $found = ['domain' => $domain, 'expires' => $expires, 'note' => $expires === null ? 'unpublished' : ''];

                if ($expires !== null) {
                    return $found;
                }
            } elseif (!\in_array($answer['status'], [200, 400, 404, 422], true)) {
                return self::nothing('unreachable');
            }
        }

        return $found;
    }

    /**
     * @return Answer
     */
    private static function nothing(string $note): array
    {
        return ['domain' => null, 'expires' => null, 'note' => $note];
    }

    /**
     * @param array<mixed> $body
     */
    private static function expiry(array $body): ?int
    {
        foreach ((array) ($body['events'] ?? []) as $event) {
            if (\is_array($event) && ($event['eventAction'] ?? '') === 'expiration' && \is_string($event['eventDate'] ?? null)) {
                $time = strtotime($event['eventDate']);

                return $time === false ? null : $time;
            }
        }

        return null;
    }

    /**
     * @return array{status: int, body: array<mixed>} the status is 0 when there was no answer
     */
    private function get(string $url): array
    {
        try {
            $answer = $this->client->request('GET', $url, [
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
                'max_redirects' => 3,
                'headers' => [
                    'Accept' => 'application/rdap+json, application/json',
                    'User-Agent' => Constants::SOFTWARE . '/' . Constants::VERSION . ' (customer domains plugin)',
                ],
            ]);
            $status = $answer->getStatusCode();
            $body = json_decode($answer->getContent(false), true);
        } catch (ExceptionInterface) {
            return ['status' => 0, 'body' => []];
        }

        return ['status' => $status, 'body' => \is_array($body) ? $body : []];
    }
}
