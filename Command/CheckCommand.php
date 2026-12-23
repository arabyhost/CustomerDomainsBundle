<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Command;

use App\Repository\CustomerRepository;
use KimaiPlugin\CustomerDomainsBundle\Domain\Address;
use KimaiPlugin\CustomerDomainsBundle\Domain\Notice;
use KimaiPlugin\CustomerDomainsBundle\Domain\Watch;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'kimai:customer-domains:check', description: 'Reads when the domains and SSL certificates of your customers expire, and writes an email before they do')]
final class CheckCommand extends Command
{
    /** A run that takes longer leaves the rest for the next one. */
    private const LONGEST = 1800;

    public function __construct(private readonly CustomerRepository $customers, private readonly Watch $watch, private readonly Notice $notice)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Read every date again, also those that are far away');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $customers = $this->customers->findBy(['visible' => true]);
        $addresses = array_values(array_unique(array_merge([], ...array_map([Address::class, 'ofCustomer'], $customers))));

        $left = $this->watch->read($addresses, self::LONGEST, $input->getOption('all') === true);
        $this->watch->keepOnly($addresses);
        $io->writeln(\sprintf('Read %d of %d addresses.', \count($addresses) - $left, \count($addresses)));

        if ($this->notice->recipients() === []) {
            $io->warning('No email address is set, so no one is told. See System > Settings > Customer domains.');

            return Command::SUCCESS;
        }

        $io->writeln(\sprintf('Wrote about %d dates.', $this->notice->send($customers)));

        return Command::SUCCESS;
    }
}
