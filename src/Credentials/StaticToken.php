<?php

declare(strict_types=1);

namespace GateDock\Credentials;

use GateDock\Exception\ConfigurationException;

/**
 * App PAT created by an admin and stored in config or GATEDOCK_TOKEN.
 */
final class StaticToken implements Credentials
{
    public function __construct(
        private readonly string $token,
    ) {
        if (trim($this->token) === '') {
            throw new ConfigurationException('app token is empty');
        }
    }

    public function token(): string
    {
        return $this->token;
    }
}
