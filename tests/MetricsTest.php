<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

class MetricsTest extends MockServerTestCase {
    public function testUrls(): void
    {
        $api = $this->client();
        $url = 'GET api.test.pinmeto.com/listings/v4/account/';
        $query = '?from=2024-01-01&to=2024-03-31';

        $calls = [
            [$url.'brand-pages/insights/facebook'.$query, fn() => $api->getBrandPagesMetrics('2024-01-01', '2024-03-31')],
        ];

        foreach(['google', 'facebook', 'apple'] as $source) {
            $calls[] = [$url.'locations/insights/'.$source.$query, fn() => $api->getMetrics($source, '2024-01-01', '2024-03-31')];
            $calls[] = [$url.'locations/a%2Fb/insights/'.$source.$query, fn() => $api->getMetrics($source, '2024-01-01', '2024-03-31', 'a/b')];
        }

        $this->assertCalls($calls);
        $this->assertRejected([fn() => $api->getMetrics('bing', 'a', 'b')]);
    }
}
