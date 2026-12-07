<?php

namespace App\Interfaces;

interface ExpiredActivationTokenInterface
{
    public function findExpiredTokens(int $limit = 50): array;
}