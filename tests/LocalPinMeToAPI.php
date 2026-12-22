<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use LHDev\PinMeToAPI\PinMeToAPI;

/**
 * Sends the requests to the local mock server, instead of the PinMeTo API
 */
class LocalPinMeToAPI extends PinMeToAPI {
    public static string $server = '';

    protected function sendRequest(string $method, string $url, array $headers, ?string $body = null): array
    {
        $url = str_replace(
            [self::_ENDPOINT_LIVE.'/', self::_ENDPOINT_TEST.'/'],
            [self::$server.'/live/', self::$server.'/test/'],
            $url,
            $replaced
        );

        if($replaced !== 1) {
            throw new \LogicException('Unexpected URL: '.$url);
        }

        return parent::sendRequest($method, $url, $headers, $body);
    }
}
