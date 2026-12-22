<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

use InvalidArgumentException;
use RuntimeException;

/**
 * Keeps the access tokens in a directory, so that CLI scripts and cron jobs can reuse them. The tokens are stored in plain
 * text, so the directory must be private
 */
class FileTokenCache implements TokenCache {
    private string $directory;

    /**
     * @param string $directory An existing and writable directory
     */
    public function __construct(string $directory)
    {
        if(!is_dir($directory) || !is_writable($directory)) {
            throw new InvalidArgumentException('The token cache directory must exist and must be writable');
        }

        $this->directory = $directory;
    }

    public function get(string $key): ?array
    {
        // Another process can remove the file at any time, so a missing file is not a problem
        $cached = json_decode((string)@file_get_contents($this->file($key)), true);

        if(!is_array($cached) || !is_string($cached['token'] ?? null) || !is_int($cached['expires'] ?? null) || $cached['expires'] <= time()) {
            return null;
        }

        return ['token' => $cached['token'], 'expires' => $cached['expires']];
    }

    public function set(string $key, string $token, int $expires): void
    {
        // tempnam() creates a file that only the current user can read. The rename makes the update atomic
        $temporary_file = tempnam($this->directory, 'pinmeto-');

        if(
            $temporary_file === false ||
            file_put_contents($temporary_file, json_encode(['token' => $token, 'expires' => $expires])) === false ||
            !rename($temporary_file, $this->file($key))
        ) {
            throw new RuntimeException('Could not write the access token in the token cache directory');
        }
    }

    public function delete(string $key): void
    {
        @unlink($this->file($key));
    }

    private function file(string $key): string
    {
        return $this->directory.'/pinmeto-'.$key.'.json';
    }
}
