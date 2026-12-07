<?php

// The CMS side of the publisher contract for the end-to-end test (run.sh), behind real PHP-FPM: the export and the two
// callbacks of docs/contract.md of the `astro-cms` template, nothing else. The export is the golden export of the frontend;
// run.sh changes it between publishes through files in /e2e:
//   title-<slug>   the title of the English page <slug> (`about` is in the menu, `terms` is not)
//   site-name      the name of the site in the English settings
//   shared-text    the text of the shared block "Contact strip", inlined in `about` and, falling back to English, in `o-nas`;
//                  like the CMS, it moves the updatedAt of both pages
//   export-fails   the export answers 500 while it exists
//   export-hold    the export waits while it exists (and creates export-waiting meanwhile), so a test can hold a build
// Every report is appended to /e2e/reports.log (one line, for run.sh) and /e2e/reports.jsonl (the whole body).

declare(strict_types=1);

const STATE = '/e2e';
const EXPORT_TOKEN = 'e2e-export-token';
const CALLBACK_TOKEN = 'e2e-callback-token';

function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if ($method === 'GET' && $path === '/cms-api/v1/export') {
    if (!hash_equals('Bearer ' . EXPORT_TOKEN, $authorization)) {
        respond(401, ['message' => 'Unauthenticated.']);
    }
    if (file_exists(STATE . '/export-hold')) {
        touch(STATE . '/export-waiting');
        for ($deadline = time() + 120; file_exists(STATE . '/export-hold') && time() < $deadline; clearstatcache()) {
            usleep(50_000);
        }
        @unlink(STATE . '/export-waiting');
    }
    if (file_exists(STATE . '/export-fails')) {
        respond(500, ['message' => 'Server Error']);
    }
    $export = json_decode((string) file_get_contents(STATE . '/golden.json'), true, flags: JSON_THROW_ON_ERROR)['export'];
    foreach ($export['pages'] as &$page) {
        $title = $page['locale'] === 'en' ? @file_get_contents(STATE . '/title-' . $page['slug']) : false;
        if ($title !== false) {
            $page['title'] = trim($title);
        }
    }
    unset($page);
    $sharedText = @file_get_contents(STATE . '/shared-text');
    if ($sharedText !== false) {
        foreach ($export['pages'] as &$page) {
            foreach ($page['blocks'] as &$block) {
                if (($block['body'] ?? null) === 'Write to hello@example.com, we answer within a day.') {
                    $block['body'] = trim($sharedText);
                    $page['updatedAt'] = '2026-12-01T09:00:00+00:00';
                }
            }
            unset($block);
        }
        unset($page);
    }
    $siteName = @file_get_contents(STATE . '/site-name');
    if ($siteName !== false) {
        $export['locales'][0]['settings']['siteName'] = trim($siteName);
    }
    $export['contentHash'] = 'sha256:' . hash('sha256', json_encode([$export['site'], $export['locales'], $export['pages']], JSON_THROW_ON_ERROR));
    respond(200, $export);
}

$isStart = $path === '/cms-api/v1/publishes';
if ($method === 'POST' && ($isStart || preg_match('#^/cms-api/v1/publishes/\d+/status$#', (string) $path) === 1)) {
    // A callback with a token the CMS does not know for the publish's site gets 404 (ADR-0011, Decision 4).
    if (!hash_equals('Bearer ' . CALLBACK_TOKEN, $authorization)) {
        respond(404, ['message' => 'Not Found']);
    }
    $raw = (string) file_get_contents('php://input');
    $body = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    $line = sprintf(
        "%s result=%s release=%s hash=%s trigger=%s\n",
        $path,
        $body['result'] ?? '-',
        $body['release'] ?? '-',
        $body['contentHash'] ?? '-',
        $body['trigger'] ?? '-',
    );
    file_put_contents(STATE . '/reports.log', $line, FILE_APPEND | LOCK_EX);
    file_put_contents(STATE . '/reports.jsonl', json_encode(['path' => $path, 'body' => $body], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    respond($isStart ? 201 : 200, $isStart ? ['publishId' => 1000 + count(file(STATE . '/reports.log'))] : ['status' => 'success']);
}

respond(404, ['message' => 'Not Found']);
