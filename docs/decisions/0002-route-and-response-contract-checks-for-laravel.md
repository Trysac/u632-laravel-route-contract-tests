# Route and response contract checks for Laravel

Status: accepted (generated, pending human review)

## Context

OpenAPI contracts drift from real routes. We need a library to compare routes and validate responses in PHPUnit tests using only JSON contracts.

## Decision

Implement `Contract`, `RouteContract`, `AssertsContract`, and `ContractServiceProvider`. Comparisons normalize URI parameters, exclude debugging routes, suppress HEAD when GET exists, and validate a subset of JSON Schema keywords with local-only references.

## Consequences

The library works with Laravel 13. Remote references and unsupported keywords are surfaced explicitly. Coverage of JSON Schema is limited to the listed keywords; YAML contracts are out of scope.
