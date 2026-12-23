<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Twig;

use KimaiPlugin\CustomerDomainsBundle\Domain\Days;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class DaysExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('customer_domains_days_left', [Days::class, 'left'])];
    }
}
