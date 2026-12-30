<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests;

use Illuminate\Http\Response;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Trysac\LaravelRouteContractTests\AssertsContract;
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\ContractException;

/**
 * Concrete test class using the AssertsContract trait.
 */
final class AssertableContractTest extends TestCase
{
    use AssertsContract;
}

/**
 * Tests of AssertsContract trait.
 *
 * @internal
 */
final class AssertsContractTest extends TestCase
{
    private function makeContract(): Contract
    {
        return Contract::fromArray([
            'paths' => [
                '/users/{id}' => [
                    'get' => [
                        'responses' => [
                            '200' => [
                                'description' => 'OK',
                                'content' => [
                                    'application/json' => [
                                        'schema' => [
                                            '$ref' => '#/components/schemas/User',
                                        ],
                                    ],
                                ],
                            ],
                            '404' => ['description' => 'Not Found'],
                        ],
                    ],
                ],
            ],
            'components' => [
                'schemas' => [
                    'User' => [
                        'type' => 'object',
                        'required' => ['id', 'name'],
                        'properties' => [
                            'id' => ['type' => 'integer'],
                            'name' => ['type' => 'string'],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        ]);
    }

    public function testAssertMatchesContractPassesForCorrectResponse(): void
    {
        $contract = $this->makeContract();
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('{"id":1,"name":"Ana"}', 200, ['Content-Type' => 'application/json']);
        $testCase->assertMatchesContract($response, 'GET', '/users/{id}');
    }

    public function testAssertMatchesContractFailsForWrongTypeAndMissingRequired(): void
    {
        $contract = $this->makeContract();
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('{"id":"1"}', 200, ['Content-Type' => 'application/json']);

        $failed = false;
        try {
            $testCase->assertMatchesContract($response, 'GET', '/users/{id}');
        } catch (AssertionFailedError $e) {
            $failed = true;
            self::assertStringContainsString('$.id: expected integer, got string', $e->getMessage());
            self::assertStringContainsString('$.name: required', $e->getMessage());
        }
        self::assertTrue($failed, 'Expected a validation failure for the wrong body');
    }

    public function testAssertMatchesContractFailsForUndeclaredStatus(): void
    {
        $contract = $this->makeContract();
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('', 418);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('status 418 is not in the contract (200, 404)');
        $testCase->assertMatchesContract($response, 'GET', '/users/{id}');
    }

    public function testAssertMatchesContractFailsWithoutContract(): void
    {
        $testCase = new AssertableContractTest('assertMatchesContract');
        $response = new Response('{}', 200, ['Content-Type' => 'application/json']);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('No contract has been set');
        $testCase->assertMatchesContract($response, 'GET', '/users/{id}');
    }

    public function testDefaultResponseUsedWhenDeclared(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/health' => [
                    'get' => [
                        'responses' => [
                            'default' => [
                                'description' => 'Default',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['type' => 'object'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('{"ok":true}', 200, ['Content-Type' => 'application/json']);
        $testCase->assertMatchesContract($response, 'GET', '/health');
    }

    public function testRemoteReferenceRefused(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/remote' => [
                    'get' => [
                        'responses' => [
                            '200' => [
                                'description' => 'OK',
                                'content' => [
                                    'application/json' => [
                                        'schema' => ['$ref' => 'https://example.com/schema.json'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('{}', 200, ['Content-Type' => 'application/json']);

        $this->expectException(ContractException::class);
        $this->expectExceptionMessage('remote reference "https://example.com/schema.json" is not allowed');
        $testCase->assertMatchesContract($response, 'GET', '/remote');
    }

    public function testUnknownKeywordGeneratesWarning(): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/warning' => [
                    'get' => [
                        'responses' => [
                            '200' => [
                                'description' => 'OK',
                                'content' => [
                                    'application/json' => [
                                        'schema' => [
                                            'type' => 'object',
                                            'x-unknown' => true,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->setContract($contract);
        $response = new Response('{}', 200, ['Content-Type' => 'application/json']);
        $testCase->assertMatchesContract($response, 'GET', '/warning');
        self::assertContains('Unknown contract keyword: x-unknown', $contract->getWarnings());
    }

    /**
     * @return iterable<string, array{int, string, ?string}>
     */
    public static function sharedResponses(): iterable
    {
        yield 'referenced response, correct body' => [200, '{"id":1}', null];
        yield 'referenced response, wrong body' => [200, '{"id":"1"}', '$.id: expected integer, got string'];
        yield 'status range, correct body' => [422, '{"error":"no"}', null];
        yield 'status range, wrong body' => [422, '{}', '$.error: required'];
        yield 'status outside every range' => [500, '{}', 'status 500 is not in the contract (200, 4XX)'];
        yield 'body that is not JSON' => [200, '<html>', 'JSON'];
    }

    #[DataProvider('sharedResponses')]
    public function testChecksReferencedResponsesAndStatusRanges(int $status, string $body, ?string $expected): void
    {
        $contract = Contract::fromArray([
            'paths' => [
                '/users/{id}' => ['get' => ['responses' => [
                    '200' => ['$ref' => '#/components/responses/User'],
                    '4XX' => ['content' => ['application/problem+json; charset=utf-8' => [
                        'schema' => ['required' => ['error']],
                    ]]],
                ]]],
            ],
            'components' => ['responses' => ['User' => ['content' => [
                'text/html' => ['schema' => ['type' => 'string']],
                'application/json' => ['schema' => ['properties' => ['id' => ['type' => 'integer']]]],
            ]]]],
        ]);
        $testCase = new AssertableContractTest('assertMatchesContract');

        if ($expected !== null) {
            $this->expectException(AssertionFailedError::class);
            $this->expectExceptionMessage($expected);
        }
        $before = Assert::getCount();
        $testCase->assertMatchesContract(new Response($body, $status), 'GET', '/users/{id}', $contract);
        self::assertGreaterThan($before, Assert::getCount(), 'A passing check must count as an assertion.');
    }

    public function testBodyOfAnotherMediaTypeIsNotReadAsJson(): void
    {
        $contract = Contract::fromArray(['paths' => ['/page' => ['get' => ['responses' => ['200' => [
            'content' => ['text/html' => ['schema' => ['type' => 'string']]],
        ]]]]]]);
        $testCase = new AssertableContractTest('assertMatchesContract');
        $testCase->assertMatchesContract(new Response('<p>Hi</p>'), 'GET', '/page', $contract);
    }
}
