<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts;

use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use GeneralPurposeIO\IntegratedCircuits\DataRegister;

/** ENABLE (0x00). 7 reserved 0, 6 SAI, 5 PIEN, 4 AIEN, 3 WEN, 2 PEN, 1 AEN, 0 PON. Power-on is 0x00: asleep. */
readonly class APDS9930Enable extends DataRegister
{
    public function __construct(
        public bool $power = false,
        public bool $light = false,
        public bool $proximity = false,
        public bool $wait = false,
        public bool $light_interrupt = false,
        public bool $proximity_interrupt = false,
        /** Sleeps after an interrupt until it is cleared. */
        public bool $sleep_after_interrupt = false,
    ) {}

    public function toBits(): string
    {
        return sprintf('0%b%b%b%b%b%b%b', $this->sleep_after_interrupt, $this->proximity_interrupt, $this->light_interrupt, $this->wait, $this->proximity, $this->light, $this->power);
    }

    public static function fromByte(int $byte): static
    {
        return new static(
            power: ($byte & 1) === 1,
            light: ($byte >> 1 & 1) === 1,
            proximity: ($byte >> 2 & 1) === 1,
            wait: ($byte >> 3 & 1) === 1,
            light_interrupt: ($byte >> 4 & 1) === 1,
            proximity_interrupt: ($byte >> 5 & 1) === 1,
            sleep_after_interrupt: ($byte >> 6 & 1) === 1,
        );
    }

    /** Asleep, as at power-on. */
    public static function none(): static
    {
        return new static;
    }

    public function withInterrupts(bool $light, bool $proximity): static
    {
        return new static($this->power, $this->light, $this->proximity, $this->wait, $light, $proximity, $this->sleep_after_interrupt);
    }

    /**
     * The interrupts that reach the INT pin, proximity first.
     *
     * @return list<APDS9930InterruptFunction>
     */
    public function interrupts(): array
    {
        return array_values(array_filter(
            APDS9930InterruptFunction::cases(),
            fn (APDS9930InterruptFunction $function): bool => $function === APDS9930InterruptFunction::LIGHT ? $this->light_interrupt : $this->proximity_interrupt,
        ));
    }
}
