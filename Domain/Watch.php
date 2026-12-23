<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

use App\Configuration\SystemConfiguration;
use App\Entity\Customer;

/**
 * Reads the dates of the customers' addresses, and says which of them to write about.
 *
 * @phpstan-type Known array{customer: Customer, address: string, domain: string|null, domainExpires: int|null, domainNote: string, domainLevel: string, certificateExpires: int|null, certificateNote: string, certificateLevel: string, checked: int|null, closest: int}
 * @phpstan-type Line array{name: string, what: string, expires: int, stage: int, customers: array<string>}
 */
final class Watch
{
    /** A domain's date this many days away, or closer, is read every day; a later one every week. */
    private const SOON = 60;
    /** What was read a moment ago is not read again when someone presses the button twice. */
    private const MOMENT = 600;

    public function __construct(
        private readonly Dates $dates,
        private readonly Registry $registry,
        private readonly Certificate $certificate,
        private readonly SystemConfiguration $configuration
    ) {
    }

    /**
     * @param array<string> $addresses
     * @param int $seconds how long it may take
     * @param bool $all read also what is not due yet
     * @return int how many are left for the next time
     */
    public function read(array $addresses, int $seconds, bool $all = false): int
    {
        $end = microtime(true) + $seconds;
        $now = time();
        $kept = $this->dates->all();
        $addresses = array_values(array_unique($addresses));

        if ($all) {
            $addresses = array_values(array_filter($addresses, static fn (string $address): bool => ($kept['addresses'][$address]['checked'] ?? 0) < $now - self::MOMENT));
        }

        // First the ones read the longest ago.
        usort($addresses, static fn (string $a, string $b): int => ($kept['addresses'][$a]['checked'] ?? 0) <=> ($kept['addresses'][$b]['checked'] ?? 0));
        $this->registry->use($kept['listed'] > $now - 7 * 86400 ? $kept['servers'] : []);
        $fresh = [];

        foreach ($addresses as $done => $address) {
            if (microtime(true) > $end) {
                return \count($addresses) - $done;
            }

            $kept = $this->dates->all();
            $known = $kept['addresses'][$address]['domain'] ?? null;
            $registered = null;
            $domain = self::under($address, $fresh);

            if ($domain === null && $known !== null && !$all && !$this->isDue($kept['domains'][$known] ?? null, $now)) {
                $domain = $known;
            }

            if ($domain === null) {
                $answer = $this->registry->read($address);

                // A registry that is down for a day does not erase the date it gave before.
                if ($answer['note'] === 'unreachable' && $known !== null) {
                    $domain = $known;
                } else {
                    $domain = $answer['domain'];
                    $registered = ['expires' => $answer['expires'], 'note' => $answer['note'], 'checked' => $now];
                }
            }

            if ($domain !== null) {
                $fresh[] = $domain;
            }

            $seen = ['domain' => $domain, 'expires' => $this->certificate->read($address), 'checked' => $now];
            $servers = $this->registry->servers();

            $this->dates->change(static function (array $kept) use ($address, $domain, $registered, $seen, $servers, $now): array {
                $kept['addresses'][$address] = $seen;

                if ($registered !== null) {
                    $kept['domains'][$domain ?? $address] = $registered;
                }

                if ($servers !== [] && $servers !== $kept['servers']) {
                    $kept['servers'] = $servers;
                    $kept['listed'] = $now;
                }

                return $kept;
            });
        }

        return 0;
    }

    /**
     * Drops what belongs to addresses that no customer has any more.
     *
     * @param array<string> $addresses
     */
    public function keepOnly(array $addresses): void
    {
        $this->dates->change(static function (array $kept) use ($addresses): array {
            $kept['addresses'] = array_intersect_key($kept['addresses'], array_flip($addresses));
            $names = [];

            foreach ($addresses as $address) {
                $domain = $kept['addresses'][$address]['domain'] ?? $address;
                $names[$domain] = true;
                $names['domain ' . $domain] = true;
                $names['certificate ' . $address] = true;
            }

            $kept['domains'] = array_intersect_key($kept['domains'], $names);
            $kept['told'] = array_intersect_key($kept['told'], $names);

            return $kept;
        });
    }

    /**
     * What is known about every address of these customers, the closest date first.
     *
     * @param iterable<Customer> $customers
     * @return array<Known>
     */
    public function of(iterable $customers): array
    {
        $kept = $this->dates->all();
        $all = [];

        foreach ($customers as $customer) {
            foreach (Address::ofCustomer($customer) as $address) {
                $seen = $kept['addresses'][$address] ?? null;
                $domain = $seen['domain'] ?? null;
                $registered = $kept['domains'][$domain ?? $address] ?? null;
                $domainExpires = $seen === null ? null : ($registered['expires'] ?? null);
                $certificateExpires = $seen['expires'] ?? null;

                $all[] = [
                    'customer' => $customer,
                    'address' => $address,
                    'domain' => $domain,
                    'domainExpires' => $domainExpires,
                    'domainNote' => $seen === null ? 'waiting' : ($registered['note'] ?? 'waiting'),
                    'domainLevel' => $this->level('domain', $domainExpires),
                    'certificateExpires' => $certificateExpires,
                    'certificateNote' => $seen === null ? 'waiting' : ($certificateExpires === null ? 'none' : ''),
                    'certificateLevel' => $this->level('certificate', $certificateExpires),
                    'checked' => $seen['checked'] ?? null,
                    'closest' => min($domainExpires ?? PHP_INT_MAX, $certificateExpires ?? PHP_INT_MAX),
                ];
            }
        }

        usort($all, static fn (array $a, array $b): int => $a['closest'] <=> $b['closest']);

        return $all;
    }

    /**
     * The dates that reached one of the chosen days, each day once. A domain that several customers share is one line.
     *
     * @param iterable<Customer> $customers
     * @return array<string, Line>
     */
    public function toTell(iterable $customers): array
    {
        $told = $this->dates->all()['told'];
        $lines = [];

        foreach ($this->of($customers) as $known) {
            foreach (['domain' => $known['domain'], 'certificate' => $known['address']] as $what => $name) {
                $expires = $known[$what . 'Expires'];
                $stage = $expires === null ? null : Days::stage($expires, $this->days($what));

                if ($name === null || $expires === null || $stage === null) {
                    continue;
                }

                $key = $what . ' ' . $name;
                $before = $told[$key] ?? null;

                if ($before !== null && $before['expires'] === $expires && $stage >= $before['stage']) {
                    continue;
                }

                $lines[$key] ??= ['name' => $name, 'what' => $what, 'expires' => $expires, 'stage' => $stage, 'customers' => []];
                $customer = (string) $known['customer']->getName();

                if (!\in_array($customer, $lines[$key]['customers'], true)) {
                    $lines[$key]['customers'][] = $customer;
                }
            }
        }

        uasort($lines, static fn (array $a, array $b): int => $a['expires'] <=> $b['expires']);

        return $lines;
    }

    /**
     * @param array<string, Line> $lines
     */
    public function told(array $lines): void
    {
        $this->dates->change(static function (array $kept) use ($lines): array {
            foreach ($lines as $key => $line) {
                $kept['told'][$key] = ['expires' => $line['expires'], 'stage' => $line['stage']];
            }

            return $kept;
        });
    }

    /**
     * @return array<int>
     */
    private function days(string $what): array
    {
        return Days::read((string) $this->configuration->find('customer_domains.' . $what . '_days'));
    }

    /**
     * The color of a date: over, close or far.
     */
    private function level(string $what, ?int $expires): string
    {
        $stage = $expires === null ? null : Days::stage($expires, $this->days($what));

        return $stage === null ? 'far' : ($stage === 0 ? 'over' : 'close');
    }

    /**
     * @param array{expires: int|null, note: string, checked: int}|null $registered
     */
    private function isDue(?array $registered, int $now): bool
    {
        if ($registered === null || $registered['checked'] < $now - 7 * 86400) {
            return true;
        }

        // A registry that keeps its dates private will not have changed its mind by tomorrow.
        return $registered['note'] !== 'unpublished' && ($registered['expires'] ?? 0) < $now + self::SOON * 86400;
    }

    /**
     * The domain, of those just read, that a name belongs to.
     *
     * @param array<string> $domains
     */
    private static function under(string $name, array $domains): ?string
    {
        foreach ($domains as $domain) {
            if (str_ends_with('.' . $name, '.' . $domain)) {
                return $domain;
            }
        }

        return null;
    }
}
