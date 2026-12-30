# Architecture

## Overview

The library provides three cooperating parts:
- `Contract` loads and queries an OpenAPI JSON contract.
- `RouteContract` compares Laravel route table against the contract.
- `AssertsContract` is a PHPUnit trait that validates an HTTP response (status and JSON body) against the contract.

## Contract parsing

`Contract::fromFile` reads a JSON file and decodes it with strict error handling. Invalid JSON throws `ContractException` with the message `invalid JSON`.

## Route comparison

`RouteContract::compare` normalizes URI paths by replacing `{parameter}` placeholders with `{}` so parameter names are ignored. Routes and entries that match an exclusion pattern (by default `_debug` and `_debug/*`) are left out. A route with an optional last parameter counts for the path with and without it. A `HEAD` route (or contract entry) is ignored when a `GET` route exists for the same normalized URI.

## Response validation

`AssertsContract` obtains the operation for the given method and normalized URI, selects the response entry (exact status, range such as `4XX`, or `default`), extracts the JSON schema from the `application/json` content type, and validates the response body using `JsonSchemaValidator`.

## JSON Schema subset

The validator supports the keywords listed in the README. `Contract::dereference` follows local references in path items, responses and schemas; remote, unresolved and circular ones throw `ContractException`. Unknown keywords are collected as warnings and not silently ignored. Recursive references are handled with a maximum depth to prevent infinite loops.
