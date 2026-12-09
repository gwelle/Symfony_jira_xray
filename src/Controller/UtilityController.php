<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;


final class UtilityController extends AbstractController
{

    /**
     * Utility controller constructor.
     */
    public function __construct() {}

    /**
     * Redirects to the API endpoint.
     */
    #[Route('/', name: 'redirect_to_api')]
    public function redirectToApi(): RedirectResponse
    {
        return $this->redirect('/api');
    }
}