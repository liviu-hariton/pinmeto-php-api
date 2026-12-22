<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

use Exception;
use stdClass;

class PinMeToAPI {
    const _ENDPOINT_LIVE = 'https://api.pinmeto.com';
    const _ENDPOINT_TEST = 'https://api.test.pinmeto.com';

    private string $endpoint;

    const _API_VERSION_LOCATIONS = '2';
    const _API_VERSION_METRICS = '3';

    const _NETWORKS = [
        'google', 'facebook', 'bing', 'apple'
    ];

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

    private string $token;

    /**
     * Directory where the access token is cached. When it is null, the token is cached in the PHP session
     *
     * @var string|null
     */
    private ?string $token_cache_dir = null;

    /**
     * Throw an `ApiException` when the API answers with an HTTP error status (4xx or 5xx)
     *
     * @var bool
     */
    private bool $throw_on_http_error = false;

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
     * @param array $config_data Should contain the keys:<br>
     * 'app_id' - the PinMeTo `App ID`<br>
     * 'app_secret' - the PinMeTo `App Secret`<br>
     * 'account_id' - the PinMeTo `Account ID`<br>
     * 'mode' - the library working mode: `live` or `test`<br>
     * 'token_cache_dir' - (optional) an existing, private and writable directory where the access token is cached,
     * instead of the PHP session. Recommended for CLI scripts and cron jobs<br>
     * 'throw_on_http_error' - (optional) set it to `true` to get an `ApiException` for the 4xx and 5xx responses
     * (defaults to `false`)
     *
     * @throws Exception
     */
    public function __construct(array $config_data)
    {
        $this->saveConfig($config_data);

        $this->token = $this->authenticate();
    }

    /**
     * Validate configuration data
     *
     * @param array $config_data
     * @throws Exception
     */
    private function validateConfig(array $config_data): void
    {
        $required_credentials = ['app_id', 'app_secret', 'account_id'];

        // Check if the required credentials are provided
        foreach($required_credentials as $credential) {
            if(empty($config_data[$credential])) {
                throw new Exception("You need to provide the PinMeTo API credentials [`".implode('`, `', $required_credentials)."`]");
            }
        }

        // Check if the working mode is set
        if(empty($config_data['mode']) || !in_array($config_data['mode'], ['live', 'test'])) {
            throw new Exception("You need to provide the library working mode: `live` or `test`");
        }

        // Check if the token cache directory can be used
        if(isset($config_data['token_cache_dir']) && (!is_dir($config_data['token_cache_dir']) || !is_writable($config_data['token_cache_dir']))) {
            throw new Exception("The `token_cache_dir` value must be an existing and writable directory");
        }
    }

    /**
     * @throws Exception
     */
    private function saveConfig($config_data): void
    {
        $this->validateConfig($config_data);

        $this->app_id = $config_data['app_id'];
        $this->app_secret = $config_data['app_secret'];
        $this->account_id = $config_data['account_id'];

        $this->token_cache_dir = $config_data['token_cache_dir'] ?? null;
        $this->throw_on_http_error = (bool)($config_data['throw_on_http_error'] ?? false);

        $this->endpoint = $this->setEndpoint($config_data['mode']);
    }

    /**
     * Set the API endpoint based on the library's working mode. Possible values: `live` or `test`
     *
     * @var string $working_mode
     * @return string
     */
    private function setEndpoint(string $working_mode): string
    {
        return $working_mode === 'live' ? self::_ENDPOINT_LIVE : self::_ENDPOINT_TEST;
    }

    /**
     * Get the API Access Token from the cache or request a new one if it is missing or it has expired
     *
     * @return string
     * @throws Exception
     */
    private function authenticate(): string
    {
        $cached = $this->readCachedToken();

        if($cached !== null) {
            return $cached;
        }

        $response = $this->sendRequest(
            'POST',
            $this->endpoint.'/oauth/token',
            [
                'Content-Type: application/x-www-form-urlencoded',
                'Authorization: Basic '.base64_encode($this->app_id.':'.$this->app_secret)
            ],
            http_build_query(['grant_type' => 'client_credentials'])
        );

        $this->last_status_code = $response['status'];

        $result = json_decode($response['body']);

        if($response['status'] >= 400 || empty($result->access_token)) {
            throw new ApiException("Could not retrieve the token's value", $response['status'], $response['body']);
        }

        // Renew the token one minute early, so it does not expire during a request
        $this->cacheToken($result->access_token, time() + (int)($result->expires_in ?? 0) - 60);

        return $result->access_token;
    }

    /**
     * Identify the cached token, so that it is never shared between different accounts, credentials or working modes
     *
     * @return string
     */
    private function tokenCacheKey(): string
    {
        return hash('sha256', implode("\n", [$this->endpoint, $this->account_id, $this->app_id, $this->app_secret]));
    }

    private function tokenCacheFile(): string
    {
        return $this->token_cache_dir.'/pinmeto-'.$this->tokenCacheKey().'.json';
    }

    /**
     * Get the token from the cache, if there is one and it's not expired
     *
     * @return string|null
     */
    private function readCachedToken(): ?string
    {
        if($this->token_cache_dir !== null) {
            $file = $this->tokenCacheFile();
            $cached = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        } else {
            // A session can't be started after the output was sent. In this case the token is only kept for the current process
            if(session_status() === PHP_SESSION_NONE && !headers_sent()) {
                session_start();
            }

            $cached = $_SESSION['_pinmeto_tokens'][$this->tokenCacheKey()] ?? null;
        }

        if(empty($cached['token']) || ($cached['expires'] ?? 0) <= time()) {
            return null;
        }

        return $cached['token'];
    }

    /**
     * @throws Exception
     */
    private function cacheToken(string $token, int $expires): void
    {
        $data = ['token' => $token, 'expires' => $expires];

        if($this->token_cache_dir === null) {
            $_SESSION['_pinmeto_tokens'][$this->tokenCacheKey()] = $data;

            return;
        }

        // tempnam() creates a file that only the current user can read. The rename makes the update atomic
        $temporary_file = tempnam($this->token_cache_dir, 'pinmeto-');

        if($temporary_file === false || file_put_contents($temporary_file, json_encode($data)) === false || !rename($temporary_file, $this->tokenCacheFile())) {
            throw new Exception("Could not write the access token in the `token_cache_dir` directory");
        }
    }

    /**
     * Build the base URL for the Locations V2 API
     *
     * @return string
     */
    private function locationsUrl(): string
    {
        return $this->endpoint.'/v'.self::_API_VERSION_LOCATIONS.'/'.rawurlencode($this->account_id).'/';
    }

    /**
     * Build the base URL for the Metrics V3 API
     *
     * @return string
     */
    private function metricsUrl(): string
    {
        return $this->endpoint.'/listings/v'.self::_API_VERSION_METRICS.'/'.rawurlencode($this->account_id).'/';
    }

    /**
     * Call the API and get the requested data, if available
     *
     * @param string $url The full URL to call
     * @param array $parameters Any data that should be transmitted
     * @param string $method The HTTP method
     * @return string
     * @throws Exception
     */
    private function connect(string $url, array $parameters = [], string $method = 'GET'): string
    {
        $body = null;

        if(count($parameters) > 0) {
            if($method === 'GET') {
                $url .= '?'.http_build_query($parameters);
            } else {
                $body = json_encode($parameters);
            }
        }

        $response = $this->sendRequest($method, $url, [
            'Content-Type: application/json',
            'Authorization: Bearer '.$this->token
        ], $body);

        $this->last_status_code = $response['status'];

        if($this->throw_on_http_error && $response['status'] >= 400) {
            throw new ApiException('The API request failed with the HTTP status '.$response['status'], $response['status'], $response['body']);
        }

        return $response['body'];
    }

    /**
     * Perform the actual HTTP request
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|null $body
     * @return array{status: int, body: string}
     * @throws Exception
     */
    protected function sendRequest(string $method, string $url, array $headers, ?string $body = null): array
    {
        $ch = curl_init();

        if($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        if($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
        }

        if($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        }

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $result = curl_exec($ch);

        if($result === false) {
            $curl_errno = curl_errno($ch);
            $curl_error = curl_error($ch);

            throw match($curl_errno) {
                CURLE_COULDNT_CONNECT => new Exception('Could not connect to API (error '.$curl_errno.': '.$curl_error.')'),
                CURLE_OPERATION_TIMEOUTED => new Exception('Operation timed out (error '.$curl_errno.': '.$curl_error.')'),
                CURLE_SSL_CACERT => new Exception('Peer certificate cannot be authenticated (error '.$curl_errno.': '.$curl_error.')'),
                CURLE_TOO_MANY_REDIRECTS => new Exception('The amount of redirections (error '.$curl_errno.': '.$curl_error.')'),
                default => new Exception('cURL Error (error '.$curl_errno.': '.$curl_error.')'),
            };
        }

        return [
            'status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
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
     * Get all available locations
     *
     * @param array (optional) $parameters Possible keys:<br>
     * `pagesize` - Number of locations that should be returned (default: 100, maximum: 250)<br>
     * `next` - Id of starting point to next page<br>
     * `before` - Id of starting point to previous page
     *
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getLocations(array $parameters = []): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations', $parameters);
    }

    /**
     * Get the details for a specific location
     *
     * @param string $store_id
     * @return bool|stdClass|string
     * @throws Exception
     */
    public function getLocation(string $store_id): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.rawurlencode($store_id));
    }

    /**
     * Create a new location
     *
     * @param array $parameters
     * @param bool $upsert
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function createLocation(array $parameters = [], bool $upsert = false): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.($upsert ? '?upsert=true' : ''), $parameters, 'POST');
    }

    /**
     * Update an existing location
     *
     * @param string $store_id
     * @param array $parameters
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function updateLocation(string $store_id, array $parameters = []): bool|string|stdClass
    {
        return $this->connect($this->locationsUrl().'locations/'.rawurlencode($store_id), $parameters, 'PUT');
    }

    /**
     * Get the metrics data for all locations or for a specific location
     *
     * @param string $source The data source (`google` or `facebook`))
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param array $fields The specific fields values that should be returned (if none provided, it returns everything)).
     * All available fields are described here https://api.pinmeto.com/documentation/v3/
     *
     * @param string $store_id (optional) The specific Store ID
     * @return bool|stdClass|string
     * @throws Exception
     */
    public function getMetrics(string $source, string $from_date, string $to_date, array $fields = [], string $store_id = ''): bool|string|stdClass
    {
        if(!in_array($source, ['google', 'facebook'])) {
            throw new Exception("You need to provide a valid source - `google` or `facebook`");
        }

        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        if(count($fields) > 0) {
            $parameters['fields'] = implode(",", $fields);
        }

        return $this->connect($this->metricsUrl().'insights/'.$source.'/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the Google keywords for all locations or for a specific location
     *
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM format
     * @param string $store_id (optional) The specific Store ID
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getKeywords(string $from_date, string $to_date, string $store_id = ''): bool|string|stdClass
    {
        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        return $this->connect($this->metricsUrl().'insights/google-keywords/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the ratings data for all locations or for a specific location
     *
     * @param string $source The data source (`google` or `facebook`))
     * @param string $from_date The start date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $to_date The end date of the calendaristic interval, in the YYYY-MM-DD format
     * @param string $store_id (optional) The specific Store ID
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getRatings(string $source, string $from_date, string $to_date, string $store_id = ''): bool|string|stdClass
    {
        if(!in_array($source, ['google', 'facebook'])) {
            throw new Exception("You need to provide a valid source - `google` or `facebook`");
        }

        $parameters = [
            'from' => $from_date,
            'to' => $to_date,
        ];

        return $this->connect($this->metricsUrl().'ratings/'.$source.'/'.rawurlencode($store_id), $parameters);
    }

    /**
     * Get the categories for a specific network
     *
     * @param string $network The network name (`google` or `apple` or `facebook` or `bing`)
     * @return bool|string|stdClass
     * @throws Exception
     */
    public function getNetworkCategories(string $network): bool|string|stdClass
    {
        if(!in_array($network, self::_NETWORKS)) {
            throw new Exception("The provided network name is not valid. Possible values: `".implode('`, `', self::_NETWORKS)."`");
        }

        return $this->connect($this->locationsUrl().'categories/'.$network);
    }
}
