<?php

namespace App\Service;

use App\Interfaces\ExpiredActivationTokenInterface;
use App\Interfaces\ExpiredTokenRefreshInterface;
use App\Interfaces\RegenerateTokenInterface;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\ActivationToken;
use Psr\Log\LoggerInterface;

class ExpiredTokenRefreshService implements ExpiredTokenRefreshInterface
{

    /**
     * Constructor for RefreshTokenService.
     * @param RegenerateTokenInterface $regenerateTokenGenerator The service to regenerate tokens.
     * @param ExpiredActivationTokenInterface $expiredActivationToken The repository to find expired activation tokens.
     * @param EntityManagerInterface $entityManager The entity manager for database operations.
     */
    public function __construct(
        private RegenerateTokenInterface $regenerateTokenGenerator,
        private ExpiredActivationTokenInterface $expiredActivationToken,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}
    
    /**
     * Refreshes expired activation tokens for users who haven't activated their accounts.
     * @param int $limit The maximum number of tokens to process.
     * @return void
     */
    public function refreshExpiredTokens(int $limit = 50): void{
        
        do{
            $tokens = $this->expiredActivationToken->findExpiredTokens($limit);

            // Pour chaque token, vérifier si l'utilisateur est activé
            // Si non, régénérer le token dans le même enregistrement
            foreach ($tokens as $token) {
                $user = $token->getAccount();

                // Si l'utilisateur n'est pas activé
                if (!$user->isActivated()) {

                    /*
                     * On intercepte uniquement les erreurs liées à la régénération du token.
                     * Si la régénération échoue pour un token, on l'ignore et on continue
                     * le traitement des tokens suivants.
                     */
                    try {
                        // Générer un nouveau token
                        $this->regenerateTokenGenerator->regenerateToken(oldActivationToken: $token);
                    }
                    catch (\Throwable $e) {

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
            }
            $this->entityManager->flush();
        }
        while (\count($tokens) === $limit);
    }
}