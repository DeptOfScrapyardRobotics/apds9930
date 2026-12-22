<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** One thing the chip interrupts for, backed by its bit in ENABLE and in STATUS. */
enum APDS9930InterruptFunction: int
{
    case PROXIMITY = 5;
    case LIGHT = 4;

    /** The last part of its mail's name. */
    public function property(): string
    {
        return strtolower($this->name);
    }

    public function mask(): int
    {
        return 1 << $this->value;
    }

    /** The command that clears these and no other, so one that fires meanwhile keeps the pin low. */
    public static function clearing(self ...$functions): APDS9930SpecialFunction
    {
        return match (array_reduce($functions, fn (int $mask, self $function): int => $mask | $function->mask(), 0)) {
            self::LIGHT->mask() => APDS9930SpecialFunction::CLEAR_LIGHT_INTERRUPT,
            self::PROXIMITY->mask() => APDS9930SpecialFunction::CLEAR_PROXIMITY_INTERRUPT,
            default => APDS9930SpecialFunction::CLEAR_BOTH_INTERRUPTS,
        };
    }
}
