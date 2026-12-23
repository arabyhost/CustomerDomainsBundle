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
use App\Event\EmailEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mime\Email;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One email with every date that has just come close.
 */
final class Notice
{
    public function __construct(
        private readonly Watch $watch,
        private readonly SystemConfiguration $configuration,
        private readonly TranslatorInterface $translator,
        private readonly EventDispatcherInterface $dispatcher
    ) {
    }

    /**
     * @return array<string> the email addresses in the settings
     */
    public function recipients(): array
    {
        preg_match_all('/[^\s,;]+/', (string) $this->configuration->find('customer_domains.email'), $written);

        return array_values(array_filter($written[0], static fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false));
    }

    /**
     * @param iterable<Customer> $customers
     * @return int how many dates the email had, 0 when none was sent
     */
    public function send(iterable $customers): int
    {
        $recipients = $this->recipients();
        $lines = $recipients === [] ? [] : $this->watch->toTell($customers);

        if ($lines === []) {
            return 0;
        }

        $language = $this->configuration->getUserDefaultLanguage();
        $text = [$this->translator->trans('customer_domains.mail.intro', [], 'messages', $language), ''];

        foreach ($lines as $line) {
            $text[] = '- ' . $this->sentence($line['what'], $line['name'], $line['expires'], $language);
            $text[] = '  ' . implode(', ', $line['customers']);
        }

        $text[] = '';
        $text[] = $this->translator->trans('customer_domains.mail.advice', [], 'messages', $language);
        $first = reset($lines);
        $subject = $this->sentence($first['what'], $first['name'], $first['expires'], $language);

        if (\count($lines) > 1) {
            $subject .= ' (+' . (\count($lines) - 1) . ')';
        }

        $email = new Email();
        $email->to(...$recipients);
        $email->subject($subject);
        $email->text(implode("\n", $text) . "\n");
        $this->dispatcher->dispatch(new EmailEvent($email));
        // Only after it was sent: when the mail server refuses it, tomorrow's run tries again.
        $this->watch->told($lines);

        return \count($lines);
    }

    private function sentence(string $what, string $name, int $expires, string $language): string
    {
        $left = Days::left($expires);

        return $this->translator->trans('customer_domains.mail.' . $what . ($left < 0 ? '_over' : ''), [
            '%name%' => $name,
            '%date%' => gmdate('Y-m-d', $expires),
            '%days%' => abs($left),
        ], 'messages', $language);
    }
}
