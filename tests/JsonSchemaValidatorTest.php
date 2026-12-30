<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\ContractException;
use Trysac\LaravelRouteContractTests\Support\JsonSchemaValidator;

/**
 * Tests of the JSON Schema validator.
 *
 * @internal
 */
final class JsonSchemaValidatorTest extends TestCase
{
    private static function decode(string $json): mixed
    {
        return json_decode($json, false, 512, JSON_THROW_ON_ERROR);
    }

    public function testResolvesLocalReference(): void
    {
        $contract = Contract::fromFile(__DIR__ . '/fixtures/contract.json');
        $validator = new JsonSchemaValidator($contract);
        $schema = ['$ref' => '#/components/schemas/User'];

        self::assertSame([], $validator->validate(self::decode('{"id":1,"name":"Ana"}'), $schema));

        $errors = $validator->validate(self::decode('{"id":"1"}'), $schema);
        self::assertContains('$.id: expected integer, got string', $errors);
        self::assertContains('$.name: required', $errors);
    }

    public function testResolvesRecursiveLocalReferenceToDepthFive(): void
    {
        $contract = Contract::fromFile(__DIR__ . '/fixtures/recursive.json');
        $validator = new JsonSchemaValidator($contract);
        $schema = ['$ref' => '#/components/schemas/Node'];

        $data = self::decode(
            '{"value":0,"next":{"value":1,"next":{"value":2,"next":{"value":3,"next":{"value":4,"next":{"value":5}}}}}}'
        );
        self::assertSame([], $validator->validate($data, $schema));

        $bad = self::decode('{"value":0,"next":{"value":"one"}}');
        self::assertContains('$.next.value: expected integer, got string', $validator->validate($bad, $schema));
    }

    public function testUnresolvedLocalReferenceIsAContractError(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray(['components' => ['schemas' => []]]));

        $this->expectException(ContractException::class);
        $this->expectExceptionMessage('unresolved reference "#/components/schemas/Missing"');
        $validator->validate(self::decode('{}'), ['$ref' => '#/components/schemas/Missing']);
    }

    public function testFollowsChainsOfReferencesAndRefusesCycles(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray(['components' => ['schemas' => [
            'Alias' => ['$ref' => '#/components/schemas/a~1b~01'],
            'a/b~1' => ['type' => 'integer'],
            'Loop' => ['$ref' => '#/components/schemas/Loop'],
        ]]]));

        self::assertSame([], $validator->validate(1, ['$ref' => '#/components/schemas/Alias']));
        self::assertSame(
            ['$: expected integer, got string'],
            $validator->validate('x', ['$ref' => '#/components/schemas/Alias'])
        );

        $this->expectException(ContractException::class);
        $this->expectExceptionMessage('circular reference "#/components/schemas/Loop"');
        $validator->validate(1, ['$ref' => '#/components/schemas/Loop']);
    }

    public function testAppliesKeywordsWithoutADeclaredType(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $schema = ['required' => ['id'], 'properties' => [
            'id' => ['minimum' => 1],
            'tags' => ['items' => ['maxLength' => 2]],
        ]];

        self::assertSame(['$.id: required'], $validator->validate(self::decode('{}'), $schema));
        self::assertEqualsCanonicalizing(
            ['$.id: expected >= 1, got 0', '$.tags[1]: expected length <= 2, got 3'],
            $validator->validate(self::decode('{"id":0,"tags":["ab","abc"]}'), $schema)
        );
    }

    public function testComparesValuesAsJsonDoes(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));

        self::assertSame([], $validator->validate(self::decode('1.0'), ['type' => 'integer']));
        self::assertSame(['$: expected integer, got number'], $validator->validate(1.5, ['type' => 'integer']));
        self::assertSame(['$: expected string, got null'], $validator->validate(null, ['type' => 'string']));
        self::assertSame([], $validator->validate("\u{f1}and\u{fa}", ['maxLength' => 5]));

        $enum = ['enum' => [1, ['a' => [1, 2]]]];
        self::assertSame([], $validator->validate(self::decode('1.0'), $enum));
        self::assertSame([], $validator->validate(self::decode('{"a":[1,2]}'), $enum));
        self::assertCount(1, $validator->validate(self::decode('{"a":[2,1]}'), $enum));
        self::assertCount(1, $validator->validate('1', $enum));
    }

    public function testWarnsOnceForKeywordsThatAreNotChecked(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $item = ['type' => 'string', 'format' => 'email', 'description' => 'Address', 'example' => 'a@example.com'];
        $validator->validate(['a', 'b', 1], ['type' => 'array', 'items' => $item]);

        self::assertSame(['Unknown contract keyword: format'], $validator->getWarnings());
    }

    public function testValidatesCoveredKeywords(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $schema = [
            'type' => 'object',
            'required' => ['tags'],
            'properties' => [
                'tags' => [
                    'type' => 'array',
                    'items' => ['type' => 'string', 'enum' => ['a', 'b']],
                ],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 5],
                'code' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 3],
                'choice' => ['oneOf' => [['type' => 'integer'], ['type' => 'string']]],
                'note' => ['type' => 'string', 'nullable' => true],
            ],
        ];

        $valid = self::decode(
            '{"tags":["a"],"limit":1,"count":10,"name":"Ana","code":"abc","choice":1,"note":null}'
        );
        self::assertSame([], $validator->validate($valid, $schema));

        $errors = $validator->validate(self::decode(
            '{"tags":["c"],"limit":0,"count":11,"name":"A","code":"abcd","choice":true}'
        ), $schema);

        self::assertContains('$.tags[0]: expected one of ["a","b"], got "c"', $errors);
        self::assertContains('$.limit: expected >= 1, got 0', $errors);
        self::assertContains('$.count: expected <= 10, got 11', $errors);
        self::assertContains('$.name: expected length >= 2, got 1', $errors);
        self::assertContains('$.code: expected length <= 3, got 4', $errors);
        self::assertContains('$.choice: does not match any oneOf schema', $errors);
    }

    public function testValidatesTypeListAndAdditionalPropertiesSchema(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        self::assertSame([], $validator->validate('x', ['type' => ['string', 'null']]));
        self::assertSame(
            ['$: expected one of string, null, got boolean'],
            $validator->validate(true, ['type' => ['string', 'null']])
        );

        $schema = [
            'type' => 'object',
            'properties' => [],
            'additionalProperties' => ['type' => 'integer'],
        ];
        self::assertSame([], $validator->validate(self::decode('{"a":1}'), $schema));
        self::assertContains(
            '$.a: expected integer, got string',
            $validator->validate(self::decode('{"a":"x"}'), $schema)
        );
    }

    public function testTypeListStillValidatesStructuralKeywords(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $objectSchema = [
            'type' => ['object', 'null'],
            'required' => ['id'],
            'properties' => ['id' => ['type' => 'integer']],
        ];
        self::assertContains('$.id: required', $validator->validate(self::decode('{}'), $objectSchema));
        self::assertSame([], $validator->validate(self::decode('{"id":1}'), $objectSchema));
        self::assertSame([], $validator->validate(null, $objectSchema));

        $integerSchema = ['type' => ['integer', 'null'], 'minimum' => 1];
        self::assertContains('$: expected >= 1, got 0', $validator->validate(0, $integerSchema));
        self::assertSame([], $validator->validate(1, $integerSchema));
        self::assertSame([], $validator->validate(null, $integerSchema));
    }

    public function testDistinguishesObjectsFromArrays(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        self::assertContains(
            '$: expected object, got array',
            $validator->validate(self::decode('[1,2]'), ['type' => 'object'])
        );
        self::assertContains(
            '$: expected array, got object',
            $validator->validate(self::decode('{}'), ['type' => 'array'])
        );
        self::assertSame([], $validator->validate(self::decode('{}'), ['type' => 'object']));
        self::assertSame([], $validator->validate(self::decode('[1,2]'), ['type' => 'array']));
    }

    public function testAdditionalPropertiesFalseAndRequired(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $schema = [
            'type' => 'object',
            'required' => ['id'],
            'properties' => ['id' => ['type' => 'integer']],
            'additionalProperties' => false,
        ];

        $errors = $validator->validate(self::decode('{"extra":true}'), $schema);
        self::assertContains('$.id: required', $errors);
        self::assertContains('$.extra: additional properties not allowed', $errors);
    }

    public function testReportsUnknownKeywordWarning(): void
    {
        $validator = new JsonSchemaValidator(Contract::fromArray([]));
        $validator->validate(self::decode('{}'), ['type' => 'object', 'x-unknown' => true]);
        self::assertContains('Unknown contract keyword: x-unknown', $validator->getWarnings());
    }
}
