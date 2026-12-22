---
type: Guide
title: Interrupts
description: The light and proximity watches through $apds->interrupts() — handlers, poll(), wait(), the INT pin, and the event loop, where a wired pin wakes it, a sampled or unwired one gets a timer, and every event is mailed.
resource: src/APDS9930Interrupts.php
tags: [interrupts, int, proximity, light, event-loop, mail]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-22T12:00:00Z }
sources:
  - id: interrupts
    resource: src/APDS9930Interrupts.php
    title: APDS9930Interrupts
  - id: event
    resource: src/APDS9930InterruptEvent.php
    title: APDS9930InterruptEvent
  - id: function
    resource: src/Enums/APDS9930InterruptFunction.php
    title: APDS9930InterruptFunction
  - id: transport
    resource: src/APDS9930Transport.php
    title: APDS9930Transport::interruptPin()
  - id: datasheet
    resource: https://docs.broadcom.com/doc/AV02-3190EN
    title: APDS-9930 datasheet, AV02-3190EN, November 13, 2015
---

# Pieces

| Piece | Role |
|---|---|
| `APDS9930InterruptFunction` | `PROXIMITY` (bit 5) and `LIGHT` (bit 4) of ENABLE and STATUS; `clearing()` picks the special function that clears the ones given and no other[^function] |
| `APDS9930Interrupts` | the dispatcher, one per chip: `$apds->interrupts(?string $name)`, named `apds9930` unless given a name[^interrupts] |
| `APDS9930InterruptEvent` | one interrupt that fired: `source`, `function`, `timestamp_ns`, `reading`; a `NamedSignal` mailed as `<source>.<function>`, such as `apds9930.proximity`[^event] |
| `APDS9930Transport::interruptPin()` | the wired `DigitalInTransport`, or null[^transport] |

# What fires

`watchLight()` and `watchProximity()` write a window and a persistence and set AIEN or PIEN; `unwatch()` clears them, both or the ones named; `watched()` lists them, and is empty while the chip sleeps. The chip has one INT pin, open drain, low while an enabled interrupt's flag is set.[^datasheet] A flag stays set until its special function clears it, and while a result stays outside its window the chip sets it again every cycle.

# One check

One read of STATUS to PDATAH (`results()`) tells what fired and gives the result it fired for. Each watched interrupt STATUS reports is cleared, then becomes an event, then runs its handlers. The clear names only those interrupts: one that fires between the read and the clear keeps the pin low and gives no new edge, so while a wired pin is still low after a check it reads again, at most eight times. The clear comes before the handlers, so a handler may move the window it fired for (`watchProximity()` again) and the next interrupt is judged from a clean flag.

A flag of an interrupt that is not watched is neither delivered nor cleared.

| Call | Waits | Reads the chip |
|---|---|---|
| `poll()` | never | when a wired pin fell or sits low, or always with no pin; never while nothing is watched |
| `wait($timeout_ms)` | until something fires or the timeout | with the pin wired it waits in the pin's `listen()`; otherwise every `$poll_interval_us` (1 ms) |

# On the event loop

`attach($loop, $interval_s = 0.01)` puts the dispatcher on the loop under its name, as a `Wakeable` and `Pumpable` resource. A pin whose transport `WakesOnEdges` (a Linux GPIO line) wakes the loop itself and costs nothing while quiet. While something is watched on a pin that cannot (an FT232H pin is sampled, an unwired one has no pin), a timer named `<name>.sampler` checks every `$interval_s`. `watch*()`, `unwatch()`, `configure()` and `sleep()` add or remove the timer to match (`rerouted()`). A first check runs at once, so a pin already low is served.

Every event found on the loop is mailed on the next pump; handlers run too. `detach()` takes the dispatcher and its timer off the loop, and `close()` calls it.

# Live reference

The chip on fnk, 2026-12-22, INT on GPIO 22 of a Raspberry Pi 5, default settings, where one cycle is 62.9 ms by the datasheet and 61.6 ms on this chip.

| | |
|---|---|
| At rest, nothing watched | pin high, whatever the flags: STATUS 0x33 and 0x03 were both seen |
| `watchLight()` with the light above its window, then `wait()` | `apds.light` 58.7 ms after the watch; `wait()` returned 1.2 ms after the edge; pin high after |
| Held outside | an edge every 61.6 ms |
| Inside its window | nothing in 300 ms, pin high |
| `OUTSIDE_5` | the edge 304 ms after the watch |
| Light and proximity both outside | one `poll()`, both events, one clear |
| A handler that moves its window around the result | one event, then none |
| Asleep with light watched and its interrupt held | pin low before, high asleep, nothing to poll; woken, `apds.light` again |
| Window 135 to 540, then gain 8 | 1080 to 4320, Ch0 at 2143, nothing in 300 ms |
| On the loop, `EVERY_CYCLE`, 2 s | 32 mailed, edges 61.58 ms apart (61.57 to 61.59 over two runs), no timer |

| No pin in the config, on the loop, `EVERY_CYCLE`, 2 s | 32 mailed by the 10 ms timer, 60.0 ms apart (59.95 to 70.02) |
| Proximity window 0 to 190, then 64 pulses | proximity 612, `apds.proximity`; back at 8 pulses, nothing |
| A hand brought over the sensor and taken away, window moved in the handler | rest 45; `near` at 204, 402 and 376, `far` at 102, 51 and 48: six events for three passes |
| Pin edge to the handler, on the loop | median 0.45 ms, at most 0.83 ms |
| Pin edge to the mail in a 30 Hz sketch's `loop()` | median 17 ms, at most 34 ms: the mail waits for the sketch's tick |
| Proximity results, default settings and with light off | one every 61.57 ms; one every 8.18 ms |

How soon a hand is seen is the chip's cycle: at the default settings 50 ms of every 62 is the light integration, and proximity is sampled once in it. With `light` off it is sampled every 8 ms.

# Related

* [measuring](/measuring.md) · [wiring config](/wiring-config.md) · [hardware smoke](/runbooks/hardware-smoke.md)

[^interrupts]: APDS9930Interrupts
[^event]: APDS9930InterruptEvent
[^function]: APDS9930InterruptFunction
[^transport]: APDS9930Transport::interruptPin()
[^datasheet]: APDS-9930 datasheet
