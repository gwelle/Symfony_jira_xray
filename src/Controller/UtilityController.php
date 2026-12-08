<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Doctrine\ORM\EntityManagerInterface;
use App\Interfaces\UserProviderInterface;


final class UtilityController extends AbstractController
{

    /**
     * Constructor.
     * @param EntityManagerInterface $entityManager
     * @param UserProviderInterface $userProvider
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserProviderInterface $userProvider,
    ) {}

    /**
     * Redirects to the API endpoint.
     */
    #[Route('/', name: 'redirect_to_api')]
    public function redirectToApi(): RedirectResponse
    {
        return $this->redirect('/api');
    }
}