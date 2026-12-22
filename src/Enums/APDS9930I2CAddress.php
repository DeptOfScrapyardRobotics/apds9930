<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** The APDS-9930 has one fixed address. */
enum APDS9930I2CAddress: int
{
    case FIXED = 0x39;
}
