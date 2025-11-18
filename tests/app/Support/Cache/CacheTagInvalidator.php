<?php

namespace App\Support\Cache;

use App\Support\Crud\Traits\HandlesCaching;

class CacheTagInvalidator
{
    use HandlesCaching {
        cacheForgetTags as private traitCacheForgetTags;
    }

    /**
     * Flush all cache entries associated with the given tags.
     *
     * @param  array<int, string>  $tags
     */
    public function flush(array $tags): void
    {
        $this->traitCacheForgetTags($tags);
    }
}
