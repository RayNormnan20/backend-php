<?php

require_once __DIR__ . '/../vendor/autoload.php';

use App\Core\App;
use Dotenv\Dotenv;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

function apiLog($level, $message, $context = [])
{
    $timestamp = date('Y-m-d H:i:s');
    $ctx = '';
    if (!empty($context)) {
        $ctx = ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    file_put_contents('php://stderr', "[$timestamp] [$level] $message$ctx" . PHP_EOL);
}

function readBearerToken()
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['Authorization'] ?? '';
    if (!is_string($authHeader)) return null;
    if (!preg_match('/Bearer\s+(\S+)/i', $authHeader, $matches)) return null;
    return $matches[1] ?? null;
}

function decodeJwtUser()
{
    $token = readBearerToken();
    if (!$token) return null;

    $secret = $_ENV['JWT_SECRET'] ?? 'secret_key_change_me';
    try {
        $decoded = JWT::decode($token, new Key($secret, 'HS256'));
        $arr = (array) $decoded;
        return [
            'id' => $arr['id'] ?? null,
            'role' => $arr['role'] ?? null,
        ];
    } catch (\Throwable $e) {
        return null;
    }
}

function parseMultipartFormDataForPut()
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method !== 'PUT') return;

    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
    if (!is_string($contentType) || stripos($contentType, 'multipart/form-data') === false) return;

    if (!preg_match('/boundary=(.*)$/i', $contentType, $matches)) return;
    $boundary = trim($matches[1], '"');
    if ($boundary === '') return;

    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return;

    $parts = preg_split("/-+$boundary/", $raw);
    if (!is_array($parts)) return;

    foreach ($parts as $part) {
        $part = ltrim($part, "\r\n");
        $part = rtrim($part, "\r\n");
        if ($part === '' || $part === '--') continue;

        $segments = preg_split("/\r\n\r\n/", $part, 2);
        if (!is_array($segments) || count($segments) !== 2) continue;

        [$rawHeaders, $body] = $segments;
        $headers = preg_split("/\r\n/", $rawHeaders);
        if (!is_array($headers)) continue;

        $disposition = '';
        $contentTypeHeader = '';
        foreach ($headers as $headerLine) {
            if (stripos($headerLine, 'Content-Disposition:') === 0) {
                $disposition = trim(substr($headerLine, strlen('Content-Disposition:')));
            } elseif (stripos($headerLine, 'Content-Type:') === 0) {
                $contentTypeHeader = trim(substr($headerLine, strlen('Content-Type:')));
            }
        }

        if ($disposition === '' || !preg_match('/name="([^"]+)"/', $disposition, $nameMatch)) continue;
        $fieldName = $nameMatch[1];

        $body = preg_replace("/\r\n$/", '', $body);

        if (preg_match('/filename="([^"]*)"/', $disposition, $fileMatch)) {
            $filename = $fileMatch[1];
            if ($filename === '') continue;

            $tmp = tempnam(sys_get_temp_dir(), 'putupload_');
            if ($tmp === false) continue;
            file_put_contents($tmp, $body);

            $_FILES[$fieldName] = [
                'name' => $filename,
                'type' => $contentTypeHeader ?: 'application/octet-stream',
                'tmp_name' => $tmp,
                'error' => 0,
                'size' => filesize($tmp),
            ];
        } else {
            $_POST[$fieldName] = $body;
        }
    }
}

$requestId = bin2hex(random_bytes(4));
$startedAt = microtime(true);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$user = decodeJwtUser();
$_SERVER['REQUEST_ID'] = $requestId;

set_exception_handler(function ($e) use ($requestId, $startedAt, $path, $user) {
    $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
    apiLog('ERROR', 'Unhandled exception', [
        'requestId' => $requestId,
        'method' => $_SERVER['REQUEST_METHOD'] ?? null,
        'path' => $path,
        'status' => 500,
        'ms' => $durationMs,
        'userId' => $user['id'] ?? null,
        'role' => $user['role'] ?? null,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);

    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');

    $debug = !empty($_ENV['APP_DEBUG']) && $_ENV['APP_DEBUG'] !== '0';
    $payload = ['message' => 'Error interno del servidor', 'requestId' => $requestId];
    if ($debug) {
        $payload['error'] = $e->getMessage();
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
});

set_error_handler(function ($severity, $message, $file, $line) use ($requestId) {
    apiLog('WARN', 'PHP error', [
        'requestId' => $requestId,
        'severity' => $severity,
        'message' => $message,
        'file' => $file,
        'line' => $line,
    ]);
    return false;
});

register_shutdown_function(function () use ($requestId, $startedAt, $path, $user) {
    $err = error_get_last();
    $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
    $status = http_response_code();

    if ($err && in_array($err['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        apiLog('ERROR', 'Fatal error', [
            'requestId' => $requestId,
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'path' => $path,
            'status' => 500,
            'ms' => $durationMs,
            'userId' => $user['id'] ?? null,
            'role' => $user['role'] ?? null,
            'error' => $err['message'] ?? null,
            'file' => $err['file'] ?? null,
            'line' => $err['line'] ?? null,
        ]);
        return;
    }

    apiLog('INFO', 'Request', [
        'requestId' => $requestId,
        'method' => $_SERVER['REQUEST_METHOD'] ?? null,
        'path' => $path,
        'status' => $status,
        'ms' => $durationMs,
        'userId' => $user['id'] ?? null,
        'role' => $user['role'] ?? null,
    ]);
});

parseMultipartFormDataForPut();

// Handle CORS
if (isset($_SERVER['HTTP_ORIGIN'])) {
    // Decide if the origin in $_SERVER['HTTP_ORIGIN'] is one
    // you want to allow, and if so:
    header("Access-Control-Allow-Origin: {$_SERVER['HTTP_ORIGIN']}");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Max-Age: 86400');    // cache for 1 day
}

// Access-Control headers are received during OPTIONS requests
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {

    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_METHOD']))
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");

    if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']))
        header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");

    exit(0);
}

// Run the application
$app = new App();
$app->run();
