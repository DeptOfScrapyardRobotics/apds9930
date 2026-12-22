<?php

use GeneralPurposeIO\Contracts\IntegratedCircuits\Sensor;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Light;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Settings;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Transport;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Gain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LightPersistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Tests\Support\FakeAPDS9930;

it('boots: the ID, then the settings with both engines stopped, then the engines', function (): void {
    [$apds, $chip] = sensor();

    expect($apds)->toBeInstanceOf(Sensor::class)
        ->and($apds->hasBooted())->toBeTrue()
        ->and($chip->transactions)->toBe([
            ['r 12 1'],
            ['w 00 01', 'w 01 EDFFFF', 'w 0D 000820', 'w 1E 00', 'f 07', 'w 00 07'],
        ]);
});

it('refuses a sensor that is not on the bus', function (): void {
    sensor(fn (FakeAPDS9930 $chip) => $chip->present = false);
})->throws(APDS9930Exception::class, 'read of ID: the bus did not take it');

it('refuses another chip at the address', function (): void {
    sensor(fn (FakeAPDS9930 $chip) => $chip->registers[0x12] = 0xAB);
})->throws(APDS9930Exception::class, 'says it is 0xAB');

it('has nothing to collect until both engines finish, then gives both from one read', function (): void {
    [$apds, $chip] = sensor();

    expect($apds->collect())->toBeNull();

    $reading = $apds->measure();

    expect($chip->last())->toBe(['r 13 7'])
        ->and($reading->light->broadband)->toBe(281)
        ->and($reading->light->infrared)->toBe(36)
        ->and($reading->light->lux)->toEqualWithDelta(105.107, 0.001)
        ->and($reading->light->saturated)->toBeFalse()
        ->and($reading->proximity)->toBe(42);
});

it('gives only what is enabled, and does not wait for the rest', function (): void {
    [$light] = sensor(settings: new APDS9930Settings(proximity: false));
    [$proximity] = sensor(settings: new APDS9930Settings(light: false));

    expect($light->measure()->proximity)->toBeNull()
        ->and($light->measure()->light)->not->toBeNull()
        ->and($proximity->measure()->light)->toBeNull()
        ->and($proximity->measure()->proximity)->toBe(42);
});

it('gives up on a chip that finishes nothing', function (): void {
    [$apds] = sensor(fn (FakeAPDS9930 $chip) => $chip->measures = false, new APDS9930Settings(light: false));

    $apds->measure();
})->throws(APDS9930Exception::class, 'finished no measurement in 21 ms');

it('never returns a result from the settings before', function (): void {
    [$apds, $chip] = sensor();
    $apds->measure();
    $chip->counts = [2_224, 287, 41];

    $apds->configure(new APDS9930Settings(gain: APDS9930Gain::X8));

    expect($apds->collect())->toBeNull()
        ->and($apds->measure()->light->broadband)->toBe(2_224)
        ->and($apds->settings()->gain)->toBe(APDS9930Gain::X8);
});

it('sleeps, refuses to measure, and wakes with its settings', function (): void {
    [$apds, $chip] = sensor();

    $apds->sleep();

    expect($chip->last())->toBe(['w 00 00', 'f 07'])
        ->and(fn () => $apds->measure())->toThrow(APDS9930Exception::class, 'is asleep')
        ->and(fn () => $apds->watchLight(0, 200))->toThrow(APDS9930Exception::class, 'is asleep');

    $apds->wake();

    expect($chip->registers[0x00])->toBe(0x07)
        ->and($apds->measure()->proximity)->toBe(42);
});

it('refuses to measure before it is booted', function (): void {
    (new APDS9930(new APDS9930Transport(new FakeAPDS9930)))->measure();
})->throws(APDS9930Exception::class, 'call boot() or wake() first');

it('watches light and proximity each with its own window and persistence', function (): void {
    [$apds, $chip] = sensor();

    $apds->watchLight(100, 5_000, APDS9930LightPersistence::OUTSIDE_5);

    expect($chip->last())->toBe(['w 04 64008813', 'w 0C 04', 'f 06', 'w 00 17']);

    $apds->watchProximity(0, 300, 2);

    expect($chip->last())->toBe(['w 08 00002C01', 'w 0C 24', 'f 05', 'w 00 37']);

    $apds->unwatch();

    expect($chip->last())->toBe(['w 00 07', 'f 07']);
});

it('keeps a watch through a change of settings, unless its engine is turned off', function (): void {
    [$apds, $chip] = sensor();
    $apds->watchLight(100, 5_000);
    $apds->watchProximity(0, 300);

    $apds->configure(new APDS9930Settings(proximity: false));

    expect($chip->registers[0x00])->toBe(0x13)
        ->and($apds->lightWindow())->toBe([100, 5_000]);

    $apds->configure(new APDS9930Settings(light: false));

    expect($chip->registers[0x00])->toBe(0x05)
        ->and($apds->lightWindow())->toBeNull();
});

it('writes the light window again at a new gain and integration time, so it keeps its light levels', function (): void {
    [$apds, $chip] = sensor();
    $apds->watchLight(100, 5_000);

    $apds->configure(new APDS9930Settings(gain: APDS9930Gain::X8));

    expect($chip->last())->toBe(['w 00 01', 'w 01 EDFFFF', 'w 0D 000821', 'w 1E 00', 'w 04 2003409C', 'f 07', 'w 00 17'])
        ->and($apds->lightWindow())->toBe([800, 40_000]);

    $apds->configure(new APDS9930Settings(gain: APDS9930Gain::X8, integration_ms: 100));

    expect($apds->lightWindow())->toBe([1_558, 0xFFFF]);

    $apds->configure(new APDS9930Settings);

    expect($apds->lightWindow())->toBe([100, 5_000]);

    $apds->watchLight(100, 0xFFFF);
    $apds->configure(new APDS9930Settings(reduced_gain: true));

    expect($apds->lightWindow())->toBe([16, 0xFFFF]);

    $apds->unwatch();

    expect($apds->lightWindow())->toBeNull();
});

it('refuses to watch what it does not measure, or a window that is not one', function (): void {
    [$apds] = sensor(settings: new APDS9930Settings(proximity: false));

    expect(fn () => $apds->watchProximity(0, 300))->toThrow(APDS9930Exception::class, 'cannot watch proximity')
        ->and(fn () => $apds->watchLight(200, 100))->toThrow(APDS9930Exception::class, 'must run upward')
        ->and(fn () => $apds->watchLight(0, 65_536))->toThrow(APDS9930Exception::class, 'within 0 to 65535');
});

it('clears a latched proximity saturation once read', function (): void {
    [$apds, $chip] = sensor();
    $apds->measure();
    $chip->registers[0x13] |= 0x40;

    expect($apds->measure()->status->proximity_saturated)->toBeTrue()
        ->and($chip->last())->toBe(['f 05'])
        ->and($apds->measure()->status->proximity_saturated)->toBeFalse();
});

it('leaves saturation latched with a watched interrupt, for clearInterrupts()', function (): void {
    [$apds, $chip] = sensor();
    $apds->watchProximity(0, 300);
    $apds->measure();
    $chip->registers[0x13] |= 0x60;

    $apds->measure();

    expect($apds->status()->proximity_interrupt)->toBeTrue();

    $apds->clearInterrupts();

    expect($apds->status()->proximity_interrupt)->toBeFalse()
        ->and($apds->status()->proximity_saturated)->toBeFalse();
});

it('works out lux as the datasheet does', function (): void {
    // Its sample: Ch0 5000, Ch1 525, gain 1, 400 ms.
    $settings = new APDS9930Settings(integration_ms: 400);

    expect(APDS9930Light::fromCounts(5_000, 525, $settings)->lux)->toEqualWithDelta(255.0, 1.5)
        ->and(APDS9930Light::fromCounts(100, 100, $settings)->lux)->toBe(0.0)
        ->and(APDS9930Light::fromCounts(5_000, 525, new APDS9930Settings(reduced_gain: true, integration_ms: 400))->lux)
        ->toEqualWithDelta(APDS9930Light::fromCounts(5_000, 525, $settings)->lux / 0.16, 0.001);
});

it('knows the ceiling at each integration time', function (float $ms, int $cycles, int $ceiling): void {
    $settings = new APDS9930Settings(integration_ms: $ms);

    expect($settings->integration_cycles)->toBe($cycles)
        ->and($settings->ceiling())->toBe($ceiling)
        ->and(APDS9930Light::fromCounts($ceiling, 0, $settings)->saturated)->toBeTrue()
        ->and(APDS9930Light::fromCounts($ceiling - 1, 0, $settings)->saturated)->toBeFalse();
})->with([[2.73, 1, 1_023], [27.3, 10, 10_239], [50, 19, 19_455], [100, 37, 37_887], [699, 256, 65_535]]);

it('times a whole cycle', function (): void {
    expect((new APDS9930Settings)->cycleMicroseconds())->toBe(3 * 2_730 + 128 + 20 * 2_730)
        ->and((new APDS9930Settings(light: false, wait_ms: 1_000))->cycleMicroseconds())->toBe(3 * 2_730 + 128 + 31 * 32_760);
});
