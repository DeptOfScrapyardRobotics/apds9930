<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** APERS, bits 3:0 of PERS: how many Ch0 results in a row must be outside the window before the interrupt. */
enum APDS9930LightPersistence: int
{
    /** Interrupts after every light measurement, inside the window or not. */
    case EVERY_CYCLE = 0b0000;
    case OUTSIDE_1 = 0b0001;
    case OUTSIDE_2 = 0b0010;
    case OUTSIDE_3 = 0b0011;
    case OUTSIDE_5 = 0b0100;
    case OUTSIDE_10 = 0b0101;
    case OUTSIDE_15 = 0b0110;
    case OUTSIDE_20 = 0b0111;
    case OUTSIDE_25 = 0b1000;
    case OUTSIDE_30 = 0b1001;
    case OUTSIDE_35 = 0b1010;
    case OUTSIDE_40 = 0b1011;
    case OUTSIDE_45 = 0b1100;
    case OUTSIDE_50 = 0b1101;
    case OUTSIDE_55 = 0b1110;
    case OUTSIDE_60 = 0b1111;
}
