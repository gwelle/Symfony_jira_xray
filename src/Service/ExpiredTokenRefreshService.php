<?php

namespace App\Service;

use App\Interfaces\ExpiredActivationTokenInterface;
use App\Interfaces\ExpiredTokenRefreshInterface;
use App\Interfaces\RegenerateTokenInterface;
use App\Interfaces\ActivationTokenProviderInterface;
use App\Interfaces\LastActivationTokenProviderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use App\Entity\ActivationToken;
class ExpiredTokenRefreshService implements ExpiredTokenRefreshInterface
{

    /**
     * Constructor for RefreshTokenService.
     * @param RegenerateTokenInterface $tokenRegenerator The service to regenerate tokens.
     * @param ExpiredActivationTokenInterface $expiredToken The repository to find expired activation tokens.
     * @param ActivationTokenProviderInterface $tokenProvider The provider for activation tokens.
     * @param EntityManagerInterface $entityManager The entity manager for database operations.
     * @param LoggerInterface $logger The logger for recording errors and information.
     */
    public function __construct(
        private RegenerateTokenInterface $tokenRegenerator,
        private ExpiredActivationTokenInterface $expiredToken,
        private ActivationTokenProviderInterface $tokenProvider,
        private LastActivationTokenProviderInterface $lastTokenProvider,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}
    
    /**
     * Refreshes expired activation tokens for users who haven't activated their accounts.
     * @param int $limit The maximum number of tokens to process.
     * @return void
     */
    public function refreshExpiredTokens(int $limit = 50): void{
        
        // Liste des comptes déjà traités pour éviter les doublons
        $processedAccounts = []; 

        do{
            // Récupérer les tokens expirés à traiter
            $tokens = $this->expiredToken->findExpiredTokens($limit);

            foreach ($tokens as $token) {
                $user = $token->getAccount();
                $userId = $user->getId();
                
                // Ignorer les comptes activés ou déjà traités
                if ($user->isActivated() || isset($processedAccounts[$userId])) {
                    continue;
                }
  
                // Récupérer tous les tokens pour l'utilisateur
                $allTokens = $this->tokenProvider->findAllTokensForUser($user);

                // Filtrer les tokens actifs (non expirés) pour l'utilisateur
                $activeTokens = array_filter(
                    $allTokens,
                    fn (ActivationToken $activationToken): bool =>
                        $activationToken->getExpiredAt() === null
                );

                // Vérifier qu'il y a exactement un et un seultoken actif pour l'utilisateur
                if (\count($activeTokens) !== 1) {
                    $this->logger->warning(
                        'Nombre de tokens actifs incohérent pour le compte.',
                        [
                            'account_id' => $userId,
                            'active_tokens_count' => \count($activeTokens),
                        ]
                    );
                    continue;
                }

                // Récupérer le token actif unique pour l'utilisateur au début du tableau
                $activeToken = reset($activeTokens);

                // Vérifier qu'il correspond au token candidat
                if ($activeToken !== $token) {
                    continue;
            }

                try {
                    // Régénérer le token actif unique
                    $this->tokenRegenerator->regenerateToken(oldActivationToken: $activeToken);

                    // Marquer le compte comme traité pour éviter les doublons
                    $processedAccounts[$userId] = true;
                }
                catch (Throwable $e) {

                   /*
                    * On enregistre l'erreur dans les logs pour pouvoir
                    * identifier le token concerné et comprendre l'origine du problème.
                    */
                            
                    $this->logger->error(
                        'Échec de la régénération du token d’activation.',
                            [
                                'activation_token_id' => $token->getId(),
                                'exception' => $e,
                            ]
                    );
    
                    // On ignore le token actuel et on passe au suivant.
                    continue;
                }
            }
            $this->entityManager->flush();
        }
        while (\count($tokens) === $limit);
    }
}