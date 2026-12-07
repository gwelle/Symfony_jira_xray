<?php

namespace App\Interfaces;

interface ExpiredTokenRefreshInterface
{
    /**
     * Refreshes expired tokens created within the specified interval.
     * @param int $limit The maximum number of tokens to refresh.
     * @return void
     * @throws \Exception if the refresh process fails.
     */
    public function refreshExpiredTokens(int $limit = 50): void;
}
