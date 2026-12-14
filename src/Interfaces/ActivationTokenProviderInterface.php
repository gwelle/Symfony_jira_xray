<?php

namespace App\Interfaces;

use App\Entity\ActivationToken;
use App\Entity\User;

interface ActivationTokenProviderInterface
{
    public function findByToken(string $hashedToken): ?ActivationToken;
    public function findAllTokensForUser(User $user): array;
    public function findActiveForUser(User $user): ?ActivationToken;
}