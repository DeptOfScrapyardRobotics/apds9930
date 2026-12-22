<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Gain;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LedDrive;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930ProximityGain;

/**
 * CONTROL (0x0F). 7:6 PDRIVE, 5:4 PDIODE, 3:2 PGAIN, 1:0 AGAIN. PDIODE's one valid value is 10, the Ch1 diode, and
 * proximity does not work without it; clear, as at power-on, no diode is selected.
 */
readonly class APDS9930Control extends DataRegister
{
    public function __construct(
        public APDS9930Gain $gain = APDS9930Gain::X1,
        public APDS9930ProximityGain $proximity_gain = APDS9930ProximityGain::X1,
        public APDS9930LedDrive $led_drive = APDS9930LedDrive::MA_100,
        public bool $proximity_diode = true,
    ) {}

    public function toBits(): string
    {
        return sprintf('%02b%b0%02b%02b', $this->led_drive->value, $this->proximity_diode, $this->proximity_gain->value, $this->gain->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            APDS9930Gain::from($byte & 0b11),
            APDS9930ProximityGain::from($byte >> 2 & 0b11),
            APDS9930LedDrive::from($byte >> 6 & 0b11),
            ($byte >> 4 & 0b11) === 0b10,
        );
    }

    /** As at power-on: no proximity diode. */
    public static function none(): static
    {
        return new static(proximity_diode: false);
    }
}
