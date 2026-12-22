---
type: Module
title: Wiring config
description: circuits.apds9930 keys, the INT pin, the i2c() factory, provider merge, publish tag.
resource: config/
tags: [config, conjure, catalog]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-22T12:00:00Z }
sources:
  - id: factory
    resource: src/Concerns/ConjuresAPDS9930.php
    title: ConjuresAPDS9930
  - id: provider
    resource: src/Providers/APDS9930ServiceProvider.php
    title: APDS9930ServiceProvider
---

# Keys

`config/apds9930.php` has `default_config` and `configs.i2c`, whose keys are exactly `i2c()`'s parameters[^factory]:

| Key | Default | Takes |
|---|---|---|
| `driver`, `device` | `'none'`, `''` | the I2C driver and bus |
| `slave` | `0x39` | the chip's one address |
| `int` | `['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0]` | the digital driver, its device and the pin INT is wired to; read only when enabled |
| `light`, `proximity` | `true`, `true` | which engines run; at least one |
| `gain` | `1` | 1, 8, 16, 120 |
| `reduced_gain` | `false` | scales a gain of 1 or 8 by 0.16 |
| `integration_ms` | `50` | 2.73 to 699, rounded up to a step of 2.73 |
| `proximity_gain` | `1` | 1, 2, 4, 8 |
| `led_ma` | `100` | 100, 50, 25, 12.5 |
| `pulses` | `8` | 1 to 255 |
| `proximity_offset` | `0` | -127 to 127 |
| `wait_ms` | `0` | 0 to 8386 |
| `glass_attenuation` | `0.49` | above 0; 0.49 is open air |
| `boot_now` | `true` (not in the file) | whether conjuring boots it |

A value the chip cannot take throws before the bus is touched.

# Provider

`register()` merges the file under `circuits.apds9930`. `boot()` publishes it under the `apds9930-config` tag to `config/circuits/apds9930.php`, and, when `circuit` is bound, catalogs `apds9930`.[^provider]

# Factory

`i2c()` resolves `gpio.i2c` from the container, shares a bus the app already connected, or connects it. With `int` enabled it then does the same with `gpio.digital`, asking for the input with `LineBias::PULL_UP`, since the chip only pulls the pin low. It builds the transport with the bus and the pin, and the chip. On a Raspberry Pi 5 the header's pins are on device 0 (`pinctrl-rp1`).

# Related

* [overview](/overview.md) · [interrupts](/interrupts.md)

[^factory]: ConjuresAPDS9930
[^provider]: APDS9930ServiceProvider
