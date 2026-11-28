<?php
declare(strict_types=1);
header('Content-Type: text/markdown; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit;
}
$file = dirname(__DIR__) . '/data/status.json';
$data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
if (!is_array($data)) {
    http_response_code(503);
    echo "Catatan rilis belum tersedia.\n";
    exit;
}
echo (string) ($data['changelog']['md'] ?? '');
