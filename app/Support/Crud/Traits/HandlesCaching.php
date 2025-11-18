<?php

namespace App\Support\Crud\Traits;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

trait HandlesCaching
{
    protected function cacheStore(): CacheRepository
    {
        return Cache::store(config('cache.default'));
    }

    protected function supportsTags(): bool
    {
        $store = $this->cacheStore()->getStore();
        return $store instanceof \Illuminate\Cache\TaggableStore;
    }

    protected function cacheKey(string $prefix, array $parts = [], array $tags = []): string
    {
        $serialized = array_map(
            fn ($v) => is_scalar($v) || $v === null ? (string) $v : md5(serialize($v)),
            $parts
        );

        $key = $prefix . ':' . implode(':', $serialized);

        if (! empty($tags) && ! $this->supportsTags()) {
            foreach ($tags as $tag) {
                $ver = Cache::rememberForever("tagver:{$tag}", fn () => 1);
                $key .= ":{$tag}:v{$ver}";
            }
        }

        return $key;
    }

    /**
     * @param  \DateTimeInterface|\DateInterval|int  $ttl
     */
    protected function cacheRemember(string $key, $ttl, Closure $callback, array $tags = [])
    {
        if (! empty($tags) && $this->supportsTags()) {
            return Cache::tags($tags)->remember($key, $ttl, $callback);
        }

        return Cache::remember($key, $ttl, $callback);
    }

    protected function cacheForgetTags(array $tags): void
    {
        if (empty($tags)) return;

        if ($this->supportsTags()) {
            Cache::tags($tags)->flush();
            return;
        }

        foreach ($tags as $tag) {
            Cache::add("tagver:{$tag}", 1, 315360000); // ~10 ani
            Cache::increment("tagver:{$tag}");
        }
    }

    /** Flush pe tag-urile controllerului curent (sau pe ce primește explicit). */
    protected function cacheFlush(?array $tags = null): void
    {
        $tags = $tags ?? (method_exists($this, 'cacheTags') ? $this->cacheTags() : []);
        $this->cacheForgetTags($tags);
    }
}
