<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use Orchestra\Testbench\TestCase;
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\ContractServiceProvider;
use Trysac\LaravelRouteContractTests\RouteContract;

/**
 * Tests of RouteContract comparison.
 *
 * @internal
 */
final class RouteContractTest extends TestCase
{
    private function router(): Router
    {
        $app = $this->app;
        self::assertInstanceOf(Application::class, $app);
        $router = $app->make('router');
        self::assertInstanceOf(Router::class, $router);

        return $router;
    }

    public function testMatchingRoutesWithDifferentParameterNames(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/users/{id}' => [
                    'get' => ['responses' => []],
                ],
            ],
        ]);
        $router = $this->router();
        $router->get('/users/{user}', fn() => new Response('ok'));

        $differences = RouteContract::compare($contract, $router);
        self::assertSame([], $differences);
    }

    public function testUndocumentedAndMissingRoutes(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/users/{id}' => [
                    'delete' => ['responses' => []],
                ],
            ],
        ]);
        $router = $this->router();
        $router->post('/users', fn() => new Response('ok'));

        $differences = RouteContract::compare($contract, $router);
        self::assertContains('undocumented POST /users', $differences);
        self::assertContains('missing DELETE /users/{id}', $differences);
    }

    public function testContractEntryWithoutRouteIsReportedAsMissing(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/users/{id}' => [
                    'get' => ['responses' => []],
                ],
            ],
        ]);
        $router = $this->router();
        $router->get('/health', fn() => new Response('ok'));

        $differences = RouteContract::compare($contract, $router);
        // The contract declares GET /users/{id} but no route matches it.
        self::assertContains('missing GET /users/{id}', $differences);
        self::assertContains('undocumented GET /health', $differences);
    }

    public function testExcludesDebugRoutes(): void
    {
        $contract = Contract::fromArray(['paths' => []]);
        $router = $this->router();
        // Routes matching the exclusion pattern `_debug/*` are left out.
        $router->get('/_debug/bar', fn() => new Response('ok'));
        $router->get('/_debug', fn() => new Response('ok'));

        $differences = RouteContract::compare($contract, $router);
        self::assertSame([], $differences);
    }

    public function testHeadNotReportedWhenGetExists(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/ping' => [
                    'get' => ['responses' => []],
                ],
            ],
        ]);
        $router = $this->router();
        $router->match(['GET', 'HEAD'], '/ping', fn() => new Response('ok'));

        $differences = RouteContract::compare($contract, $router);
        self::assertSame([], $differences);
    }

    public function testExclusionPatternsCanBeReplaced(): void
    {
        $contract = Contract::fromArray(['paths' => ['/internal/jobs' => ['get' => ['responses' => []]]]]);
        $router = $this->router();
        $router->get('/internal/health', fn() => new Response('ok'));
        $router->get('/_debug/bar', fn() => new Response('ok'));

        self::assertSame(['undocumented GET /_debug/bar'], RouteContract::compare($contract, $router, ['internal/*']));
    }

    public function testOptionalParameterServesBothPaths(): void
    {
        $router = $this->router();
        $router->get('/users/{id?}', fn() => new Response('ok'));
        $both = Contract::fromArray(['paths' => [
            '/users' => ['get' => ['responses' => []]],
            '/users/{id}' => ['get' => ['responses' => []]],
        ]]);

        self::assertSame([], RouteContract::compare($both, $router));
        self::assertSame(
            ['undocumented GET /users/{id?}'],
            RouteContract::compare(Contract::fromArray(['paths' => []]), $router)
        );
    }

    public function testProviderReadsThePathAndTheExclusionsFromTheConfiguration(): void
    {
        $app = $this->app;
        self::assertInstanceOf(Application::class, $app);
        config([
            'route-contract-tests.contract_path' => __DIR__ . '/fixtures/contract.json',
            'route-contract-tests.exclude' => ['internal/*'],
        ]);
        $app->register(ContractServiceProvider::class);
        $this->router()->get('/internal/health', fn() => new Response('ok'));

        $contract = $app->make(RouteContract::class);
        self::assertInstanceOf(RouteContract::class, $contract);
        self::assertSame(['missing GET /users/{id}'], $contract->differences());
    }
}
