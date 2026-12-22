<?php

use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930I2CAddress;

/*
| conjure('apds9930') builds the sensor from default_config, or the config named.
| Each key is a parameter of APDS9930::i2c(); the INT pin is read only when
| enabled, and interrupts are then served on its edges. gain is 1, 8, 16 or 120, and
| reduced_gain scales 1 or 8 by 0.16 for bright light; integration_ms is 2.73 to
| 699; proximity_gain is 1, 2, 4 or 8; led_ma is 100, 50, 25 or 12.5; wait_ms
| rests the chip in every cycle, up to 8386; glass_attenuation is 0.49 in open air.
*/
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'none',
            'device' => '',
            'slave' => APDS9930I2CAddress::FIXED->value,
            'int' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0],
            'light' => true,
            'proximity' => true,
            'gain' => 1,
            'reduced_gain' => false,
            'integration_ms' => 50,
            'proximity_gain' => 1,
            'led_ma' => 100,
            'pulses' => 8,
            'proximity_offset' => 0,
            'wait_ms' => 0,
            'glass_attenuation' => 0.49,
        ],
    ],
];
