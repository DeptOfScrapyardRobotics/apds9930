---
type: Module
title: Package
description: APDS-9930 ambient light and proximity driver for scrapyard-io/framework 0.12 — identity, requires, classes, errors.
resource: src/
tags: [overview, sensor, i2c, apds9930]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-22T12:00:00Z }
sources:
  - id: base
    resource: src/APDS9930.php
    title: APDS9930
  - id: settings
    resource: src/APDS9930Settings.php
    title: APDS9930Settings
  - id: exception
    resource: src/APDS9930Exception.php
    title: APDS9930Exception
---

# Identity

`dept-of-scrapyard-robotics/apds9930` 0.12.0, namespace `DeptOfScrapyardRobotics\Sensors\APDS9930\`. Requires `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts` ^0.12.0 and `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel` ^0.12.0. `gpio/digital` (the INT pin) and `venusian-voyager/io-pools` (the loop) are suggested.

# Classes

| Class | Role |
|---|---|
| `APDS9930` | `Bootable` + `Sensor`: `measure()`, `collect()`, `results()`, `configure()`, `watchLight()`, `watchProximity()`, `lightWindow()`, `unwatch()`, `watched()`, `clearInterrupts()`, `interrupts()`, `status()`, `sleep()`, `wake()`[^base] |
| `APDS9930Interrupts` | the dispatcher: `on()`, `off()`, `poll()`, `wait()`, `attach()`, `detach()`; see [interrupts](/interrupts.md) |
| `APDS9930InterruptEvent` | one interrupt that fired, a `NamedSignal` with the reading taken with it |
| `APDS9930Settings` | everything the chip is told, checked, and the registers and times it works out to[^settings] |
| `APDS9930Reading` | `light` and `proximity`, each null when not enabled, and the `status` read with them |
| `APDS9930Light` | `broadband` (Ch0), `infrared` (Ch1), `lux`, `saturated`; `fromCounts()` works them out |
| `Breakouts\*` | ENABLE, PERS, CONFIG, CONTROL, STATUS, POFFSET |
| `APDS9930Transport` | register reads and writes and special functions, as checked transactions; `interruptPin()` |

# Errors

`APDS9930Exception` (→ `CircuitException`)[^exception]: `notConnected`, `refused`, `busCannotSend`, `wrongChip`, `noResult`, `asleep`, `nothingEnabled`, `notMeasuring`, `unsupported`, `reducedGainTooHigh`, `thresholdOutOfRange`.

# Related

* [measuring](/measuring.md) · [interrupts](/interrupts.md) · [wiring config](/wiring-config.md)

[^base]: APDS9930
[^settings]: APDS9930Settings
[^exception]: APDS9930Exception
