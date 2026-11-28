# Componenta Path Resolver

Project-root path resolver.

Use this package for resolving project files relative to a known base directory.

## Installation

```bash
composer require componenta/path-resolver
```

## Related Packages

| Package | Why it matters here |
|---|---|
| `componenta/app` | Creates `PathResolver` in entry points and passes it into bootstrapping. |
| `componenta/di` | Can inject `PathResolverInterface` into services that calculate project paths. |

## Path Resolver

```php
use Componenta\Stdlib\PathResolver;

$paths = new PathResolver('/var/www/app');

$paths->baseDir;                         // "/var/www/app"
$paths->resolve('config/container.php'); // "/var/www/app/config/container.php"
```

`PathResolverInterface` exposes an immutable `baseDir` property and a single `resolve()` method.

## Resolution Rules

- The constructor requires an absolute POSIX, drive-qualified Windows or UNC root. It validates absoluteness before normalization.
- Relative paths are joined to `baseDir` before normalization. Absolute input paths are normalized independently.
- Both slash styles are accepted; the output uses forward slashes. Redundant separators and dot segments are removed.
- Empty input and paths resolving to the base directory return the normalized `baseDir`.
- Parent segments can move outside the base directory, but cannot move above the filesystem root, Windows drive root or UNC share root.
- A UNC path must contain both a server and a share. The normalized UNC share root retains its trailing slash, as do POSIX and Windows drive roots. Exactly two leading slashes introduce a UNC path; three or more are normalized as a POSIX root.
- Relative constructor roots, NUL bytes, drive-relative paths (such as `C:foo`) and malformed or unsupported UNC roots (including Windows device namespaces) throw `InvalidArgumentException`.

The resolver operates lexically, without consulting the filesystem. It does not check existence, resolve symbolic links, create directories or enforce containment in the base directory. Do not use it as a filesystem access-control or traversal-prevention mechanism.
