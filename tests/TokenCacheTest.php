<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use InvalidArgumentException;
use LHDev\PinMeToAPI\FileTokenCache;
use LHDev\PinMeToAPI\SessionTokenCache;
use PHPUnit\Framework\TestCase;

class TokenCacheTest extends TestCase {
    private string $directory;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->directory = sys_get_temp_dir().'/pinmeto-cache-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.'/*'));
        rmdir($this->directory);
    }

    public function testTokensAreStoredUntilTheyExpireOrAreDeleted(): void
    {
        $expires = time() + 100;

        foreach([new SessionTokenCache(), new FileTokenCache($this->directory)] as $cache) {
            $this->assertNull($cache->get('a'));

            $cache->set('a', 'token-a', $expires);
            $cache->set('b', 'token-b', $expires);
            $cache->set('old', 'token-old', time());

            $this->assertSame(['token' => 'token-a', 'expires' => $expires], $cache->get('a'));
            $this->assertSame(['token' => 'token-b', 'expires' => $expires], $cache->get('b'));
            $this->assertNull($cache->get('old'));

            $cache->delete('a');
            $cache->delete('a');

            $this->assertNull($cache->get('a'));
            $this->assertSame('token-b', $cache->get('b')['token']);
        }
    }

    public function testFilesArePrivateAndDamagedFilesAreIgnored(): void
    {
        $cache = new FileTokenCache($this->directory);
        $cache->set('a', 'token-a', time() + 100);

        $files = glob($this->directory.'/*');

        $this->assertCount(1, $files);
        $this->assertSame(0600, fileperms($files[0]) & 0777);

        foreach(['', 'damaged', '"text"', '[]', '{"token":["x"],"expires":9999999999}'] as $content) {
            file_put_contents($files[0], $content);
            $this->assertNull($cache->get('a'));
        }
    }

    public function testInvalidDirectoryIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new FileTokenCache('/does/not/exist');
    }
}
