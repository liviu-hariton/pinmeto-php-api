<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use LHDev\PinMeToAPI\PinMeToAPI;

/**
 * Sends the requests to the local mock server, instead of the PinMeTo API
 */
class LocalPinMeToAPI extends PinMeToAPI {
    public static string $server = '';

    protected function sendRequest(string $method, string $url, array $headers, string|array|null $body = null): array
    {
        return parent::sendRequest($method, str_replace('https://', self::$server.'/', $url), $headers, $body);
    }
}
