<?php

declare(strict_types=1);

/**
 * Entry point HTTP MCP Server (Streamable HTTP).
 *
 * Jalankan lokal dari folder mcp-server (file ini juga dipakai sebagai router script,
 * supaya path /.well-known/oauth-protected-resource ikut sampai ke sini):
 *   php -S 127.0.0.1:8100 -t public public/index.php
 */

use App\McpApplication;
use App\Support\Config;
use App\Support\FileLogger;
use Http\Discovery\Psr17Factory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;

$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';

// Zona waktu proyek (sama dengan APP_TIMEZONE di Laravel), dipakai untuk timestamp log
date_default_timezone_set('Asia/Jakarta');

$logger = new FileLogger($root.'/storage/logs/mcp.log');

try {
    $config = Config::fromEnvFile($root.'/.env');
} catch (InvalidArgumentException $e) {
    // Detail konfigurasi hanya ke log, klien menerima pesan umum
    $logger->critical('Konfigurasi MCP Server tidak valid.', ['reason' => $e->getMessage()]);
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['message' => 'Konfigurasi MCP Server tidak valid.']);

    return;
}

// PSR-17 factory dari php-http/discovery (memakai nyholm/psr7 yang terpasang)
$request = (new Psr17Factory())->createServerRequestFromGlobals();

$app = new McpApplication($config, $root.'/storage', $logger);

(new SapiEmitter())->emit($app->handle($request));
