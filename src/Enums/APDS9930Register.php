<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Enums;

/** The register map. Two-byte values are low byte first, named here by their low byte. */
enum APDS9930Register: int
{
    case ENABLE = 0x00;
    case ATIME = 0x01;
    case PTIME = 0x02;
    case WTIME = 0x03;
    case AILT = 0x04;
    case AIHT = 0x06;
    case PILT = 0x08;
    case PIHT = 0x0A;
    case PERS = 0x0C;
    case CONFIG = 0x0D;
    case PPULSE = 0x0E;
    case CONTROL = 0x0F;
    case ID = 0x12;
    case STATUS = 0x13;
    case CH0DATA = 0x14;
    case CH1DATA = 0x16;
    case PDATA = 0x18;
    case POFFSET = 0x1E;

    /** The command byte that addresses it: bit 7 set, auto-increment in 6:5, the address in 4:0. */
    public function command(): string
    {
        return chr(0b1010_0000 | $this->value);
    }
}
