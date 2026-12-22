<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

use Symfony\Component\Routing\Attribute\Route;
use App\Entity\User;
use App\Entity\ActivationToken;
use Throwable;
use DateTimeImmutable;
use App\Interfaces\AccountActivationInterface;
use App\Interfaces\ActivationTokenProviderInterface;
use App\Interfaces\ExpiredTokenRefreshInterface;
use App\Interfaces\LastActivationTokenProviderInterface;
use App\Interfaces\RegenerateTokenInterface;
use App\Interfaces\UserProviderInterface;
use App\Message\EmailSender;
use Doctrine\ORM\EntityManagerInterface;
use App\Response\ResendMailResponse;
use App\Response\RedirectFrontEndResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

final class AccountActivationController extends AbstractController
{
    /**
     * Constructor.
     * @param AccountActivationInterface $accountActivation
     * @param RegenerateTokenInterface $tokenRegenerator
     * @param ExpiredTokenRefreshInterface $expiredToken
     * @param EntityManagerInterface $entityManager
     * @param MessageBusInterface $bus
     */
    public function __construct(
        private AccountActivationInterface $accountActivation,
        private RegenerateTokenInterface $tokenRegenerator,
        private ExpiredTokenRefreshInterface $expiredToken,
        private EntityManagerInterface $entityManager,
        private MessageBusInterface $bus
    ) {}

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
                    return new RedirectFrontEndResponse(['activation' =>  'success']);
                case 'already_activated':
                    return new RedirectFrontEndResponse(['activation' =>  'already_activated']);
                case 'expired':
                    $tokenExpired = $results->data ?? null; // objet ActivationToken
                    $user = $tokenExpired->getAccount();

                    // Régénération d'un nouveau token pour le token expiré
                    $newToken = $this->tokenRegenerator->regenerateToken($tokenExpired);

                    // Renvoyer email de confirmation
                    $this->bus->dispatch(new EmailSender(
                        'automatic_resend',
                        $user->getId(),
                        $newToken
                    ));
                    return new RedirectFrontEndResponse(['activation' =>  'expired']);
                case 'blocked':
                    return new RedirectFrontEndResponse(['activation' =>  'many_too_requests']);
                case 'replaced':
                    return new RedirectFrontEndResponse(['activation' =>  'replaced']);
                case 'missing_active_token':
                    return new RedirectFrontEndResponse(['activation' =>  'missing_active_token']);
                case 'invalid':
                default:
                    return new RedirectFrontEndResponse(['activation' =>  'invalid']);
                }
            }
            
        catch (Throwable $e) {
            return new RedirectFrontEndResponse(['activation' => 'error']);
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
        ActivationTokenProviderInterface $activationTokenProvider,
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
        $activationToken = $activationTokenProvider->findActiveForUser($user);

        if (!$activationToken instanceof ActivationToken) {
            return new ResendMailResponse(['resend' => 'error'], 500);
        }
       
        // Générer un nouveau token en remplaçant l'ancien
        $plainToken = $this->tokenRegenerator->regenerateToken($activationToken);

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
     * @param int $userId The ID of the user whose expired tokens should be refreshed.
     * @param UserProviderInterface $userProvider The user provider interface instance.
     * @param ActivationTokenProviderInterface $activationTokenProvider The activation token provider instance. 
     * @param LastActivationTokenProviderInterface $lastActivationTokenProvider The last activation token provider instance.
     * @param EntityManagerInterface $entityManager The entity manager instance.
     * @param string $scenario The scenario for refreshing the token.
     * @return JsonResponse A JSON response indicating the result of the token refresh operation.
     */
    #[Route('/api/users/simulate_activation_token_state/{userId}/{scenario}', name: 'simulate_activation_token_state', 
        methods: ['POST'], defaults: ['scenario' => "replaced"])]
    public function prepareActivationTokenScenario(
        int $userId, 
        UserProviderInterface $userProvider,
        ActivationTokenProviderInterface $activationTokenProvider,
        LastActivationTokenProviderInterface $lastActivationTokenProvider,
        EntityManagerInterface $entityManager,
        string $scenario = "replaced",
        ): JsonResponse
    {
        // Récupérer l'utilisateur par son id
        $user = $userProvider->getUserById($userId);

        if (!$user) {
            return new JsonResponse(['message' => 'User not found'], 404);
        }

        // Récupérer le dernier token d'activation de l'utilisateur
        $token = $activationTokenProvider->findActiveForUser($user);

        if (!$token) {
            return new JsonResponse(['message' => 'Activation token not found'], 404);
        }

        if ($scenario === 'expired' || $scenario === 'replaced') {

            // Simuler l'expiration du token et enregistrer la modification
            $token->setCreatedAt(new DateTimeImmutable('-6 minutes'));
            $entityManager->flush();
        
            if ($scenario === 'replaced') {
                // Déclencher le renouvellement automatique pour ce compte uniquement
                $this->expiredToken->refreshExpiredTokens(userId: $userId);

                return new JsonResponse([
                    'status' => 'success',
                    'message' => 'Activation token already replaced',
                ], 200);
            }
    
            return new JsonResponse([
                'status' => 'success',
                'message' => 'Token expired successfully',
            ], 200);
        }

        if($scenario === 'missing_active_token') {

            // Vérifier que le compte n'est pas déjà activé
            if ($user->isActivated()) {
                return new JsonResponse([
                    'status' => 'error',
                    'message' => 'Account already activated'
                ], 400);
            }

            // On archive le token actif, on le supprime de la bdd et on enregistre la modification
            $lastActivationTokenProvider->saveLastToken($token);
            $user->removeActivationToken($token);
            $entityManager->flush();

            return new JsonResponse([
                'status' => 'success',
                'message' => 'Missing active token'
            ], 200);
        }

        return new JsonResponse([
            'status' => 'error',
            'message' => 'Unsupported activation token scenario'
        ], 400);
    }
}