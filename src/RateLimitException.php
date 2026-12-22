<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Thrown when too many requests were sent (429)
 */
class RateLimitException extends ApiException {
    private ?int $reset_time;

    public function __construct(string $message, int $status_code, string $response_body, ?int $reset_time = null)
    {
        parent::__construct($message, $status_code, $response_body);

        $this->reset_time = $reset_time;
    }

    /**
     * The Unix timestamp when new requests are allowed, if the API provided it
     *
     * @return int|null
     */
    public function getResetTime(): ?int
    {
        return $this->reset_time;
    }
}
