<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** Commands with no register: bit 7 set, 11 in 6:5, the function in 4:0. Each clears itself. */
enum APDS9930SpecialFunction: int
{
    /** Also clears a latched proximity saturation. */
    case CLEAR_PROXIMITY_INTERRUPT = 0b00101;

    case CLEAR_LIGHT_INTERRUPT = 0b00110;

    /** Also clears a latched proximity saturation. */
    case CLEAR_BOTH_INTERRUPTS = 0b00111;

    public function command(): string
    {
        return chr(0b1110_0000 | $this->value);
    }
}
