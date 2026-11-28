<?php
declare(strict_types=1);

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigin = 'https://santrix.xo.je';
if ($origin === $allowedOrigin) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Vary: Origin');
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, OPTIONS');
    header('Access-Control-Allow-Headers: Accept, Content-Type');
    http_response_code(204);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$file = dirname(__DIR__) . '/data/status.json';
$raw = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
$data = is_string($raw) ? json_decode($raw, true) : null;
if (!is_array($data)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Release feed is not configured']);
    exit;
}

unset($data['maintenance']); // ignore legacy status records
$data['update'] = is_array($data['update'] ?? null)
    ? $data['update']
    : ['enabled' => false, 'versionName' => '', 'versionCode' => 0, 'message' => '', 'downloadUrl' => '', 'downloadArm64' => '', 'downloadArm32' => ''];
$data['changelog'] = is_array($data['changelog'] ?? null)
    ? $data['changelog']
    : ['md' => '', 'updatedAt' => 0];

$siteRoot = realpath(dirname(__DIR__));
$hostHeader = strtolower((string) ($_SERVER['HTTP_HOST'] ?? 'santrix.xo.je'));
$siteHost = strtolower((string) parse_url('https://' . preg_replace('/:\\d+$/', '', $hostHeader), PHP_URL_HOST));
$cleanApkUrl = static function ($value) use ($siteRoot, $siteHost): string {
    $url = trim((string) $value);
    if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) return '';
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return '';
    $path = (string) ($parts['path'] ?? '');
    if (!preg_match('/\\.apk$/i', $path)) return '';

    // For a same-host URL, do not advertise a local file that is not actually present.
    $urlHost = strtolower((string) ($parts['host'] ?? ''));
    if ($urlHost === $siteHost) {
        if (!is_string($siteRoot) || $siteRoot === '') return '';
        $relative = ltrim(rawurldecode($path), '/');
        $localFile = realpath($siteRoot . DIRECTORY_SEPARATOR . $relative);
        $prefix = rtrim($siteRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!is_string($localFile) || substr($localFile, 0, strlen($prefix)) !== $prefix || !is_file($localFile)) return '';
    }
    return $url;
};

foreach (['downloadUrl', 'downloadArm64', 'downloadArm32'] as $field) {
    $data['update'][$field] = $cleanApkUrl($data['update'][$field] ?? '');
}
if (!empty($data['update']['enabled']) && $data['update']['downloadUrl'] === '') {
    $data['update']['enabled'] = false;
}
unset($data['update']['earlyAccessUrl']);
$data['ok'] = true;
$data['serverTime'] = (int) round(microtime(true) * 1000);
$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
if (!is_string($json)) {
    http_response_code(500);
    echo '{"ok":false,"error":"Could not encode release feed"}';
    exit;
}
echo $json;
