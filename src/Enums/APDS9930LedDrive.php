<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;

/** PDRIVE, bits 7:6 of CONTROL: the current through the infrared LED. 100 mA is recommended, with 8 pulses. */
enum APDS9930LedDrive: int
{
    case MA_100 = 0b00;
    case MA_50 = 0b01;
    case MA_25 = 0b10;
    case MA_12_5 = 0b11;

    /** @throws APDS9930Exception when the chip has no such drive */
    public static function fromMilliamps(float $milliamps): self
    {
        return array_find(self::cases(), fn (self $drive): bool => 100.0 / (1 << $drive->value) === $milliamps)
            ?? throw APDS9930Exception::unsupported('LED drive in mA', $milliamps, '100, 50, 25 or 12.5');
    }
}
