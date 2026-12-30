<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use Trysac\LaravelRouteContractTests\Support\JsonSchemaValidator;

/**
 * PHPUnit assertions to check an HTTP response against an OpenAPI contract.
 */
trait AssertsContract
{
    private ?Contract $contract = null;

    /**
     * Set the contract used by the assertions.
     */
    public function setContract(Contract $contract): void
    {
        $this->contract = $contract;
    }

    /**
     * Assert that a response matches the contract for a method and URI.
     *
     * @param Response|TestResponse<Response> $response
     */
    public function assertMatchesContract(
        Response|TestResponse $response,
        string $method,
        string $uri,
        ?Contract $contract = null
    ): void {
        $contract ??= $this->contract;
        if ($contract === null) {
            Assert::fail('No contract has been set. Call setContract() first.');
        }

        if ($response instanceof TestResponse) {
            $response = $response->baseResponse;
        }
        $status = $response->getStatusCode();
        $operation = $contract->getOperation($method, $uri);
        if ($operation === null) {
            Assert::fail(sprintf('undocumented %s %s', strtoupper($method), $uri));
        }

        $responses = $contract->getResponses($method, $uri);
        $key = Contract::matchStatus($responses, $status);
        $documented = $key === null ? null : ($responses[$key] ?? null);
        if ($documented === null) {
            Assert::fail(sprintf(
                'status %d is not in the contract (%s)',
                $status,
                implode(', ', array_keys($responses)),
            ));
        }

        $schema = $contract->getSchemaFromResponse($documented);
        $errors = [];
        if ($schema !== null) {
            $body = $response->getContent();
            if (!is_string($body)) {
                Assert::fail('response body is not valid JSON');
            }
            $data = json_decode($body, false);
            if (json_last_error() !== JSON_ERROR_NONE) {
                Assert::fail('response body is not valid JSON');
            }

            $validator = new JsonSchemaValidator($contract);
            $errors = $validator->validate($data, $schema);
            $contract->addWarnings($validator->getWarnings());
        }
        Assert::assertCount(0, $errors, "Contract validation failed:\n" . implode("\n", $errors));
    }
}
