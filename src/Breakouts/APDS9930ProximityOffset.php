<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;

/** POFFSET (0x1E). 7 the sign, 1 for positive, 6:0 the magnitude: how far proximity counts are shifted. */
readonly class APDS9930ProximityOffset extends DataRegister
{
    /** @throws APDS9930Exception when $offset is not -127 to 127 */
    public function __construct(
        public int $offset = 0,
    ) {
        if (abs($offset) > 127) {
            throw APDS9930Exception::unsupported('proximity offset', $offset, '-127 to 127');
        }
    }

    public function toBits(): string
    {
        return sprintf('%b%07b', $this->offset > 0, abs($this->offset));
    }

    public static function fromByte(int $byte): static
    {
        return new static(($byte & 0x80) === 0 ? -($byte & 0x7F) : $byte & 0x7F);
    }

    public static function none(): static
    {
        return new static;
    }
}
