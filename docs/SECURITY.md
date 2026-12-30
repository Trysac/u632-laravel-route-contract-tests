# Security

## Defended

- No network calls are made. A `$ref` that does not start with `#/` throws `ContractException` with `remote reference "..." is not allowed`.
- Local `$ref` values are resolved only inside the contract.
- Validation recursion is limited to depth 100. Deeper input returns `<path>: maximum validation depth exceeded` instead of recursing further.
- Contract files that are not readable, contain invalid JSON, or have a non-object root throw `ContractException`. Invalid JSON messages contain `invalid JSON`.
- Unknown JSON Schema keywords are collected as warnings (`Unknown contract keyword: <keyword>`) rather than being silently ignored.
- Route comparison leaves out only the URIs that match the exclusion patterns, by default `_debug` and `_debug/*`.

## Not defended

- The library reads the contract path it is given, directly or through `route-contract-tests.contract_path`; it does not restrict that path to the project directory.
- Contract files and response bodies have no size limit in this library. Response bodies are read in full, and JSON decoding uses PHP's default depth of 512.
- No authentication, authorization, request validation, or signature checking is performed.
- Assertion messages are not redacted. They can include JSON paths, expected and actual types, values in `enum` mismatches, and reference strings. Do not place secrets in contract files or in response bodies that are validated by failing assertions.
- YAML contracts are not parsed; only JSON is supported.
- No network access is attempted or allowed for references.
