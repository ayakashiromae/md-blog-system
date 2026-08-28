<?php
declare(strict_types=1);

final class Router
{
    public static function resolve(string $requestUri, string $prefix = ''): array
    {
        $path = rawurldecode((string)(parse_url($requestUri, PHP_URL_PATH) ?? '/'));
        $prefix = self::normalizePrefix($prefix);
        if ($prefix !== '') {
            if ($path !== $prefix && !str_starts_with($path, $prefix . '/')) return ['name' => 'not_found'];
            $path = substr($path, strlen($prefix)) ?: '/';
        }
        if (str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '//')) return ['name' => 'not_found'];
        $path = '/' . trim($path, '/');
        if ($path === '/') return ['name' => 'index', 'page' => 1];
        if ($path === '/feed.xml') return ['name' => 'feed'];
        if (preg_match('#^/page/([1-9][0-9]*)$#', $path, $m)) return ['name' => 'index', 'page' => (int)$m[1]];
        if (preg_match('#^/day/(\d{4}-\d{2}-\d{2})$#', $path, $m)) return ['name' => 'day', 'date' => $m[1]];
        if (preg_match('#^/archive/(\d{4}-\d{2})$#', $path, $m)) return ['name' => 'archive', 'month' => $m[1]];
        if (preg_match('#^/tag/([^/]+)$#u', $path, $m)) return ['name' => 'tag', 'tag' => $m[1]];
        if (preg_match('#^/([^/]+)$#u', $path, $m)) return ['name' => 'article', 'slug' => $m[1]];
        return ['name' => 'not_found'];
    }

    public static function normalizePrefix(string $prefix): string
    {
        $prefix = trim($prefix);
        return $prefix === '' || $prefix === '/' ? '' : '/' . trim($prefix, '/');
    }
}
