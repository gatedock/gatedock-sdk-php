<?php

declare(strict_types=1);

namespace GateDock\Exception;

/**
 * The X-GateDock-Assertion JWT is missing or failed verification.
 *
 * Callers should map this to HTTP 401 and must not echo the message to clients.
 */
final class AssertionException extends GateDockException
{
}
