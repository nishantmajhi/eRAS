<?php

/*
 * What the pages tell search engines, and how they scroll.
 *
 * The sign-in page is the site's one public page, so it carries a description
 * and Open Graph and Twitter tags. Everything else (the admin, teacher, student
 * and attendance pages, and the status page any of them can end on) is behind
 * a sign-in and is marked noindex, and robots.txt asks crawlers to stay out of
 * those directories.
 *
 * The site has no address yet, so nothing may name one: no canonical link, no
 * og:url, no sitemap, no absolute URL. Those are added once it is deployed.
 *
 * The checks read the HTML files the PHP entry points serve, and two of them
 * run the entry points themselves, so a page that gains a new template or a
 * new inline document is caught here rather than in a search result.
 */

const PUBLIC_PAGES = ['home.html'];
const NOINDEX_META = '<meta name="robots" content="noindex, nofollow" />';

function webRoot(): string
{
    return dirname(__DIR__);
}

/** @return list<string> project-relative paths with the given extension, forward slashes. */
function projectFilesWithExtension(string $extension): array
{
    $root = webRoot();

    $iterator = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            static fn (SplFileInfo $entry): bool
                => !in_array($entry->getFilename(), ['.git', '.github', 'tests', 'vendor', 'node_modules'], true)
        )
    );

    $files = [];
    foreach ($iterator as $entry) {
        if ($entry->isFile() && strtolower($entry->getExtension()) === $extension) {
            $files[] = str_replace('\\', '/', substr($entry->getPathname(), strlen($root) + 1));
        }
    }

    sort($files);

    return $files;
}

function readProjectFile(string $relative): string
{
    return (string) file_get_contents(webRoot() . '/' . $relative);
}

function headOf(string $html): string
{
    return preg_match('/<head\b[^>]*>(.*?)<\/head>/is', $html, $m) === 1 ? $m[1] : '';
}

/** The content attribute of <meta name|property="$key">, or null. */
function metaContent(string $head, string $key): ?string
{
    $pattern = '/<meta\s+(?:name|property)="' . preg_quote($key, '/') . '"\s+content="([^"]*)"\s*\/?>/i';

    return preg_match($pattern, $head, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES) : null;
}

function hasNoindex(string $html): bool
{
    $robots = metaContent(headOf($html), 'robots');

    return $robots !== null
        && str_contains($robots, 'noindex')
        && str_contains($robots, 'nofollow');
}

/**
 * Run a snippet of PHP in a fresh process with the project as the working
 * directory, and return what it printed. The entry points call exit, so they
 * cannot be included into the test process itself.
 */
function renderInSubprocess(string $code): string
{
    // An argument list, not a command string: it bypasses the shell, and
    // escapeshellarg on Windows replaces double quotes with spaces.
    $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code, webRoot()];

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes, webRoot());

    if (!is_resource($process)) {
        return '';
    }

    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return $output;
}

test('the HTML file walk finds every page template', function (): void {
    $pages = projectFilesWithExtension('html');

    foreach (['home.html', 'admin/dashboard.html', 'teacher/dashboard.html', 'student/dashboard.html',
              'attendance/new/new.html', 'attendance/update/update.html', 'attendance/print/print.html',
              'template/status.html'] as $expected) {
        assertTrue(in_array($expected, $pages, true), "$expected is found");
    }
});

test('every page declares its language and has a title', function (): void {
    foreach (projectFilesWithExtension('html') as $page) {
        $html = readProjectFile($page);

        assertMatches('/<html\s+lang="en"/i', $html, "$page declares lang");
        assertMatches('/<title>[^<]*\S[^<]*<\/title>/i', headOf($html), "$page has a title");
    }
});

test('the public sign-in page has a description and social tags', function (): void {
    $head = headOf(readProjectFile('home.html'));

    $description = metaContent($head, 'description');
    assertTrue($description !== null, 'meta description present');
    assertTrue(strlen((string) $description) >= 50 && strlen((string) $description) <= 160,
        'description is a sentence and fits a result snippet');
    assertMatches('/attendance/i', (string) $description, 'description says what eRAS does');

    $title = preg_match('/<title>([^<]*)<\/title>/i', $head, $m) === 1 ? $m[1] : '';

    assertSame($title, metaContent($head, 'og:title'), 'og:title matches the page title');
    assertSame($description, metaContent($head, 'og:description'), 'og:description matches');
    assertSame('website', metaContent($head, 'og:type'), 'og:type');
    assertSame('summary', metaContent($head, 'twitter:card'), 'twitter:card');
    assertSame($title, metaContent($head, 'twitter:title'), 'twitter:title matches');
    assertSame($description, metaContent($head, 'twitter:description'), 'twitter:description matches');
});

test('the public page is not marked noindex', function (): void {
    foreach (PUBLIC_PAGES as $page) {
        assertFalse(hasNoindex(readProjectFile($page)), "$page can be indexed");
    }
});

test('nothing names an address the site does not have yet', function (): void {
    foreach (projectFilesWithExtension('html') as $page) {
        $head = headOf(readProjectFile($page));

        assertFalse((bool) preg_match('/rel="canonical"/i', $head), "$page has no canonical link");
        assertNull(metaContent($head, 'og:url'), "$page has no og:url");
        assertNull(metaContent($head, 'og:image'), "$page has no og:image (it needs an absolute URL)");
        assertFalse((bool) preg_match('/https?:\/\//i', $head), "$page head has no absolute URL");
    }

    assertFalse(file_exists(webRoot() . '/sitemap.xml'), 'no sitemap.xml');
});

test('every page other than the sign-in page is noindex, nofollow', function (): void {
    foreach (projectFilesWithExtension('html') as $page) {
        if (in_array($page, PUBLIC_PAGES, true)) {
            continue;
        }

        $html = readProjectFile($page);
        assertTrue(hasNoindex($html), "$page is noindex, nofollow");
        assertTrue(str_contains(headOf($html), NOINDEX_META), "$page uses the one spelling of the tag");
    }
});

test('no PHP entry point builds an HTML document of its own', function (): void {
    // Every page is rendered from one of the .html files checked above. A PHP
    // file that printed a document inline would escape those checks.
    foreach (projectFilesWithExtension('php') as $file) {
        assertFalse((bool) preg_match('/<!DOCTYPE|<html\b|<head\b/i', readProjectFile($file)),
            "$file contains no document markup");
    }
});

test('only the landing page renders the public template', function (): void {
    foreach (projectFilesWithExtension('php') as $file) {
        if (!str_contains(readProjectFile($file), 'home.html')) {
            continue;
        }

        assertSame('index.php', $file, "$file renders home.html");
    }
});

test('the landing page as served carries the public tags', function (): void {
    $html = renderInSubprocess(
        '$_SERVER["REQUEST_METHOD"] = "GET"; chdir($argv[1]); require "index.php";'
    );

    assertMatches('/<form method="POST">/', $html, 'index.php rendered the sign-in page');
    assertTrue(metaContent(headOf($html), 'description') !== null, 'served page has a description');
    assertTrue(metaContent(headOf($html), 'og:title') !== null, 'served page has og:title');
    assertFalse(hasNoindex($html), 'served landing page is indexable');
});

test('the status page as served is noindex', function (): void {
    $html = renderInSubprocess(
        'require $argv[1] . "/utils/Status.php"; Status::error("test");'
    );

    assertMatches('/<p>test<\/p>/', $html, 'Status::error rendered the status page');
    assertTrue(hasNoindex($html), 'served status page is noindex');
});

test('robots.txt keeps crawlers out of the signed-in areas', function (): void {
    $path = webRoot() . '/robots.txt';
    assertTrue(is_file($path), 'robots.txt exists at the site root');

    $robots = (string) @file_get_contents($path);
    $lines  = array_map('trim', preg_split('/\R/', $robots) ?: []);

    assertTrue(in_array('User-agent: *', $lines, true), 'applies to every crawler');

    $disallowed = [];
    foreach ($lines as $line) {
        if (preg_match('/^Disallow:\s*(\S*)$/i', $line, $m) === 1) {
            $disallowed[] = $m[1];
        }
    }

    foreach (['/admin/', '/teacher/', '/student/', '/attendance/', '/auth/', '/template/', '/logout.php'] as $required) {
        assertTrue(in_array($required, $disallowed, true), "Disallow: $required");
    }

    assertFalse(in_array('/', $disallowed, true), 'the landing page is not disallowed');
    assertFalse((bool) preg_match('/^Sitemap:/mi', $robots), 'no Sitemap line (no address yet)');
    assertFalse((bool) preg_match('/https?:\/\//i', $robots), 'no absolute URL');

    // Every directory holding a non-public page falls under some rule.
    foreach (projectFilesWithExtension('html') as $page) {
        if (in_array($page, PUBLIC_PAGES, true)) {
            continue;
        }

        $covered = false;
        foreach ($disallowed as $prefix) {
            if ($prefix !== '' && str_starts_with('/' . $page, $prefix)) {
                $covered = true;
            }
        }

        assertTrue($covered, "/$page is disallowed");
    }
});

test('every page turns overscroll off on html and body', function (): void {
    $rule = '/html\s*,\s*body\s*\{[^}]*overscroll-behavior:\s*none\s*;/i';

    foreach (projectFilesWithExtension('html') as $page) {
        $html = readProjectFile($page);
        $css  = '';

        if (preg_match_all('/<style\b[^>]*>(.*?)<\/style>/is', $html, $inline)) {
            $css .= implode("\n", $inline[1]);
        }

        if (preg_match_all('/<link\s+rel="stylesheet"\s+href="([^"]+)"/i', $html, $links)) {
            foreach ($links[1] as $href) {
                $resolved = webRoot() . '/' . dirname($page) . '/' . $href;
                assertTrue(is_file($resolved), "$page: stylesheet $href exists");
                $css .= "\n" . (string) @file_get_contents($resolved);
            }
        }

        assertMatches($rule, $css, "$page sets overscroll-behavior: none on html, body");
    }
});
