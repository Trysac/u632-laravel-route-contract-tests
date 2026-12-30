# Project record

## Objective

The OpenAPI document and the real routes drift apart until a client fails. This package compares both and gives PHPUnit assertions that check a real response against the contract.

## Scope

- Compare the Laravel route table with an OpenAPI JSON contract and report undocumented routes and contract entries without routes. Parameter names are ignored, `_debug` and `_debug/*` routes are excluded, and `HEAD` is not reported when `GET` exists.
- Provide the `AssertsContract` PHPUnit trait to validate response status codes against declared responses (`default` included) and validate JSON response bodies against the contract schema.
- Resolve local `#/components/...` references, including recursive schemas, and refuse remote references without a network call.
- Report unknown JSON Schema keywords as warnings.
- Read contracts from JSON files; invalid JSON throws `ContractException` with the text `invalid JSON`.

Out of scope:

- YAML contracts.
- Generating the contract.
- Request validation.
- Authentication schemes.

## Timeline

| Date | Event                                                 |
| ---- | ----------------------------------------------------- |
| 2026 | Repository created from the factory utility template. |

## Effort metrics

Measured values only; a value that has not been measured stays "pending measurement".

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 4624301 / 201871    |
| Hours (human)           | pending measurement |
| Cost (USD)              | 0.3123              |
