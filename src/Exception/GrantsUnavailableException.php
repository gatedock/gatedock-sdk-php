<?php

declare(strict_types=1);

namespace GateDock\Exception;

/**
 * Local permission matching needs grants that the assertion does not carry.
 */
final class GrantsUnavailableException extends GateDockException
{
}
