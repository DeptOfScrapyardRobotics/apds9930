<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** STATUS (0x13). 7 reserved, 6 PSAT, 5 PINT, 4 AINT, 3:2 reserved, 1 PVALID, 0 AVALID. */
readonly class APDS9930Status extends DataRegister
{
    public function __construct(
        /** Ambient light saturated the proximity detector. Latched until the proximity interrupt is cleared. */
        public bool $proximity_saturated = false,
        public bool $proximity_interrupt = false,
        public bool $light_interrupt = false,
        /** A proximity measurement has finished since the engine was enabled. */
        public bool $proximity_valid = false,
        /** A light measurement has finished since the engine was enabled. */
        public bool $light_valid = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('0%b%b%b00%b%b', $this->proximity_saturated, $this->proximity_interrupt, $this->light_interrupt, $this->proximity_valid, $this->light_valid);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            proximity_saturated: ($byte >> 6 & 1) === 1,
            proximity_interrupt: ($byte >> 5 & 1) === 1,
            light_interrupt: ($byte >> 4 & 1) === 1,
            proximity_valid: ($byte >> 1 & 1) === 1,
            light_valid: ($byte & 1) === 1,
        );
    }

    public static function none(): static
    {
        return new static;
    }

    /** Whether this interrupt's flag is set. The chip sets it against its window whether or not it is watched. */
    public function has(APDS9930InterruptFunction $function): bool
    {
        return $function === APDS9930InterruptFunction::LIGHT ? $this->light_interrupt : $this->proximity_interrupt;
    }
}
