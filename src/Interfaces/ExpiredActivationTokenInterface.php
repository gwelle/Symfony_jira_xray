<?php

namespace App\Interfaces;

use DateTimeImmutable;

interface ExpiredActivationTokenInterface
{
    public function findExpiredTokens(int $limit = 50, ?DateTimeImmutable $cursorCreatedAt = null,
    ?int $cursorId = null, ?int $userId = null): array;
}