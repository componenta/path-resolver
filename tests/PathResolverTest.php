<?php

declare(strict_types=1);

namespace Componenta\Stdlib\Tests;

use Componenta\Stdlib\PathResolver;

it('resolves relative paths against an immutable base directory', function (): void {
    $resolver = new PathResolver('/var/www/app');

    expect($resolver->baseDir)->toBe('/var/www/app')
        ->and($resolver->resolve('config/../config/container.php'))->toBe('/var/www/app/config/container.php')
        ->and($resolver->resolve('/tmp/cache'))->toBe('/tmp/cache');
});

it('normalizes windows paths', function (): void {
    $resolver = new PathResolver('C:\\www\\app');

    expect($resolver->baseDir)->toBe('C:/www/app')
        ->and($resolver->resolve('var\\cache'))->toBe('C:/www/app/var/cache');
});

it('distinguishes drive and share roots even when PCRE is limited', function (): void {
    $resolver = new PathResolver('/app');
    $jit = ini_set('pcre.jit', '0');
    $limit = ini_set('pcre.backtrack_limit', '0');
    $results = [];
    try {
        foreach (['C:cache', 'D:', 'c:\\cache', '//host/share/file', '1:/local'] as $path) {
            try {
                $results[] = $resolver->resolve($path);
            } catch (\InvalidArgumentException) {
                $results[] = null;
            }
        }
    } finally {
        if ($limit !== false) {
            ini_set('pcre.backtrack_limit', $limit);
        }
        if ($jit !== false) {
            ini_set('pcre.jit', $jit);
        }
    }

    expect($jit)->not->toBeFalse()
        ->and($limit)->not->toBeFalse()
        ->and($results)->toBe([null, null, 'c:/cache', '//host/share/file', '/app/1:/local']);
});

it('preserves filesystem roots when resolving the project directory and children', function (string $input, string $root, string $child): void {
    $resolver = new PathResolver($input);

    expect($resolver->baseDir)->toBe($root)
        ->and($resolver->resolve(''))->toBe($root)
        ->and($resolver->resolve('var/cache'))->toBe($child);
})->with([
    'POSIX root' => ['/', '/', '/var/cache'],
    'normalized POSIX root' => ['/project/..', '/', '/var/cache'],
    'Windows drive root' => ['C:/', 'C:/', 'C:/var/cache'],
    'normalized Windows drive root' => ['C:\\project\\..', 'C:/', 'C:/var/cache'],
]);

it('normalizes relative parents after joining the base without enforcing project containment', function (string $root, string $path, string $expected): void {
    expect((new PathResolver($root))->resolve($path))->toBe($expected);
})->with([
    'parent' => ['/var/www/app', '../config', '/var/www/config'],
    'above POSIX root' => ['/var/www/app', '../../../../etc', '/etc'],
    'current directory' => ['/var/www/app', '.', '/var/www/app'],
    'cancelled child' => ['/var/www/app', 'config/..', '/var/www/app'],
    'Windows parent' => ['C:\\www\\app', '..\\config', 'C:/www/config'],
    'above drive root' => ['C:/www/app', '../../../config', 'C:/config'],
    'absolute other drive' => ['C:/www/app', 'D:\\tmp\\..\\cache', 'D:/cache'],
    'multiple POSIX separators' => ['/app', '///tmp//cache', '/tmp/cache'],
]);

it('preserves UNC share roots', function (string $root, string $base, string $path, string $expected): void {
    $resolver = new PathResolver($root);

    expect($resolver->baseDir)->toBe($base)
        ->and($resolver->resolve(''))->toBe($base)
        ->and($resolver->resolve($path))->toBe($expected);
})->with([
    'share root' => ['//server/share', '//server/share/', 'var/cache', '//server/share/var/cache'],
    'normalized share root' => ['//server/share/project/..', '//server/share/', '.', '//server/share/'],
    'share parent' => ['//server/share/app', '//server/share/app', '../config', '//server/share/config'],
    'above share root' => ['//server/share/app', '//server/share/app', '../../config', '//server/share/config'],
    'Windows UNC spelling' => ['\\\\server\\share\\app', '//server/share/app', '..\\config', '//server/share/config'],
    'absolute UNC path' => ['/app', '/app', '//other/share/../../config', '//other/share/config'],
]);

it('rejects invalid or ambiguous absolute roots before normalization', function (string $root): void {
    expect(fn () => new PathResolver($root))->toThrow(\InvalidArgumentException::class);
})->with([
    'empty' => [''],
    'relative' => ['project'],
    'relative disguised drive root' => ['dir/../C:/app'],
    'dot disguised drive root' => ['./C:/app'],
    'parent disguised drive root' => ['dir/../../C:/app'],
    'drive only' => ['C:'],
    'drive relative' => ['C:project'],
    'NUL byte' => ["/app\0/project"],
    'missing UNC share' => ['//server'],
    'empty UNC share' => ['//server/'],
    'repeated UNC separator' => ['//server//share'],
    'UNC dot server' => ['//./share'],
    'UNC parent share' => ['//server/..'],
    'Windows device namespace' => ['//?/C:/project'],
]);

it('rejects malformed or ambiguous input paths', function (string $path): void {
    $resolver = new PathResolver('/app');

    expect(fn () => $resolver->resolve($path))->toThrow(\InvalidArgumentException::class);
})->with([
    'drive only' => ['C:'],
    'drive relative' => ['C:foo'],
    'NUL byte' => ["file\0.php"],
    'incomplete UNC' => ['//server'],
    'empty UNC share' => ['//server/'],
    'UNC dot share' => ['//server/.'],
    'UNC parent server' => ['//../share'],
    'Windows device namespace' => ['//?/C:/file'],
]);

it('keeps normalized absolute paths idempotent and preserves ordinary segment bytes', function (string $root, string $path, string $expected): void {
    $resolver = new PathResolver($root);

    expect($resolver->resolve($path))->toBe($expected)
        ->and($resolver->resolve($expected))->toBe($expected);
})->with([
    'POSIX root parent' => ['/', '..', '/'],
    'drive root parent' => ['c:/', '..', 'c:/'],
    'UNC root parent and case' => ['//SERVER/Share/', '..', '//SERVER/Share/'],
    'zero segment' => ['/app', '0', '/app/0'],
    'newline byte' => ['/app', "a\n", "/app/a\n"],
    'ordinary trailing dots' => ['/app', 'a..', '/app/a..'],
    'three dots' => ['/app', '...', '/app/...'],
    'absolute POSIX root' => ['/app', '/', '/'],
    'absolute drive root' => ['/app', 'c:/', 'c:/'],
    'absolute UNC root' => ['/app', '\\\\server\\share', '//server/share/'],
    'zero after parent segment' => ['/app', '/a/../0', '/0'],
    'deep parent path' => ['/app', str_repeat('../', 10000), '/'],
    'POSIX absolute path with drive base' => ['C:/app', '/relative-to-drive', '/relative-to-drive'],
]);
