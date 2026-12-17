<?php

namespace App\Interfaces;

use App\Entity\ActivationToken;
use App\Entity\LastActivationToken;
use App\Entity\User;

interface LastActivationTokenProviderInterface
{
    public function saveLastToken(ActivationToken $token): void;
    public function findArchivedTokenByHash(string $hashedToken): ?LastActivationToken;
    public function findLatestArchivedTokenByUser(User $user): ?LastActivationToken;
}