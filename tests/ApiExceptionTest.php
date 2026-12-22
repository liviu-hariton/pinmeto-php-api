<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use LHDev\PinMeToAPI\ApiException;
use LHDev\PinMeToAPI\AuthenticationException;
use LHDev\PinMeToAPI\NotFoundException;
use LHDev\PinMeToAPI\PinMeToException;
use LHDev\PinMeToAPI\RateLimitException;
use LHDev\PinMeToAPI\ValidationException;
use PHPUnit\Framework\TestCase;

class ApiExceptionTest extends TestCase {
    public function testStatusCodeSelectsTheException(): void
    {
        $expected = [
            400 => ValidationException::class,
            401 => AuthenticationException::class,
            403 => AuthenticationException::class,
            404 => NotFoundException::class,
            409 => ValidationException::class,
            418 => ApiException::class,
            429 => RateLimitException::class,
            500 => ApiException::class,
        ];

        foreach($expected as $status_code => $class) {
            $exception = ApiException::fromResponse($status_code, 'body');

            $this->assertSame($class, get_class($exception));
            $this->assertInstanceOf(PinMeToException::class, $exception);
            $this->assertSame($status_code, $exception->getStatusCode());
            $this->assertSame($status_code, $exception->getCode());
            $this->assertSame('body', $exception->getResponseBody());
        }
    }

    public function testMessageContainsTheErrorDescription(): void
    {
        $bodies = [
            '"Invalid image format"' => ': Invalid image format',
            '{"message":"Missing or invalid access token"}' => ': Missing or invalid access token',
            '{"code":400,"error":"invalid_client","error_description":"Client credentials are invalid"}' => ': Client credentials are invalid',
            '{"error":{"nested":true}}' => '',
            '<html>Bad gateway</html>' => '',
            '' => '',
        ];

        foreach($bodies as $body => $details) {
            $this->assertSame('The API request failed with the HTTP status 400'.$details, ApiException::fromResponse(400, $body)->getMessage());
        }
    }

    public function testRateLimitResetTime(): void
    {
        $this->assertSame(1796634922, ApiException::fromResponse(429, '', ['x-ratelimit-reset' => '1796634922'])->getResetTime());
        $this->assertNull(ApiException::fromResponse(429, '', ['x-ratelimit-reset' => 'soon'])->getResetTime());
        $this->assertNull(ApiException::fromResponse(429, '')->getResetTime());
    }
}
