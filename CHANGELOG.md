# Changelog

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
