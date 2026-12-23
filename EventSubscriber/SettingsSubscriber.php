<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\EventSubscriber;

use App\Event\SystemConfigurationEvent;
use App\Form\Model\Configuration;
use App\Form\Model\SystemConfiguration;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Regex;

final class SettingsSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [SystemConfigurationEvent::class => ['onSettings', 100]];
    }

    public function onSettings(SystemConfigurationEvent $event): void
    {
        $email = '[^\s,;@]+@[^\s,;@]+\.[^\s,;@]+';

        $section = (new SystemConfiguration('customer_domains'))
            ->setTranslation('customer_domains.title')
            ->setTranslationDomain('messages')
            ->setConfiguration([
                self::text('email', new Regex('/^\s*(' . $email . '([\s,;]+' . $email . ')*)?\s*$/')),
                self::text('domain_days', new Regex('/^[\d\s,;]*$/')),
                self::text('certificate_days', new Regex('/^[\d\s,;]*$/')),
            ]);

        $event->addConfiguration($section);
    }

    private static function text(string $name, Regex $rule): Configuration
    {
        return (new Configuration('customer_domains.' . $name))
            ->setLabel('customer_domains.' . $name)
            ->setTranslationDomain('messages')
            ->setType(TextType::class)
            ->setRequired(false)
            ->setConstraints([$rule])
            ->setOptions(['help' => 'customer_domains.' . $name . '_help']);
    }
}
