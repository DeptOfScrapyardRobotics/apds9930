<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException;
use Throwable;

class APDS9930Exception extends CircuitException
{
    public static function notConnected(string $protocol, string $driver, string|int $device): static
    {
        return new static("APDS9930 could not get a {$protocol} connection from driver [{$driver}] on device [{$device}].");
    }

    public static function refused(string $what): static
    {
        return new static("APDS9930 {$what}: the bus did not take it. Check the sensor's power, wiring and address.");
    }

    public static function busCannotSend(string $bus, Throwable $previous): static
    {
        return new static("APDS9930 cannot talk on its bus [{$bus}]: {$previous->getMessage()}", previous: $previous);
    }

    public static function wrongChip(int $id): static
    {
        return new static(sprintf('The chip at the APDS9930 address says it is 0x%02X; an APDS-9930 says 0x39.', $id));
    }

    public static function noResult(int $microseconds): static
    {
        return new static(sprintf('APDS9930 finished no measurement in %d ms.', intdiv($microseconds, 1000)));
    }

    public static function asleep(): static
    {
        return new static('APDS9930 is asleep and is measuring nothing: call boot() or wake() first.');
    }

    public static function nothingEnabled(): static
    {
        return new static('APDS9930 needs light, proximity or both enabled.');
    }

    public static function notMeasuring(string $what): static
    {
        return new static("APDS9930 cannot watch {$what}: it is not enabled in its settings.");
    }

    public static function unsupported(string $setting, int|float $value, string $choices): static
    {
        return new static("APDS9930 has no {$setting} of {$value}: use {$choices}.");
    }

    public static function reducedGainTooHigh(int $gain): static
    {
        return new static("APDS9930 reduced gain works with a gain of 1 or 8, not {$gain}.");
    }

    public static function thresholdOutOfRange(int $low, int $high): static
    {
        return new static("APDS9930 window [{$low}, {$high}] must run upward within 0 to 65535 counts.");
    }
}
