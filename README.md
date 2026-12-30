# Laravel Route Contract Tests

The OpenAPI document and the real routes drift apart until a client fails. This package compares the Laravel route table with an OpenAPI JSON contract and provides PHPUnit assertions that check a real response against the contract.

## Installation

Install from the repository (the package is not published on Packagist):

```bash
composer config repositories.trysac vcs https://github.com/Trysac/u632-laravel-route-contract-tests.git
composer require trysac/u632-laravel-route-contract-tests
```

## Usage

### Comparing routes

```php
use Trysac\LaravelRouteContractTests\Contract;
use Trysac\LaravelRouteContractTests\RouteContract;

$contract = Contract::fromFile(__DIR__ . '/openapi.json');
$differences = RouteContract::compare($contract, app('router'));
foreach ($differences as $difference) {
    echo $difference . PHP_EOL;
}
```

### Asserting a response in PHPUnit

```php
use Tests\TestCase;
use Trysac\LaravelRouteContractTests\AssertsContract;
use Trysac\LaravelRouteContractTests\Contract;

final class UserApiTest extends TestCase
{
    use AssertsContract;

    public function testShowsAUser(): void
    {
        $contract = Contract::fromFile(base_path('openapi.json'));

        $this->assertMatchesContract($this->get('/users/1'), 'GET', '/users/{id}', $contract);
    }
}
```

Call `setContract($contract)` once to leave out the last argument. The assertion fails when no contract is set, the method and URI are undocumented, the status is not declared, the response body is not valid JSON, or the JSON body fails the response schema.

### Service provider

The provider is optional and is not discovered automatically. Add it to `bootstrap/providers.php`:

```php
return [
    Trysac\LaravelRouteContractTests\ContractServiceProvider::class,
];
```

It reads two optional keys of `config/route-contract-tests.php`: `contract_path` (default `base_path('openapi.json')`) and `exclude` (default `['_debug', '_debug/*']`).

## Public API

- `Contract::fromFile(string $path): Contract` loads a JSON contract. It throws `ContractException` when the file is not readable, the JSON is invalid (the message contains `invalid JSON`), or the root is not a JSON object.
- `Contract::fromArray(array $data): Contract` wraps already decoded data.
- `Contract` exposes `getData()`, `getPaths()`, `getComponents()`, `getOperation(string $method, string $uri): ?array`, `getResponses(string $method, string $uri): array`, `getResponseSchema(string $method, string $uri, string|int $status): ?array`, `getSchemaFromResponse(array $response): ?array`, `getWarnings(): array`, `addWarning(string $warning): void`, and `addWarnings(array $warnings): void`. Path lookup replaces each `{parameter}` with `{}`. `Contract::matchStatus(array $responses, string|int $status): ?string` picks the response of a status, and `dereference(array $node): array` follows local references.
- `RouteContract::compare(Contract $contract, ?Router $router = null, array $exclude = ['_debug', '_debug/*']): array` returns a list of strings. When `$router` is `null`, it resolves `app('router')`; a missing router throws `LogicException`. Differences are formatted as `undocumented METHOD /uri` and `missing METHOD /uri`. Routes and contract entries that match a pattern of `$exclude` (`*` is a wildcard) are skipped. A route with an optional last parameter, such as `/users/{id?}`, serves both `/users` and `/users/{id}`. A `HEAD` route or contract entry is skipped when a `GET` route exists for the same normalized URI. `RouteContract::differences()` returns the same list for an instance.
- `AssertsContract` provides `setContract(Contract $contract): void` and `assertMatchesContract($response, string $method, string $uri, ?Contract $contract = null): void`. The response body is validated only when the selected response has a JSON schema; the `application/json` schema is preferred, otherwise the first `+json`, `application/*` or `*/*` media type with a schema is used.
- `ContractServiceProvider` registers singleton `Contract` from `route-contract-tests.contract_path` (default `base_path('openapi.json')`) and singleton `RouteContract` from the Laravel router.
- `Trysac\LaravelRouteContractTests\Support\JsonSchemaValidator(Contract $contract)` validates the JSON Schema subset and collects warnings from `getWarnings()`.

Limits and options:

- Contracts are JSON files only; YAML is not parsed.
- Supported JSON Schema keywords are `type` (string or list), `required`, `properties`, `items`, `enum`, `minimum`, `maximum`, `minLength`, `maxLength`, `additionalProperties` (boolean or schema), `oneOf`, `nullable`, and local `$ref`.
- Not covered: `format`, `pattern`, `allOf`, `anyOf`, `not`, `if`, `const`, `multipleOf`, `exclusiveMinimum`, `exclusiveMaximum`, `uniqueItems`, `minItems`, `maxItems`, `minProperties`, `maxProperties`, `patternProperties`, `discriminator`, and every other keyword. Each one found adds a warning and rejects nothing.
- `servers` base paths are not applied: when the document leaves `/api` in `servers`, its paths do not match routes that start with `api/`.
- The `Content-Type` of the response is not compared with the contract.
- A schema must be an object; `true` and `false` are accepted only in `additionalProperties`.
- Local references must start with `#/` and are resolved against the whole contract. A reference that does not resolve, or that leads back to itself, throws `ContractException`. Any other reference throws `ContractException` with `remote reference "..." is not allowed`; no network call is made.
- Validation recursion stops after depth 100 and reports `<path>: maximum validation depth exceeded`.
- Schema keywords that are not checked are added once as `Unknown contract keyword: <keyword>` warnings. Annotations such as `description` and `example` add none.
- Response bodies are read in full; this library enforces no response size limit.

## What is covered

- Route comparison reports undocumented routes and contract entries that have no route. Parameter names are ignored, routes that match the exclusion patterns are left out, and `HEAD` is not reported when `GET` exists.
- Response assertion checks the declared status code (the exact code, then a range such as `4XX`, then `default`), follows referenced responses, and validates the JSON body when the response has a schema.
- JSON Schema keywords covered: `type`, `required`, `properties`, `items`, `enum`, `minimum`, `maximum`, `minLength`, `maxLength`, `additionalProperties`, `oneOf`, `nullable`, and local `$ref`.
- Local references are resolved in path items, responses and schemas, including recursive schemas; the validator stops at depth 100. The test suite exercises a recursive schema to depth 5.
- Remote references are refused with `ContractException` and no network call.
- Unknown schema keywords produce warnings collected in `Contract::getWarnings()`.
- Invalid JSON in a contract file throws `ContractException` with a message containing `invalid JSON`.

## How to verify

```bash
composer install
vendor/bin/phpunit
```

Security model: [docs/SECURITY.md](docs/SECURITY.md).
