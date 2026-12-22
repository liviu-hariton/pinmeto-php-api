<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Stores the access tokens between requests. Implement it to use your own storage, such as Redis
 */
interface TokenCache {
    /**
     * Get a token
     *
     * @param string $key
     * @return array{token: string, expires: int}|null The token and the Unix timestamp when it expires, or null if there is
     * no valid token
     */
    public function get(string $key): ?array;

    /**
     * Store a token
     *
     * @param string $key Unique for each account, credentials set and working mode
     * @param string $token
     * @param int $expires The Unix timestamp when the token expires
     */
    public function set(string $key, string $token, int $expires): void;

    /**
     * Remove a token that the API no longer accepts
     *
     * @param string $key
     */
    public function delete(string $key): void;
}
