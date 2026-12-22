<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Thrown when the API answers with an error
 */
class ApiException extends PinMeToException {
    private int $status_code;

    private string $response_body;

    public function __construct(string $message, int $status_code, string $response_body)
    {
        parent::__construct($message, $status_code);

        $this->status_code = $status_code;
        $this->response_body = $response_body;
    }

    /**
     * Create the exception that matches the HTTP status code
     *
     * @param int $status_code
     * @param string $response_body
     * @param array<string, string> $headers The response headers, with lowercase names
     * @return self
     */
    public static function fromResponse(int $status_code, string $response_body, array $headers = []): self
    {
        $message = 'The API request failed with the HTTP status '.$status_code;
        $details = self::extractDetails($response_body);

        if($details !== '') {
            $message .= ': '.$details;
        }

        if($status_code === 429) {
            $reset_time = $headers['x-ratelimit-reset'] ?? '';

            return new RateLimitException($message, $status_code, $response_body, ctype_digit($reset_time) ? (int)$reset_time : null);
        }

        return match($status_code) {
            400, 409 => new ValidationException($message, $status_code, $response_body),
            401, 403 => new AuthenticationException($message, $status_code, $response_body),
            404 => new NotFoundException($message, $status_code, $response_body),
            default => new self($message, $status_code, $response_body),
        };
    }

    /**
     * Get the error description. The APIs send it either as a JSON object or as a JSON string
     *
     * @param string $response_body
     * @return string
     */
    private static function extractDetails(string $response_body): string
    {
        $error = json_decode($response_body, true);

        if(is_array($error)) {
            $error = $error['error_description'] ?? $error['message'] ?? $error['error'] ?? '';
        }

        return is_string($error) ? $error : '';
    }

    public function getStatusCode(): int
    {
        return $this->status_code;
    }

    public function getResponseBody(): string
    {
        return $this->response_body;
    }
}
