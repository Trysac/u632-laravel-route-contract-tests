# Testing

## Running

```sh
composer install
vendor/bin/phpunit
```

## Policy

- Tests exercise the public API and assert return values, thrown exceptions with `expectException` / `expectExceptionMessage`, and assertion failure messages.
- Tests use fixed fixtures in `tests/fixtures/` and make no network calls.
- Integration tests use Orchestra Testbench with the real Laravel router and controller.
- Line coverage of `src/` must stay at or above 80 %; `php scripts/check.php` fails below it.
- There are no property-based tests and no conformance groups. The examples in the README are not run by a test.

## Tiers

All tests are local PHPUnit tests. No test class or method is marked with `#[Group('conformance')]`, and there is no external-tool tier.

## Layout

Tests live in `tests/` under the namespace `Trysac\LaravelRouteContractTests\Tests`:

- `ContractTest.php`: loading a contract from `tests/fixtures/contract.json`, path lookup with different parameter names, response lookup and response schemas, `fromArray`, warnings, and `ContractException` for `tests/fixtures/invalid.json` with `invalid JSON`; referenced path items, remote references and the precedence of exact statuses, ranges and `default`.
- `RouteContractTest.php`: route comparison with Orchestra Testbench, parameter name differences ignored, undocumented and missing routes, `_debug` and `_debug/*` exclusion, and `HEAD` suppression when `GET` exists; replaced exclusion patterns, optional parameters and the configuration read by the service provider.
- `JsonSchemaValidatorTest.php`: local `$ref` resolution, recursive `$ref` to depth 5 using `tests/fixtures/recursive.json`, unresolved local references, covered keywords (`type` lists, `required`, `properties`, `items`, `enum`, `minimum`, `maximum`, `minLength`, `maxLength`, `additionalProperties`, `oneOf`, `nullable`), object versus array distinction, and unknown-keyword warnings; chains and cycles of references, keywords without a declared `type`, and comparison of numbers as JSON does.
- `AssertsContractTest.php`: the `AssertsContract` trait with `Illuminate\Http\Response`; passing responses, wrong type and missing required fields, undeclared status, missing contract, `default` response fallback, remote reference refusal, and unknown-keyword warnings. It also defines the `AssertableContractTest` helper class; referenced responses, status ranges and bodies of other media types.
- `FrameworkTest.php`: Orchestra Testbench integration with a real route to `tests/fixtures/UserController.php`; one correct response and two wrong responses are checked.
- Fixtures: `tests/fixtures/contract.json`, `tests/fixtures/invalid.json`, `tests/fixtures/recursive.json`, and `tests/fixtures/UserController.php`.
