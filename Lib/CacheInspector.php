<?php

namespace Haeretici\FirewallBundle\Lib;

use LogicException;
use ReflectionClass;
use Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\Cache\Adapter\TraceableAdapter;

class CacheInspector
{
    private static $redis = null;
    public function __construct(private TagAwareAdapterInterface $cacheAdapter)
    {
    }

    public function getRedisAndNamespace() {
        if(self::$redis) {
           return self::$redis;
        }
        $adapter = $this->unwrapAdapter($this->cacheAdapter);
        if (!$adapter instanceof RedisTagAwareAdapter) {
            throw new LogicException(sprintf(
                'CacheInspector requires a RedisTagAwareAdapter, got "%s".',
                get_debug_type($adapter)
            ));
        }
        $reflection = new ReflectionClass($adapter);
        $redisProperty = $reflection->getProperty('redis');
        $redisProperty->setAccessible(true);
        $redis = $redisProperty->getValue($adapter);

        // Full prefix: adapter namespace + your prefix
        $namespace = $reflection->getProperty('namespace')->getValue($adapter);  // Or hardcode if known
        if($namespace) {
            $namespace .= ':';
        }
        self::$redis = ['redis' => $redis, 'namespace' => $namespace];
        return self::$redis;
    }

    private function unwrapAdapter(TagAwareAdapterInterface $adapter): object
    {
        while ($adapter instanceof TraceableAdapter) {
            $reflection = new ReflectionClass(TraceableAdapter::class);
            $poolProperty = $reflection->getProperty('pool');
            $poolProperty->setAccessible(true);
            $adapter = $poolProperty->getValue($adapter);
        }

        return $adapter;
    }

    /**
     * @return string[] List of matching keys (without values)
     */
    public function getKeysByPrefix(string $prefix): array
    {
        $prefix = rtrim($prefix, '*') . '*';
        $redisArr = $this->getRedisAndNamespace();
        $redis = $redisArr['redis'];
        // Full prefix: adapter namespace + your prefix
        $namespace = $redisArr['namespace'];
        $fullPrefix = $namespace . $prefix;
        $keys = $redis->keys($fullPrefix);
        // Remove the namespace from the start of each key (if present)
        foreach ($keys as &$key) {
            if ($namespace && strpos($key, $namespace) === 0) {
                $key = substr($key, strlen($namespace));
            }
        }
        return $keys;
    }

    /**
     * To get keys + values, loop over keys and fetch with $this->cacheAdapter->getItem($key)
     */
    public function getItemsByPrefix(string $prefix): array
    {
        $keys = $this->getKeysByPrefix($prefix);
        $items = [];
        foreach ($keys as $key) {
            $item = $this->cacheAdapter->getItem($key);
            if ($item->isHit()) {
                $items[$key] = $item->get();
            }
        }
        return $items;
    }
}