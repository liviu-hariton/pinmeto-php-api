<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use Exception;
use LHDev\PinMeToAPI\ApiException;
use PHPUnit\Framework\TestCase;

class PinMeToAPITest extends TestCase {
    private const CONFIG = [
        'app_id' => 'app',
        'app_secret' => 'secret',
        'account_id' => 'account',
        'mode' => 'test',
    ];

    /** @var resource */
    private static $process;

    private static string $directory;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/pinmeto-tests-'.bin2hex(random_bytes(6));
        mkdir(self::$directory.'/cache', 0700, true);

        // Let the system choose a free port
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        self::$process = proc_open(
            [PHP_BINARY, '-S', $address, __DIR__.'/server.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['PINMETO_TEST_LOG' => self::$directory.'/log'] + getenv()
        );

        for($i = 0; $i < 100; $i++) {
            if($connection = @stream_socket_client('tcp://'.$address)) {
                fclose($connection);
                LocalPinMeToAPI::$server = 'http://'.$address;

                return;
            }

            usleep(50000);
        }

        self::fail('The mock server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$process);
        proc_close(self::$process);

        array_map('unlink', glob(self::$directory.'/cache/*'));
        @unlink(self::$directory.'/log');
        rmdir(self::$directory.'/cache');
        rmdir(self::$directory);
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        array_map('unlink', glob(self::$directory.'/cache/*'));
        file_put_contents(self::$directory.'/log', '');
    }

    private function client(array $config = []): LocalPinMeToAPI
    {
        return new LocalPinMeToAPI($config + self::CONFIG);
    }

    private function requests(): array
    {
        return array_map(
            static fn(string $line): array => json_decode($line, true),
            file(self::$directory.'/log', FILE_IGNORE_NEW_LINES)
        );
    }

    private function lastRequest(): array
    {
        $requests = $this->requests();

        return end($requests);
    }

    public function testTokenRequestIsFormEncoded(): void
    {
        $this->client();

        $this->assertSame([[
            'method' => 'POST',
            'path' => '/test/oauth/token',
            'content_type' => 'application/x-www-form-urlencoded',
            'authorization' => 'Basic '.base64_encode('app:secret'),
            'body' => 'grant_type=client_credentials',
        ]], $this->requests());
    }

    public function testEveryMethodCallsTheExpectedUrl(): void
    {
        $api = $this->client();
        $dates = ['2024-01-01', '2024-03-31'];
        $query = '?from=2024-01-01&to=2024-03-31';

        $calls = [
            ['GET', '/v2/account/locations', fn() => $api->getLocations()],
            ['GET', '/v2/account/locations?pagesize=2', fn() => $api->getLocations(['pagesize' => 2])],
            ['GET', '/v2/account/locations/8', fn() => $api->getLocation('8')],
            ['POST', '/v2/account/locations/', fn() => $api->createLocation(['name' => 'x'])],
            ['POST', '/v2/account/locations/?upsert=true', fn() => $api->createLocation(['name' => 'x'], true)],
            ['PUT', '/v2/account/locations/8', fn() => $api->updateLocation('8', ['name' => 'x'])],
            ['GET', '/listings/v3/account/insights/google/'.$query, fn() => $api->getMetrics('google', ...$dates)],
            ['GET', '/listings/v3/account/insights/facebook/8'.$query.'&fields=a%2Cb', fn() => $api->getMetrics('facebook', $dates[0], $dates[1], ['a', 'b'], '8')],
            ['GET', '/listings/v3/account/insights/google-keywords/8?from=2024-01&to=2024-03', fn() => $api->getKeywords('2024-01', '2024-03', '8')],
            ['GET', '/listings/v3/account/ratings/google/'.$query, fn() => $api->getRatings('google', ...$dates)],
            ['GET', '/listings/v3/account/ratings/facebook/8'.$query, fn() => $api->getRatings('facebook', $dates[0], $dates[1], '8')],
            ['GET', '/v2/account/categories/google', fn() => $api->getNetworkCategories('google')],
            ['GET', '/v2/account/categories/apple', fn() => $api->getNetworkCategories('apple')],
        ];

        foreach($calls as [$method, $path, $call]) {
            $this->assertSame('{"ok":true}', $call());

            $request = $this->lastRequest();

            $this->assertSame($method.' /test'.$path, $request['method'].' '.$request['path']);
            $this->assertSame('Bearer token-app', $request['authorization']);
            $this->assertSame('application/json', $request['content_type']);
            $this->assertSame($method === 'GET' ? '' : '{"name":"x"}', $request['body']);
        }
    }

    public function testStoreIdDoesNotChangeTheEndpoint(): void
    {
        $api = $this->client();

        $store_ids = [
            'google-hq' => 'google-hq',
            'facebook-1' => 'facebook-1',
            'token-1' => 'token-1',
            'categories/1' => 'categories%2F1',
            'a/b?c=1 #d' => 'a%2Fb%3Fc%3D1%20%23d',
        ];

        foreach($store_ids as $store_id => $encoded) {
            $api->getLocation($store_id);
            $this->assertSame('/test/v2/account/locations/'.$encoded, $this->lastRequest()['path']);
            $this->assertSame('Bearer token-app', $this->lastRequest()['authorization']);

            $api->updateLocation($store_id, ['name' => 'x']);
            $this->assertSame('/test/v2/account/locations/'.$encoded, $this->lastRequest()['path']);

            $api->getRatings('google', 'a', 'b', $store_id);
            $this->assertSame('/test/listings/v3/account/ratings/google/'.$encoded.'?from=a&to=b', $this->lastRequest()['path']);
        }
    }

    public function testTokenIsReusedForTheSameConfiguration(): void
    {
        $this->client();
        $this->client();

        $this->assertCount(1, $this->requests());
    }

    public function testTokenIsNotSharedBetweenConfigurations(): void
    {
        foreach([[], ['token_cache_dir' => self::$directory.'/cache']] as $cache) {
            file_put_contents(self::$directory.'/log', '');

            $this->client($cache);
            $this->client(['mode' => 'live'] + $cache);
            $this->client(['account_id' => 'other'] + $cache);
            $this->client(['app_secret' => 'other'] + $cache);
            $this->client(['app_id' => 'other'] + $cache)->getLocations();

            $this->assertCount(6, $this->requests());
            $this->assertSame('/live/oauth/token', $this->requests()[1]['path']);
            $this->assertSame('Bearer token-other', $this->lastRequest()['authorization']);
        }
    }

    public function testExpiringTokenIsRenewed(): void
    {
        $this->client(['app_id' => 'short-app']);
        $this->client(['app_id' => 'short-app']);

        $this->assertCount(2, $this->requests());
    }

    public function testTokenIsCachedInTheDirectory(): void
    {
        $config = ['token_cache_dir' => self::$directory.'/cache'];

        $this->client($config);
        $this->assertSame([], $_SESSION);

        $this->client($config)->getLocations();
        $this->assertCount(2, $this->requests());
        $this->assertSame('Bearer token-app', $this->lastRequest()['authorization']);

        $files = glob(self::$directory.'/cache/*');
        $this->assertCount(1, $files);
        $this->assertSame(0600, fileperms($files[0]) & 0777);

        // A damaged file is replaced
        file_put_contents($files[0], 'damaged');
        $this->client($config);
        $this->assertCount(3, $this->requests());
        $this->assertSame('token-app', json_decode(file_get_contents($files[0]), true)['token']);
    }

    public function testHttpErrorReturnsTheBodyByDefault(): void
    {
        $api = $this->client();

        $this->assertSame('{"error":"not found"}', $api->getLocation('missing'));
        $this->assertSame(404, $api->getLastStatusCode());

        $api->getLocation('8');
        $this->assertSame(200, $api->getLastStatusCode());
    }

    public function testHttpErrorThrowsWhenEnabled(): void
    {
        $api = $this->client(['throw_on_http_error' => true]);

        $this->assertSame('{"ok":true}', $api->getLocation('8'));

        try {
            $api->getLocation('missing');
            $this->fail('An ApiException was expected');
        } catch(ApiException $e) {
            $this->assertSame(404, $e->getStatusCode());
            $this->assertSame('{"error":"not found"}', $e->getResponseBody());
            $this->assertSame(404, $api->getLastStatusCode());
        }
    }

    public function testRejectedCredentialsThrow(): void
    {
        try {
            $this->client(['app_id' => 'bad-app']);
            $this->fail('An ApiException was expected');
        } catch(ApiException $e) {
            $this->assertSame("Could not retrieve the token's value", $e->getMessage());
            $this->assertSame(401, $e->getStatusCode());
        }

        $this->assertSame([], $_SESSION);
    }

    public function testConnectionProblemThrows(): void
    {
        $api = $this->client();
        $server = LocalPinMeToAPI::$server;
        LocalPinMeToAPI::$server = 'http://127.0.0.1:1';

        try {
            $this->expectException(Exception::class);
            $this->expectExceptionMessage('Could not connect to API');
            $api->getLocations();
        } finally {
            LocalPinMeToAPI::$server = $server;
        }
    }

    public function testInvalidConfigurationIsRejected(): void
    {
        foreach(['app_id' => '', 'app_secret' => '', 'account_id' => '', 'mode' => 'other', 'token_cache_dir' => '/does/not/exist'] as $key => $value) {
            try {
                $this->client([$key => $value]);
            } catch(Exception $e) {
                $this->assertStringContainsString($key === 'mode' ? 'working mode' : $key, $e->getMessage());
                continue;
            }

            $this->fail('The invalid `'.$key.'` value was accepted');
        }

        $this->assertSame([], $this->requests());
    }

    public function testInvalidSourceAndNetworkAreRejected(): void
    {
        $api = $this->client();

        $calls = [
            fn() => $api->getMetrics('apple', 'a', 'b'),
            fn() => $api->getRatings('apple', 'a', 'b'),
            fn() => $api->getNetworkCategories('other'),
        ];

        foreach($calls as $call) {
            try {
                $call();
            } catch(Exception $e) {
                $this->assertStringContainsString('valid', $e->getMessage());
                continue;
            }

            $this->fail('An invalid value was accepted');
        }

        $this->assertCount(1, $this->requests());
    }
}
