<?php

// Router script for PHP's built-in web server, used by SafeHttpFetcherTest.

$page = '<!doctype html><html lang="he" dir="rtl"><head><title>מרפאת שיניים בחיפה</title></head><body><h1>מרפאה</h1></body></html>';
header('Content-Type: text/html; charset=utf-8');

// Audits always start at "/", so sites that answer with an error are selected by host name.
$status = ['forbidden.example.com' => 403, 'error.example.com' => 500][strtok($_SERVER['HTTP_HOST'] ?? '', ':')] ?? null;
if ($status !== null) {
    http_response_code($status);
    echo 'Error';

    return;
}

switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    case '/':
    case '/landing':
        echo $page;
        break;
    case '/redirect':
        header('Location: /landing', true, 301);
        echo 'Moved';
        break;
    case '/gzip':
        header('Content-Encoding: gzip');
        echo gzencode($page);
        break;
    case '/large':
        echo str_repeat('a', 3_000_000);
        break;
    case '/bomb':
        header('Content-Encoding: gzip');
        echo gzencode(str_repeat('a', 20_000_000));
        break;
    default:
        http_response_code(404);
}
