<?php

namespace App\Domain\Tenancy\Support;

use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Cache, lock and rate-limit keys for the current business, prefixed `t:{tenant_id}:`
 * (system architecture §5.2, layer 7). Use this instead of the Cache facade for tenant data.
 */
final class TenantCache
{
    public function __construct(private readonly TenantContext $context) {}

    public function key(string $key): string
    {
        return 't:'.$this->context->id().':'.$key;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->store()->get($this->key($key), $default);
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return $this->store()->put($this->key($key), $value, $ttl);
    }

    /**
     * @template TValue
     *
     * @param  Closure(): TValue  $callback
     * @return TValue
     */
    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return $this->store()->remember($this->key($key), $ttl, $callback);
    }

    public function forget(string $key): bool
    {
        return $this->store()->forget($this->key($key));
    }

    public function lock(string $name, int $seconds = 0): Lock
    {
        $store = $this->store()->getStore();

        if (! $store instanceof LockProvider) {
            throw new LogicException('The configured cache store does not support locks.');
        }

        return $store->lock($this->key($name), $seconds);
    }

    /**
     * Object-storage path inside the business's own folder: tenants/{ulid}/...
     */
    public function storagePath(string $path): string
    {
        return 'tenants/'.$this->context->tenant()->ulid.'/'.ltrim($path, '/');
    }

    private function store(): Repository
    {
        return Cache::store();
    }
}
