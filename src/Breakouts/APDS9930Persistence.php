<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930Exception;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LightPersistence;

/** PERS (0x0C). 7:4 PPERS, 3:0 APERS. */
readonly class APDS9930Persistence extends DataRegister
{
    /**
     * @param  int  $proximity  results in a row outside the window before the interrupt, 1 to 15; 0 interrupts every cycle
     *
     * @throws APDS9930Exception when $proximity is not 0 to 15
     */
    public function __construct(
        public APDS9930LightPersistence $light = APDS9930LightPersistence::EVERY_CYCLE,
        public int $proximity = 0,
    ) {
        if ($proximity < 0 || $proximity > 15) {
            throw APDS9930Exception::unsupported('proximity persistence', $proximity, '0 to 15');
        }
    }

    public function toBits(): string
    {
        return sprintf('%04b%04b', $this->proximity, $this->light->value);
    }

    public static function fromByte(int $byte): static
    {
        return new static(APDS9930LightPersistence::from($byte & 0b1111), $byte >> 4 & 0b1111);
    }

    public static function none(): static
    {
        return new static;
    }
}
