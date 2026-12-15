<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = __DIR__;
$dist = $root . DIRECTORY_SEPARATOR . 'dist';
$assetDirs = ['_external', 'cdn-cgi', 'wp-content', 'wp-includes'];
$skipPhpFiles = ['build.php', 'router.php'];
$skipDirs = array_merge($assetDirs, ['.git', 'dist']);

/**
 * Remove a directory tree recursively.
 */
function removeDir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($dir);
}

/**
 * Copy a directory tree recursively.
 */
function copyDir(string $src, string $dst): int
{
    if (!is_dir($src)) {
        return 0;
    }
    $count = 0;
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $srcLen = strlen($src) + 1;
    foreach ($it as $item) {
        $rel = substr($item->getPathname(), $srcLen);
        $target = $dst . DIRECTORY_SEPARATOR . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0755, true);
            }
        } else {
            $parent = dirname($target);
            if (!is_dir($parent)) {
                mkdir($parent, 0755, true);
            }
            copy($item->getPathname(), $target);
            $count++;
        }
    }
    return $count;
}

/**
 * Resolve a POSIX relative path against baseDirPosix (e.g. '.' or 'blog/category').
 */
function normalizePosixPath(string $baseDirPosix, string $relPath): string
{
    $parts = ($baseDirPosix === '' || $baseDirPosix === '.') ? [] : explode('/', $baseDirPosix);
    foreach (explode('/', str_replace('\\', '/', $relPath)) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            array_pop($parts);
        } else {
            $parts[] = $seg;
        }
    }
    return implode('/', $parts);
}

/**
 * Convert a page/asset link relative to baseDirPosix into a root-relative '/' URL.
 */
function toRootUrl(string $val, string $baseDirPosix): string
{
    static $skipPrefixes = ['http://', 'https://', '//', 'data:', 'tel:', 'mailto:', '#', 'javascript:'];
    static $assetPrefixes = ['wp-content/', 'wp-includes/', '_external/', 'cdn-cgi/'];

    if ($val === '') {
        return $val;
    }
    foreach ($skipPrefixes as $prefix) {
        if (str_starts_with($val, $prefix)) {
            return $val;
        }
    }

    $hashPos = strpos($val, '#');
    $beforeHash = $hashPos === false ? $val : substr($val, 0, $hashPos);
    $frag = $hashPos === false ? '' : substr($val, $hashPos);

    $qPos = strpos($beforeHash, '?');
    $pathPart = $qPos === false ? $beforeHash : substr($beforeHash, 0, $qPos);
    $query = $qPos === false ? '' : substr($beforeHash, $qPos);
    $suffix = $query . $frag;

    if ($pathPart === '') {
        return $val;
    }

    $resolved = str_starts_with($pathPart, '/')
        ? normalizePosixPath('.', ltrim($pathPart, '/'))
        : normalizePosixPath($baseDirPosix, $pathPart);

    if ($resolved === '') {
        return '/' . $suffix;
    }

    foreach ($assetPrefixes as $ap) {
        if (str_starts_with($resolved, $ap)) {
            return '/' . $resolved . $suffix;
        }
    }

    $slug = trim($resolved, '/');
    if (str_ends_with($slug, '.php')) {
        $slug = substr($slug, 0, -4);
    } elseif (str_ends_with($slug, '.html')) {
        $slug = substr($slug, 0, -5);
    }
    if ($slug === '' || $slug === 'index') {
        return '/' . $suffix;
    }

    return '/' . $slug . '/' . $suffix;
}

/**
 * Rewrite relative URLs across rendered HTML attributes and inline CSS.
 */
function rewriteHtmlLinks(string $html, string $baseDirPosix): string
{
    $html = preg_replace_callback(
        '/\b(href|src|data-src|data-redirect)="([^"]*)"/',
        static function (array $m) use ($baseDirPosix): string {
            return $m[1] . '="' . toRootUrl($m[2], $baseDirPosix) . '"';
        },
        $html
    ) ?? $html;

    $html = preg_replace_callback(
        '/\b(srcset|data-srcset)="([^"]*)"/',
        static function (array $m) use ($baseDirPosix): string {
            $out = [];
            foreach (explode(',', $m[2]) as $item) {
                $trimmed = trim($item);
                if ($trimmed === '') {
                    continue;
                }
                $tokens = preg_split('/\s+/', $trimmed, 2);
                $url = toRootUrl($tokens[0], $baseDirPosix);
                $out[] = isset($tokens[1]) ? ($url . ' ' . $tokens[1]) : $url;
            }
            return $m[1] . '="' . implode(', ', $out) . '"';
        },
        $html
    ) ?? $html;

    $html = preg_replace_callback(
        '/(<style\b[^>]*>)(.*?)(<\/style>)/s',
        static function (array $m) use ($baseDirPosix): string {
            $body = preg_replace_callback(
                '/url\((["\']?)([^)"\']+)\1\)/',
                static function (array $um) use ($baseDirPosix): string {
                    return 'url(' . $um[1] . toRootUrl($um[2], $baseDirPosix) . $um[1] . ')';
                },
                $m[2]
            ) ?? $m[2];
            return $m[1] . $body . $m[3];
        },
        $html
    ) ?? $html;

    return $html;
}

/**
 * Execute a .php page inside its own directory and capture rendered output.
 */
function renderPhpPage(string $filePath): string
{
    $prevCwd = getcwd();
    chdir(dirname($filePath));
    ob_start();
    try {
        (static function (string $__phpFile): void {
            include $__phpFile;
        })($filePath);
        return ob_get_clean() ?: '';
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    } finally {
        if ($prevCwd !== false) {
            chdir($prevCwd);
        }
    }
}

echo "Cleaning dist/...\n";
removeDir($dist);
mkdir($dist, 0755, true);

$copiedAssets = 0;
foreach ($assetDirs as $dirName) {
    $copiedAssets += copyDir(
        $root . DIRECTORY_SEPARATOR . $dirName,
        $dist . DIRECTORY_SEPARATOR . $dirName
    );
}
echo "Copied {$copiedAssets} static asset files.\n";

// Find all .php page files
$phpPages = [];
$it = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $current) use ($skipDirs): bool {
            $name = $current->getFilename();
            if ($current->isDir()) {
                return !in_array($name, $skipDirs, true) && !str_starts_with($name, '.');
            }
            return strtolower($current->getExtension()) === 'php';
        }
    )
);

foreach ($it as $file) {
    /** @var SplFileInfo $file */
    $relPosix = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    if (in_array($relPosix, $skipPhpFiles, true)) {
        continue;
    }
    $phpPages[] = [$file->getPathname(), $relPosix];
}

usort($phpPages, static fn(array $a, array $b): int => strcmp($a[1], $b[1]));

$builtPages = 0;
foreach ($phpPages as [$srcPath, $relPosix]) {
    $baseDirPosix = str_contains($relPosix, '/') ? dirname($relPosix) : '.';
    $rendered = renderPhpPage($srcPath);
    $rewritten = rewriteHtmlLinks($rendered, $baseDirPosix);

    if ($relPosix === 'index.php') {
        $targetPath = $dist . DIRECTORY_SEPARATOR . 'index.html';
    } else {
        $slug = substr($relPosix, 0, -4);
        $targetPath = $dist . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $slug) . DIRECTORY_SEPARATOR . 'index.html';
    }

    $targetDir = dirname($targetPath);
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }
    file_put_contents($targetPath, $rewritten);
    $builtPages++;
}

$redirects = "/index      /  301\n/index/     /  301\n/index.php  /  301\n";
file_put_contents($dist . DIRECTORY_SEPARATOR . '_redirects', $redirects);

echo "Built {$builtPages} clean-URL pages into dist/.\n";
