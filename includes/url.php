<?php
function url(string $path = ''): string
{
    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}

function abs_url(string $path = ''): string
{
    return url($path);
}
