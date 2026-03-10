<?php

namespace App\Core;

class App
{
    public function run()
    {
        $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $method = $_SERVER['REQUEST_METHOD'];

        // Determine script path to handle subdirectories
        $scriptDir = dirname($_SERVER['SCRIPT_NAME']);

        // Remove script dir from URI if present (e.g., if hosted in /subdir)
        if (strpos($uri, $scriptDir) === 0 && $scriptDir !== '/' && $scriptDir !== '\\') {
            $uri = substr($uri, strlen($scriptDir));
        }

        // Remove /api prefix if present
        if (strpos($uri, '/api') === 0) {
            $uri = substr($uri, 4);
        }

        $router = new Router();

        // Load routes
        // Ensure routes.php exists in src/
        $routesPath = __DIR__ . '/../routes.php';
        if (file_exists($routesPath)) {
            require_once $routesPath;
        } else {
            // Fallback or error
            echo "Routes file not found at $routesPath";
            return;
        }

        $router->dispatch($uri, $method);
    }
}
