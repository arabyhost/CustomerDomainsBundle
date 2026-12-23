<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

use App\Entity\Customer;

/**
 * The addresses of a customer: the homepage, and the ones written in the plugin's own field.
 */
final class Address
{
    public const FIELD = 'customer_domains';
    /** No customer has more; it keeps a pasted text from becoming a thousand questions to a registry. */
    private const MOST = 50;

    /**
     * @return array<string>
     */
    public static function ofCustomer(Customer $customer): array
    {
        $written = $customer->getMetaField(self::FIELD)?->getValue();

        return self::all($customer->getHomepage() . ' ' . (\is_scalar($written) ? $written : ''));
    }

    /**
     * @return array<string>
     */
    public static function all(string $text): array
    {
        preg_match_all('/[^\s,;،؛]+/u', $text, $written);
        $found = array_filter(array_map(self::one(...), $written[0]), static fn (?string $address): bool => $address !== null);

        return \array_slice(array_values(array_unique($found)), 0, self::MOST);
    }

    /**
     * "https://Example.org/page" as "example.org", or null for what has no domain: an IP address, "localhost" or a name
     * inside a network.
     */
    public static function one(string $url): ?string
    {
        if (trim($url) === '') {
            return null;
        }

        $parts = parse_url(str_contains($url, '://') ? $url : 'https://' . $url);
        $host = mb_strtolower(rtrim(\is_array($parts) ? ($parts['host'] ?? '') : '', '.'));

        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $host = (string) idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        }

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        if (\strlen($host) > 253 || preg_match("/^(?:$label\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/", $host) !== 1) {
            return null;
        }

        if (preg_match('/\.(?:local|localhost|test|example|invalid|internal|intranet|lan|home|corp|onion|arpa)$/', $host) === 1) {
            return null;
        }

        return $host;
    }
}
