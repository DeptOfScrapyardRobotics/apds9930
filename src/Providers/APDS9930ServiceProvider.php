<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Providers;

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * The wiring config lives under the circuits tree: config('circuits.apds9930'), published to
 * config/circuits/apds9930.php, which the config loader keys the same way.
 */
class APDS9930ServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/apds9930.php', 'circuits.apds9930');
    }

    public function boot(): void
    {
        $this->publishes([
            dirname(__DIR__, 2).'/config/apds9930.php' => $this->app->configPath('circuits/apds9930.php'),
        ], 'apds9930-config');

        // With the GPIO catalog installed, the chip is conjurable by slug: app('circuit')->conjure('apds9930').
        if ($this->app->isBound('circuit')) {
            $this->app->make('circuit')->addCircuit('apds9930', APDS9930::class);
        }
    }
}
