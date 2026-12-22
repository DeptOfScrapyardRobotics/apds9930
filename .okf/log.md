# dept-of-scrapyard-robotics/apds9930 Update Log

## 2026-12-21
* **Creation**: 0.12.0, new on `gpio/*` ^0.12.0. [overview](/overview.md), [measuring](/measuring.md), [wiring config](/wiring-config.md), both runbooks.
* **Verified**: 67 passed on PHP 8.4, 8.5 and 8.6, each NTS and ZTS, on macOS, on `gpio/*`, `venusian-voyager/*` and Pest from Packagist. Live on the APDS-9930 on fnk, with nothing brought near it: proximity has not been watched against a moving object.

## 2026-12-22
* **Addition**: interrupts in `adxl34x`'s shape. `$apds->interrupts()` is a dispatcher with handlers, `poll()`, `wait()` and `attach()` onto an event loop, mailing `APDS9930InterruptEvent`s. The INT pin comes from a new `int` config key and is held by the transport. [interrupts](/interrupts.md).
* **Change**: `unwatch()` and `clearInterrupts()` take the interrupts to act on; `APDS9930Light` is built with `fromCounts()`, and it and `APDS9930Reading` cross as arrays.
* **Change**: watches outlast `sleep()`, which also lets the INT pin go; the light window keeps its light levels through `configure()`, and `lightWindow()` reports it.
* **Change**: CI is PHP 8.4, 8.5 and 8.6 on Ubuntu 24.04, the reuse check inside each job.
* **Verified**: 92 passed on PHP 8.4, 8.5 and 8.6 on macOS, each in a fresh copy on `gpio/*`, `venusian-voyager/*` and Pest from Packagist. Live on fnk with INT on GPIO 22: by `poll()`, by `wait()` and on the app's loop. A hand over the sensor gave `near` and `far` on each of three passes. With no pin in the config the loop's timer delivered every interrupt.
