<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI\Tests;

class LookupsTest extends MockServerTestCase {
    public function testUrls(): void
    {
        $api = $this->client();
        $url = 'GET locations.api.test.pinmeto.com/v4/account/';

        $calls = [
            [$url.'labels', fn() => $api->getLabels()],
            [$url.'serviceAreas?query=Lund+%26+Co', fn() => $api->getServiceAreas('Lund & Co')],
            [$url.'countries', fn() => $api->getCountries()],
            [$url.'countries/United%20States/states', fn() => $api->getStates('United States')],
            [$url.'categories/google/gcid%3Abarber_shop/attributes', fn() => $api->getGoogleAttributes('gcid:barber_shop')],
            [$url.'categories/google/gcid%3Abarber_shop/services', fn() => $api->getGoogleServices('gcid:barber_shop')],
        ];

        foreach(['google', 'facebook', 'apple', 'bing', 'foursquare', 'here', 'tomtom', 'overture'] as $network) {
            $calls[] = [$url.'categories/'.$network, fn() => $api->getNetworkCategories($network)];
        }

        $this->assertCalls($calls);
    }

    public function testInvalidValues(): void
    {
        $api = $this->client();

        $this->assertRejected([
            fn() => $api->getNetworkCategories('other'),
            fn() => $api->getStates(''),
            fn() => $api->getGoogleAttributes(''),
            fn() => $api->getGoogleServices(''),
        ]);
    }
}
