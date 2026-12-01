<?php
/**
 * URL relatif terhadap folder aplikasi, supaya jalan baik di
 * http://localhost:8000/ maupun http://localhost/nogopatmolo-erp/.
 * $baseUrl didefinisikan di config/db.php (default '/').
 */
function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

/** URL absolut (untuk header Location). */
function abs_url(string $path = ''): string
{
    return url($path);
}
