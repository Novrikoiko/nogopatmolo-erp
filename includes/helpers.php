<?php
// Bootstrap: session, koneksi, dan helper yang dipakai semua halaman.

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const APP_NAME = 'Nogopatmolo ERP';

/** Escape HTML. Wajib untuk setiap nilai dari DB/user yang dicetak. */
function e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function rupiah($n): string
{
    $n = (float)$n;
    // Tampilkan sen hanya bila nilainya memang desimal, jangan dibulatkan diam-diam.
    $desimal = abs($n - round($n)) > 0.000001 ? 2 : 0;
    return 'Rp ' . number_format($n, $desimal, ',', '.');
}

function tanggal(?string $d): string
{
    if (!$d) return '-';
    $t = strtotime($d);
    return $t ? date('d M Y', $t) : '-';
}

/** Redirect lalu berhenti. */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Path skrip ini tanpa query string, untuk redirect ke diri sendiri. */
function self_url(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
}

/** Ambil nilai POST/GET sebagai string, sudah di-trim. */
function input(string $key, ?string $default = null): ?string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function input_int(string $key, ?int $default = null): ?int
{
    $v = input($key);
    return ($v === null || $v === '') ? $default : (int)$v;
}

function input_num(string $key, float $default = 0): float
{
    $v = input($key);
    if ($v === null || $v === '') return $default;
    $v = preg_replace('/\s+/', '', $v);
    $koma = strrpos($v, ',');
    $titik = strrpos($v, '.');
    if ($koma !== false && $titik !== false) {
        // Kedua pemisah muncul: yang paling belakang adalah pemisah desimal.
        $desimal = $koma > $titik ? ',' : '.';
        $ribuan = $desimal === ',' ? '.' : ',';
        $v = str_replace([$ribuan, $desimal], ['', '.'], $v);
    } else {
        $v = str_replace(',', '.', $v);
    }
    return is_numeric($v) ? (float)$v : $default;
}

/** Nomor telepon: 8-15 digit, boleh diawali + dan memakai spasi, -, atau tanda kurung. */
function telepon_valid(string $v): bool
{
    $digit = preg_replace('/\D+/', '', $v);
    return preg_match('/^(?:\+?[0-9]|\([0-9])[0-9 ()\-]*$/', $v) === 1
        && strlen($digit) >= 8 && strlen($digit) <= 15;
}

// ---------------------------------------------------------------- flash
function flash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['msg' => $msg, 'type' => $type];
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ----------------------------------------------------------------- csrf
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/** Hentikan request bila token CSRF tidak cocok. */
function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)$sent)) {
        http_response_code(419);
        exit('Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }
}

/** Hanya izinkan POST untuk aksi yang mengubah data. */
function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        exit('Metode tidak diizinkan.');
    }
}

/** Badge warna untuk status (dipakai di banyak halaman). */
function badge_status(?string $s): string
{
    $map = [
        'Berjalan' => 'accent', 'Diminta' => '', 'Selesai' => 'good', 'Ditagih' => 'good',
        'Lunas' => 'good', 'Sebagian' => 'warn', 'Belum Bayar' => 'bad',
        'Draft' => 'warn', 'Final' => 'good',
        'Menunggu' => 'warn', 'Disetujui' => 'good', 'Ditolak' => 'bad',
        'Diajukan' => 'warn', 'Dipesan' => 'accent', 'Diterima' => 'good', 'Dibatalkan' => 'bad',
    ];
    $tone = $map[$s] ?? '';
    return '<span class="badge ' . ($tone ? "badge--$tone" : '') . '">' . e($s) . '</span>';
}

/** Opsi <select> dari query: [id => label]. */
function options_from(string $sql, string $valueCol, string $labelCol, string $blank = '— pilih —'): array
{
    $out = ['' => $blank];
    foreach (db()->query($sql) as $r) {
        $out[$r[$valueCol]] = $r[$labelCol];
    }
    return $out;
}
