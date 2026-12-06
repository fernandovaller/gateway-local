<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Api\GatewayException;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardCustomersController
{
    public function __construct(
        private Environment $twig,
        private CustomerRepository $customers,
    ) {
    }

    #[Route('/dashboard/customers', name: 'dash_customers', methods: ['GET'])]
    public function index(): Response
    {
        return new Response($this->twig->render('dashboard/customers.html.twig', [
            'customers' => $this->customers->findBy([], ['createdAt' => 'DESC'], 50),
        ]));
    }

    #[Route('/dashboard/customers/{customerId}', name: 'dash_customer_show', methods: ['GET'])]
    public function show(string $customerId): Response
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        return new Response($this->twig->render('dashboard/customer.html.twig', [
            'customer' => $customer,
        ]));
    }
}
