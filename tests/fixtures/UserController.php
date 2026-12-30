<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests\Tests\Fixtures;

use Illuminate\Http\JsonResponse;

/**
 * Controller used by the integration test.
 */
final class UserController
{
    public function show(string $id): JsonResponse
    {
        if ($id === '1') {
            return new JsonResponse(['id' => 1, 'name' => 'Ana']);
        }
        if ($id === '2') {
            return new JsonResponse(['id' => '2', 'name' => 'Ana']);
        }

        return new JsonResponse(['id' => 3]);
    }
}
