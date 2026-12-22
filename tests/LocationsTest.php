<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

use LHDev\PinMeToAPI\NotFoundException;

class LocationsTest extends MockServerTestCase {
    private const URL = 'locations.api.test.pinmeto.com/v4/account/locations';

    public function testUrls(): void
    {
        $api = $this->client();
        $data = ['name' => 'x'];

        $this->assertCalls([
            ['GET '.self::URL, fn() => $api->getLocations()],
            ['GET '.self::URL.'?page=2&pageSize=5&fields=storeId%2Cname&useLegacyDescription=true', fn() => $api->getLocations(['page' => 2, 'pageSize' => 5, 'fields' => ['storeId', 'name'], 'useLegacyDescription' => true])],
            ['GET '.self::URL.'?fields=storeId%2Cname', fn() => $api->getLocations(['fields' => 'storeId,name'])],
            ['GET '.self::URL.'/8', fn() => $api->getLocation('8')],
            ['GET '.self::URL.'/8?useLegacyDescription=true', fn() => $api->getLocation('8', true)],
            ['POST '.self::URL, fn() => $api->createLocation($data)],
            ['POST '.self::URL.'?upsert=true&publish=false', fn() => $api->createLocation($data, true, false)],
            ['PATCH '.self::URL.'/8', fn() => $api->updateLocation('8', $data)],
            ['PATCH '.self::URL.'/8?publish=true', fn() => $api->updateLocation('8', $data, true)],
        ]);

        // The token still comes from the main host
        $this->assertSame('api.test.pinmeto.com/oauth/token', $this->requests()[0]['url']);
    }

    public function testDataIsSentAsJson(): void
    {
        $api = $this->client();
        $data = ['name' => 'Café', 'location' => ['lat' => 59.333755678571]];

        foreach([fn() => $api->createLocation($data), fn() => $api->updateLocation('8', $data)] as $call) {
            $call();

            $this->assertSame('application/json', $this->lastRequest()['content_type']);
            $this->assertSame($data, json_decode($this->lastRequest()['body'], true));
        }

        $api->updateLocation('8', []);
        $this->assertSame('{}', $this->lastRequest()['body']);
    }

    public function testStoreIdDoesNotChangeTheEndpoint(): void
    {
        $api = $this->client();

        foreach(['google-hq' => 'google-hq', 'token-1' => 'token-1', 'a/b?c=1 #d' => 'a%2Fb%3Fc%3D1%20%23d'] as $store_id => $encoded) {
            $this->assertCalls([
                ['GET '.self::URL.'/'.$encoded, fn() => $api->getLocation($store_id)],
                ['PATCH '.self::URL.'/'.$encoded, fn() => $api->updateLocation($store_id, [])],
            ]);
        }
    }

    public function testIterateLocations(): void
    {
        $api = $this->client();
        $ids = static fn(iterable $locations): array => array_column(iterator_to_array($locations), 'storeId');

        $this->assertSame(['1a', '1b', '2a', '2b', '3a', '3b'], $ids($api->iterateLocations(['pageSize' => 2])));
        $this->assertCount(4, $this->requests());
        $this->assertSame(self::URL.'?page=3&pageSize=2', $this->lastRequest()['url']);

        $this->assertSame(['3a', '3b'], $ids($api->iterateLocations(['page' => 3])));
        $this->assertSame([], $ids($api->iterateLocations(['page' => 4])));

        // Only the needed pages are requested
        self::clearRequests();
        foreach($api->iterateLocations() as $location) {
            $this->assertSame('1a', $location['storeId']);
            break;
        }
        $this->assertCount(1, $this->requests());
    }

    public function testInvalidValues(): void
    {
        $api = $this->client();

        $this->assertRejected([
            fn() => $api->getLocations(['pagesize' => 2]),
            fn() => $api->getLocations(['next' => 'x']),
            fn() => $api->iterateLocations(['before' => 'x'])->current(),
            fn() => $api->getLocation(''),
            fn() => $api->getLocation('..'),
            fn() => $api->updateLocation(' ', []),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $api->createLocation(['name' => "\xff"]);
    }

    public function testMissingLocation(): void
    {
        $this->expectException(NotFoundException::class);

        $this->client()->getLocation('status-404');
    }
}
