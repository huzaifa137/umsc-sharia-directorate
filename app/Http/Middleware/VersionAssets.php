<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Cache-busting for local CSS/JS.
 *
 * Browsers (and proxies/CDNs) keep serving an old /css/x.css or /js/x.js until
 * its cache expires, because the URL never changes. This appends
 * "?v=<file modified time>" to every local .css/.js reference in the rendered
 * HTML, so the URL changes the moment the file changes and the new version is
 * fetched immediately. URLs that already carry a query string are left alone.
 */
class VersionAssets
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (!($response instanceof \Illuminate\Http\Response)) {
            return $response; // redirects, JSON, downloads, streams...
        }

        $type = (string) $response->headers->get('Content-Type', 'text/html');
        if (stripos($type, 'text/html') === false) {
            return $response;
        }

        $html = $response->getContent();
        if (!is_string($html) || $html === '' || (stripos($html, '.css') === false && stripos($html, '.js') === false)) {
            return $response;
        }

        try {
            $response->setContent(
                self::version($html, public_path(), $request->getBasePath(), $request->getHost())
            );
        } catch (\Throwable $e) {
            // Never break a page over cache-busting: serve it untouched.
        }

        return $response;
    }

    /**
     * Pure function (easy to test): add ?v=mtime to local css/js URLs in $html.
     */
    public static function version(string $html, string $publicDir, string $basePath = '', string $host = ''): string
    {
        $publicDir = rtrim($publicDir, '/\\');
        $root      = realpath($publicDir) ?: $publicDir;
        $memo      = [];

        return preg_replace_callback(
            '/\b(href|src)=(["\'])([^"\'<>\s?#]+\.(?:css|js))\2/i',
            function ($m) use ($publicDir, $root, $basePath, $host, &$memo) {
                $url = $m[3];

                if (!isset($memo[$url])) {
                    $memo[$url] = self::mtime($url, $publicDir, $root, $basePath, $host);
                }

                return $memo[$url]
                    ? $m[1] . '=' . $m[2] . $url . '?v=' . $memo[$url] . $m[2]
                    : $m[0];
            },
            $html
        ) ?? $html;
    }

    protected static function mtime(string $url, string $publicDir, string $root, string $basePath, string $host): ?int
    {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['path'])) {
            return null;
        }

        // Skip other sites (CDNs) and protocol-relative URLs to other hosts
        if (!empty($parts['host']) && strcasecmp($parts['host'], $host) !== 0) {
            return null;
        }

        $path = rawurldecode($parts['path']);
        if ($basePath !== '' && strpos($path, $basePath . '/') === 0) {
            $path = substr($path, strlen($basePath));
        }

        $file = realpath($publicDir . '/' . ltrim($path, '/'));

        // Must exist and stay inside /public (no ../ tricks)
        if ($file === false || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
            return null;
        }

        return filemtime($file) ?: null;
    }
}
