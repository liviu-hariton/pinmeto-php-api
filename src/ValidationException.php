<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Thrown when the API rejects the data that was sent (400), or when the resource already exists (409)
 */
class ValidationException extends ApiException {
}
