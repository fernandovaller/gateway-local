<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Entity\PaymentLink;
use App\Repository\PaymentLinkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardPaymentLinksController
{
    public function __construct(
        private Environment $twig,
        private PaymentLinkRepository $links,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/dashboard/links', name: 'dash_links', methods: ['GET'])]
    public function index(): Response
    {
        return new Response($this->twig->render('dashboard/payment_links.html.twig', [
            'links' => $this->links->findBy([], ['createdAt' => 'DESC'], 50),
        ]));
    }

    #[Route('/dashboard/links', name: 'dash_links_create', methods: ['POST'])]
    public function create(Request $request): RedirectResponse
    {
        try {
            $link = new PaymentLink(IdGenerator::id('pl', 34));
            $name = trim((string) $request->request->get('name', ''));
            $amount = (int) $request->request->get('amount', 0);
            if ($amount <= 0) {
                throw new GatewayException('valor deve ser maior que zero', 400);
            }
            $methods = [];
            foreach (['credit_card', 'pix', 'boleto'] as $m) {
                if ($request->request->get('method_'.$m)) {
                    $methods[] = $m;
                }
            }
            $expiresIn = (int) $request->request->get('expires_in', 0);

            $link->setName($name !== '' ? $name : 'Checkout');
            $link->setItems([['name' => $name !== '' ? $name : 'Item', 'amount' => $amount, 'quantity' => 1]]);
            $link->setAcceptedPaymentMethods($methods !== [] ? $methods : PaymentLink::ALL_METHODS);
            if ($expiresIn > 0) {
                $link->setExpiresAt((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(\sprintf('+%d minutes', $expiresIn)));
            }
            $link->recomputeTotalCost();

            $this->em->persist($link);
            $this->em->flush();
            $request->getSession()->getFlashBag()->add('success', 'Link criado: /payment-links/'.$link->getId());
        } catch (\Throwable $e) {
            $request->getSession()->getFlashBag()->add('error', $e->getMessage());
        }

        return new RedirectResponse('/dashboard/links');
    }

    #[Route('/dashboard/links/{id}/delete', name: 'dash_links_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): RedirectResponse
    {
        if (($link = $this->links->find($id)) !== null) {
            $link->setStatus(PaymentLink::STATUS_CANCELED);
            $this->em->flush();
            $request->getSession()->getFlashBag()->add('success', 'Link cancelado.');
        }

        return new RedirectResponse('/dashboard/links');
    }
}
