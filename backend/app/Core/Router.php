<?php

class Router
{
    private array $routes = [];

    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [$method, $path, $handler];
    }

    public function dispatch(Request $request): void
    {
        foreach ($this->routes as [$method, $path, $handler]) {
            $params = $this->match($path, $request->path);
            if ($method === $request->method && $params !== null) {
                $request->params = $params;
                $handler($request);
                return;
            }
        }

        Response::json(['error' => 'Ruta no encontrada'], 404);
    }

    private function match(string $routePath, string $requestPath): ?array
    {
        $routeParts = explode('/', trim($routePath, '/'));
        $requestParts = explode('/', trim($requestPath, '/'));

        if (count($routeParts) !== count($requestParts)) {
            return null;
        }

        $params = [];
        foreach ($routeParts as $index => $routePart) {
            $requestPart = $requestParts[$index];
            if (str_starts_with($routePart, ':')) {
                $params[substr($routePart, 1)] = $requestPart;
                continue;
            }

            if ($routePart !== $requestPart) {
                return null;
            }
        }

        return $params;
    }
}
