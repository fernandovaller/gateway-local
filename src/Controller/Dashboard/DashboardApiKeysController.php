<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Entity\ApiKey;
use App\Repository\ApiKeyRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardApiKeysController
{
    public function __construct(
        private Environment $twig,
        private ApiKeyRepository $keys,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/dashboard/api-keys', name: 'dash_api_keys', methods: ['GET'])]
    public function index(): Response
    {
        return new Response($this->twig->render('dashboard/api_keys.html.twig', [
            'keys' => $this->keys->findBy([], ['createdAt' => 'DESC']),
        ]));
    }

    #[Route('/dashboard/api-keys', name: 'dash_api_keys_create', methods: ['POST'])]
    public function create(Request $request): RedirectResponse
    {
        $label = trim((string) $request->request->get('label', ''));
        $apiKey = new ApiKey();
        $apiKey->setKey('sk_local_'.bin2hex(random_bytes(20)));
        $apiKey->setLabel($label !== '' ? mb_substr($label, 0, 120) : 'chave sem rótulo');

        $this->em->persist($apiKey);
        $this->em->flush();

        $request->getSession()->getFlashBag()->add('success', 'Nova chave criada: '.$apiKey->getKey());

        return new RedirectResponse('/dashboard/api-keys');
    }

    #[Route('/dashboard/api-keys/{id}/toggle', name: 'dash_api_keys_toggle', methods: ['POST'])]
    public function toggle(int $id, Request $request): RedirectResponse
    {
        if (($apiKey = $this->keys->find($id)) !== null) {
            $apiKey->setActive(!$apiKey->isActive());
            $this->em->flush();
        }

        return new RedirectResponse('/dashboard/api-keys');
    }

    #[Route('/dashboard/api-keys/{id}/delete', name: 'dash_api_keys_delete', methods: ['POST'])]
    public function delete(int $id, Request $request): RedirectResponse
    {
        if (($apiKey = $this->keys->find($id)) !== null) {
            $this->em->remove($apiKey);
            $this->em->flush();
            $request->getSession()->getFlashBag()->add('success', 'Chave removida.');
        }

        return new RedirectResponse('/dashboard/api-keys');
    }
}
