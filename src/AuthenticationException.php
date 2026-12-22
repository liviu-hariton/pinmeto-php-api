<?php

declare(strict_types=1);

namespace LHDev\PinMeToAPI;

/**
 * Thrown when the credentials or the access token are rejected (401), or when they don't have the needed permission (403)
 */
class AuthenticationException extends ApiException {
}
