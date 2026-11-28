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

        $this->baseDir = self::normalize($root);
    }

    public function resolve(string $path): string
    {
        if ($path === '') {
            return $this->baseDir;
        }

        $path = self::prepare($path);
        if (self::isAbsolute($path)) {
            return self::normalize($path);
        }

        return self::normalize(rtrim($this->baseDir, '/') . '/' . $path);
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

    private static function normalize(string $path): string
    {
        $path = self::prepare($path);
        $prefix = '';
        if (str_starts_with($path, '//') && !str_starts_with($path, '///')) {
            // The server and share are the UNC root, not removable path segments.
            if (preg_match('#\A//([^/]+)/([^/]+)(?:/|\z)#', $path, $matches) !== 1
                || in_array($matches[1], ['.', '..', '?'], true)
                || in_array($matches[2], ['.', '..'], true)) {
                throw new InvalidArgumentException('UNC path must contain a server and share.');
            }

            $prefix = '//' . $matches[1] . '/' . $matches[2] . '/';
            $path = substr($path, strlen($matches[0]));
        } elseif (preg_match('#\A([a-zA-Z]:/|/)#', $path, $matches) === 1) {
            $prefix = $matches[1];
            $path = substr($path, strlen($prefix));
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($segments !== [] && end($segments) !== '..') {
                    array_pop($segments);
                } elseif ($prefix === '') {
                    $segments[] = '..';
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
