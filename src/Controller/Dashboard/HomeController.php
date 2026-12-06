<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class HomeController
{
    #[Route('/', name: 'dash_home', methods: ['GET'])]
    public function __invoke(): RedirectResponse
    {
        return new RedirectResponse('/dashboard/orders');
    }
}
