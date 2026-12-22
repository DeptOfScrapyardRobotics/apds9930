# Agent guidelines — dept-of-scrapyard-robotics/apds9930

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Catalog, transport and adapter semantics belong to `scrapyard-io/framework`'s bundle, point there, do not restate them here.

## Where this package sits

`ext-posi` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` (protocol managers, transports, transactions, the circuit catalog) → **`dept-of-scrapyard-robotics/apds9930`** (sensor driver) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/apds9930` **0.12.0**. PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Sensors\APDS9930\` → `src/`.
- **Requires split components only**: `gpio/contracts`, `gpio/integrated-circuits`, `gpio/nuts-and-bolts`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`, `venusian-voyager/vessel`. Never `scrapyard-io/framework` or `venusian/framework`. `gpio/i2c`, `gpio/digital`, `venusian-voyager/io-pools` and the adapters are `suggest`.
- **Chip = `Bootable` + `Sensor`.** Boot waits 4.5 ms, checks the ID is `0x39`, and writes the settings.
- **`APDS9930Settings` is everything the chip is told**, checked in its constructor; `configure()` writes it whole, with both engines stopped, then starts them. That clears the valid flags, so a reading never holds a result from the settings before (seen on the chip).
- **One read is one reading**: STATUS to PDATAH, seven bytes. `collect()` is that read, `null` until every enabled engine is valid; `measure()` polls it, for two cycles at most.
- **Command byte**: `0xA0 | register`, always auto-increment; `0xE0 | function` for the interrupt clears.
- **PSAT latches.** `collect()` clears it after reading it, unless proximity is watched: the same command would drop the interrupt.
- **Interrupts go through `interrupts()`**, the `APDS9930Interrupts` dispatcher, in `adxl34x`'s shape: handlers, `poll()`, `wait()`, and `attach()` onto a loop as a `Wakeable` and `Pumpable` resource that mails `APDS9930InterruptEvent`s. The watches say what fires.
- **The INT pin is the transport's**, a `DigitalInTransport` or null, from the config's `int` key, asked for with a pull-up. Wired, the chip is read only when the pin falls or sits low; unwired, on every check.
- **One check clears only what it read.** STATUS and the results come from one read; the watched interrupts it reports are cleared before their handlers run, and no other, so one that fires meanwhile keeps the pin low and is read next.
- **The chip changes what it watches through `watch()`, `unwatch()`, `configure()` and `sleep()`**, and each tells the dispatcher (`rerouted()`), so its loop timer follows.
- **Watches outlast `sleep()`.** It writes ENABLE with PON clear and the interrupt enables kept, and clears both interrupts so the pin is let go; `watched()` is empty meanwhile and `wake()` puts them back.
- **The light window is kept as a light level**, counts per millisecond at a gain of 1. `configure()` writes AILT and AIHT again at the new gain and integration time. The proximity window stays in counts.
- **Factories are the config shape.** `ConjuresAPDS9930::i2c()` parameters are exactly a `circuits.apds9930.configs.*` entry's keys. A new config key = a new factory parameter, and the reverse. Values are checked before the bus is touched.
- **Registers are `readonly` breakouts** with named fields; `fromByte()` then `toByte()` gives the word back, and a test proves it.
- **Config** merges under `circuits.apds9930`; publish tag `apds9930-config` → `config/circuits/apds9930.php`. The package default is `driver => 'none'`.
- **Exceptions** descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`.
- Enums FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # FakeAPDS9930 and FakeInterruptPin; no hardware
```

Run it as `.okf/runbooks/testing.md` describes, in a fresh copy with every dependency from Packagist, on PHP 8.4, 8.5 and 8.6 before every commit; CI runs the same three on Ubuntu 24.04. Suites stay hardware-free; `.okf/runbooks/hardware-smoke.md` has the live check.

Hardware truth: an APDS-9930 at `0x39` on I2C bus 1 of the bench Raspberry Pi (`fnk`), its INT pin on GPIO 22. A reading or an interrupt is proven only by that chip.
