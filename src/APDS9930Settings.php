<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Configuration;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Control;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Enable;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930ProximityOffset;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Gain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LedDrive;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930ProximityGain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Timing;

/**
 * What the chip measures and how. The defaults are the datasheet's recommendations: 51.9 ms of light, which averages
 * out 50 and 60 Hz lamp flicker, and 8 LED pulses at 100 mA.
 */
final readonly class APDS9930Settings
{
    /** Light integration in steps of 2.73 ms, 1 to 256: $integration_ms rounded up. */
    public int $integration_cycles;

    /** Wait steps between proximity and light, 1 to 256, or 0 for no wait. */
    public int $wait_cycles;

    /** Whether each wait step is 12 times longer, as a wait beyond 699 ms needs. */
    public bool $long_wait;

    /**
     * @param  bool  $reduced_gain  scales the light gain by 0.16, for bright light; with a gain of 1 or 8 only
     * @param  float  $integration_ms  2.73 to 699
     * @param  int  $pulses  LED pulses per proximity measurement, 1 to 255
     * @param  int  $proximity_offset  shifts proximity counts, -127 to 127, against reflections from a cover glass
     * @param  float  $wait_ms  rest in every cycle to save power, 0 to 8386
     * @param  float  $glass_attenuation  the lux equation's GA: 0.49 in open air, more behind glass
     *
     * @throws APDS9930Exception when a value is outside what the chip takes
     */
    public function __construct(
        public bool $light = true,
        public bool $proximity = true,
        public APDS9930Gain $gain = APDS9930Gain::X1,
        public bool $reduced_gain = false,
        float $integration_ms = 50,
        public APDS9930ProximityGain $proximity_gain = APDS9930ProximityGain::X1,
        public APDS9930LedDrive $led_drive = APDS9930LedDrive::MA_100,
        public int $pulses = 8,
        public int $proximity_offset = 0,
        float $wait_ms = 0,
        public float $glass_attenuation = 0.49,
    ) {
        $step = APDS9930Timing::STEP->microseconds() / 1000;

        match (true) {
            ! $light && ! $proximity => throw APDS9930Exception::nothingEnabled(),
            $reduced_gain && $gain->multiplier() > 8 => throw APDS9930Exception::reducedGainTooHigh($gain->multiplier()),
            $integration_ms < $step || $integration_ms > 699 => throw APDS9930Exception::unsupported('integration time in ms', $integration_ms, '2.73 to 699'),
            $pulses < 1 || $pulses > 255 => throw APDS9930Exception::unsupported('pulse count', $pulses, '1 to 255'),
            $wait_ms < 0 || $wait_ms > 8386 => throw APDS9930Exception::unsupported('wait in ms', $wait_ms, '0 to 8386'),
            $glass_attenuation <= 0 => throw APDS9930Exception::unsupported('glass attenuation', $glass_attenuation, 'a number above 0'),
            default => new APDS9930ProximityOffset($proximity_offset), // refuses an offset beyond ±127
        };

        // Rounded first, so 27.3 ms is 10 steps and not 11.
        $steps = fn (float $ms, float $step): int => min(256, (int) ceil(round($ms / $step, 6)));

        $this->integration_cycles = $steps($integration_ms, $step);
        $this->long_wait = $wait_ms > 699;
        $this->wait_cycles = $steps($wait_ms, $this->long_wait ? $step * 12 : $step);
    }

    /** The integration time the chip runs, in ms. */
    public function integrationMilliseconds(): float
    {
        return $this->integration_cycles * APDS9930Timing::STEP->microseconds() / 1000;
    }

    /** The highest count a light channel can reach: 1024 a step, up to 16 bits. */
    public function ceiling(): int
    {
        return min(0xFFFF, $this->integration_cycles * 1024 - 1);
    }

    /** The light gain with the reduction in it. */
    public function effectiveGain(): float
    {
        return $this->gain->multiplier() * ($this->reduced_gain ? 0.16 : 1.0);
    }

    /** One whole turn of the chip's state machine: proximity, wait, light. */
    public function cycleMicroseconds(): int
    {
        $step = APDS9930Timing::STEP->microseconds();

        return ($this->proximity ? 3 * $step + $this->pulses * APDS9930Timing::PULSE->microseconds() : 0)
            + $this->wait_cycles * $step * ($this->long_wait ? 12 : 1)
            + ($this->light ? ($this->integration_cycles + 1) * $step : 0);
    }

    public function enable(): APDS9930Enable
    {
        return new APDS9930Enable(power: true, light: $this->light, proximity: $this->proximity, wait: $this->wait_cycles > 0);
    }

    public function configuration(): APDS9930Configuration
    {
        return new APDS9930Configuration($this->reduced_gain, $this->long_wait);
    }

    public function control(): APDS9930Control
    {
        return new APDS9930Control($this->gain, $this->proximity_gain, $this->led_drive);
    }

    /** ATIME, PTIME and WTIME, each 256 less its steps. PTIME stays at one step, as the datasheet recommends. */
    public function times(): string
    {
        return pack('C3', 256 - $this->integration_cycles, 0xFF, $this->wait_cycles > 0 ? 256 - $this->wait_cycles : 0xFF);
    }
}
