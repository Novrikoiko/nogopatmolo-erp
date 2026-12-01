<?php
// Autentikasi + otorisasi berbasis role.

/** Pengguna yang sedang login, atau null. */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function user_role(): ?string
{
    return current_user()['role'] ?? null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

/** Coba login. Mengembalikan pesan error, atau null bila berhasil. */
function attempt_login(string $username, string $password): ?string
{
    $st = db()->prepare(
        'SELECT p.id_pengguna, p.username, p.password_hash, p.role, p.id_staf, s.nama, s.jabatan
           FROM pengguna p JOIN staf s ON s.id_staf = p.id_staf
          WHERE p.username = ? AND p.aktif = true'
    );
    $st->execute([$username]);
    $row = $st->fetch();

    if (!$row || !password_verify($password, $row['password_hash'])) {
        return 'Username atau password salah.';
    }

    unset($row['password_hash']);
    session_regenerate_id(true);
    $_SESSION['user'] = $row;
    return null;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Halaman ini hanya untuk pengguna yang sudah login. */
function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
        redirect(url('login.php'));
    }
}

/** Halaman ini hanya untuk role tertentu. Manajer selalu boleh. */
function require_role(string ...$roles): void
{
    require_login();
    $role = user_role();
    if ($role !== 'manajer' && !in_array($role, $roles, true)) {
        abort_page(
            403,
            'Akses ditolak',
            'Peran Anda (' . $role . ') tidak berwenang membuka halaman ini.'
        );
    }
}

function can(string ...$roles): bool
{
    $role = user_role();
    return $role === 'manajer' || in_array($role, $roles, true);
}
