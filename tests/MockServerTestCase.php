<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Starts the local mock server and gives access to the requests that it receives
 */
abstract class MockServerTestCase extends TestCase {
    protected const CONFIG = [
        'app_id' => 'app',
        'app_secret' => 'secret',
        'account_id' => 'account',
        'mode' => 'test',
    ];

    /** @var resource */
    private static $process;

    protected static string $directory;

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

        self::clearFiles();
        rmdir(self::$directory.'/cache');
        rmdir(self::$directory);
    }

    protected function setUp(): void
    {
        $_SESSION = [];
        self::clearFiles();
    }

    private static function clearFiles(): void
    {
        array_map('unlink', glob(self::$directory.'/cache/*'));
        self::clearRequests();
    }

    protected static function clearRequests(): void
    {
        @unlink(self::$directory.'/log');
    }

    protected function client(array $config = []): LocalPinMeToAPI
    {
        return new LocalPinMeToAPI($config + self::CONFIG);
    }

    protected function requests(): array
    {
        if(!is_file(self::$directory.'/log')) {
            return [];
        }

        return array_map(
            static fn(string $line): array => json_decode($line, true),
            file(self::$directory.'/log', FILE_IGNORE_NEW_LINES)
        );
    }

    protected function lastRequest(): array
    {
        $requests = $this->requests();

        return end($requests);
    }

    /**
     * @param array $calls Lists with the expected method and URL, then the function that sends the request
     */
    protected function assertCalls(array $calls): void
    {
        foreach($calls as [$expected, $call]) {
            $this->assertIsArray($call());

            $request = $this->lastRequest();

            $this->assertSame($expected, $request['method'].' '.$request['url']);
            $this->assertSame('Bearer token-app', $request['authorization']);
        }
    }

    protected function assertRejected(array $calls): void
    {
        self::clearRequests();

        foreach($calls as $index => $call) {
            try {
                $call();
            } catch(\InvalidArgumentException) {
                continue;
            }

            $this->fail('The invalid call '.$index.' was accepted');
        }

        $this->assertSame([], $this->requests());
    }
}
