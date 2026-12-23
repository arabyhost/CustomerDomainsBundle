<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

/**
 * Days until a date, and the days on which to write about it.
 */
final class Days
{
    /**
     * "30, 14, 7" as numbers.
     *
     * @return array<int>
     */
    public static function read(string $text): array
    {
        preg_match_all('/\d+/', $text, $written);
        $days = array_map('intval', $written[0]);

        return array_values(array_unique(array_filter($days, static fn (int $day): bool => $day > 0 && $day <= 400)));
    }

    /**
     * Whole days left, negative once it is over.
     */
    public static function left(int $expires): int
    {
        return (int) floor(($expires - time()) / 86400);
    }

    /**
     * The smallest of the chosen days that a date has reached: 0 once it is over, null while it is still far.
     *
     * @param array<int> $days
     */
    public static function stage(int $expires, array $days): ?int
    {
        $left = self::left($expires);

        if ($left < 0) {
            return 0;
        }

        $reached = array_filter($days, static fn (int $day): bool => $left <= $day);

        return $reached === [] ? null : min($reached);
    }
}
