<?php 

namespace App\Repository;

use App\Entity\ActivationToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Interfaces\ExpiredActivationTokenInterface;
use App\Interfaces\ActivationTokenProviderInterface;
use DateTimeImmutable;
use RuntimeException;
use Exception;

/**
 * @extends ServiceEntityRepository<ActivationToken>
 */
class ActivationTokenRepository extends ServiceEntityRepository implements ActivationTokenProviderInterface, ExpiredActivationTokenInterface
{
    /**
     * Constructor for ActivationTokenRepository.
     * @param ManagerRegistry $registry The manager registry for database operations.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ActivationToken::class);
    }

    /**
     * Finds an activation token entity by its hashed token value.
     * @param string $hashedToken The hashed token to search for.
     * @return ActivationToken|null The ActivationToken entity if found, null otherwise.
     */
    public function findByToken(string $hashedToken): ?ActivationToken
    {
        return $this->createQueryBuilder('t')
            ->leftJoin('t.account', 'u')
            ->addSelect('u')
            ->andWhere('t.hashedToken = :token')
            ->setParameter('token', $hashedToken)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Finds the most recent active activation token for a given user.
     * @param User $user The user whose active token is to be retrieved.
     * @return ActivationToken|null The active ActivationToken entity if found, null otherwise.
     */
    public function findActiveForUser(User $user): ?ActivationToken
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.account = :user')
            ->andWhere('t.expiredAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('t.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Finds all activation tokens associated with a given user.
     * @param User $user The user whose tokens are to be retrieved.
     * @return array<ActivationToken> An array of ActivationToken entities.
     */
    public function findAllTokensForUser(User $user): array
    {
        return $this->createQueryBuilder('t')
            ->andWhere('t.account = :user')
            ->setParameter('user', $user)
            ->orderBy('t.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }


    /**
     * Finds recent valid activation tokens created within the specified interval.
     * @param int $limit The maximum number of tokens to retrieve.
     * @param DateTimeImmutable|null $cursorCreatedAt The creation date cursor for pagination.
     * @param int|null $cursorId The ID cursor for pagination.
     * @return array<ActivationToken> An array of ActivationToken entities.
     */
    public function findExpiredTokens(int $limit = 50, ?DateTimeImmutable $cursorCreatedAt = null,
        ?int $cursorId = null, ?int $userId = null): array
    {
        try{
            $expirationDate = new DateTimeImmutable('-5 minutes');

            $queryBuilder = $this->createQueryBuilder('t')
                ->join('t.account', 'u')
                ->addSelect('u')
                ->andWhere('t.expiredAt IS NULL')
                ->andWhere('t.createdAt <= :expirationDate')
                ->andWhere('u.isActivated = false')
                ->setParameter('expirationDate', $expirationDate);

            // Appliquer la pagination uniquement à partir du deuxième lot.
            // Au premier appel, les deux curseurs sont null : aucune condition supplémentaire n'est nécessaire.
            if ($cursorCreatedAt !== null && $cursorId !== null) {
                $queryBuilder
                    ->andWhere(
                        // Première possibilité :
                        // Récupérer les tokens dont la date de création est antérieure
                        // à celle du dernier token du lot précédent.

                        // Deuxième possibilité :
                        // Si plusieurs tokens ont exactement la même date de création,
                        // récupérer uniquement ceux dont l'identifiant est inférieur
                        // à celui du dernier token du lot précédent.
                        't.createdAt < :cursorCreatedAt
                            OR 
                        (t.createdAt = :cursorCreatedAt AND t.id < :cursorId)'
                    )
                    ->setParameter('cursorCreatedAt', $cursorCreatedAt)
                    ->setParameter('cursorId', $cursorId);
            }

            if ($userId !== null) {
                $queryBuilder
                    ->andWhere('u.id = :userId')
                    ->setParameter('userId', $userId);
            }
                
            return $queryBuilder
                ->orderBy('t.createdAt', 'DESC')
                // départager deux tokens ayant exactement la même date de création.
                ->addOrderBy('t.id', 'DESC') 
                ->setMaxResults($limit)
                ->getQuery()
                ->getResult();
        }
        catch (Exception $e) {
            throw new RuntimeException('Impossible de récupérer les tokens récents', 0, $e);
        }
    }
}