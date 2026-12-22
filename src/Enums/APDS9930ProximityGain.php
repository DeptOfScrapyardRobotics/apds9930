<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;

/** PGAIN, bits 3:2 of CONTROL: the proximity detector's gain. 1x suits most uses. */
enum APDS9930ProximityGain: int
{
    case X1 = 0b00;
    case X2 = 0b01;
    case X4 = 0b10;
    case X8 = 0b11;

    /** @throws APDS9930Exception when the chip has no such gain */
    public static function fromMultiplier(int $multiplier): self
    {
        return array_find(self::cases(), fn (self $gain): bool => 1 << $gain->value === $multiplier)
            ?? throw APDS9930Exception::unsupported('proximity gain', $multiplier, '1, 2, 4 or 8');
    }
}
