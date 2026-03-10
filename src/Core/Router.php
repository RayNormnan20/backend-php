<?php

namespace App\Core;

class Router
{
    protected $routes = [];

    public function get($uri, $action)
    {
        $this->addRoute('GET', $uri, $action);
    }

    public function post($uri, $action)
    {
        $this->addRoute('POST', $uri, $action);
    }

    public function put($uri, $action)
    {
        $this->addRoute('PUT', $uri, $action);
    }

    public function delete($uri, $action)
    {
        $this->addRoute('DELETE', $uri, $action);
    }

    protected function addRoute($method, $uri, $action)
    {
        // Normalize URI: ensure it starts with / and doesn't end with /
        $uri = '/' . trim($uri, '/');
        $this->routes[] = [
            'method' => $method,
            'uri' => $uri,
            'action' => $action
        ];
    }

    public function dispatch($uri, $method)
    {
        // Normalize URI
        $uri = '/' . trim($uri, '/');

        // Handle base path /api if present (common in this project)
        if (strpos($uri, '/api') === 0) {
            $uri = substr($uri, 4);
            $uri = '/' . trim($uri, '/');
        }

        foreach ($this->routes as $route) {
            // Convert route params {id} to regex
            $pattern = preg_replace('/\{([a-zA-Z0-9_]+)\}/', '(?P<\1>[a-zA-Z0-9_\-]+)', $route['uri']);
            $pattern = "#^" . $pattern . "$#";

            if ($route['method'] === $method && preg_match($pattern, $uri, $matches)) {
                
                // Clean matches
                foreach ($matches as $key => $value) {
                    if (is_int($key)) {
                        unset($matches[$key]);
                    }
                }

                $action = $route['action'];
                
                if (is_array($action)) {
                    $controllerName = $action[0];
                    $methodName = $action[1];
                    
                    if (class_exists($controllerName)) {
                        $controller = new $controllerName();
                        if (method_exists($controller, $methodName)) {
                            // Pass matches as arguments? Or just the array?
                            // Let's pass arguments individually if we can, or just one array
                            // For simplicity, pass request data + params
                            return $controller->$methodName($matches);
                        }
                    }
                } elseif (is_callable($action)) {
                    return call_user_func($action, $matches);
                }
                return;
            }
        }

        http_response_code(404);
        echo json_encode(['message' => 'Route not found: ' . $uri]);
    }
}
