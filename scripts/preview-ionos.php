<?php
declare(strict_types=1);

// Route an isolated export through the PHP development server on loopback.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (PHP_SAPI !== 'cli-server' || !is_string($path)
    || !preg_match('#\A/(antony-verify-[a-f0-9]{8})(?:/(.*))?\z#', $path, $parts)) {
    http_response_code(404);
    return true;
}
$route = trim(rawurldecode($parts[2] ?? ''), '/');
if (str_contains($route, '\\') || preg_match('#(?:\A|/)(?:\.|_app(?:/|\z))#', $route)) {
    http_response_code(403);
    return true;
}
if ($route === '' || preg_match('#\A(?:journal|admin|media|account)(?:/|\z)#', $route)) {
    require dirname(__DIR__) . '/dist/' . $parts[1] . '/index.php';
    return true;
}
return false;
