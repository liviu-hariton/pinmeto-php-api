<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

use CURLFile;
use Generator;
use InvalidArgumentException;
use JsonException;

class PinMeToAPI {
    /**
     * Each API has its own host. The access token always comes from the `main` one
     */
    private const HOSTS = [
        'live' => [
            'main' => 'https://api.pinmeto.com',
            'locations' => 'https://locations.api.pinmeto.com',
            'media' => 'https://media.api.pinmeto.com',
        ],
        'test' => [
            'main' => 'https://api.test.pinmeto.com',
            'locations' => 'https://locations.api.test.pinmeto.com',
            'media' => 'https://media.api.test.pinmeto.com',
        ],
    ];

    private const CATEGORY_NETWORKS = [
        'google', 'facebook', 'apple', 'bing', 'foursquare', 'here', 'tomtom', 'overture'
    ];

    /**
     * A request is limited to about 6 MB and the image takes 33% more space in it, because it is Base64 encoded by PinMeTo
     */
    private const MAX_IMAGE_SIZE = 4718592;

    /**
     * The PinMeTo `App ID`
     *
     * @var string
     */
    private string $app_id;

    /**
     * The PinMeTo `App Secret`
     *
     * @var string
     */
    private string $app_secret;

    /**
     * The PinMeTo `Account ID`
     *
     * @var string
     */
    private string $account_id;

    /**
     * The library working mode: `live` or `test`
     *
     * @var string
     */
    private string $mode;

    private TokenCache $token_cache;

    /**
     * The access token that is currently used and the Unix timestamp when it expires
     *
     * @var array{token: string, expires: int}|null
     */
    private ?array $token = null;

    /**
     * The HTTP status code of the most recent API response
     *
     * @var int|null
     */
    private ?int $last_status_code = null;

    /**
     * Constructor
     * Initialize it with your `Account ID`, `App ID` and `App Secret` values. You can get them / generate them inside
     * your PinMeTo Account Settings - https://places.pinmeto.com/account-settings/
     *
     * The access token is requested by the first API call, so wrong credentials are only reported at that point.
     *
     * @param array $config_data Should contain the keys:<br>
     * 'app_id' - the PinMeTo `App ID`<br>
     * 'app_secret' - the PinMeTo `App Secret`<br>
     * 'account_id' - the PinMeTo `Account ID`<br>
     * 'mode' - the library working mode: `live` or `test`<br>
     * 'token_cache_dir' - (optional) an existing, private and writable directory where the access token is cached,
     * instead of the PHP session. Recommended for CLI scripts and cron jobs<br>
     * 'token_cache' - (optional) your own `TokenCache` implementation, instead of `token_cache_dir`
     *
     * @throws InvalidArgumentException
     */
    public function __construct(array $config_data)
    {
        $required_credentials = ['app_id', 'app_secret', 'account_id'];

        // Check if the required credentials are provided
        foreach($required_credentials as $credential) {
            if(empty($config_data[$credential])) {
                throw new InvalidArgumentException("You need to provide the PinMeTo API credentials [`".implode('`, `', $required_credentials)."`]");
            }
        }

        // Check if the working mode is set
        if(!in_array($config_data['mode'] ?? null, array_keys(self::HOSTS), true)) {
            throw new InvalidArgumentException("You need to provide the library working mode: `live` or `test`");
        }

        if(isset($config_data['token_cache'], $config_data['token_cache_dir'])) {
            throw new InvalidArgumentException("You can use either `token_cache` or `token_cache_dir`, but not both");
        }

        $this->app_id = $config_data['app_id'];
        $this->app_secret = $config_data['app_secret'];
        $this->account_id = $config_data['account_id'];
        $this->mode = $config_data['mode'];

        $this->token_cache = $config_data['token_cache'] ?? (
            isset($config_data['token_cache_dir']) ? new FileTokenCache($config_data['token_cache_dir']) : new SessionTokenCache()
        );
    }

    /**
     * Get the API Access Token from the cache or request a new one if it is missing or it has expired
     *
     * @return string
     * @throws PinMeToException
     */
    private function getToken(): string
    {
        if($this->token === null || $this->token['expires'] <= time()) {
            $this->token = $this->token_cache->get($this->tokenCacheKey()) ?? $this->requestToken();
        }

        return $this->token['token'];
    }

    /**
     * Request a new API Access Token
     *
     * @return array{token: string, expires: int}
     * @throws PinMeToException
     */
    private function requestToken(): array
    {
        $response = $this->sendRequest(
            'POST',
            self::HOSTS[$this->mode]['main'].'/oauth/token',
            [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: Basic '.base64_encode($this->app_id.':'.$this->app_secret)
            ],
            http_build_query(['grant_type' => 'client_credentials'])
        );

        $this->last_status_code = $response['status'];

        $result = json_decode($response['body'], true);

        if($response['status'] > 400) {
            throw ApiException::fromResponse($response['status'], $response['body'], $response['headers']);
        }

        // Rejected credentials are reported with the HTTP status 400
        if($response['status'] === 400 || empty($result['access_token'])) {
            throw new AuthenticationException("Could not retrieve the token's value", $response['status'], $response['body']);
        }

        // Renew the token one minute early, so it does not expire during a request
        $expires = time() + (int)($result['expires_in'] ?? 0) - 60;

        $this->token_cache->set($this->tokenCacheKey(), $result['access_token'], $expires);

        return ['token' => $result['access_token'], 'expires' => $expires];
    }

    /**
     * Identify the cached token, so that it is never shared between different accounts, credentials or working modes
     *
     * @return string
     */
    private function tokenCacheKey(): string
    {
        return hash('sha256', implode("\n", [self::HOSTS[$this->mode]['main'], $this->account_id, $this->app_id, $this->app_secret]));
    }

    /**
     * Call the API and get the decoded response
     *
     * @param string $method The HTTP method
     * @param string $url
     * @param array $query The query string parameters. The null values are not sent
     * @param array|null $json The data to send as JSON
     * @param array|null $form The data to send as a multipart form
     * @return array
     * @throws PinMeToException
     */
    private function call(string $method, string $url, array $query = [], ?array $json = null, ?array $form = null): array
    {
        $query = http_build_query(array_map(self::formatValue(...), $query));

        if($query !== '') {
            $url .= '?'.$query;
        }

        $headers = ['Accept: application/json'];
        $body = $form;

        if($json !== null) {
            $headers[] = 'Content-Type: application/json';

            try {
                $body = json_encode((object)$json, JSON_THROW_ON_ERROR);
            } catch(JsonException $e) {
                throw new InvalidArgumentException('The data can not be converted to JSON: '.$e->getMessage(), 0, $e);
            }
        }

        $headers[] = 'Authorization: Bearer '.$this->getToken();

        $response = $this->sendRequest($method, $url, $headers, $body);

        $this->last_status_code = $response['status'];

        if($response['status'] === 401) {
            // Forget the rejected token, so that the next call requests a new one
            $this->token = null;
            $this->token_cache->delete($this->tokenCacheKey());
        }

        if($response['status'] >= 400) {
            throw ApiException::fromResponse($response['status'], $response['body'], $response['headers']);
        }

        if($response['body'] === '') {
            return [];
        }

        $result = json_decode($response['body'], true);

        if(!is_array($result)) {
            throw new ApiException('The API response is not valid', $response['status'], $response['body']);
        }

        return $result;
    }

    /**
     * Format a value for a query string or a form: booleans as `true` or `false`, lists as comma separated values
     */
    private static function formatValue(mixed $value): mixed
    {
        return match(true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => implode(',', $value),
            default => $value,
        };
    }

    /**
     * Perform the actual HTTP request
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|array|null $body A string, or an array for a multipart form
     * @return array{status: int, headers: array<string, string>, body: string}
     * @throws ConnectionException
     */
    protected function sendRequest(string $method, string $url, array $headers, string|array|null $body = null): array
    {
        $response_headers = [];

        $ch = curl_init();

        if($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        // The multipart forms contain images, so they need more time
        curl_setopt($ch, CURLOPT_TIMEOUT, is_array($body) ? 60 : 20);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function($ch, string $line) use (&$response_headers): int {
            $parts = explode(':', $line, 2);

            if(count($parts) === 2) {
                $response_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
            }

            return strlen($line);
        });

        $result = curl_exec($ch);

        if($result === false) {
            $curl_errno = curl_errno($ch);

            $message = match($curl_errno) {
                CURLE_COULDNT_CONNECT => 'Could not connect to API',
                CURLE_OPERATION_TIMEOUTED => 'Operation timed out',
                CURLE_SSL_CACERT => 'Peer certificate cannot be authenticated',
                default => 'cURL Error',
            };

            throw new ConnectionException($message.' (error '.$curl_errno.': '.curl_error($ch).')', $curl_errno);
        }

        return [
            'status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'headers' => $response_headers,
            'body' => $result,
        ];
    }

    /**
     * Get the HTTP status code of the most recent API response
     *
     * @return int|null
     */
    public function getLastStatusCode(): ?int
    {
        return $this->last_status_code;
    }

    /**
     * Build an URL from its path segments
     *
     * @param string $host The API host: `main`, `locations` or `media`
     * @param string $prefix The part of the path that is before the Account ID
     * @param string ...$segments The part of the path that is after the Account ID. The empty segments are skipped
     * @return string
     */
    private function url(string $host, string $prefix, string ...$segments): string
    {
        $segments = array_filter($segments, static fn(string $segment): bool => $segment !== '');

        return self::HOSTS[$this->mode][$host].'/'.$prefix.'/'.implode('/', array_map('rawurlencode', [$this->account_id, ...$segments]));
    }

    /**
     * Check a value that can't be missing from the path, because the request would reach another endpoint
     *
     * @throws InvalidArgumentException
     */
    private static function requireValue(string $name, string $value): void
    {
        if(in_array(trim($value), ['', '.', '..'], true)) {
            throw new InvalidArgumentException("You need to provide a valid ".$name);
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function requireOneOf(string $name, string $value, array $allowed): void
    {
        if(!in_array($value, $allowed, true)) {
            throw new InvalidArgumentException("The provided ".$name." is not valid. Possible values: `".implode('`, `', $allowed)."`");
        }
    }

    /**
     * Get the available locations, one page at a time
     *
     * @param array $parameters (optional) Possible keys:<br>
     * `page` - The page to get, starting from 1<br>
     * `pageSize` - Number of locations that should be returned (default: 100)<br>
     * `fields` - The fields to return for each location, as an array or as a comma separated list (default: all of them)<br>
     * `useLegacyDescription` - Set it to `true` to also get the `description` field from the V2 API
     *
     * @return array The locations are in the `data` key and the pages details are in the `paging` key
     * @throws PinMeToException
     */
    public function getLocations(array $parameters = []): array
    {
        // The API ignores the V2 parameters, so a pagination loop that still uses them would never end
        $removed = array_intersect(['pagesize', 'next', 'before'], array_keys($parameters));

        if(count($removed) > 0) {
            throw new InvalidArgumentException("The `".implode('`, `', $removed)."` parameters are no longer available. Use `page` and `pageSize`");
        }

        return $this->call('GET', $this->url('locations', 'v4', 'locations'), $parameters);
    }

    /**
     * Go through all the available locations. The next page is only requested when it's needed
     *
     * @param array $parameters (optional) The same keys as for `getLocations()`
     * @return Generator<int, array>
     * @throws PinMeToException
     */
    public function iterateLocations(array $parameters = []): Generator
    {
        $page = (int)($parameters['page'] ?? 1);

        do {
            $result = $this->getLocations(['page' => $page] + $parameters);

            foreach($result['data'] ?? [] as $location) {
                yield $location;
            }
        } while($page++ < ($result['paging']['totalPages'] ?? 0));
    }

    /**
     * Get the details for a specific location
     *
     * @param string $store_id
     * @param bool $use_legacy_description Also get the `description` field from the V2 API
     * @return array
     * @throws PinMeToException
     */
    public function getLocation(string $store_id, bool $use_legacy_description = false): array
    {
        self::requireValue('Store ID', $store_id);

        return $this->call('GET', $this->url('locations', 'v4', 'locations', $store_id), [
            'useLegacyDescription' => $use_legacy_description ?: null,
        ]);
    }

    /**
     * Create a new location
     *
     * @param array $parameters The location's data. The `storeId` key is required
     * @param bool $upsert Update the location if it already exists
     * @param bool|null $publish Publish the changes to the connected networks. By default, the account's setting is used
     * @return array
     * @throws PinMeToException
     */
    public function createLocation(array $parameters, bool $upsert = false, ?bool $publish = null): array
    {
        return $this->call('POST', $this->url('locations', 'v4', 'locations'), [
            'upsert' => $upsert ?: null,
            'publish' => $publish,
        ], $parameters);
    }

    /**
     * Update an existing location. Only the provided fields are changed. The `address` and `location` changes must be reviewed
     * in PinMeTo before they are applied. Until then, they are available in the `pendingChanges` key
     *
     * @param string $store_id
     * @param array $parameters The fields to change
     * @param bool|null $publish Publish the changes to the connected networks. By default, the account's setting is used
     * @return array
     * @throws PinMeToException
     */
    public function updateLocation(string $store_id, array $parameters, ?bool $publish = null): array
    {
        self::requireValue('Store ID', $store_id);

        return $this->call('PATCH', $this->url('locations', 'v4', 'locations', $store_id), ['publish' => $publish], $parameters);
    }

    /**
     * Get the labels that are defined for the account
     *
     * @return array
     * @throws PinMeToException
     */
    public function getLabels(): array
    {
        return $this->call('GET', $this->url('locations', 'v4', 'labels'));
    }

    /**
     * Search for the Google service areas that can be used for a location
     *
     * @param string $query The name of the area
     * @return array
     * @throws PinMeToException
     */
    public function getServiceAreas(string $query): array
    {
        return $this->call('GET', $this->url('locations', 'v4', 'serviceAreas'), ['query' => $query]);
    }

    /**
     * Get the supported countries
     *
     * @return array
     * @throws PinMeToException
     */
    public function getCountries(): array
    {
        return $this->call('GET', $this->url('locations', 'v4', 'countries'));
    }

    /**
     * Get the states of a country
     *
     * @param string $country The country name or its ISO 3166-1 code, e.g. `Sweden`, `SE` or `SWE`
     * @return array
     * @throws PinMeToException
     */
    public function getStates(string $country): array
    {
        self::requireValue('country', $country);

        return $this->call('GET', $this->url('locations', 'v4', 'countries', $country, 'states'));
    }

    /**
     * Get the categories for a specific network
     *
     * @param string $network The network name. Possible values: `google`, `facebook`, `apple`, `bing`, `foursquare`, `here`,
     * `tomtom` and `overture`
     * @return array
     * @throws PinMeToException
     */
    public function getNetworkCategories(string $network): array
    {
        self::requireOneOf('network', $network, self::CATEGORY_NETWORKS);

        return $this->call('GET', $this->url('locations', 'v4', 'categories', $network));
    }

    /**
     * Get the attributes that are available for a Google category
     *
     * @param string $category_id A category ID from `getNetworkCategories('google')`
     * @return array
     * @throws PinMeToException
     */
    public function getGoogleAttributes(string $category_id): array
    {
        self::requireValue('category ID', $category_id);

        return $this->call('GET', $this->url('locations', 'v4', 'categories', 'google', $category_id, 'attributes'));
    }

    /**
     * Get the services that are available for a Google category
     *
     * @param string $category_id A category ID from `getNetworkCategories('google')`, e.g. `gcid:barber_shop`
     * @return array
     * @throws PinMeToException
     */
    public function getGoogleServices(string $category_id): array
    {
        self::requireValue('category ID', $category_id);

        return $this->call('GET', $this->url('locations', 'v4', 'categories', 'google', $category_id, 'services'));
    }

    /**
     * Get the metrics data for all locations or for a specific location
     *
     * @param string $source The data source (`google`, `facebook` or `apple`)
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $store_id (optional) The specific Store ID
     * @return array
     * @throws PinMeToException
     */
    public function getMetrics(string $source, string $from_date, string $to_date, string $store_id = ''): array
    {
        self::requireOneOf('source', $source, ['google', 'facebook', 'apple']);

        return $this->call('GET', $this->url('main', 'listings/v4', 'locations', $store_id, 'insights', $source), [
            'from' => $from_date,
            'to' => $to_date,
        ]);
    }

    /**
     * Get the Facebook metrics data for all the brand pages
     *
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @return array
     * @throws PinMeToException
     */
    public function getBrandPagesMetrics(string $from_date, string $to_date): array
    {
        return $this->call('GET', $this->url('main', 'listings/v4', 'brand-pages', 'insights', 'facebook'), [
            'from' => $from_date,
            'to' => $to_date,
        ]);
    }

    /**
     * Get the Google keywords for all locations or for a specific location
     *
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM format
     * @param string $store_id (optional) The specific Store ID
     * @return array
     * @throws PinMeToException
     */
    public function getKeywords(string $from_date, string $to_date, string $store_id = ''): array
    {
        return $this->call('GET', $this->url('main', 'listings/v3', 'insights', 'google-keywords', $store_id), [
            'from' => $from_date,
            'to' => $to_date,
        ]);
    }

    /**
     * Get the ratings data for all locations or for a specific location
     *
     * @param string $source The data source (`google` or `facebook`)
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $store_id (optional) The specific Store ID
     * @return array
     * @throws PinMeToException
     */
    public function getRatings(string $source, string $from_date, string $to_date, string $store_id = ''): array
    {
        self::requireOneOf('source', $source, ['google', 'facebook']);

        return $this->call('GET', $this->url('main', 'listings/v3', 'ratings', $source, $store_id), [
            'from' => $from_date,
            'to' => $to_date,
        ]);
    }

    /**
     * Upload an image for a location
     *
     * @param string $store_id
     * @param string $image_path The path of a JPEG or PNG file
     * @param array $networks The networks where the image is used. Only `GOOGLE` is available
     * @param bool|null $auto_approve Set it to `false` to review the image in PinMeTo before it is published. By default, the
     * account's setting is used
     * @return array The IDs of the created media uploads are in the `ids` key
     * @throws PinMeToException
     */
    public function uploadLocationImage(string $store_id, string $image_path, array $networks = ['GOOGLE'], ?bool $auto_approve = null): array
    {
        self::requireValue('Store ID', $store_id);

        return $this->uploadImage(['locationImage', $store_id], $image_path, $networks, ['GOOGLE'], $auto_approve);
    }

    /**
     * Upload an image and use it as the cover image for one or more locations
     *
     * @param array $store_ids The Store IDs of the locations that will use the image
     * @param string $image_path The path of a JPEG or PNG file
     * @param array $networks The networks where the image is used: `GOOGLE` and / or `FACEBOOK`
     * @param bool|null $auto_approve Set it to `false` to review the image in PinMeTo before it is published. By default, the
     * account's setting is used
     * @return array The IDs of the created media uploads are in the `ids` key
     * @throws PinMeToException
     */
    public function uploadCoverImage(array $store_ids, string $image_path, array $networks, ?bool $auto_approve = null): array
    {
        if(count($store_ids) === 0) {
            throw new InvalidArgumentException("You need to provide at least one Store ID");
        }

        return $this->uploadImage(['coverImage'], $image_path, $networks, ['GOOGLE', 'FACEBOOK'], $auto_approve, ['storeIds' => $store_ids]);
    }

    /**
     * Upload an image and use it as the profile image for one or more locations
     *
     * @param array $store_ids The Store IDs of the locations that will use the image
     * @param string $image_path The path of a JPEG or PNG file
     * @param array $networks The networks where the image is used: `GOOGLE` and / or `FACEBOOK`
     * @param bool|null $auto_approve Set it to `false` to review the image in PinMeTo before it is published. By default, the
     * account's setting is used
     * @return array The IDs of the created media uploads are in the `ids` key
     * @throws PinMeToException
     */
    public function uploadProfileImage(array $store_ids, string $image_path, array $networks, ?bool $auto_approve = null): array
    {
        if(count($store_ids) === 0) {
            throw new InvalidArgumentException("You need to provide at least one Store ID");
        }

        return $this->uploadImage(['profileImage'], $image_path, $networks, ['GOOGLE', 'FACEBOOK'], $auto_approve, ['storeIds' => $store_ids]);
    }

    /**
     * @throws PinMeToException
     */
    private function uploadImage(array $segments, string $image_path, array $networks, array $allowed_networks, ?bool $auto_approve, array $form = []): array
    {
        if(count($networks) === 0) {
            throw new InvalidArgumentException("You need to provide at least one network");
        }

        foreach($networks as $network) {
            self::requireOneOf('network', $network, $allowed_networks);
        }

        if(!is_file($image_path) || !is_readable($image_path)) {
            throw new InvalidArgumentException("The image file does not exist or it can't be read");
        }

        if(filesize($image_path) > self::MAX_IMAGE_SIZE) {
            throw new InvalidArgumentException("The image file is too large. The maximum size is 4.5 MB");
        }

        // Files that are not images trigger a notice
        $type = @getimagesize($image_path)['mime'] ?? '';

        if(!in_array($type, ['image/jpeg', 'image/png'], true)) {
            throw new InvalidArgumentException("The image must be a JPEG or a PNG file");
        }

        $form += ['networks' => $networks];

        if($auto_approve !== null) {
            $form['autoApprove'] = $auto_approve;
        }

        $form = array_map(self::formatValue(...), $form);
        $form['image'] = new CURLFile($image_path, $type, basename($image_path));

        // The PinMeTo documentation describes `autoApprove` both as a form field and as a query parameter. It is sent in both
        // places, because an image could be published without a review if the value is missed
        return $this->call('POST', $this->url('media', 'media/v1', ...$segments), ['autoApprove' => $auto_approve], null, $form);
    }
}
