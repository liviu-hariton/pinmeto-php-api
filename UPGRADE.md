# Upgrade guide

## From v0.2 to v1.0

You need PHP 8.2 or newer. If you still need the Locations API v2, stay on `^0.2.1`.

### Responses are arrays

Remove `json_decode()` from your code.

```php
// Before
$location = json_decode($pinmeto->getLocation('8'));
echo $location->name;

// After
$location = $pinmeto->getLocation('8');
echo $location['name'];
```

The API v4 responses are also different from the previous ones. Check the fields that you use in the [PinMeTo documentation](https://api.pinmeto.com/documentation/locations/v4/).

### Errors are exceptions

Remove the `throw_on_http_error` option. Error responses always throw an exception now. The [README](README.md#error-handling) lists all of them.

```php
// Before
$body = $pinmeto->getLocation('8');

if($pinmeto->getLastStatusCode() === 404) {
    // The location does not exist
}

// After
try {
    $location = $pinmeto->getLocation('8');
} catch(LHDev\PinMeToAPI\NotFoundException) {
    // The location does not exist
}
```

The constructor no longer calls the API. If you create the object inside a `try` block to check the credentials, move the first API call inside it too.

Wrong options and arguments throw an `InvalidArgumentException`.

### Locations pagination

`pagesize`, `next` and `before` are replaced by `page` and `pageSize`. The old names throw an `InvalidArgumentException`.

```php
// Before
$locations = $pinmeto->getLocations(['pagesize' => 100, 'next' => $next]);

// After, for one page
$locations = $pinmeto->getLocations(['pageSize' => 100, 'page' => 2])['data'];

// After, for all the locations
foreach($pinmeto->iterateLocations() as $location) {
    // ...
}
```

### Locations updates

* The `address` and `location` changes of an existing location are not applied immediately. Someone must review them in PinMeTo. This is how the API v4 works and the library can't change it. It also applies to `createLocation()` with the upsert option.
* The API v4 validates the data more strictly. Use `getNetworkCategories()`, `getGoogleAttributes()` and `getServiceAreas()` to get the valid values.
* `$parameters` is now required for `createLocation()` and `updateLocation()`.

### Metrics

`getMetrics()` has no `$fields` parameter, because the Insights API v4 always returns all the metrics. The Store ID is now the 4th parameter. The names of the metrics are also different, e.g. `BUSINESS_IMPRESSIONS_MOBILE_SEARCH`.

```php
// Before
$pinmeto->getMetrics('google', '2024-01-01', '2024-03-31', [], '8');

// After
$pinmeto->getMetrics('google', '2024-01-01', '2024-03-31', '8');
```

### Constants

The `_ENDPOINT_LIVE`, `_ENDPOINT_TEST`, `_API_VERSION_LOCATIONS`, `_API_VERSION_METRICS` and `_NETWORKS` constants are removed.
