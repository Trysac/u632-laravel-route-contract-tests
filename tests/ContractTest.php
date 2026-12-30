<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\ContractException;

/**
 * Tests of the Contract class.
 *
 * @internal
 */
final class ContractTest extends TestCase
{
    public function testLoadsContractFromFile(): void
    {
        $contract = Contract::fromFile(__DIR__ . '/fixtures/contract.json');
        self::assertArrayHasKey('paths', $contract->getData());
        self::assertArrayHasKey('/users/{id}', $contract->getPaths());
        self::assertIsArray($contract->getOperation('GET', '/users/{id}'));
        self::assertIsArray($contract->getOperation('GET', '/users/{user}')); // parameter name ignored
    }

    public function testGetResponsesAndSchema(): void
    {
        $contract = Contract::fromFile(__DIR__ . '/fixtures/contract.json');
        $responses = $contract->getResponses('GET', '/users/{id}');
        self::assertArrayHasKey('200', $responses);
        self::assertArrayHasKey('404', $responses);
        $schema = $contract->getResponseSchema('GET', '/users/{id}', 200);
        self::assertNotNull($schema);
        self::assertSame('#/components/schemas/User', $schema['$ref'] ?? null);
        self::assertNull($contract->getResponseSchema('GET', '/users/{id}', 500));
    }

    public function testFromArrayAndWarnings(): void
    {
        $contract = Contract::fromArray(['paths' => []]);
        self::assertSame([], $contract->getPaths());
        $contract->addWarning('unknown keyword: foo');
        self::assertContains('unknown keyword: foo', $contract->getWarnings());
    }

    public function testInvalidJsonFileThrowsContractException(): void
    {
        $this->expectException(ContractException::class);
        $this->expectExceptionMessage('invalid JSON');
        Contract::fromFile(__DIR__ . '/fixtures/invalid.json');
    }

    public function testReferencedPathItemIsResolved(): void
    {
        $contract = Contract::fromArray([
            'paths' => ['/a' => ['$ref' => '#/components/pathItems/A']],
            'components' => ['pathItems' => ['A' => ['get' => ['responses' => []]]]],
        ]);

        self::assertNotNull($contract->getOperation('GET', '/a'));
    }

    public function testRemoteResponseReferenceIsRefused(): void
    {
        $contract = Contract::fromArray(['paths' => ['/a' => ['get' => ['responses' => [
            '200' => ['$ref' => 'https://example.com/response.json'],
        ]]]]]);

        $this->expectException(ContractException::class);
        $this->expectExceptionMessage('remote reference "https://example.com/response.json" is not allowed');
        $contract->getResponses('GET', '/a');
    }

    public function testExactStatusWinsOverRangeAndRangeOverDefault(): void
    {
        $responses = ['default' => [], '4XX' => [], '404' => []];

        self::assertSame('404', Contract::matchStatus($responses, 404));
        self::assertSame('4XX', Contract::matchStatus($responses, 422));
        self::assertSame('default', Contract::matchStatus($responses, 500));
        self::assertNull(Contract::matchStatus(['200' => []], 500));
    }
}
