<?php

namespace App\Interfaces;

use App\Entity\ActivationToken;
use App\Entity\User;
use DateInterval;

interface ActivationTokenProviderInterface
{
    public function findByToken(string $hashedToken): ?ActivationToken;
    public function findRecentValidToken(?DateInterval $interval = null, int $limit = 50): array;
    public function findAllTokensForUser(User $user): array;
    public function deleteTokensForUser(User $user): void;

}