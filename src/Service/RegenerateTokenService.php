<?php

namespace App\Service;

use App\Entity\ActivationToken;
use App\Interfaces\RegenerateTokenInterface;
use App\Interfaces\LastActivationTokenProviderInterface;
use Doctrine\ORM\EntityManagerInterface;

class RegenerateTokenService implements RegenerateTokenInterface
{
    /**
     * Constructor for RegenerateTokenService.
     * @param EntityManagerInterface $entityManager The entity manager for database operations.
     */
    public function __construct(private EntityManagerInterface $entityManager,
    private LastActivationTokenProviderInterface $lastActivationTokenProvider) {}

    /**
     * Regenerates an activation token based on an old activation token.
     * @param ActivationToken $oldActivationToken The old activation token to be replaced.
     * @return string The newly generated plain activation token.
     */
    public function regenerateToken(ActivationToken $oldActivationToken): string
    {
    
        $newPlainToken = bin2hex(random_bytes(32));
        $newHashedToken = hash('sha256',  $newPlainToken);

        $user = $oldActivationToken->getAccount();

        /*
         * Si la génération du token échoue (les deux lignes ci-dessus), on ne crée pas un nouveau token,
         * mais au moins l'ancien token possède une date d'expiration. Voilà on place maintenant 
         * l'instruction ci-dessous après
         */
        $oldActivationToken->setExpiredAt(new \DateTimeImmutable());

        $this->lastActivationTokenProvider->saveLastToken($oldActivationToken);

        $user->removeActivationToken($oldActivationToken);

        $newToken = new ActivationToken();
        $newToken->setAccount($user);
        $newToken->setHashedToken($newHashedToken);
        $newToken->setCreatedAt(new \DateTimeImmutable());
        $newToken->setExpiredAt(null);
        $user->addActivationToken($newToken);

        $this->entityManager->persist($newToken);
        //$this->entityManager->flush();

        return $newPlainToken;
    } 
}