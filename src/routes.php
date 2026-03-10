<?php

use App\Controllers\AuthController;
use App\Controllers\ProductController;
use App\Controllers\CategoryController;
use App\Controllers\BrandController;
use App\Controllers\OrderController;
use App\Controllers\FavoriteController;

use App\Controllers\UserController;
use App\Controllers\RoleController;
use App\Controllers\PermissionController;
use App\Controllers\SettingController;
use App\Controllers\PaymentMethodController;
use App\Controllers\TestimonialController;
use App\Controllers\ContactController;
use App\Controllers\EmailLogController;
use App\Core\Database;

// Root Route
$router->get('/', function() {
    header('Content-Type: application/json');
    echo json_encode(['message' => 'Backend PHP is running!', 'status' => 'online']);
});

$router->get('db/health', function () {
    header('Content-Type: application/json; charset=utf-8');

    $availableDrivers = \PDO::getAvailableDrivers();
    $supabaseEnabled = isset($_ENV['SUPABASE_ENABLED']) ? (string) $_ENV['SUPABASE_ENABLED'] : null;
    $databaseUrl = $_ENV['SUPABASE_DATABASE_URL'] ?? ($_ENV['DATABASE_URL'] ?? null);

    $target = [];
    if (is_string($databaseUrl) && trim($databaseUrl) !== '') {
        $parts = parse_url($databaseUrl);
        if (is_array($parts)) {
            $target = [
                'host' => $parts['host'] ?? null,
                'port' => $parts['port'] ?? null,
                'db' => isset($parts['path']) ? ltrim((string) $parts['path'], '/') : null,
            ];
        }
    } else {
        $target = [
            'host' => $_ENV['DB_HOST'] ?? null,
            'port' => $_ENV['DB_PORT'] ?? null,
            'db' => $_ENV['DB_NAME'] ?? null,
        ];
    }

    $tcp = null;
    $tcpHost = isset($target['host']) && is_string($target['host']) ? $target['host'] : null;
    $tcpPort = null;
    if (isset($target['port'])) {
        if (is_int($target['port'])) $tcpPort = $target['port'];
        if (is_string($target['port']) && ctype_digit($target['port'])) $tcpPort = (int) $target['port'];
    }
    if ($tcpHost && $tcpPort) {
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($tcpHost, $tcpPort, $errno, $errstr, 2.0);
        if ($fp) {
            fclose($fp);
            $tcp = ['ok' => true];
        } else {
            $tcp = ['ok' => false, 'errno' => $errno, 'error' => $errstr];
        }
    }

    try {
        $pdo = Database::getConnection();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $row = $pdo->query('SELECT 1 AS ok')->fetch();

        echo json_encode([
            'ok' => true,
            'driver' => $driver,
            'select1' => $row['ok'] ?? null,
            'availableDrivers' => $availableDrivers,
            'supabaseEnabled' => $supabaseEnabled,
            'target' => $target,
            'tcp' => $tcp,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (\Throwable $e) {
        http_response_code(500);
        $msg = $e->getMessage();
        $hint = null;
        if (strpos($msg, 'could not find driver') !== false) {
            $hint = 'Falta el driver de Postgres en PHP (pdo_pgsql/pgsql). Habilítalo en php.ini y reinicia Laragon.';
        } elseif (strpos($msg, 'Not IPv4 compatible') !== false || strpos($msg, 'NameResolution') !== false) {
            $hint = 'Usa Session Pooler/Transaction Pooler (PgBouncer) en vez de Direct connection si tu red es IPv4.';
        }

        echo json_encode([
            'ok' => false,
            'error' => $msg,
            'hint' => $hint,
            'availableDrivers' => $availableDrivers,
            'supabaseEnabled' => $supabaseEnabled,
            'target' => $target,
            'tcp' => $tcp,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
});

// Auth Routes
$router->post('auth/login', [AuthController::class, 'login']);
$router->post('auth/register', [AuthController::class, 'register']);
$router->post('auth/refresh-token', [AuthController::class, 'refreshToken']);
$router->post('auth/refresh', [AuthController::class, 'refreshToken']);
$router->post('auth/logout', [AuthController::class, 'logout']);
$router->get('auth/profile', [AuthController::class, 'getProfile']);
$router->get('auth/me', [AuthController::class, 'getProfile']);

// User Routes
$router->get('users', [UserController::class, 'index']);
$router->post('users', [UserController::class, 'create']);
$router->put('users/{id}', [UserController::class, 'update']);
$router->delete('users/{id}', [UserController::class, 'delete']);

// Role Routes
$router->get('roles', [RoleController::class, 'index']);
$router->post('roles', [RoleController::class, 'create']);
$router->put('roles/{id}', [RoleController::class, 'update']);
$router->delete('roles/{id}', [RoleController::class, 'delete']);

// Permission Routes
$router->get('permissions', [PermissionController::class, 'index']);

// Setting Routes
$router->get('settings', [SettingController::class, 'index']);
$router->put('settings', [SettingController::class, 'update']);
$router->post('settings/upload-qr', [SettingController::class, 'uploadQr']);

// Email Log Routes
$router->get('email-logs', [EmailLogController::class, 'index']);
$router->post('email-logs/{id}/resend', [EmailLogController::class, 'resend']);

// Contact Routes
$router->post('contact', [ContactController::class, 'sendMessage']);

// Product Routes
$router->get('products', [ProductController::class, 'index']);
$router->get('products/{id}', [ProductController::class, 'show']);
$router->post('products', [ProductController::class, 'create']);
$router->put('products/{id}', [ProductController::class, 'update']); // PHP might have issues with PUT + Multipart/form-data. Usually POST with _method=PUT or just POST for update with files.
// However, my router supports PUT. But PHP $_FILES is empty on PUT.
// Standard workaround: use POST for file uploads updates.
// I will map `POST products/{id}` to update as well or use a specific route.
// Node.js uses `PUT /:id`.
// In PHP, to support `PUT` with files, we need to parse input manually or use `POST` with a method override or just `POST`.
// Let's add `POST products/{id}` as an alias for update to be safe for file uploads, or just rely on `update` logic handling `$_POST` (which is empty for PUT usually).
// Actually, `Uploader` uses `$_FILES`. `$_FILES` is only populated on POST.
// So for file uploads, we MUST use POST.
// I'll add `POST products/{id}` pointing to update as well, or change the route to POST in frontend if needed.
// But to keep API parity, I should try to support PUT.
// But PHP `$_FILES` doesn't work with PUT.
// I will register `POST products/{id}` as well for updates with files.
$router->put('products/{id}', [ProductController::class, 'update']);
$router->post('products/{id}', [ProductController::class, 'update']); // For file uploads compatibility
$router->delete('products/{id}', [ProductController::class, 'delete']);
$router->delete('products/images/{id}', [ProductController::class, 'deleteImage']);

// Category Routes
$router->get('categories', [CategoryController::class, 'index']);
$router->get('categories/{id}', [CategoryController::class, 'show']);
$router->post('categories', [CategoryController::class, 'create']);
$router->put('categories/{id}', [CategoryController::class, 'update']);
$router->post('categories/{id}', [CategoryController::class, 'update']); // For file uploads
$router->delete('categories/{id}', [CategoryController::class, 'delete']);

// Brand Routes
$router->get('brands', [BrandController::class, 'index']);
$router->get('brands/{id}', [BrandController::class, 'show']);
$router->post('brands', [BrandController::class, 'create']);
$router->put('brands/{id}', [BrandController::class, 'update']);
$router->delete('brands/{id}', [BrandController::class, 'delete']);

// Order Routes
$router->get('orders', [OrderController::class, 'index']);
$router->get('orders/{id}', [OrderController::class, 'show']);
$router->post('orders', [OrderController::class, 'create']);
$router->put('orders/{id}/status', [OrderController::class, 'updateStatus']);
$router->get('orders/{id}/pdf', [OrderController::class, 'downloadPdf']);

// Favorite Routes
$router->get('favorites', [FavoriteController::class, 'index']);
$router->post('favorites', [FavoriteController::class, 'add']);
$router->delete('favorites/{id}', [FavoriteController::class, 'remove']);
$router->get('favorites/check/{id}', [FavoriteController::class, 'check']);
$router->get('favorites/{id}/check', [FavoriteController::class, 'check']);

// Payment Method Routes
$router->get('payment-methods', [PaymentMethodController::class, 'index']);
$router->get('payment-methods/{id}', [PaymentMethodController::class, 'show']);
$router->post('payment-methods', [PaymentMethodController::class, 'create']);
$router->put('payment-methods/{id}', [PaymentMethodController::class, 'update']);
$router->post('payment-methods/{id}', [PaymentMethodController::class, 'update']); // For file uploads
$router->delete('payment-methods/{id}', [PaymentMethodController::class, 'delete']);
$router->post('payment-methods/{id}/image', [PaymentMethodController::class, 'uploadImage']);

// Testimonial Routes
$router->get('testimonials', [TestimonialController::class, 'index']);
$router->get('testimonials/{id}', [TestimonialController::class, 'show']);
$router->post('testimonials', [TestimonialController::class, 'create']);
$router->put('testimonials/{id}', [TestimonialController::class, 'update']);
$router->post('testimonials/{id}', [TestimonialController::class, 'update']); // For file uploads
$router->delete('testimonials/{id}', [TestimonialController::class, 'delete']);
$router->post('testimonials/upload-image', [TestimonialController::class, 'uploadImage']);
