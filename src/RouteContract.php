<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests;

use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * Compares the Laravel route table with an OpenAPI contract.
 */
final class RouteContract
{
    /** Patterns of the URIs that are left out when no others are given. */
    public const array DEFAULT_EXCLUDE = ['_debug', '_debug/*'];

    private const array METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD', 'TRACE'];

    /**
     * Create a route contract comparator.
     *
     * @param list<string> $exclude URI patterns, with `*` as wildcard, of the routes to leave out
     */
    public function __construct(
        private readonly Router $router,
        private readonly Contract $contract,
        private readonly array $exclude = self::DEFAULT_EXCLUDE,
    ) {}

    /**
     * Compare the router routes with the contract and return differences.
     *
     * @param list<string> $exclude URI patterns, with `*` as wildcard, of the routes to leave out
     * @return list<string>
     */
    public static function compare(
        Contract $contract,
        ?Router $router = null,
        array $exclude = self::DEFAULT_EXCLUDE,
    ): array {
        if ($router === null) {
            $resolved = app('router');
            if (!$resolved instanceof Router) {
                throw new \LogicException('Unable to resolve the Laravel router from the container.');
            }
            $router = $resolved;
        }
        $instance = new self($router, $contract, $exclude);

        return $instance->differences();
    }

    /**
     * Return the route differences for the bound contract.
     *
     * @return list<string>
     */
    public function differences(): array
    {
        $documented = [];
        foreach ($this->contract->getPaths() as $path => $operations) {
            if ($this->isExcluded($path)) {
                continue;
            }
            foreach (array_keys($operations) as $method) {
                $method = strtoupper($method);
                if (in_array($method, self::METHODS, true)) {
                    $documented[$method . ' ' . $this->normalizeUri($path)] = $method . ' /' . ltrim($path, '/');
                }
            }
        }

        $served = [];
        $undocumented = [];
        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            if ($this->isExcluded($route->uri())) {
                continue;
            }
            foreach ($this->methodsOf($route) as $method) {
                $keys = [];
                foreach ($this->variants($route->uri()) as $uri) {
                    $keys[] = $method . ' ' . $this->normalizeUri($uri);
                }
                foreach ($keys as $key) {
                    $served[$key] = true;
                }
                if (array_intersect($keys, array_keys($documented)) === []) {
                    $undocumented[] = sprintf('undocumented %s /%s', $method, ltrim($route->uri(), '/'));
                }
            }
        }

        $undocumented = array_filter(
            $undocumented,
            fn(string $line): bool => !str_starts_with($line, 'undocumented HEAD ')
                || !array_key_exists('GET ' . $this->normalizeUri(substr($line, 18)), $served),
        );

        $missing = [];
        foreach ($documented as $key => $label) {
            $isHeadOfGet = str_starts_with($key, 'HEAD ') && array_key_exists('GET ' . substr($key, 5), $served);
            if (!array_key_exists($key, $served) && !$isHeadOfGet) {
                $missing[] = 'missing ' . $label;
            }
        }

        return [...array_values($undocumented), ...$missing];
    }

    /**
     * @return list<string>
     */
    private function methodsOf(Route $route): array
    {
        $methods = [];
        foreach ($route->methods() as $method) {
            if (is_string($method)) {
                $methods[] = strtoupper($method);
            }
        }

        return $methods;
    }

    /**
     * Return the URIs that a route answers: one more for each optional parameter at its end.
     *
     * @return non-empty-list<string>
     */
    private function variants(string $uri): array
    {
        $variants = [$uri];
        while (preg_match('~^(.*?)/?\{[^{}/]+\?\}$~', $uri, $match) === 1) {
            $uri = $match[1];
            $variants[] = $uri;
        }

        return $variants;
    }

    private function normalizeUri(string $uri): string
    {
        $uri = trim($uri, '/');

        return preg_replace('/\{[^}]+\}/', '{}', $uri) ?? $uri;
    }

    private function isExcluded(string $uri): bool
    {
        $uri = trim($uri, '/');
        foreach ($this->exclude as $pattern) {
            if (Str::is(trim($pattern, '/'), $uri)) {
                return true;
            }
        }

        return false;
    }
}
