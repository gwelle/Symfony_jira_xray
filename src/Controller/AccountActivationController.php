<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

use Symfony\Component\Routing\Attribute\Route;
use App\Entity\User;
use App\Entity\ActivationToken;
use App\Interfaces\AccountActivationInterface;
use App\Interfaces\GenerateTokenInterface;
use App\Interfaces\RegenerateTokenInterface;
use App\Interfaces\ExpiredTokenRefreshInterface;
use App\Message\EmailSender;
use Symfony\Component\HttpFoundation\JsonResponse;
use Doctrine\ORM\EntityManagerInterface;
use App\Response\ResendMailResponse;
use App\Response\RedirectFrontEndResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class AccountActivationController extends AbstractController
{

    private string $frontendLoginUrl;

    /**
     * Constructor.
     * @param AccountActivationInterface $accountActivation
     * @param GenerateTokenInterface $tokenGenerator
     * @param RegenerateTokenInterface $regenerateTokenGenerator
     * @param ExpiredTokenRefreshInterface $expiredTokenRefreshGenerator
     * @param EntityManagerInterface $entityManager
     * @param MessageBusInterface $bus
     */
    public function __construct(
        private AccountActivationInterface $accountActivation,
        private GenerateTokenInterface $tokenGenerator,
        private RegenerateTokenInterface $regenerateTokenGenerator,
        private ExpiredTokenRefreshInterface $expiredTokenRefreshGenerator,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus
    ) {
        $this->frontendLoginUrl = $_ENV['URL_LOGIN_FRONT'].'/login';
    }

    /**
     * Activates a user account based on the provided token.
     * Redirects to the frontend login page with activation status.
     * @param string $token The activation token from the URL.
     * @return RedirectFrontEndResponse A redirect response to the frontend login page with query parameters indicating success or failure.
     */
    #[Route('/api/users/activate_account/{token}', name: 'user_activate', methods: ['GET'])]
    public function activate(string $token): RedirectFrontEndResponse
    {
        $hashedToken = hash('sha256', $token);
    
        $results = $this->accountActivation->activatedAccount($hashedToken);
        $status = $results->status->value ?? null;
        try {
            switch ($status) {
                case 'success':
                    return new RedirectFrontendResponse(['activation' =>  'success']);
                case 'already_activated':
                    return new RedirectFrontendResponse(['activation' =>  'already_activated']);
                case 'expired':
                    $tokenExpired = $results->data ?? null; // objet ActivationToken
                    $user = $tokenExpired->getAccount();

                    // Génération nouveau token
                    $newToken = $this->tokenGenerator->generateToken($user);

                    // Renvoyer email de confirmation
                    $this->bus->dispatch(new EmailSender(
                        'automatic_resend',
                        $user->getId(),
                        $newToken
                    ));
                    return new RedirectFrontendResponse(['activation' =>  'expired']);
                case 'blocked':
                    return new RedirectFrontendResponse(['activation' =>  'many_too_requests']);
                case 'invalid':
                default:
                    return new RedirectFrontendResponse(['activation' =>  'invalid']);
                }
            }
            
        catch (\Throwable $e) {
            return new RedirectFrontendResponse(['activation' => 'error']);
        }
    }

    /**
     * Resends the activation email to the user with a new token.
     * @param Request $request The HTTP request containing the email in the JSON body.
     * @param RateLimiterFactory $tokenInvalidLimiter The rate limiter to prevent abuse.
     * @return ResendMailResponse A response indicating the result of the resend operation.
     */
    #[Route('/api/users/resend_activation_account', name: 'user_resend_activation', methods: ['POST'])]
    public function resendActivationEmail(Request $request,
        #[Autowire(service: 'limiter.token_invalid_limiter')]
        RateLimiterFactory $tokenInvalidLimiter): ResendMailResponse {

        // Extraire l’email de la requête JSON
        $data = json_decode($request->getContent(), true);
        $email = $data['email'] ?? null;

        // Vérifier que l’email est fourni et valide 
        // et que l’utilisateur existe et n’est pas encore activé
        $user = $this->entityManager->getRepository(User::class)->findOneBy([
            'email' => $email,
            'isActivated' => false
        ]);

        // handled : adresse inconnue ou compte déjà activé
        // 200 pour éviter de révéler des informations sensibles
        if (!$user) {
            return new ResendMailResponse(['resend' => 'handled'],200);
        }

        // Appliquer le rate limiter
        $limiter = $tokenInvalidLimiter->create($email);

        // Vérifier si la limite est atteinte
        if (!$limiter->consume(1)->isAccepted()) {
            return new ResendMailResponse(['resend' => 'many_too_requests'],429);
        }

        // Récupérer le token actif de l'utilisateur
        $activationToken = $user->getActivationTokens()->first();

        if (!$activationToken instanceof ActivationToken) {
            return new ResendMailResponse(['resend' => 'error'], 500);
        }
       
        // Générer un nouveau token en remplaçant l'ancien
        $plainToken = $this->regenerateTokenGenerator->regenerateToken($activationToken);

        // Enregistrer en base de données le nouveau token et l'archivage de l'ancien
        // avant de déclencher l'envoi de l'e-mail.
        $this->entityManager->flush();

        // Renvoyer l’e-mail
        $this->bus->dispatch(new EmailSender(
                        'automatic_resend',
                        $user->getId(),
                        $plainToken
        ));

        return new ResendMailResponse(['resend' => 'success'],200);
    }

    /**
     * Refreshes expired activation tokens for users who haven't activated their accounts.
     * @return JsonResponse A JSON response indicating the result of the token refresh operation.
     */
    #[Route('/api/users/refresh_tokens', name: 'refresh_tokens', methods: ['POST'])]
    public function refreshActivationToken(): JsonResponse
    {
        // Appelle la méthode pour rafraîchir les tokens expirés
        $this->expiredTokenRefreshGenerator->refreshExpiredTokens();

        return new JsonResponse([
            'status' => 'success',
            'message' => 'Tokens regenerated after many token expirations',
        ], 200);
    }
}
