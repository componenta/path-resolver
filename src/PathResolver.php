<?php

declare(strict_types=1);

namespace Componenta\Stdlib;

use InvalidArgumentException;

/**
 * Lexical path resolver; does not enforce containment or inspect the filesystem.
 */
final readonly class PathResolver implements PathResolverInterface
{
    public string $baseDir;

    public function __construct(string $root)
    {
        $root = self::prepare($root);
        if (!self::isAbsolute($root)) {
            throw new InvalidArgumentException('Project root must be absolute.');
        }

        $this->baseDir = self::normalizeAbsolute($root);
    }

    public function resolve(string $path): string
    {
        if ($path === '') {
            return $this->baseDir;
        }

        $path = self::prepare($path);
        if (self::isAbsolute($path)) {
            return self::normalizeAbsolute($path);
        }

        return self::normalizeAbsolute(rtrim($this->baseDir, '/') . '/' . $path);
    }

    private static function prepare(string $path): string
    {
        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('Paths must not contain NUL bytes.');
        }

        return str_replace('\\', '/', $path);
    }

    /** Normalize an already prepared absolute path. */
    private static function normalizeAbsolute(string $path): string
    {
        if (str_starts_with($path, '//') && !str_starts_with($path, '///')) {
            // The server and share are the UNC root, not removable path segments.
            $parts = explode('/', substr($path, 2), 3);
            $server = $parts[0];
            $share = $parts[1] ?? '';
            if (in_array($server, ['', '.', '..', '?'], true)
                || in_array($share, ['', '.', '..'], true)) {
                throw new InvalidArgumentException('UNC path must contain a server and share.');
            }

            $prefix = '//' . $server . '/' . $share . '/';
            $path = $parts[2] ?? '';
        } else {
            $prefix = $path[0] === '/' ? '/' : substr($path, 0, 3);
            $path = substr($path, strlen($prefix));
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments !== []) {
                    array_pop($segments);
                }

                continue;
            }

            $segments[] = $segment;
        }

        return $prefix . implode('/', $segments);
    }

    private static function isAbsolute(string $path): bool
    {
        if (str_starts_with($path, '/')) {
            return true;
        }

        if (($path[1] ?? '') !== ':' || !str_contains('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz', $path[0])) {
            return false;
        }

        if (($path[2] ?? '') !== '/') {
            throw new InvalidArgumentException('Drive-relative paths are ambiguous.');
        }

        return true;
    }
}
