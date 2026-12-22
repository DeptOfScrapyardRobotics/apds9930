---
type: Runbook
title: Hardware smoke
description: The APDS-9930 and its INT pin on fnk, through sketches in a bench app booted with the real providers.
tags: [hardware, smoke, raspberry-pi, i2c, interrupts]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-22T12:00:00Z }
sources:
  - id: base
    resource: src/APDS9930.php
    title: APDS9930
---

# Rule

The Pest suite stays hardware-free. The chip is proven by a sketch in a scratch or bench app, never committed here.

# Bench

| Board | Bus | INT | Driver |
|---|---|---|---|
| Raspberry Pi `fnk` | I2C bus 1, 0x39 | GPIO 22, digital device 0 | `native` (`microscrap/scrapyard-linux`) |

# The app

A Venusian app with the framework, `microscrap/scrapyard-linux` and this package, and the published `config/circuits/apds9930.php` naming `native`, device 1, and `'int' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 22]`. A sketch for measuring:

1. `app('circuit')->conjure('apds9930')`, then `measure()` twice, timed: about 62 ms, then under 1 ms.
2. Each gain, with and without `reduced_gain`, and several integration times: the lux agrees until a channel saturates.
3. Light alone, proximity alone, 1 to 64 pulses, an offset each way, a wait under and over 699 ms.
4. `watchLight()` and `watchProximity()` with a window around the result and one away from it: the interrupt flag is clear, then set.
5. `sleep()`, a refused `measure()`, `wake()`, `measure()`.
6. A hand brought up to the sensor: proximity rises as it nears.

Expected numbers: [measuring live reference](/measuring.md#live-reference).

A sketch for the INT pin, which needs nobody at the bench, since a window can be set away from what the chip reads:

1. Conjured: the pin is a `PosixDigitalInputTransport`, high at rest, and declares a wake.
2. `watchLight()` with the light above, inside and below its window, each followed by `interrupts()->wait()`: an event, none, an event, and the pin high after each.
3. `OUTSIDE_5`: the edge comes five cycles after the watch.
4. `watchProximity()` the same way; both watched and outside, one `poll()` gives both.
5. A handler that moves its window back around the result: one event, then none.
6. `sleep()` with an interrupt held: the pin goes high; `wake()`: the watch fires again.
7. A light window around the result, then `configure()` to gain 8: `lightWindow()` is eight times the counts and nothing fires.
8. `EVERY_CYCLE` with `attach(app(Loop::class))` for two seconds: one mail a cycle, no timer.

A second sketch watches proximity with the window moved in the handler, and prints near and far as a hand comes and goes.

Expected numbers: [interrupts live reference](/interrupts.md#live-reference).

# Related

* [measuring](/measuring.md) · [interrupts](/interrupts.md)
