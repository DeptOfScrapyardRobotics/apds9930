<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Concerns;

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Settings;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Transport;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Gain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930I2CAddress;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LedDrive;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930ProximityGain;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\LineBias;
use Voyager\Vessel\ControlPanel;

/**
 * The i2c() factory the circuit catalog calls. Its parameters are the keys of a config/circuits/apds9930.php entry, so
 * app('circuit')->conjure('apds9930') builds a wired, booted sensor from the app's config alone. A bus or pin device
 * that is not connected yet is connected here; one the app already connected is shared as it is. The bus is connected
 * before the INT pin, so a pin on an FT232H rides its context.
 */
trait ConjuresAPDS9930
{
    /**
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $int
     * @param  int  $gain  1, 8, 16 or 120
     * @param  float  $integration_ms  2.73 to 699
     * @param  int  $proximity_gain  1, 2, 4 or 8
     * @param  float  $led_ma  100, 50, 25 or 12.5
     * @param  int  $pulses  1 to 255
     * @param  int  $proximity_offset  -127 to 127
     * @param  float  $wait_ms  0 to 8386
     */
    public static function i2c(
        string $driver,
        string|int $device,
        int $slave = APDS9930I2CAddress::FIXED->value,
        array $int = [],
        bool $light = true,
        bool $proximity = true,
        int $gain = 1,
        bool $reduced_gain = false,
        float $integration_ms = 50,
        int $proximity_gain = 1,
        float $led_ma = 100,
        int $pulses = 8,
        int $proximity_offset = 0,
        float $wait_ms = 0,
        float $glass_attenuation = 0.49,
        bool $boot_now = true,
    ): static {
        $settings = new APDS9930Settings(
            $light,
            $proximity,
            APDS9930Gain::fromMultiplier($gain),
            $reduced_gain,
            $integration_ms,
            APDS9930ProximityGain::fromMultiplier($proximity_gain),
            APDS9930LedDrive::fromMilliamps($led_ma),
            $pulses,
            $proximity_offset,
            $wait_ms,
            $glass_attenuation,
        );

        $bus = ControlPanel::getInstance()->make('gpio.i2c')->driver($driver);
        $i2c = $bus->device($device, $slave) ?? $bus->connectTo($device)->register()->device($device, $slave);

        if (is_null($i2c)) {
            throw APDS9930Exception::notConnected('I2C', $driver, $device);
        }

        return new static(new APDS9930Transport($i2c, static::line($int)), $settings, $boot_now);
    }

    /**
     * The INT pin, or null when its config is not enabled. The chip only pulls the pin low, so the input asks for a
     * pull-up; a driver that sets no bias leaves the line to the breakout's own resistor.
     *
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $line
     */
    protected static function line(array $line): ?DigitalInTransport
    {
        if (! ($line['enabled'] ?? false)) {
            return null;
        }

        $pins = ControlPanel::getInstance()->make('gpio.digital')->driver($line['driver']);
        $pin = $pins->input($line['device'], $line['pin'], LineBias::PULL_UP)
            ?? $pins->connectTo($line['device'])->register()->input($line['device'], $line['pin'], LineBias::PULL_UP);

        return $pin ?? throw APDS9930Exception::notConnected('DigitalIO', $line['driver'], $line['device']);
    }
}
