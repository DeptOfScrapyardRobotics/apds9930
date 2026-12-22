<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** CONFIG (0x0D). 7:3 reserved 0, 2 AGL, 1 WLONG, 0 PDL. */
readonly class APDS9930Configuration extends DataRegister
{
    public function __construct(
        /** Scales the light gain by 0.16, for bright light. Not with a gain above 8x. */
        public bool $reduced_gain = false,
        /** Makes each wait step 12 times longer. */
        public bool $long_wait = false,
        /** Divides the LED current by 9. */
        public bool $reduced_drive = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('00000%b%b%b', $this->reduced_gain, $this->long_wait, $this->reduced_drive);
    }

    public static function fromByte(int $byte): static
    {
        return new static(($byte >> 2 & 1) === 1, ($byte >> 1 & 1) === 1, ($byte & 1) === 1);
    }

    public static function none(): static
    {
        return new static;
    }
}
