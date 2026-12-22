<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** How long the chip takes, from the datasheet. */
enum APDS9930Timing
{
    /** After power is applied, before the first command. */
    case POWER_ON;

    /** One step of ATIME, PTIME and WTIME, and each of the fixed Prox Init, Prox Wait and ALS Init states. */
    case STEP;

    /** One proximity LED pulse. */
    case PULSE;

    /** How often a wait for a result looks again. */
    case POLL;

    public function microseconds(): int
    {
        return match ($this) {
            self::POWER_ON => 4_500,
            self::STEP => 2_730,
            self::PULSE => 16,
            self::POLL => 2_000,
        };
    }
}
