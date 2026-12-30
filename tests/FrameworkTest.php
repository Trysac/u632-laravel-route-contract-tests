<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests;

use Illuminate\Routing\Router;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Trysac\LaravelRouteContractTests\AssertsContract;
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\Tests\Fixtures\UserController;

/**
 * Integration tests with the real Laravel framework.
 *
 * Test: real framework routes correct and wrong responses.
 *
 * @internal
 */
final class FrameworkTest extends TestCase
{
    use AssertsContract;

    /**
     * @param Router $router
     */
    protected function defineRoutes($router): void
    {
        $router->get('/users/{id}', [UserController::class, 'show']);
    }

    public function testRealFrameworkRoutesCorrectAndWrongResponses(): void
    {
        $contract = Contract::fromFile(__DIR__ . '/fixtures/contract.json');
        $this->setContract($contract);

        $this->assertMatchesContract($this->get('/users/1'), 'GET', '/users/{id}');

        $this->assertContractFailure($this->get('/users/2'), '$.id: expected integer, got string');
        $this->assertContractFailure($this->get('/users/3'), '$.name: required');
    }

    /**
     * @param TestResponse<SymfonyResponse> $response
     */
    private function assertContractFailure(TestResponse $response, string $expected): void
    {
        $failed = false;
        try {
            $this->assertMatchesContract($response, 'GET', '/users/{id}');
        } catch (AssertionFailedError $e) {
            $failed = true;
            self::assertStringContainsString($expected, $e->getMessage());
        }
        self::assertTrue($failed, 'Expected a contract assertion failure for ' . $expected);
    }
}
