<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\EventSubscriber;

use App\Entity\CustomerMeta;
use App\Event\CustomerDetailControllerEvent;
use App\Event\CustomerMetaDefinitionEvent;
use KimaiPlugin\CustomerDomainsBundle\Controller\CustomerDomainsController;
use KimaiPlugin\CustomerDomainsBundle\Domain\Address;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The field for more domains in a customer's form, and the box with the dates on the customer's page.
 */
final class CustomerSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AuthorizationCheckerInterface $security)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomerMetaDefinitionEvent::class => ['onFields', 100],
            CustomerDetailControllerEvent::class => ['onPage', 100],
        ];
    }

    public function onFields(CustomerMetaDefinitionEvent $event): void
    {
        $field = new CustomerMeta();
        $field->setName(Address::FIELD);
        $field->setLabel('customer_domains.field');
        $field->setOptions(['help' => 'customer_domains.field_help', 'required' => false]);
        $field->setType(TextType::class);
        $field->addConstraint(new Length(max: 1000));
        $field->setIsVisible(false);

        $event->getEntity()->setMetaField($field);
    }

    public function onPage(CustomerDetailControllerEvent $event): void
    {
        if ($this->security->isGranted('view_customer_domains')) {
            $event->addController(CustomerDomainsController::class . '::customerAction');
        }
    }
}
