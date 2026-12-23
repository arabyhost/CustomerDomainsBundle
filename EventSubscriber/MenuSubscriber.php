<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\EventSubscriber;

use App\Event\ConfigureMainMenuEvent;
use App\Utils\MenuItemModel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final class MenuSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AuthorizationCheckerInterface $security)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [ConfigureMainMenuEvent::class => ['onMenu', 90]];
    }

    public function onMenu(ConfigureMainMenuEvent $event): void
    {
        if ($this->security->isGranted('view_customer_domains')) {
            $event->getAdminMenu()->addChild(new MenuItemModel('customer_domains', 'customer_domains.title', 'customer_domains', [], 'fas fa-globe'));
        }
    }
}
