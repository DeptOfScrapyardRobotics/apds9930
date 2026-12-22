---
type: Concept
title: Measuring
description: The cycle, valid flags, lux, proximity, saturation, the watches, live reference.
tags: [measuring, lux, proximity, timing]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-22T12:00:00Z }
sources:
  - id: base
    resource: src/APDS9930.php
    title: APDS9930
  - id: light
    resource: src/APDS9930Light.php
    title: APDS9930Light
  - id: datasheet
    resource: https://docs.broadcom.com/doc/AV02-3190EN
    title: APDS-9930 datasheet, AV02-3190EN, November 13, 2015
---

# The cycle

Proximity, then the wait if there is one, then light, over and over. Proximity takes three steps of 2.73 ms and 16 µs a pulse; light takes one step and its integration.[^datasheet]

AVALID and PVALID say a result has finished since the engine was enabled. Stopping AEN and PEN and starting them again clears both, while the data registers keep the old result, so `configure()` writes ENABLE with only PON, the settings, then ENABLE again.[^base] A gain changed while the chip runs gives one light result between the two gains.

# Lux

IAC = max(Ch0 − 1.862 Ch1, 0.746 Ch0 − 1.291 Ch1, 0); lux = IAC × GA × 52 / (ms × gain), with GA 0.49 in open air.[^datasheet][^light] Behind glass, GA is what makes it agree with a lux meter.

`reduced_gain` (AGL) scales a gain of 1 or 8 by 0.16, from the CONFIG table. The datasheet's text says 1/6 in another place.

A light channel tops out at 1024 a step, up to 65535. At its ceiling `saturated` is true and the lux is not to be trusted: at gain 120 the chip read 46.8 lx in light that was 105.

# Proximity

Reflected infrared, up to 1023 counts. PDIODE has one valid value, the Ch1 diode, and proximity does not work without it. PTIME stays at one step, as the datasheet recommends. POFFSET is a sign and a magnitude, not two's complement: bit 7 set is positive.

PSAT, ambient light saturating the detector, latches until the proximity interrupt is cleared. `collect()` clears it after reading it, unless proximity is being watched.

# The watches

Each holds the INT pin low from a crossing until its interrupt is cleared. The pin is open drain.

`watchLight()` takes Ch0 counts at the settings in force. The driver keeps the window as counts per millisecond of integration at a gain of 1, and `configure()` writes AILT and AIHT again at the new gain and integration time, so the window keeps its light levels: 135 to 540 at gain 1 became 1080 to 4320 at gain 8 on the chip, with Ch0 at 2143 and no interrupt. A level past 65535 is held there, and a high threshold given as 65535 stays there. `lightWindow()` gives it in counts now. The proximity window stays in counts: they have no unit to convert by.

`sleep()` keeps the watches: ENABLE is written with PON clear and AIEN and PIEN as they were, both interrupts are cleared so the pin is let go, and `wake()` starts the engines with them again.

AINT and PINT follow the thresholds with or without a watch: at power-on both windows are 0 to 0, so both read set. With nothing watched the chip read STATUS 0x33 with both results outside the windows an earlier run left and 0x03 with both inside, the pin high each time. How a crossing is delivered: [interrupts](/interrupts.md).

# Live reference

The chip on fnk, 2026-12-21, steady room light, nothing in front of it:

| Settings | First result | Ch0 / Ch1 | Lux |
|---|---|---|---|
| defaults | 62 ms | 280 / 36 | 104.6 |
| gain 8 | 59 ms | 2224 / 288 | 103.6 |
| gain 16 | 62 ms | 4535 / 587 | 105.7 |
| gain 120 | 62 ms | 19456 / 4304, saturated | 46.8 |
| 400 ms | 402 ms | 2172 / 283 | 104.4 |
| 400 ms, reduced gain | 404 ms | 377 / 49 | 113.4 |

A finished result reads in 0.3 ms. Proximity alone is ready in 7 to 10 ms: 0 to 45 counts at 8 pulses, 101 at 16, 568 at 64, with nothing near.

# Related

* [interrupts](/interrupts.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^base]: APDS9930
[^light]: APDS9930Light
[^datasheet]: APDS-9930 datasheet
