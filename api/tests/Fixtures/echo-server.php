<?php

declare(strict_types=1);

/*
 * Local echo server for replay tests and the M5 demo:
 *   php -S 127.0.0.1:9000 tests/Fixtures/echo-server.php
 * Echoes the request as JSON. /redirect answers 302 to the cloud metadata address,
 * /slow sleeps 3 s. Every hit is appended to $ECHO_LOG when that variable is set.
 */
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$log = getenv('ECHO_LOG');

if (is_string($log) && $log !== '') {
    file_put_contents($log, $path."\n", FILE_APPEND);
}

if ($path === '/redirect') {
    header('Location: http://169.254.169.254/latest/meta-data/', true, 302);

    return;
}

if ($path === '/slow') {
    sleep(3);
}

$headers = function_exists('getallheaders') ? getallheaders() : [];

header('Content-Type: application/json');
header('X-Echo: hookscope');

echo json_encode([
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'path' => $path,
    'query' => $_SERVER['QUERY_STRING'] ?? '',
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
