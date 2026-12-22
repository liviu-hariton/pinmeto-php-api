<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Keeps the access tokens in the PHP session
 */
class SessionTokenCache implements TokenCache {
    private const SESSION_KEY = '_pinmeto_tokens';

    public function get(string $key): ?array
    {
        $this->startSession();

        $cached = $_SESSION[self::SESSION_KEY][$key] ?? null;

        return is_array($cached) && $cached['expires'] > time() ? $cached : null;
    }

    public function set(string $key, string $token, int $expires): void
    {
        $this->startSession();

        $_SESSION[self::SESSION_KEY][$key] = ['token' => $token, 'expires' => $expires];
    }

    public function delete(string $key): void
    {
        $this->startSession();

        unset($_SESSION[self::SESSION_KEY][$key]);
    }

    /**
     * A session can't be started after the output was sent. In this case the tokens are only kept for the current process
     */
    private function startSession(): void
    {
        if(session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
    }
}
