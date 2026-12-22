<?php

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Configuration;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Control;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Enable;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Persistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930ProximityOffset;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Status;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Gain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LedDrive;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LightPersistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930ProximityGain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Register;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930SpecialFunction;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

it('puts each field in its bits and reads it back', function (DataRegister $register, int $byte): void {
    expect($register->toByte())->toBe($byte)
        ->and($register::fromByte($byte))->toEqual($register);
})->with([
    'enable: power' => [new APDS9930Enable(power: true), 0x01],
    'enable: light' => [new APDS9930Enable(light: true), 0x02],
    'enable: proximity' => [new APDS9930Enable(proximity: true), 0x04],
    'enable: wait' => [new APDS9930Enable(wait: true), 0x08],
    'enable: light interrupt' => [new APDS9930Enable(light_interrupt: true), 0x10],
    'enable: proximity interrupt' => [new APDS9930Enable(proximity_interrupt: true), 0x20],
    'enable: sleep after interrupt' => [new APDS9930Enable(sleep_after_interrupt: true), 0x40],
    'persistence' => [new APDS9930Persistence(APDS9930LightPersistence::OUTSIDE_60, 2), 0x2F],
    'config: reduced gain' => [new APDS9930Configuration(reduced_gain: true), 0x04],
    'config: long wait' => [new APDS9930Configuration(long_wait: true), 0x02],
    'config: reduced drive' => [new APDS9930Configuration(reduced_drive: true), 0x01],
    'control: defaults' => [new APDS9930Control, 0x20],
    'control: everything' => [new APDS9930Control(APDS9930Gain::X16, APDS9930ProximityGain::X2, APDS9930LedDrive::MA_12_5), 0xE6],
    'status: light valid' => [new APDS9930Status(light_valid: true), 0x01],
    'status: proximity valid' => [new APDS9930Status(proximity_valid: true), 0x02],
    'status: light interrupt' => [new APDS9930Status(light_interrupt: true), 0x10],
    'status: proximity interrupt' => [new APDS9930Status(proximity_interrupt: true), 0x20],
    'status: saturated' => [new APDS9930Status(proximity_saturated: true), 0x40],
    'offset: positive' => [new APDS9930ProximityOffset(5), 0x85],
    'offset: negative' => [new APDS9930ProximityOffset(-127), 0x7F],
    'offset: none' => [new APDS9930ProximityOffset, 0x00],
]);

it('reads as clear at power-on', function (string $register): void {
    expect($register::none()->toByte())->toBe(0);
})->with([
    APDS9930Enable::class, APDS9930Persistence::class, APDS9930Configuration::class,
    APDS9930Control::class, APDS9930Status::class, APDS9930ProximityOffset::class,
]);

it('makes command bytes', function (): void {
    expect(bin2hex(APDS9930Register::ENABLE->command()))->toBe('a0')
        ->and(bin2hex(APDS9930Register::POFFSET->command()))->toBe('be')
        ->and(bin2hex(APDS9930SpecialFunction::CLEAR_PROXIMITY_INTERRUPT->command()))->toBe('e5')
        ->and(bin2hex(APDS9930SpecialFunction::CLEAR_LIGHT_INTERRUPT->command()))->toBe('e6')
        ->and(bin2hex(APDS9930SpecialFunction::CLEAR_BOTH_INTERRUPTS->command()))->toBe('e7');
});

it('refuses a proximity persistence beyond four bits', function (): void {
    new APDS9930Persistence(proximity: 16);
})->throws(APDS9930Exception::class, 'use 0 to 15');
