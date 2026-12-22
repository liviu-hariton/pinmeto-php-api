<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use LHDev\PinMeToAPI\ApiException;
use LHDev\PinMeToAPI\AuthenticationException;
use LHDev\PinMeToAPI\ConnectionException;
use LHDev\PinMeToAPI\NotFoundException;
use LHDev\PinMeToAPI\RateLimitException;
use LHDev\PinMeToAPI\TokenCache;

class PinMeToAPITest extends MockServerTestCase {
    private function callWithStatus(LocalPinMeToAPI $api, int $status): array
    {
        return $api->getKeywords('a', 'b', 'status-'.$status);
    }

    public function testTokenIsRequestedByTheFirstCall(): void
    {
        $api = $this->client();
        $this->assertSame([], $this->requests());

        $api->getKeywords('a', 'b');
        $request = $this->requests()[0];

        $this->assertSame('POST api.test.pinmeto.com/oauth/token', $request['method'].' '.$request['url']);
        $this->assertSame('application/x-www-form-urlencoded', $request['content_type']);
        $this->assertSame('Basic '.base64_encode('app:secret'), $request['authorization']);
        $this->assertSame(['grant_type' => 'client_credentials'], $request['form']);
    }

    public function testKeywordsAndRatings(): void
    {
        $api = $this->client();
        $url = 'GET api.test.pinmeto.com/listings/v3/account/';

        $this->assertCalls([
            [$url.'insights/google-keywords?from=2024-01&to=2024-03', fn() => $api->getKeywords('2024-01', '2024-03')],
            [$url.'insights/google-keywords/8?from=2024-01&to=2024-03', fn() => $api->getKeywords('2024-01', '2024-03', '8')],
            [$url.'ratings/google?from=2024-01-01&to=2024-03-31', fn() => $api->getRatings('google', '2024-01-01', '2024-03-31')],
            [$url.'ratings/facebook/a%2Fb%3Fc?from=2024-01-01&to=2024-03-31', fn() => $api->getRatings('facebook', '2024-01-01', '2024-03-31', 'a/b?c')],
        ]);

        $this->assertRejected([fn() => $api->getRatings('apple', 'a', 'b')]);
    }

    public function testLiveModeUsesTheLiveHost(): void
    {
        $this->client(['mode' => 'live'])->getKeywords('a', 'b');

        $this->assertSame('api.pinmeto.com/oauth/token', $this->requests()[0]['url']);
        $this->assertStringStartsWith('api.pinmeto.com/listings/v3/', $this->requests()[1]['url']);
    }

    public function testTokenIsReusedForTheSameConfiguration(): void
    {
        foreach([[], ['token_cache_dir' => self::$directory.'/cache']] as $cache) {
            self::clearRequests();
            $_SESSION = [];

            $api = $this->client($cache);
            $api->getKeywords('a', 'b');
            $api->getKeywords('a', 'b');
            $this->client($cache)->getKeywords('a', 'b');

            $this->assertCount(4, $this->requests());
            $this->assertCount($cache === [] ? 1 : 0, $_SESSION);
        }
    }

    public function testTokenIsNotSharedBetweenConfigurations(): void
    {
        foreach([[], ['mode' => 'live'], ['account_id' => 'other'], ['app_secret' => 'other'], ['app_id' => 'other']] as $config) {
            self::clearRequests();
            $this->client($config)->getKeywords('a', 'b');

            $this->assertCount(2, $this->requests());
            $this->assertSame('Bearer token-'.($config['app_id'] ?? 'app'), $this->lastRequest()['authorization']);
        }
    }

    public function testExpiredTokenIsRenewedByTheSameObject(): void
    {
        $api = $this->client(['app_id' => 'short-app']);
        $api->getKeywords('a', 'b');
        $api->getKeywords('a', 'b');

        $this->assertCount(4, $this->requests());
    }

    public function testRejectedTokenIsForgotten(): void
    {
        $api = $this->client();

        try {
            $this->callWithStatus($api, 401);
            $this->fail('An AuthenticationException was expected');
        } catch(AuthenticationException) {
            // There is no automatic retry
            $this->assertCount(2, $this->requests());
        }

        $api->getKeywords('a', 'b');
        $this->assertCount(4, $this->requests());
    }

    public function testCustomTokenCache(): void
    {
        $cache = new class implements TokenCache {
            public array $tokens = [];

            public function get(string $key): ?array
            {
                return $this->tokens[$key] ?? null;
            }

            public function set(string $key, string $token, int $expires): void
            {
                $this->tokens[$key] = ['token' => $token, 'expires' => $expires];
            }

            public function delete(string $key): void
            {
                unset($this->tokens[$key]);
            }
        };

        $this->client(['token_cache' => $cache])->getKeywords('a', 'b');

        $this->assertSame('token-app', array_values($cache->tokens)[0]['token']);
        $this->assertEqualsWithDelta(time() + 3540, array_values($cache->tokens)[0]['expires'], 5);
        $this->assertSame([], $_SESSION);
    }

    public function testRejectedCredentials(): void
    {
        try {
            $this->client(['app_id' => 'bad-app'])->getKeywords('a', 'b');
            $this->fail('An AuthenticationException was expected');
        } catch(AuthenticationException $e) {
            $this->assertSame("Could not retrieve the token's value", $e->getMessage());
            $this->assertStringContainsString('invalid_client', $e->getResponseBody());
        }

        $this->assertCount(1, $this->requests());
        $this->assertSame([], $_SESSION);
    }

    public function testRateLimit(): void
    {
        foreach([fn() => $this->client(['app_id' => 'limited-app'])->getKeywords('a', 'b'), fn() => $this->callWithStatus($this->client(), 429)] as $call) {
            try {
                $call();
                $this->fail('A RateLimitException was expected');
            } catch(RateLimitException $e) {
                $this->assertSame(1796634922, $e->getResetTime());
            }
        }
    }

    public function testHttpErrors(): void
    {
        $api = $this->client();

        try {
            $this->callWithStatus($api, 404);
            $this->fail('A NotFoundException was expected');
        } catch(NotFoundException $e) {
            $this->assertSame('The API request failed with the HTTP status 404: Status 404', $e->getMessage());
            $this->assertSame('{"message":"Status 404"}', $e->getResponseBody());
            $this->assertSame(404, $api->getLastStatusCode());
        }

        $api->getKeywords('a', 'b');
        $this->assertSame(200, $api->getLastStatusCode());

        $this->expectException(ApiException::class);
        $this->callWithStatus($api, 503);
    }

    public function testResponseBody(): void
    {
        $api = $this->client();

        $this->assertSame(['ok' => true], $api->getKeywords('a', 'b'));
        $this->assertSame([], $api->getKeywords('a', 'b', 'empty'));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('not valid');
        $api->getKeywords('a', 'b', 'invalid');
    }

    public function testConnectionProblem(): void
    {
        $server = LocalPinMeToAPI::$server;
        LocalPinMeToAPI::$server = 'http://127.0.0.1:1';

        try {
            $this->expectException(ConnectionException::class);
            $this->expectExceptionMessage('Could not connect to API');
            $this->client()->getKeywords('a', 'b');
        } finally {
            LocalPinMeToAPI::$server = $server;
        }
    }

    public function testInvalidConfiguration(): void
    {
        $calls = [];

        foreach(['app_id' => '', 'app_secret' => '', 'account_id' => '', 'mode' => 'other', 'token_cache_dir' => '/does/not/exist'] as $key => $value) {
            $calls[$key] = fn() => $this->client([$key => $value]);
        }

        $calls['both caches'] = fn() => $this->client(['token_cache' => $this->createStub(TokenCache::class), 'token_cache_dir' => self::$directory]);
        $calls['no mode'] = fn() => new LocalPinMeToAPI(array_diff_key(self::CONFIG, ['mode' => '']));

        $this->assertRejected($calls);
    }
}
