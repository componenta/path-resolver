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

        $path = str_replace('\\', '/', $path);
        if (preg_match('/\A[a-zA-Z]:(?!\/)/', $path) === 1) {
            throw new InvalidArgumentException('Drive-relative paths are ambiguous.');
        }

        return $path;
    }

    /** Normalize an already prepared absolute path. */
    private static function normalizeAbsolute(string $path): string
    {
        if (str_starts_with($path, '//') && !str_starts_with($path, '///')) {
            // The server and share are the UNC root, not removable path segments.
            if (preg_match('#\A//([^/]+)/([^/]+)(?:/|\z)#', $path, $matches) !== 1
                || in_array($matches[1], ['.', '..', '?'], true)
                || in_array($matches[2], ['.', '..'], true)) {
                throw new InvalidArgumentException('UNC path must contain a server and share.');
            }

            $prefix = '//' . $matches[1] . '/' . $matches[2] . '/';
            $path = substr($path, strlen($matches[0]));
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
        return str_starts_with($path, '/') || preg_match('#\A[a-zA-Z]:/#', $path) === 1;
    }
}
