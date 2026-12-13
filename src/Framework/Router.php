<?php
namespace Framework;

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;
use FastRoute\RouteParser\Std as RouteParser;
use Framework\Router\Route;
use Psr\Http\Message\ServerRequestInterface;
use function FastRoute\cachedDispatcher;
use function FastRoute\simpleDispatcher;

class Router
{
    /** @var array<string, array{methods: string[], path: string, callback: string|callable}> */
    private array $routes = [];
    private ?Dispatcher $dispatcher = null;

    public function __construct(private ?string $cache = null)
    {
    }

    private function add(array $methods, string $path, string|callable $callback, ?string $name): void
    {
        $name ??= $path . '^' . implode(':', $methods);
        if (isset($this->routes[$name])) {
            throw new \LogicException("Duplicate route name: $name");
        }
        $this->routes[$name] = compact('methods', 'path', 'callback');
        $this->dispatcher = null;
    }

    public function get(string $path, string|callable $callable, ?string $name = null): void
    {
        $this->add(['GET', 'HEAD'], $path, $callable, $name);
    }

    public function post(string $path, string|callable $callable, ?string $name = null): void
    {
        $this->add(['POST'], $path, $callable, $name);
    }

    public function delete(string $path, string|callable $callable, ?string $name = null): void
    {
        $this->add(['DELETE'], $path, $callable, $name);
    }

    public function options(string $path, string|callable $callable, ?string $name = null): void
    {
        $this->add(['OPTIONS'], $path, $callable, $name);
    }

    public function crud(string $prefixPath, string|callable $callable, string $prefixName): void
    {
        $this->get($prefixPath, $callable, "$prefixName.index");
        $this->get("$prefixPath/{id:\d+}", $callable, "$prefixName.edit");
        $this->post("$prefixPath/{id:\d+}", $callable);
        $this->get("$prefixPath/new", $callable, "$prefixName.create");
        $this->post("$prefixPath/new", $callable);
        $this->delete("$prefixPath/{id:\d+}", $callable, "$prefixName.delete");
    }

    private function buildDispatcher(): Dispatcher
    {
        // Only names go into the dispatch table so callbacks never need to be serialized.
        $register = function (RouteCollector $collector) {
            foreach ($this->routes as $name => $route) {
                $collector->addRoute($route['methods'], $route['path'], $name);
            }
        };
        return $this->cache === null
            ? simpleDispatcher($register)
            : cachedDispatcher($register, ['cacheFile' => $this->cache]);
    }

    public function match(ServerRequestInterface $request): ?Route
    {
        $this->dispatcher ??= $this->buildDispatcher();
        // Keep path decoding in sync with RoutePrefixedMiddleware.
        $result = $this->dispatcher->dispatch($request->getMethod(), rawurldecode($request->getUri()->getPath()));
        if ($result[0] !== Dispatcher::FOUND) {
            return null;
        }
        [, $name, $params] = $result;
        return new Route($name, $this->routes[$name]['callback'], $params);
    }

    public function generateUri(string $name, array $params = [], array $queryParams = []): string
    {
        $path = $this->routes[$name]['path'] ?? throw new \InvalidArgumentException("Unknown route: $name");
        // FastRoute parses the same placeholders for matching, including regexes with nested braces in dates.
        foreach (array_reverse((new RouteParser())->parse($path)) as $parts) {
            $uri = '';
            foreach ($parts as $part) {
                if (is_string($part)) {
                    $uri .= $part;
                    continue;
                }
                [$key, $pattern] = $part;
                if (!isset($params[$key])) {
                    continue 2; // Try the shorter path when an optional parameter is missing.
                }
                if (!preg_match("~^(?:$pattern)$~D", (string) $params[$key])) {
                    throw new \InvalidArgumentException("Invalid parameter $key for route $name");
                }
                $uri .= $params[$key];
            }
            return $queryParams ? $uri . '?' . http_build_query($queryParams) : $uri;
        }
        throw new \InvalidArgumentException("Missing parameters for route $name");
    }
}
