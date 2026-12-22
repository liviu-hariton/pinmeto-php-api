# PinMeToAPI PHP Library

PinMeToAPI is a PHP library that provides convenient access to the [PinMeTo](https://www.pinmeto.com/) API, allowing users to interact with PinMeTo's locations data and metrics.

> [!IMPORTANT]
> **This library is not tested against a real PinMeTo account.** I don't have access to one. The automated tests use simulated API responses, and the requests were compared with the API specifications that PinMeTo publishes, but the real API can behave differently. Please check it with your own account before you use it in production, and [open an issue](https://github.com/liviu-hariton/pinmeto-php-api/issues) if something doesn't work.

## Overview
Integration with PinMeTo offers the ability to fetch information and send updates through PinMeTo API for:

* Locations
* Insights (Google&trade;, Facebook&trade; and Apple&trade;)
* Keywords (Google&trade;)
* Ratings (Google&trade; and Facebook&trade;)
* Images

It uses the Locations API v4, the Insights API v4 (v3 for the keywords and the ratings) and the Media API v1. If you are using a `0.x` version, please read the [upgrade guide](UPGRADE.md).

## Table Of Content
* [Requirements](#requirements)
* [Installation](#installation)
* [Usage](#usage)
  * [Get all available locations](#get-all-available-locations)
  * [Get a specific location](#get-a-specific-location)
  * [Create a new location](#create-a-new-location)
  * [Update an existing location](#update-an-existing-location)
  * [Get locations metrics data](#metrics)
  * [Get locations Google keywords](#google-keywords)
  * [Get locations ratings](#ratings)
  * [Get network categories](#network-categories)
  * [Get labels, countries and service areas](#labels-countries-and-service-areas)
  * [Upload images](#images)
* [Response](#response)
  * [Error handling](#error-handling)
* [Access token cache](#access-token-cache)
* [Tests](#tests)
* [License](#license)
* [PinMeTo official API documentation](#pinmeto-official-api-documentation)
* [Disclaimer](#disclaimer)
* [Laravel package](#laravel-package)

## Requirements

* a [PinMeTo](https://www.pinmeto.com/login) user account with API access enabled
* PHP >= 8.2
* PinMeToAPI uses curl extension for handling HTTP calls. So you need to have the [curl](https://www.php.net/manual/en/book.curl.php) extension installed and enabled with PHP.
* [json](https://secure.php.net/manual/en/book.json.php) support enabled with PHP

## Installation

You can install the PinMeToAPI PHP library via Composer. Run the following command in your terminal:

```bash
composer require liviu-hariton/pinmeto-php-api
```

Until the final v1.0.0 version is released, use the beta version:

```bash
composer require liviu-hariton/pinmeto-php-api:^1.0@beta
```

or add the following to your composer.json file

```json
{
  "require": {
    "liviu-hariton/pinmeto-php-api": "^1.0@beta"
  }
}
```
and run Composer's install or update commands to complete installation

```bash
composer install
```

## Usage

Make sure to include the autoloader:

```php
require_once 'vendor/autoload.php';
```

Initialize the PinMeToAPI object with your PinMeTo `Account ID`, `App ID`, and `App Secret` values. You can obtain these credentials from your PinMeTo Account Settings [here](https://places.pinmeto.com/account-settings/).

```php
$pinmeto = new LHDev\PinMeToAPI\PinMeToAPI([
    'app_id' => 'PINMETO_APP_ID',
    'app_secret' => 'PINMETO_APP_SECRET',
    'account_id' => 'PINMETO_ACCOUNT_ID',
    'mode' => 'test' // or 'live' for production
]);
```
The access token is requested by the first API call, so wrong credentials are only reported at that point.

Once initialized, you can use various methods provided by the PinMeToAPI class to interact with the PinMeTo API.

### Get all available locations

```php
foreach($pinmeto->iterateLocations() as $location) {
    echo $location['storeId'];
}
```

The locations are requested one page at a time, only when they are needed. You can also get a specific page:

```php
$result = $pinmeto->getLocations([
    'page' => 1, // The page to get, starting from 1
    'pageSize' => 50, // Number of locations that the request returns, default 100
    'fields' => ['storeId', 'name', 'address'], // The fields to return for each location, default all
]);

$locations = $result['data'];
$total_pages = $result['paging']['totalPages'];
```

Both methods accept the same parameters.

### Get a specific location

```php
$location = $pinmeto->getLocation('8');
```

### Create a new location

```php
$parameters = [
    'storeId' => 'your_store_id', // required
    'name' => 'Your store name',
    'address' => [
        'street' => 'Store address',
        'zip' => 'Zipcode',
        'city' => 'The City',
        'country' => 'The Country',
    ],
    'location' => [
        'lat' => 59.333755678571,
        'lon' => 18.056143908447,
    ],
];

$pinmeto->createLocation($parameters);
```

You can also use the "Upsert" option, to update the location if it already exists

```php
$pinmeto->createLocation($parameters, upsert: true);
```

### Update an existing location

Only the fields that you send are changed.

```php
$pinmeto->updateLocation('8', [
    'name' => 'The new store name',
    'address' => [
        'street' => 'The new store address',
        'zip' => 'Some other zipcode',
        'city' => 'In some other city',
        'country' => 'In some other country',
    ],
]);
```

The `address` and `location` changes of an existing location must be reviewed in PinMeTo before they are applied. Until then, you can find them in the `pendingChanges` key of the location. The other fields are changed immediately.

By default, your PinMeTo account settings decide if the changes are published to the connected networks. Pass `publish: false` to `createLocation()` or `updateLocation()` to review them first:

```php
$pinmeto->updateLocation('8', ['name' => 'The new store name'], publish: false);
```

### Metrics

Get the Google&trade;, Facebook&trade; or Apple&trade; metrics data for all locations

```php
$metrics = $pinmeto->getMetrics(
    source: 'google', // the source can be `google`, `facebook` or `apple`
    from_date: '2024-01-01', // the format is `YYYY-MM-DD`
    to_date: '2024-03-31' // the format is `YYYY-MM-DD`
);
```

or for a specific location by passing the Store ID

```php
$metrics = $pinmeto->getMetrics(
    source: 'apple',
    from_date: '2024-01-01',
    to_date: '2024-03-31',
    store_id: '8'
);
```

or for all the Facebook&trade; brand pages

```php
$metrics = $pinmeto->getBrandPagesMetrics(
    from_date: '2024-01-01',
    to_date: '2024-03-31'
);
```

### Google keywords

Get the Google&trade; keywords data for all locations

```php
$keywords = $pinmeto->getKeywords(
    from_date: '2024-01', // the format is `YYYY-MM`
    to_date: '2024-03' // the format is `YYYY-MM`
);
```

or for a specific location by passing the Store ID

```php
$keywords = $pinmeto->getKeywords(
    from_date: '2024-01', // the format is `YYYY-MM`
    to_date: '2024-03', // the format is `YYYY-MM`
    store_id: '8'
);
```

### Ratings

Get the Google&trade; or Facebook&trade; ratings data for all locations

```php
$ratings = $pinmeto->getRatings(
    source: 'google', // the source can be either `facebook` or `google`
    from_date: '2024-01-01', // the format is `YYYY-MM-DD`
    to_date: '2024-03-31' // the format is `YYYY-MM-DD`
);
```

or for a specific location by passing the Store ID

```php
$ratings = $pinmeto->getRatings(
    source: 'facebook', // the source can be either `facebook` or `google`
    from_date: '2024-01-01', // the format is `YYYY-MM-DD`
    to_date: '2024-03-31', // the format is `YYYY-MM-DD`
    store_id: '8'
);
```

### Network categories

Get the list of categories per network. The available networks are `google`, `facebook`, `apple`, `bing`, `foursquare`, `here`, `tomtom` and `overture`

```php
$categories = $pinmeto->getNetworkCategories('apple');
```

For a Google&trade; category you can also get the available attributes and services

```php
$attributes = $pinmeto->getGoogleAttributes('gcid:barber_shop');
$services = $pinmeto->getGoogleServices('gcid:barber_shop');
```

### Labels, countries and service areas

```php
$labels = $pinmeto->getLabels();
$countries = $pinmeto->getCountries();
$states = $pinmeto->getStates('SE'); // the country name or its ISO code
$areas = $pinmeto->getServiceAreas('Lund'); // search by name
```

### Images

Upload an image for a location, or use an image as the cover or the profile image for one or more locations

```php
$pinmeto->uploadLocationImage('8', '/path/to/image.jpg');
$pinmeto->uploadCoverImage(['8', '9'], '/path/to/cover.jpg', ['GOOGLE', 'FACEBOOK']);
$pinmeto->uploadProfileImage(['8', '9'], '/path/to/profile.png', ['GOOGLE', 'FACEBOOK']);
```

The image must be a JPEG or a PNG file, up to 4.5 MB. Each network also has its own rules for the image dimensions, which are checked by PinMeTo. You can find them in the [Media API documentation](https://api.pinmeto.com/documentation/media/v1/).

By default, your PinMeTo account settings decide if the images are published without a review. Pass `auto_approve: false` to review them first:

```php
$pinmeto->uploadLocationImage('8', '/path/to/image.jpg', auto_approve: false);
```

## Response

Every method returns the decoded response, as an array. Please find all the details in the [PinMeTo official API documentation](#pinmeto-official-api-documentation).

### Error handling

A failed call throws an exception:

| Exception | Reason |
|---|---|
| `AuthenticationException` | The credentials or the access token are rejected, or they don't have the needed permission |
| `ValidationException` | The data is not valid, or the location already exists |
| `NotFoundException` | The location or the resource does not exist |
| `RateLimitException` | Too many requests. `getResetTime()` returns the Unix timestamp when you can try again, or `null` |
| `ApiException` | Any other error response. It is also the parent class of the exceptions above |
| `ConnectionException` | The API could not be reached, e.g. because of a timeout |
| `PinMeToException` | The parent class of all the exceptions above |

```php
use LHDev\PinMeToAPI\ApiException;
use LHDev\PinMeToAPI\NotFoundException;

try {
    $location = $pinmeto->getLocation('8');
} catch(NotFoundException) {
    // The location does not exist
} catch(ApiException $e) {
    echo $e->getMessage();
    echo $e->getStatusCode(); // e.g. 500
    echo $e->getResponseBody(); // The response body, as sent by the API
}
```

Wrong arguments, such as an unknown network name, throw an `InvalidArgumentException` before any request is sent. The library does not retry the failed calls.

## Access token cache

The access token is valid for one hour and PinMeTo limits how many tokens you can request. By default, the library caches the token in the PHP session.

CLI scripts and cron jobs don't keep a session between runs, so they request a new token each time. To avoid this, set the `token_cache_dir` option to an existing and writable directory:

```php
$pinmeto = new LHDev\PinMeToAPI\PinMeToAPI([
    'app_id' => 'PINMETO_APP_ID',
    'app_secret' => 'PINMETO_APP_SECRET',
    'account_id' => 'PINMETO_ACCOUNT_ID',
    'mode' => 'live',
    'token_cache_dir' => '/path/to/a/private/directory'
]);
```

The token is stored in plain text. Use a directory that is outside the web root and that other users can't access.

To use another storage, such as Redis, implement the `LHDev\PinMeToAPI\TokenCache` interface and pass your object in the `token_cache` option.

## Tests

```bash
composer install
composer test
```

The tests use a local mock server. They don't call the PinMeTo API and don't need credentials.

## License
This library is licensed under the MIT License. See the [LICENSE.md](LICENSE.md) file for details.

## PinMeTo official API documentation
* [Locations API v4](https://api.pinmeto.com/documentation/locations/v4/)
* [Insights API v4](https://api.pinmeto.com/documentation/v4/) (metrics)
* [Insights API v3](https://api.pinmeto.com/documentation/v3/) (keywords and ratings)
* [Media API v1](https://api.pinmeto.com/documentation/media/v1/)
* [Overview and authentication](https://github.com/PinMeTo/documentation)

The [Insights API v2](https://github.com/PinMeTo/documentation/blob/master/docs/insights-v2.md) (GraphQL, for reviews) is not covered, because its schema is only available to PinMeTo accounts.

## Disclaimer
I am not affiliated with PinMeTo and I don't have access to a PinMeTo account, so the code is not tested against the real API. I am a developer who sees the value of their location services and wanted to create tools to simplify integration for the PHP community.

While this library facilitate integration with PinMeTo's location services API, it is a separate entity maintained and supported by me. Any issues, questions, or inquiries related to these library should be directed to me and not to PinMeTo.

I greatly appreciate the availability of PinMeTo's API, which has enabled me to create this library and enhance the functionality of applications that rely on location-based services. However, the development and maintenance of this library is solely my responsibility (and any contributors to this repository).

Feel free to explore this library here on GitHub, contribute, and make the most of PinMeTo’s powerful location services!

## Laravel package
A Laravel package is available also [here](https://github.com/liviu-hariton/pinmeto-laravel).