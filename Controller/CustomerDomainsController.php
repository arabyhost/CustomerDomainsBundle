<?php

/*
 * This file is part of the "Customer Domains" plugin for Kimai.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KimaiPlugin\CustomerDomainsBundle\Controller;

use App\Controller\AbstractController;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Repository\Query\CustomerQuery;
use App\Utils\PageSetup;
use KimaiPlugin\CustomerDomainsBundle\Domain\Address;
use KimaiPlugin\CustomerDomainsBundle\Domain\Notice;
use KimaiPlugin\CustomerDomainsBundle\Domain\Watch;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/customer-domains')]
#[IsGranted('view_customer_domains')]
final class CustomerDomainsController extends AbstractController
{
    /** How long a person waits for the button, in seconds. */
    private const PATIENCE = 12;

    #[Route(path: '', name: 'customer_domains', methods: ['GET'])]
    public function indexAction(CustomerRepository $customers, Watch $watch, Notice $notice): Response
    {
        $page = new PageSetup('customer_domains.title');

        return $this->render('@CustomerDomains/index.html.twig', [
            'page_setup' => $page,
            'known' => $watch->of($this->customers($customers)),
            'emails' => $notice->recipients() !== [],
        ]);
    }

    #[Route(path: '/check', name: 'customer_domains_check', methods: ['POST'])]
    public function checkAction(Request $request, CustomerRepository $customers, Watch $watch, TranslatorInterface $translator): Response
    {
        if (!$this->isCsrfTokenValid('customer_domains_check', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('The page was open for too long. Go back, load it again and press the button once more.');
        }

        // The question for one more address may begin in the last second.
        set_time_limit(self::PATIENCE + 60);
        $addresses = array_merge([], ...array_map([Address::class, 'ofCustomer'], $this->customers($customers)));

        try {
            $left = $watch->read($addresses, self::PATIENCE, true);

            // Kimai does not show a success. That not every date could be read in one go has to be seen.
            if ($left === 0) {
                $this->flashSuccess($translator->trans('customer_domains.checked'));
            } else {
                $this->addFlash('info', $translator->trans('customer_domains.checked_part', ['%number%' => $left]));
            }
        } catch (\RuntimeException $ex) {
            $this->flashError($ex->getMessage());
        }

        return $this->redirectToRoute('customer_domains');
    }

    /**
     * The box on a customer's page.
     */
    #[IsGranted('view', 'customer')]
    public function customerAction(Customer $customer, Watch $watch): Response
    {
        return $this->render('@CustomerDomains/customer.html.twig', ['known' => $watch->of([$customer])]);
    }

    /**
     * @return array<Customer> the ones this person may see
     */
    private function customers(CustomerRepository $customers): array
    {
        $query = new CustomerQuery();
        $query->setCurrentUser($this->getUser());

        return $customers->getCustomersForQuery($query);
    }
}
