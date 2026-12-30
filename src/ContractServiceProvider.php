<?php

declare(strict_types=1);

namespace Trysac\LaravelRouteContractTests;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

/**
 * Registers contract services in the Laravel container.
 */
final class ContractServiceProvider extends ServiceProvider
{
    /**
     * Register the contract and route contract singletons.
     */
    public function register(): void
    {
        $this->app->singleton(Contract::class, static function (Container $app): Contract {
            $path = base_path('openapi.json');
            $config = $app->make('config');
            if ($config instanceof Repository) {
                $configured = $config->get('route-contract-tests.contract_path', $path);
                if (is_string($configured) && $configured !== '') {
                    $path = $configured;
                }
            }

            return Contract::fromFile($path);
        });

        $this->app->singleton(RouteContract::class, static function (Container $app): RouteContract {
            $router = $app->make('router');
            if (!$router instanceof Router) {
                throw new \LogicException('Unable to resolve the Laravel router from the container.');
            }
            $contract = $app->make(Contract::class);
            if (!$contract instanceof Contract) {
                throw new \LogicException('Unable to resolve the contract from the container.');
            }

            $exclude = RouteContract::DEFAULT_EXCLUDE;
            $config = $app->make('config');
            if ($config instanceof Repository) {
                $configured = $config->get('route-contract-tests.exclude');
                if (is_array($configured)) {
                    $exclude = array_values(array_filter($configured, is_string(...)));
                }
            }

            return new RouteContract($router, $contract, $exclude);
        });
    }
}
