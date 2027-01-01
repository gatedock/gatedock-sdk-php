<?php

declare(strict_types=1);

namespace GateDock\Docking;

use GateDock\Exception\ConfigurationException;

/**
 * Builder for the Docking Protocol metadata document.
 *
 * @see https://github.com/gatedock/gatedock/blob/main/docs/specs/02-app-discovery.md
 */
final class MetadataBuilder
{
    private string $name;
    private ?string $id = null;
    private ?string $version = null;
    private ?string $defaultUIMode = null;
    private ?string $defaultScriptModule = null;
    /** @var list<string|array<string, mixed>> */
    private array $provides = [];
    /** @var list<string|array<string, mixed>> */
    private array $requires = [];
    /** @var array<string, string>|list<array{name: string, version?: string}>|null */
    private array|null $packages = null;
    /** @var list<string> */
    private array $tags = [];
    /** @var list<array<string, mixed>>|null */
    private ?array $navigation = null;
    /** @var list<string>|null */
    private ?array $permissions = null;
    /** @var list<array<string, mixed>>|null */
    private ?array $roles = null;
    /** @var array<string, mixed>|null */
    private ?array $openapi = null;
    private ?string $mcpUrl = null;

    public function __construct(string $name)
    {
        $name = trim($name);
        if ($name === '') {
            throw new ConfigurationException('metadata name is required');
        }
        $this->name = $name;
    }

    public static function create(string $name): self
    {
        return new self($name);
    }

    public function id(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function version(string $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function defaultUIMode(string $mode): self
    {
        if (!in_array($mode, ['mounted', 'server-rendered', 'api-only'], true)) {
            throw new ConfigurationException('defaultUIMode must be mounted, server-rendered, or api-only');
        }
        $this->defaultUIMode = $mode;

        return $this;
    }

    public function defaultScriptModule(string $url): self
    {
        $this->defaultScriptModule = $url;

        return $this;
    }

    /**
     * @param list<string|array<string, mixed>> $provides
     */
    public function provides(array $provides): self
    {
        $this->provides = $provides;

        return $this;
    }

    public function provide(string $type, mixed $metadata = null): self
    {
        if ($metadata === null) {
            $this->provides[] = $type;
        } else {
            $this->provides[] = ['type' => $type, 'metadata' => $metadata];
        }

        return $this;
    }

    /**
     * @param list<string|array<string, mixed>> $requires
     */
    public function requires(array $requires): self
    {
        $this->requires = $requires;

        return $this;
    }

    public function requireCapability(string $capability, ?string $reason = null): self
    {
        if ($reason === null || $reason === '') {
            $this->requires[] = $capability;
        } else {
            $this->requires[] = ['capability' => $capability, 'reason' => $reason];
        }

        return $this;
    }

    /**
     * @param array<string, string>|list<array{name: string, version?: string}> $packages
     */
    public function packages(array $packages): self
    {
        $this->packages = $packages;

        return $this;
    }

    /**
     * @param list<string> $tags
     */
    public function tags(array $tags): self
    {
        $this->tags = $tags;

        return $this;
    }

    /**
     * @param list<array<string, mixed>> $navigation
     */
    public function navigation(array $navigation): self
    {
        $this->navigation = $navigation;

        return $this;
    }

    /**
     * @param array<string, mixed> $page
     */
    public function page(array $page): self
    {
        $this->navigation ??= [];
        $this->navigation[] = $page;

        return $this;
    }

    /**
     * Concrete permission leaves only. Use `{app-id}` for instance-scoped paths.
     *
     * @param list<string> $permissions
     */
    public function permissions(array $permissions): self
    {
        $this->permissions = $permissions;

        return $this;
    }

    public function permission(string $path): self
    {
        $this->permissions ??= [];
        $this->permissions[] = $path;

        return $this;
    }

    /**
     * @param list<array<string, mixed>> $roles
     */
    public function roles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @param list<string> $permissions
     */
    public function role(string $roleId, string $name, array $permissions, ?string $description = null): self
    {
        $role = [
            'roleId' => $roleId,
            'name' => $name,
            'permissions' => $permissions,
        ];
        if ($description !== null && $description !== '') {
            $role['description'] = $description;
        }
        $this->roles ??= [];
        $this->roles[] = $role;

        return $this;
    }

    /**
     * @param array<string, mixed> $openapi
     */
    public function openapi(array $openapi): self
    {
        $this->openapi = $openapi;

        return $this;
    }

    public function mcpUrl(string $url): self
    {
        $this->mcpUrl = $url;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $doc = ['name' => $this->name];
        if ($this->id !== null && $this->id !== '') {
            $doc['id'] = $this->id;
        }
        if ($this->version !== null && $this->version !== '') {
            $doc['version'] = $this->version;
        }
        if ($this->defaultUIMode !== null) {
            $doc['defaultUIMode'] = $this->defaultUIMode;
        }
        if ($this->defaultScriptModule !== null && $this->defaultScriptModule !== '') {
            $doc['defaultScriptModule'] = $this->defaultScriptModule;
        }
        if ($this->provides !== []) {
            $doc['provides'] = $this->provides;
        }
        if ($this->requires !== []) {
            $doc['requires'] = $this->requires;
        }
        if ($this->packages !== null) {
            $doc['packages'] = $this->packages;
        }
        if ($this->tags !== []) {
            $doc['tags'] = $this->tags;
        }
        if ($this->navigation !== null) {
            $doc['navigation'] = $this->navigation;
        }
        if ($this->permissions !== null) {
            $doc['permissions'] = $this->permissions;
        }
        if ($this->roles !== null) {
            $doc['roles'] = $this->roles;
        }
        if ($this->openapi !== null) {
            $doc['openapi'] = $this->openapi;
        }
        if ($this->mcpUrl !== null && $this->mcpUrl !== '') {
            $doc['mcp_url'] = $this->mcpUrl;
        }

        return $doc;
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
