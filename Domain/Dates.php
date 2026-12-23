<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Domain;

use App\Utils\FileHelper;

/**
 * The dates last read, in one file in Kimai's data directory.
 *
 * @phpstan-type Registered array{expires: int|null, note: string, checked: int}
 * @phpstan-type Seen array{domain: string|null, expires: int|null, checked: int}
 * @phpstan-type Told array{expires: int, stage: int}
 * @phpstan-type Kept array{domains: array<string, Registered>, addresses: array<string, Seen>, told: array<string, Told>, servers: array<string, string>, listed: int}
 */
final class Dates
{
    private const FILE = 'customer-domains.json';
    private const NOTHING = ['domains' => [], 'addresses' => [], 'told' => [], 'servers' => [], 'listed' => 0];

    /** @var Kept|null */
    private ?array $kept = null;

    public function __construct(private readonly FileHelper $files)
    {
    }

    /**
     * @return Kept
     */
    public function all(): array
    {
        if ($this->kept === null) {
            $file = $this->files->getDataDirectory() . self::FILE;
            $this->kept = self::parse(is_file($file) ? (string) file_get_contents($file) : '');
        }

        return $this->kept;
    }

    /**
     * Changes the file as it is at that moment, so that the daily command and a person pressing the button do not erase
     * each other's work.
     *
     * @param callable(Kept): Kept $change
     */
    public function change(callable $change): void
    {
        $file = fopen($this->files->getDataDirectory() . self::FILE, 'c+');

        if ($file === false || !flock($file, LOCK_EX)) {
            throw new \RuntimeException('The file ' . self::FILE . ' in Kimai\'s data directory cannot be written.');
        }

        try {
            $this->kept = $change(self::parse((string) stream_get_contents($file)));
            $text = json_encode($this->kept, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $text);
            fflush($file);
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /**
     * @return Kept
     */
    private static function parse(string $text): array
    {
        $read = json_decode($text, true);

        /** @var Kept $kept */
        $kept = \is_array($read) ? array_intersect_key($read, self::NOTHING) + self::NOTHING : self::NOTHING;

        return $kept;
    }
}
