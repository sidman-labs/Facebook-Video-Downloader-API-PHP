<?php
/**
 * FB2Mate Universal API v1.1
 * Facebook video link extractor (SD/HD) - standalone, no database, no project dependencies.
 *
 * Works with any language/client: plain HTTP + JSON.
 *   GET  /api/v1.php?url=<facebook-url>
 *   POST /api/v1.php   (form field "url"  OR  JSON body {"url": "..."})
 *
 * Auth (any one):  X-API-Key: <key>  |  Authorization: Bearer <key>  |  X-RapidAPI-Proxy-Secret: <secret>
 * Config: environment variables or optional config.local.php in the project
 * root, next to this api/ folder (see config.example.php)
 */

declare(strict_types=1);

const API_VERSION = '1.1.0';

ini_set('display_errors', '0');
error_reporting(E_ALL);

// ------------------------------------------------------------
// Config (env var > config.local.php > default)
// ------------------------------------------------------------
function cfg(string $key, $default = null)
{
    static $file = null;
    if ($file === null) {
        $file = [];
        // config.local.php lives in the project root, next to the api/ folder.
        // The api/ folder itself is also checked, so uploading only that
        // folder (with the config inside it) keeps working too.
        foreach ([dirname(__DIR__) . '/config.local.php', __DIR__ . '/config.local.php'] as $p) {
            if (is_file($p)) {
                $file = (array) (require $p);
                break;
            }
        }
    }
    $env = getenv($key);
    if ($env !== false && $env !== '') {
        return $env;
    }
    return $file[$key] ?? $default;
}

// ------------------------------------------------------------
// Response helpers (one consistent JSON envelope for every client)
// ------------------------------------------------------------
function respond(int $status, array $payload): void
{
    http_response_code($status);
    $payload['meta'] = ['version' => API_VERSION, 'timestamp' => gmdate('c')];
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit();
}

function fail(int $status, string $code, string $message, array $extra = []): void
{
    respond($status, ['success' => false, 'error' => ['code' => $code, 'message' => $message] + $extra]);
}

set_exception_handler(function (Throwable $e) {
    fail(500, 'internal_error', 'Unexpected server error.');
});

// ------------------------------------------------------------
// Headers + CORS
// ------------------------------------------------------------
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$allowedOrigins = array_filter(array_map('trim', explode(',', (string) cfg('ALLOWED_ORIGINS', '*'))));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array('*', $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: *');
} elseif ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: X-API-Key, Authorization, X-RapidAPI-Proxy-Secret, Content-Type');
header('Access-Control-Max-Age: 86400');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit();
}
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    fail(405, 'method_not_allowed', 'Use GET or POST.');
}

// ------------------------------------------------------------
// Authentication
// If no key is configured the API runs in open mode (rate-limited).
// ------------------------------------------------------------
$validKeys = array_filter(array_map('trim', explode(',', (string) cfg('API_KEYS', ''))));
$rapidSecret = (string) cfg('RAPIDAPI_PROXY_SECRET', '');
$authRequired = !empty($validKeys) || $rapidSecret !== '';

$clientKey = trim($_SERVER['HTTP_X_API_KEY'] ?? '');
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($clientKey === '' && stripos($authHeader, 'Bearer ') === 0) {
    $clientKey = trim(substr($authHeader, 7));
}
$clientRapid = trim($_SERVER['HTTP_X_RAPIDAPI_PROXY_SECRET'] ?? '');

if ($authRequired) {
    $ok = false;
    if ($clientKey !== '') {
        foreach ($validKeys as $k) {
            if (hash_equals($k, $clientKey)) {
                $ok = true;
                break;
            }
        }
    }
    if (!$ok && $rapidSecret !== '' && $clientRapid !== '' && hash_equals($rapidSecret, $clientRapid)) {
        $ok = true;
    }
    if (!$ok) {
        fail(401, 'unauthorized', 'Missing or invalid API key.');
    }
}

// ------------------------------------------------------------
// Rate limiting (file based, per API key or IP)
// ------------------------------------------------------------
$limit = (int) cfg('RATE_LIMIT', 30);       // requests
$window = (int) cfg('RATE_WINDOW', 60);     // seconds
if ($limit > 0) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (cfg('TRUST_PROXY', '0') === '1' && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    [$allowed, $remaining, $reset] = rateLimit(($clientKey !== '' ? 'k:' . $clientKey : 'ip:' . $ip), $limit, $window);
    header("X-RateLimit-Limit: $limit");
    header("X-RateLimit-Remaining: $remaining");
    header("X-RateLimit-Reset: $reset");
    if (!$allowed) {
        header('Retry-After: ' . max(1, $reset - time()));
        fail(429, 'rate_limited', 'Too many requests. Try again later.');
    }
}

// ------------------------------------------------------------
// Input: query string, form field, or JSON body
// ------------------------------------------------------------
$fbUrl = '';
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (is_array($body)) {
        $fbUrl = trim((string) ($body['url'] ?? ''));
    }
}
if ($fbUrl === '') {
    $fbUrl = trim((string) ($_GET['url'] ?? $_POST['url'] ?? ''));
}

if ($fbUrl === '') {
    fail(400, 'missing_url', 'Missing required parameter: url');
}
if (strlen($fbUrl) > 2048 || !isValidFacebookUrl($fbUrl)) {
    fail(400, 'invalid_url', 'Invalid Facebook URL. Provide a valid facebook.com or fb.watch video URL.');
}

// ------------------------------------------------------------
// Extract
// ------------------------------------------------------------
$result = extractVideoInfo($fbUrl);

if ($result['success']) {
    respond(200, [
        'success' => true,
        'data' => [
            'video_id'  => $result['video_id'] ?? null,
            'title'     => $result['title'] ?? 'Facebook Video',
            'thumbnail' => $result['thumbnail'] ?? null,
            'method'    => $result['method'] ?? null,
            'links'     => $result['links'],
        ],
    ]);
}

fail(422, 'extraction_failed',
    'Could not extract video links. The video may be private, age-restricted, or Facebook blocked the request.',
    ['video_id' => $result['video_id'] ?? null]);

// ============================================================
// Functions
// ============================================================

function rateLimit(string $id, int $limit, int $window): array
{
    $dir = sys_get_temp_dir() . '/fb2mate_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $fh = @fopen($dir . '/' . hash('sha256', $id) . '.json', 'c+');
    if (!$fh) {
        return [true, $limit, time() + $window]; // fail open if storage unavailable
    }
    flock($fh, LOCK_EX);
    $d = json_decode((string) stream_get_contents($fh), true);
    $now = time();
    if (!is_array($d) || $now - ($d['start'] ?? 0) >= $window) {
        $d = ['start' => $now, 'count' => 0];
    }
    $d['count']++;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($d));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return [$d['count'] <= $limit, max(0, $limit - $d['count']), $d['start'] + $window];
}

function isValidFacebookUrl(string $url): bool
{
    return (bool) preg_match('/^https?:\/\/(www\.|m\.|web\.|mbasic\.)?(facebook\.com|fb\.watch)\/.+/i', $url);
}

function extractVideoInfo(string $url): array
{
    // Resolve fb.watch short links first
    if (stripos($url, 'fb.watch') !== false) {
        $resolved = resolveShortUrl($url);
        if ($resolved && isValidFacebookUrl($resolved)) {
            $url = $resolved;
        }
    }

    $videoId = extractVideoId($url);

    $attempts = [
        'fb_scrape'        => fn() => method_fbScrape($url),
        'fb_mobile_scrape' => fn() => method_fbMobileScrape($url),
        'mbasic'           => fn() => method_mbasic($url, $videoId),
    ];

    foreach ($attempts as $name => $fn) {
        $r = $fn();
        if (!empty($r['success']) && !empty($r['links'])) {
            $r['method'] = $name;
            $r['video_id'] = $videoId ?: null;
            return $r;
        }
    }

    return ['success' => false, 'video_id' => $videoId ?: null];
}

function method_fbScrape(string $url): array
{
    $html = curlFetch($url, [
        'user-agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        'accept-language: en-US,en;q=0.9',
        'sec-fetch-dest: document',
        'sec-fetch-mode: navigate',
        'sec-fetch-site: none',
        'upgrade-insecure-requests: 1',
    ]);
    return $html ? parseHtmlForLinks($html) : ['success' => false];
}

function method_fbMobileScrape(string $url): array
{
    $u = preg_replace('/^https?:\/\/(m\.|web\.|mbasic\.)?facebook\.com/i', 'https://www.facebook.com', $url);
    $html = curlFetch($u, [
        'user-agent: Mozilla/5.0 (Linux; Android 12; Pixel 6) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.6099.144 Mobile Safari/537.36',
        'accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'accept-language: en-US,en;q=0.9',
    ]);
    return $html ? parseHtmlForLinks($html) : ['success' => false];
}

function method_mbasic(string $url, string $videoId): array
{
    if ($videoId === '') {
        return ['success' => false];
    }
    $html = curlFetch("https://mbasic.facebook.com/video/video.php?v={$videoId}", [
        'user-agent: Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/114.0.0.0 Mobile Safari/537.36',
        'accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'accept-language: en-US,en;q=0.9',
    ]);
    if (!$html) {
        return ['success' => false];
    }
    $result = parseHtmlForLinks($html);
    if (empty($result['links']) && preg_match_all('/<video[^>]+src=["\']([^"\']+)["\']/i', $html, $m)) {
        foreach ($m[1] as $src) {
            $src = html_entity_decode($src);
            $result['links'][] = [
                'quality' => 'sd',
                'url'     => $src . (strpos($src, '?') !== false ? '&dl=1' : '?dl=1'),
                'label'   => 'Download SD',
            ];
        }
        $result['success'] = true;
        $result['title'] = $result['title'] ?? 'Facebook Video';
    }
    return $result;
}

function parseHtmlForLinks(string $html): array
{
    $title = extractTitle($html);
    $thumbnail = extractThumbnail($html);

    $patterns = [
        'hd' => [
            '/browser_native_hd_url":"([^"]+)"/',
            '/"hd_src_no_ratelimit":"([^"]+)"/',
            '/"hd_src":"([^"]+)"/',
            '/playable_url_quality_hd":"([^"]+)"/',
        ],
        'sd' => [
            '/browser_native_sd_url":"([^"]+)"/',
            '/"sd_src_no_ratelimit":"([^"]+)"/',
            '/"sd_src":"([^"]+)"/',
            '/"playable_url":"([^"]+)"/',
        ],
    ];

    $found = ['hd' => null, 'sd' => null];
    foreach ($patterns as $q => $list) {
        foreach ($list as $p) {
            if (preg_match($p, $html, $m)) {
                $found[$q] = cleanJsonString($m[1]);
                break;
            }
        }
    }

    $links = [];
    if ($found['hd'] && $found['hd'] !== $found['sd']) {
        $links[] = ['quality' => 'hd', 'url' => addDl($found['hd']), 'label' => 'Download HD'];
    }
    if ($found['sd']) {
        $links[] = ['quality' => 'sd', 'url' => addDl($found['sd']), 'label' => 'Download SD'];
    }

    return [
        'success'   => !empty($links),
        'title'     => $title,
        'thumbnail' => $thumbnail,
        'links'     => $links,
    ];
}

function addDl(string $u): string
{
    return $u . (strpos($u, '?') !== false ? '&dl=1' : '?dl=1');
}

function curlFetch(string $url, array $headers = [], int $timeout = 15): ?string
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_ENCODING       => '',
    ]);
    $data = curl_exec($ch);
    $err = curl_errno($ch);
    curl_close($ch);
    return ($err || !$data) ? null : (string) $data;
}

function resolveShortUrl(string $url): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER  => true,
        CURLOPT_FOLLOWLOCATION  => true,
        CURLOPT_MAXREDIRS       => 5,
        CURLOPT_NOBODY          => true,
        CURLOPT_SSL_VERIFYPEER  => true,
        CURLOPT_TIMEOUT         => 10,
        CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    curl_exec($ch);
    $final = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return $final ?: null;
}

function extractVideoId(string $url): string
{
    foreach (['/\/videos\/(\d+)/', '/\/video\/(\d+)/', '/\/reel\/(\d+)/', '/[?&]v=(\d+)/', '/\/(\d{10,})/'] as $p) {
        if (preg_match($p, $url, $m)) {
            return $m[1];
        }
    }
    return '';
}

function extractTitle(string $html): string
{
    if (preg_match('/<title[^>]*>(.*?)<\/title>/si', $html, $m)) {
        $t = html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8');
        $t = preg_replace('/\s+/', ' ', trim($t));
        $t = preg_replace('/\s*[\|–\-]\s*Facebook\s*$/i', '', $t);
        return $t ?: 'Facebook Video';
    }
    return 'Facebook Video';
}

function extractThumbnail(string $html): ?string
{
    $patterns = [
        '/"preferred_thumbnail":\{"image":\{"uri":"([^"]+)"/',
        '/"preview_image":\{"uri":"([^"]+)"/',
        '/"thumbnailUrl":"([^"]+)"/',
        '/"thumbnail_url":"([^"]+)"/',
        '/"video_thumbnail":\{"uri":"([^"]+)"/',
        '/"image":\{"uri":"([^"]+)"/',
        '/property="og:image"\s+content="([^"]+)"/',
        '/content="([^"]+)"\s+property="og:image"/',
    ];
    foreach ($patterns as $p) {
        if (preg_match($p, $html, $m)) {
            return html_entity_decode(cleanJsonString($m[1]), ENT_QUOTES, 'UTF-8');
        }
    }
    return null;
}

function cleanJsonString(string $str): string
{
    $decoded = json_decode('"' . $str . '"');
    return is_string($decoded) ? $decoded : $str;
}
