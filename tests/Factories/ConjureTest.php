<?php

use DeptOfScrapyardRobotics\Sensors\APDS9930\Providers\APDS9930ServiceProvider;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;
use GeneralPurposeIO\Contracts\Digital\LineBias;

/** The provider's config with the app's i2c entry over it, and the provider booted onto the bench's catalog. */
function conjureBench(array $i2c = []): array
{
    $bench = fakeBench(['circuits' => ['apds9930' => ['configs' => ['i2c' => ['driver' => 'fake', 'device' => 1, ...$i2c]]]]]);
    $provider = new APDS9930ServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

it('conjures a booted sensor from config, connecting the bus', function (): void {
    $bench = conjureBench();

    $apds = $bench['app']->make('circuit')->conjure('apds9930');

    expect($apds)->toBeInstanceOf(APDS9930::class)
        ->and($apds->hasBooted())->toBeTrue()
        ->and($bench['i2c']->opened)->toBe([1])
        ->and($bench['i2c']->slaves['1:57']->registers[0])->toBe(0x07)
        ->and($apds->transport()->interruptPin())->toBeNull()
        ->and($bench['digital']->opened)->toBe([]);
});

it('takes the INT pin with a pull-up when its config is enabled, and serves interrupts from it', function (): void {
    $bench = conjureBench(['int' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpiochip0', 'pin' => 22]]);

    $apds = $bench['app']->make('circuit')->conjure('apds9930');
    $pin = $bench['digital']->inputs['gpiochip0:22'];
    $chip = $bench['i2c']->slaves['1:57'];
    $chip->attach($pin);
    $apds->measure();
    $apds->watchProximity(0, 30);
    $chip->land();

    expect($apds->transport()->interruptPin())->toBe($pin)
        ->and($bench['digital']->opened)->toBe(['gpiochip0'])
        ->and($bench['digital']->biases['gpiochip0:22'])->toBe(LineBias::PULL_UP)
        ->and($pin->level)->toBeFalse()
        ->and($apds->interrupts()->poll())->toHaveCount(1)
        ->and($pin->level)->toBeTrue();

    $apds->close();

    expect($pin->closed())->toBeTrue();
});

it('shares a pin device the app already connected', function (): void {
    $bench = conjureBench(['int' => ['enabled' => true, 'driver' => 'fake', 'device' => 'gpiochip0', 'pin' => 22]]);
    $bench['app']->make('gpio.digital')->driver('fake')->connectTo('gpiochip0')->register();

    $bench['app']->make('circuit')->conjure('apds9930');

    expect($bench['digital']->opened)->toBe(['gpiochip0']);
});

it('takes the settings the config names', function (): void {
    $bench = conjureBench([
        'proximity' => false, 'gain' => 8, 'reduced_gain' => true, 'integration_ms' => 100, 'proximity_gain' => 4,
        'led_ma' => 12.5, 'pulses' => 4, 'proximity_offset' => -5, 'wait_ms' => 1_000, 'glass_attenuation' => 0.98,
    ]);

    $apds = $bench['app']->make('circuit')->conjure('apds9930');
    $registers = $bench['i2c']->slaves['1:57']->registers;

    expect(array_slice($registers, 0x00, 4))->toBe([0x0B, 0xDB, 0xFF, 0xE1])
        ->and(array_slice($registers, 0x0D, 3))->toBe([0x06, 0x04, 0xE9])
        ->and($registers[0x1E])->toBe(0x05)
        ->and($apds->settings()->glass_attenuation)->toBe(0.98);
});

it('refuses settings the chip lacks before it touches the bus', function (array $i2c): void {
    $bench = conjureBench($i2c);

    expect(fn () => $bench['app']->make('circuit')->conjure('apds9930'))->toThrow(APDS9930Exception::class)
        ->and($bench['i2c']->opened)->toBe([]);
})->with([
    'gain' => [['gain' => 4]],
    'proximity gain' => [['proximity_gain' => 3]],
    'LED current' => [['led_ma' => 75]],
    'integration time' => [['integration_ms' => 700]],
    'pulses' => [['pulses' => 0]],
    'offset' => [['proximity_offset' => 128]],
    'wait' => [['wait_ms' => 9_000]],
    'glass' => [['glass_attenuation' => 0]],
    'reduced gain above 8' => [['gain' => 16, 'reduced_gain' => true]],
    'nothing to measure' => [['light' => false, 'proximity' => false]],
]);

it('shares a bus the app already connected', function (): void {
    $bench = conjureBench();
    $bench['app']->make('gpio.i2c')->driver('fake')->connectTo(1)->register();

    $bench['app']->make('circuit')->conjure('apds9930');

    expect($bench['i2c']->opened)->toBe([1]);
});

it('leaves a conjured sensor unbooted when the config says so', function (): void {
    $bench = conjureBench(['boot_now' => false]);

    $apds = $bench['app']->make('circuit')->conjure('apds9930');

    expect($apds->hasBooted())->toBeFalse()
        ->and($bench['i2c']->slaves['1:57']->transactions)->toBe([]);
});
