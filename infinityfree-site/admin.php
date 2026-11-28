<?php
declare(strict_types=1);

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(503);
    echo 'Panel belum dikonfigurasi. Ikuti README-INFINITYFREE.md dan buat config.php terlebih dahulu.';
    exit;
}
$config = require $configPath;
if (!is_array($config) || empty($config['password_hash'])) {
    http_response_code(503);
    echo 'Konfigurasi admin tidak valid.';
    exit;
}
session_name('santrix_admin');
ini_set('session.use_strict_mode', '1');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

$dataFile = __DIR__ . '/data/status.json';
$stored = is_file($dataFile) ? json_decode((string) file_get_contents($dataFile), true) : null;
$data = is_array($stored) ? $stored : [];
$data += ['update' => ['enabled' => false, 'versionName' => '', 'versionCode' => 0, 'message' => '', 'downloadUrl' => '', 'downloadArm64' => '', 'downloadArm32' => ''], 'changelog' => ['md' => '', 'updatedAt' => 0]];
unset($data['maintenance'], $data['update']['earlyAccessUrl']); // legacy settings are deliberately discarded
$data['update'] += ['enabled' => false, 'versionName' => '', 'versionCode' => 0, 'message' => '', 'downloadUrl' => '', 'downloadArm64' => '', 'downloadArm32' => ''];
$data['changelog'] += ['md' => '', 'updatedAt' => 0];
$error = '';
$notice = '';
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];
$h = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$validApk = static function (string $url): bool {
    if ($url === '') return true;
    if (filter_var($url, FILTER_VALIDATE_URL) === false) return false;
    $parts = parse_url($url);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || !preg_match('/\\.apk$/i', (string) ($parts['path'] ?? ''))) return false;
    $requestHost = strtolower((string) parse_url('https://' . preg_replace('/:\\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')), PHP_URL_HOST));
    if (strtolower((string) ($parts['host'] ?? '')) !== $requestHost) return true;
    $siteRoot = realpath(__DIR__);
    if (!is_string($siteRoot) || $siteRoot === '') return false;
    $localFile = realpath($siteRoot . DIRECTORY_SEPARATOR . ltrim(rawurldecode((string) $parts['path']), '/'));
    $prefix = rtrim($siteRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    return is_string($localFile) && substr($localFile, 0, strlen($prefix)) === $prefix && is_file($localFile);
};

$rateLimitFile = __DIR__ . '/data/.admin-login-attempts.json';
$rateLimitKey = hash('sha256', (string) $config['password_hash'] . '|' . (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
$loginRate = static function (string $mode) use ($rateLimitFile, $rateLimitKey): array {
    $now = time();
    $window = 900;
    $maxAttempts = 5;
    $handle = @fopen($rateLimitFile, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) fclose($handle);
        return ['ok' => false, 'allowed' => false, 'retry' => $window];
    }
    $decoded = json_decode((string) stream_get_contents($handle), true);
    $records = is_array($decoded) ? $decoded : [];
    foreach ($records as $key => $times) {
        $times = is_array($times) ? array_values(array_filter($times, static fn($t): bool => is_int($t) && $t > $now - $window && $t <= $now)) : [];
        if ($times === []) unset($records[$key]);
        else $records[$key] = $times;
    }
    $attempts = $records[$rateLimitKey] ?? [];
    if ($mode === 'clear') {
        unset($records[$rateLimitKey]);
        $attempts = [];
    } elseif ($mode === 'fail') {
        $attempts[] = $now;
        $records[$rateLimitKey] = $attempts;
    }
    if (count($records) > 1000) {
        uasort($records, static fn($a, $b): int => max($b) <=> max($a));
        $records = array_slice($records, 0, 1000, true);
    }
    $json = json_encode($records, JSON_INVALID_UTF8_SUBSTITUTE);
    rewind($handle);
    $written = $json !== false && ftruncate($handle, 0) && fwrite($handle, $json) !== false && fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    $retry = $attempts ? max(0, $window - ($now - min($attempts))) : 0;
    return ['ok' => $written, 'allowed' => count($attempts) < $maxAttempts, 'retry' => $retry];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sentCsrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($csrf, $sentCsrf)) {
        http_response_code(403);
        $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman dan coba lagi.';
    } elseif (isset($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php');
        exit;
    } elseif (empty($_SESSION['authenticated'])) {
        $gate = $loginRate('check');
        if (!$gate['ok']) {
            http_response_code(503);
            $error = 'Perlindungan login tidak tersedia. Coba lagi setelah beberapa saat.';
        } elseif (!$gate['allowed']) {
            http_response_code(429);
            $error = 'Terlalu banyak percobaan login. Tunggu 15 menit sebelum mencoba lagi.';
        } else {
            $password = (string) ($_POST['password'] ?? '');
            if (password_verify($password, (string) $config['password_hash'])) {
                $loginRate('clear');
                session_regenerate_id(true);
                $_SESSION['authenticated'] = true;
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                header('Location: admin.php');
                exit;
            }
            $loginRate('fail');
            http_response_code(401);
            usleep(350000);
            $error = 'Password admin tidak cocok.';
        }
    } else {
        $versionName = trim((string) ($_POST['versionName'] ?? ''));
        $versionCode = filter_var($_POST['versionCode'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2000000000]]);
        $downloadUrl = trim((string) ($_POST['downloadUrl'] ?? ''));
        $arm64 = trim((string) ($_POST['downloadArm64'] ?? ''));
        $arm32 = trim((string) ($_POST['downloadArm32'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));
        $changelog = trim((string) ($_POST['changelog'] ?? ''));
        if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z.+_-]{0,29}$/', $versionName) || $versionCode === false) {
            $error = 'Isi nama versi yang valid (contoh 1.0.9) dan version code positif.';
        } elseif (!$validApk($downloadUrl) || !$validApk($arm64) || !$validApk($arm32) || (isset($_POST['updateEnabled']) && $downloadUrl === '')) {
            $error = 'Link APK harus berupa URL HTTPS langsung yang berakhiran .apk. Isi link APK utama sebelum mengaktifkan update.';
        } elseif (strlen($message) > 3000 || strlen($changelog) > 60000) {
            $error = 'Teks terlalu panjang. Periksa batas panjang isian.';
        } else {
            unset($data['maintenance']);
            $data['update'] = ['enabled' => isset($_POST['updateEnabled']), 'versionName' => $versionName, 'versionCode' => (int) $versionCode, 'message' => $message, 'downloadUrl' => $downloadUrl, 'downloadArm64' => $arm64, 'downloadArm32' => $arm32];
            $data['changelog'] = ['md' => $changelog, 'updatedAt' => (int) round(microtime(true) * 1000)];
            $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($encoded === false || file_put_contents($dataFile, $encoded . "\n", LOCK_EX) === false) {
                $error = 'Gagal menulis data rilis. Pastikan folder data dapat ditulis oleh PHP.';
            } else {
                $notice = 'Arsip lokal tersimpan; perubahan publik harus dikelola melalui Owner Vercel.';
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $csrf = $_SESSION['csrf'];
            }
        }
    }
}
$authenticated = !empty($_SESSION['authenticated']);
?><!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#090909"><title>Santrix · Kontrol rilis</title>
<style>
:root{color-scheme:dark;--bg:#090909;--panel:#121212;--line:#2a2a2a;--text:#f6f6f6;--muted:#9a9a9a;--white:#fff;--radius:24px}*{box-sizing:border-box}body{margin:0;background:radial-gradient(800px 450px at 0 0,#1b1b1b,transparent 65%),var(--bg);color:var(--text);font:15px/1.55 system-ui,-apple-system,'Segoe UI',sans-serif}.wrap{width:min(850px,calc(100% - 28px));margin:34px auto}.top{display:flex;align-items:center;gap:12px;margin-bottom:22px}.mark{display:grid;place-items:center;width:42px;height:42px;border-radius:15px;background:#f6f6f6;color:#111;font-weight:900;font-size:21px}.top b{font-size:16px;letter-spacing:-.04em}.top span{display:block;color:var(--muted);font-size:11px}.card{border:1px solid var(--line);border-radius:var(--radius);padding:clamp(18px,4vw,30px);background:linear-gradient(145deg,#151515,#0e0e0e);box-shadow:0 28px 80px #0008}.card h1{margin:0;font-size:clamp(25px,5vw,36px);line-height:1.1;letter-spacing:-.06em}.card>p{margin:8px 0 22px;color:var(--muted);font-size:13px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.field{display:grid;gap:6px}.wide{grid-column:1/-1}label{color:#bcbcbc;font-size:11px;font-weight:750}.field input,.field textarea{width:100%;border:1px solid #333;border-radius:15px;background:#0a0a0a;padding:12px 13px;color:#fff;font:inherit}.field textarea{min-height:115px;resize:vertical}.field textarea.large{min-height:230px}.checks{display:flex;flex-wrap:wrap;gap:10px}.check{display:flex;align-items:center;gap:8px;padding:12px 14px;border:1px solid #333;border-radius:15px;background:#101010;color:#ddd;font-size:12px;font-weight:700}.check input{accent-color:white}.actions{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-top:17px}.button{border:0;border-radius:999px;padding:12px 18px;background:#f5f5f5;color:#080808;font-weight:850;cursor:pointer}.button:hover{background:#ddd}.button.secondary{border:1px solid #333;background:#131313;color:white}.notice,.error{margin:0 0 14px;padding:12px 14px;border-radius:14px;font-size:12px}.notice{border:1px solid #404040;background:#1a1a1a;color:#eee}.error{border:1px solid #653737;background:#281414;color:#ffbaba}.hint{color:#8c8c8c;font-size:11px}.section-title{margin:23px 0 10px;font-size:14px;letter-spacing:-.02em}.login{max-width:440px;margin:10vh auto}.footer{margin-top:15px;color:#777;font-size:10px;text-align:center}@media(max-width:580px){.wrap{margin:20px auto}.grid{grid-template-columns:1fr}.wide{grid-column:auto}.actions{align-items:stretch;flex-direction:column}.actions .button{width:100%}}
</style></head><body><main class="wrap"><div class="top"><div class="mark">S</div><div><b>Santrix · Kontrol rilis</b><span>Arsip admin lokal · feed publik Vercel</span></div><div style="flex:1"></div><a href="/" style="color:#aaa;font-size:11px">Buka website ↗</a></div>
<?php if (!$authenticated): ?>
<section class="card login"><h1>Masuk ke panel.</h1><p>Panel ini hanya untuk developer. Password disimpan sebagai hash di file konfigurasi server.</p><?php if ($error !== ''): ?><div class="error"><?= $h($error) ?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><div class="field"><label for="password">PASSWORD ADMIN</label><input id="password" name="password" type="password" autocomplete="current-password" required autofocus></div><div class="actions"><span class="hint">Gunakan HTTPS saat deployment.</span><button class="button" type="submit">Masuk <span aria-hidden="true">→</span></button></div></form></section>
<?php else: ?>
<section class="card"><h1>Kelola rilis Santrix.</h1><p>Panel lokal ini tidak menjadi sumber publik. Update, changelog, dan berita yang dibaca aplikasi/situs dikelola melalui backend Owner Vercel.</p><?php if ($error !== ''): ?><div class="error"><?= $h($error) ?></div><?php endif; ?><?php if ($notice !== ''): ?><div class="notice"><?= $h($notice) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
<div class="checks"><label class="check"><input type="checkbox" name="updateEnabled" <?= !empty($data['update']['enabled']) ? 'checked' : '' ?>> Aktifkan notifikasi update di aplikasi</label></div>
<h2 class="section-title">Versi dan APK</h2><div class="grid">
<div class="field"><label for="versionName">NAMA VERSI</label><input id="versionName" name="versionName" maxlength="30" value="<?= $h($data['update']['versionName']) ?>" placeholder="1.0.9" required></div>
<div class="field"><label for="versionCode">VERSION CODE</label><input id="versionCode" name="versionCode" type="number" min="1" max="2000000000" value="<?= $h($data['update']['versionCode']) ?>" required></div>
<div class="field wide"><label for="message">RINGKASAN PEMBARUAN</label><textarea id="message" name="message" maxlength="3000" placeholder="Ringkasan yang tampil di dialog update"><?= $h($data['update']['message']) ?></textarea></div>
<div class="field wide"><label for="downloadUrl">LINK APK UTAMA (DIPAKAI APLIKASI)</label><input id="downloadUrl" name="downloadUrl" type="url" value="<?= $h($data['update']['downloadUrl']) ?>" placeholder="https://santrix.xo.je/app.apk"></div>
<div class="field"><label for="downloadArm64">APK ARM 64-BIT</label><input id="downloadArm64" name="downloadArm64" type="url" value="<?= $h($data['update']['downloadArm64']) ?>" placeholder="https://..."></div>
<div class="field"><label for="downloadArm32">APK ARM 32-BIT</label><input id="downloadArm32" name="downloadArm32" type="url" value="<?= $h($data['update']['downloadArm32']) ?>" placeholder="https://..."></div>
</div>
<h2 class="section-title">Changelog</h2><div class="grid">
<div class="field wide"><label for="changelog">CHANGELOG (MARKDOWN)</label><textarea class="large" id="changelog" name="changelog" maxlength="60000" placeholder="## v1.0.9&#10;- Perubahan baru"><?= $h($data['changelog']['md']) ?></textarea><span class="hint">Format yang didukung: judul dengan #, daftar dengan -, teks tebal, dan paragraf.</span></div>
</div><div class="actions"><span class="hint">Pastikan APK sudah diunggah ke hosting atau GitHub Release sebelum menyimpan URL.</span><button class="button" type="submit">Simpan perubahan <span aria-hidden="true">→</span></button></div></form>
<form method="post" style="margin-top:14px"><input type="hidden" name="csrf" value="<?= $h($csrf) ?>"><button class="button secondary" type="submit" name="logout" value="1">Keluar dari panel</button></form>
</section>
<?php endif; ?><div class="footer">Santrix Music · Panel privat · Endpoint status: <a href="/api/status.php" style="color:#aaa">/api/status.php</a></div></main></body></html>
