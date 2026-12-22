<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;

/** AGAIN, bits 1:0 of CONTROL: the light channels' gain. */
enum APDS9930Gain: int
{
    case X1 = 0b00;
    case X8 = 0b01;
    case X16 = 0b10;
    case X120 = 0b11;

    public function multiplier(): int
    {
        return match ($this) {
            self::X1 => 1,
            self::X8 => 8,
            self::X16 => 16,
            self::X120 => 120,
        };
    }

    /** @throws APDS9930Exception when the chip has no such gain */
    public static function fromMultiplier(int $multiplier): self
    {
        return array_find(self::cases(), fn (self $gain): bool => $gain->multiplier() === $multiplier)
            ?? throw APDS9930Exception::unsupported('gain', $multiplier, '1, 8, 16 or 120');
    }
}
