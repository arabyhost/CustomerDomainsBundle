<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

/**
 * Reads the certificate a website shows to its visitors.
 */
final class Certificate
{
    private const TIMEOUT = 8;

    /**
     * @return int|null when it expires, null when no certificate could be read
     */
    public function read(string $address): ?int
    {
        // The date of an expired or wrong certificate is exactly what is wanted, so it is not refused here. Nothing is sent.
        $context = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer' => false,
            'verify_peer_name' => false,
            'SNI_enabled' => true,
            'peer_name' => $address,
        ]]);
        $connection = @stream_socket_client("ssl://$address:443", $code, $reason, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);

        if ($connection === false) {
            return null;
        }

        $certificate = stream_context_get_options($connection)['ssl']['peer_certificate'] ?? null;
        fclose($connection);
        $read = $certificate instanceof \OpenSSLCertificate ? openssl_x509_parse($certificate) : false;

        return $read === false || !isset($read['validTo_time_t']) ? null : (int) $read['validTo_time_t'];
    }
}
