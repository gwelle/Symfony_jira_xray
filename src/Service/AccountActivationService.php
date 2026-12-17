<?php

namespace App\Service;

use App\Entity\User;

use DateTimeImmutable;

use Doctrine\ORM\EntityManagerInterface;

use App\Interfaces\AccountActivationInterface;
use App\Interfaces\ActivationTokenProviderInterface;
use App\Interfaces\LastActivationTokenProviderInterface;
use App\Interfaces\RateLimiterInterface;

use App\Dto\ActivationResult;

use App\Enums\ActivationStatus;

use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class AccountActivationService implements AccountActivationInterface
{
    /**
     * Constructor for ActivationService.
     * @param EntityManagerInterface $entityManager The entity manager for database operations.
     * @param RateLimiterFactory $tokenExpiredLimiter The rate limiter for expired token requests.
     * @param ActivationTokenProviderInterface $tokenProvider The activation token provider for token-related operations.
     * @param LastActivationTokenProviderInterface $lastTokenProvider The last activation token provider
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire(service: 'limiter.token_expired_limiter')]
        private RateLimiterFactory $tokenExpiredLimiter, 
        private RateLimiterInterface $rateLimiterService,
        private ActivationTokenProviderInterface $tokenProvider,
        private LastActivationTokenProviderInterface $lastTokenProvider,
        ) {}

    /**
     * Activates a user account based on the provided token.
     * @param string $hashedToken The hashed activation token.
     * @return ActivationResult The result of the activation attempt.
     */
    public function activatedAccount(string $hashedToken): ActivationResult
    {
        // Trim any whitespace from the token
        $hashedToken = trim($hashedToken);

        // 1. Rechercher le token correspondant dans les tokens actifs
        $activationToken = $this->tokenProvider->findByToken($hashedToken);


        if (!$activationToken) {

            // 2. Token inexistant → Rechercher le token dans les archives
            $lastToken = $this->lastTokenProvider->findArchivedTokenByHash($hashedToken);

            // 3. Token inconnu dans les deux tables
            if (!$lastToken) {
                return new ActivationResult(ActivationStatus::INVALID);
            }

            // 4. Récupération de l'utilisateur lié
            $user = $lastToken->getAccount();

            // 5. Vérifier si l'utilisateur est déjà activé
            if ($user->isActivated()) {
                return new ActivationResult(ActivationStatus::ALREADY_ACTIVATED);
            }
            
            // Rechercher le token actuellement actif de cet utilisateur
            $activeToken = $this->tokenProvider->findActiveForUser($user);

            if ($activeToken !== null) {

                // Vérifier si le token actif est expiré
                if ($activeToken->isExpired()) {
                    $rateLimit = $this->rateLimiterService
                        ->check($this->tokenExpiredLimiter, $user->getEmail());

                    if ($rateLimit->blocked) {
                        return new ActivationResult(ActivationStatus::BLOCKED, $rateLimit->retryAfter);
                    }
                    return new ActivationResult(ActivationStatus::EXPIRED, $activeToken);
                }
                // Cas 2 : le token B est encore valide pas de besoin de régénéré un nouveau token
                return new ActivationResult(ActivationStatus::REPLACED);
            }

            // Cas 3 : aucun token actif retrouvé
            return new ActivationResult(ActivationStatus::MISSING_ACTIVE_TOKEN);
        }

        // 4. Get user from the active activation token
        $account = $activationToken->getAccount();

        // 6. Cas déjà activé → éviter double activation
        if ($account->isActivated()) {
            return new ActivationResult(ActivationStatus::ALREADY_ACTIVATED);
        }

        // 8. Vérifier si le token est expiré
        if ($activationToken->isExpired()) {

            $rateLimit = $this->rateLimiterService
                ->check($this->tokenExpiredLimiter,$account->getEmail());
    
            if ($rateLimit->blocked) {
                return new ActivationResult(ActivationStatus::BLOCKED,$rateLimit->retryAfter);
            }

            return new ActivationResult(ActivationStatus::EXPIRED, $activationToken); 
        }

        // 9. Activer le compte utilisateur
        $this->markUserAsActivated($account);

        // 10. On met une date d'expiration et on archive le token en base de données
        // Au second clic sur le lien d'activation, on passse à l'état compte déjà activé
        $activationToken->setExpiredAt(new DateTimeImmutable());
        $this->lastTokenProvider->saveLastToken($activationToken);

       // 11. Supprimer tous les tokens actifs restants
       foreach ($account->getActivationTokens()->toArray() as $token) {
            $account->removeActivationToken($token);
        }
        
       // 12. Enregistrer les changements en base
        $this->entityManager->flush();

        return new ActivationResult(ActivationStatus::ACTIVATED);
    }

    /**
     * Archives the last activation token.
     * @param User $user The user to be activated.
     * @return bool True if activation was successful, false otherwise.
     */
    public function markUserAsActivated(User $user): bool{
        if(!$user->isActivated()){
            $user->setIsActivated(true);
            return true;
        }
        return false;
    }
}