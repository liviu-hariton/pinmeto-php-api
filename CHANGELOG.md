# Changelog

## v1.0.0-beta.1 - 2026-12-22

This version has breaking changes. Please read the [upgrade guide](UPGRADE.md). It was tested with a local mock server and compared with the PinMeTo API specifications, but not tested with a real PinMeTo account.

### Changed
* The locations and the categories use the Locations API v4
* The metrics use the Insights API v4
* The methods return arrays instead of JSON strings
* The HTTP errors always throw an exception, with a class for each type of error
* The access token is requested by the first API call, not by the constructor, and it is renewed in long-running scripts
* PHP 8.2 is the minimum version

### Added
* `iterateLocations()`, to go through all the locations
* `publish` parameter for `createLocation()` and `updateLocation()`
* Apple metrics and `getBrandPagesMetrics()`
* `getLabels()`, `getServiceAreas()`, `getCountries()`, `getStates()`, `getGoogleAttributes()` and `getGoogleServices()`
* Foursquare, Here, TomTom and Overture categories
* `uploadLocationImage()`, `uploadCoverImage()` and `uploadProfileImage()`
* `TokenCache` interface and `token_cache` option, to use your own token storage

### Removed
* `throw_on_http_error` option
* `$fields` parameter of `getMetrics()`
* The public constants of the `PinMeToAPI` class

## v0.2.1 - 2026-12-22

This version was tested with a local mock server, not with a real PinMeTo account. If you find a problem, please [open an issue](https://github.com/liviu-hariton/pinmeto-php-api/issues).

### Fixed
* The cached access token is no longer shared between different accounts, credentials or working modes
* Store IDs that contain words such as `google`, `facebook` or `token` no longer change the API endpoint that is called
* Store IDs are URL-encoded. If you already encode them in your code, remove that encoding
* The access token request body is form encoded, as described in the PinMeTo documentation
* The access token is renewed one minute before it expires
* No more `curl_close()` deprecation notices on PHP 8.5
* No more session warnings if the library is initialized after the output was sent

### Added
* `token_cache_dir` option, to cache the access token in a directory instead of the PHP session
* `throw_on_http_error` option, to throw an `ApiException` for the `4xx` and `5xx` responses
* `getLastStatusCode()` method
* Automated tests
