---
okf_version: "0.2"
---

# dept-of-scrapyard-robotics/apds9930

APDS-9930 ambient light and proximity driver for `scrapyard-io/framework` 0.12. I2C, conjured from config, lux by the datasheet's equation, both results from one read, window interrupts from its INT pin by poll, wait or event loop.

Read this index first, open only concepts task needs. Every concept `status: draft` until human verifies.

# Concepts

* [Package](overview.md) - identity, requires, classes, errors.
* [Measuring](measuring.md) - the cycle, valid flags, lux, proximity, saturation, the watches, live reference.
* [Interrupts](interrupts.md) - the watches through $apds->interrupts(): handlers, poll(), wait(), the INT pin, the event loop and its mail, live reference.
* [Wiring config](wiring-config.md) - circuits.apds9930 keys, the INT pin, the i2c() factory, provider merge, publish tag.

# Runbooks

* [Testing](runbooks/testing.md) - the suite from Packagist on PHP 8.4, 8.5 and 8.6, and the CI workflow.
* [Hardware smoke](runbooks/hardware-smoke.md) - the chip and its INT pin on fnk, through sketches in a bench app.

# Log

* [log.md](log.md)
