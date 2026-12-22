<?php

use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Providers\APDS9930ServiceProvider;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930;
use Voyager\Config\Repository;
use Voyager\NutsAndBolts\ServiceProvider;

it('registers the wiring config under the circuits tree, keeping what the app set', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository(['circuits' => ['apds9930' => ['default_config' => 'bench']]]));

    (new APDS9930ServiceProvider($app))->register();

    expect($app->make('config')->get('circuits.apds9930.default_config'))->toBe('bench')
        ->and($app->make('config')->get('circuits.apds9930.configs.i2c'))->toBe([
            'driver' => 'none', 'device' => '', 'slave' => 0x39,
            'int' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0], 'light' => true, 'proximity' => true, 'gain' => 1,
            'reduced_gain' => false, 'integration_ms' => 50, 'proximity_gain' => 1, 'led_ma' => 100, 'pulses' => 8,
            'proximity_offset' => 0, 'wait_ms' => 0, 'glass_attenuation' => 0.49,
        ]);
});

it('publishes the config into config/circuits under the apds9930-config tag', function (): void {
    $app = new ConfigPathVessel('/app/config');
    $app->registerInstance('config', new Repository);

    $provider = new APDS9930ServiceProvider($app);
    $provider->register();
    $provider->boot();

    expect(ServiceProvider::pathsToPublish(APDS9930ServiceProvider::class, 'apds9930-config'))
        ->toBe([dirname(__DIR__, 2).'/config/apds9930.php' => '/app/config/circuits/apds9930.php']);
});

it('adds the chip to the circuit catalog when one is bound, and boots without one', function (): void {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository);
    $app->registerInstance('circuit', $catalog = new CircuitRegistry);
    $bare = new ConfigPathVessel;
    $bare->registerInstance('config', new Repository);

    foreach ([$app, $bare] as $vessel) {
        $provider = new APDS9930ServiceProvider($vessel);
        $provider->register();
        $provider->boot();
    }

    expect($catalog->listCircuits())->toBe(['apds9930' => APDS9930::class])
        ->and($bare->isBound('circuit'))->toBeFalse();
});
