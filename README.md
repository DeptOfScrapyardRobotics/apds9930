# apds9930

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/apds9930.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/apds9930)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/apds9930.svg)](LICENSE)

Read the Avago (Broadcom) APDS-9930 ambient light and proximity sensor from PHP over I2C, using the ScrapyardIO GPIO framework.

Describe the wiring in a config file, ask the circuit catalog for the sensor, and call `measure()` for lux and proximity together. Give it a window to watch and its INT pin delivers light and proximity interrupts to your handlers, or as mail on your event loop.

## Requirements

- PHP 8.4, 8.5 or 8.6, thread-safe or not (8.4.27 or 8.5.12 at least, the framework's floor)
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/i2c`, `gpio/integrated-circuits`, and `gpio/digital` for the INT pin)
- An adapter for your hardware:
  - `microscrap/scrapyard-linux` (driver `native`) for a Raspberry Pi or other Linux board
  - `microscrap/scrapyard-ftdi` (driver `ftdi`) for FTDI boards such as the FT232H

## Installation

```bash
composer require dept-of-scrapyard-robotics/apds9930
php computer vendor:publish --tag=apds9930-config
```

The service provider is discovered automatically. It merges a wiring config under `circuits.apds9930` and registers the chip with the circuit catalog. Publishing writes `config/circuits/apds9930.php`, with `driver => 'none'` until you fill in your bench.

## Quick start

An APDS-9930 on a Raspberry Pi's I2C bus 1. The published file lists every setting; these are the ones you have to fill in:

```php
// config/circuits/apds9930.php
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'native',
            'device' => 1,
        ],
    ],
];
```

```php
$apds = app('circuit')->conjure('apds9930');   // connected, identified and measuring

$reading = $apds->measure();
$reading->light->lux;          // 104.6
$reading->light->broadband;    // 280, visible and infrared, in counts
$reading->light->infrared;     // 36
$reading->proximity;           // 13, more is nearer
```

## Measuring

The chip measures over and over on its own. `measure()` returns the latest results. It waits only for the first ones after a change of settings, about 62 ms with the defaults; after that it is one bus read.

`$reading->light` or `$reading->proximity` is `null` when that engine is turned off.

- **Light** is worked out with the datasheet's equation for open air. Behind glass, set `glass_attenuation` so it agrees with a lux meter. When `$reading->light->saturated` is true a channel was at its ceiling and the lux is wrong: lower the gain or the integration time.
- **Proximity** is reflected infrared, 0 to 1023 counts. It is not a distance: size and colour count too. `$reading->status->proximity_saturated` says strong ambient light swamped the detector.

### In an event loop

`collect()` never waits. It returns `null` while the first results are still being taken:

```php
$loop->every(0.05, function () use ($apds): void {
    if (! is_null($reading = $apds->collect())) {
        // use $reading
    }
}, 'apds9930');
```

## Settings

Each is a key of the config, and a parameter of `APDS9930Settings` for `configure()`:

| Key | Default | |
|---|---|---|
| `light`, `proximity` | `true` | which engines run |
| `gain` | `1` | light gain: 1, 8, 16 or 120 |
| `reduced_gain` | `false` | scales a gain of 1 or 8 by 0.16, for bright light |
| `integration_ms` | `50` | 2.73 to 699; multiples of 50 average out lamp flicker |
| `proximity_gain` | `1` | 1, 2, 4 or 8 |
| `led_ma` | `100` | 100, 50, 25 or 12.5 |
| `pulses` | `8` | LED pulses per proximity measurement, 1 to 255 |
| `proximity_offset` | `0` | -127 to 127, against reflections from a cover glass |
| `wait_ms` | `0` | rest in every cycle to save power, up to 8386 |
| `glass_attenuation` | `0.49` | 0.49 in open air, more behind glass |

```php
$apds->configure(new APDS9930Settings(gain: APDS9930Gain::X8, integration_ms: 100));
```

`led_ma` is `led_drive` there. 100 mA and 8 pulses are what the datasheet recommends; more pulses reach further.

`sleep()` stops the chip and `wake()` starts it again with its settings and whatever it was watching.

## Interrupts

Give the chip a window and it pulls its INT pin low when a result leaves it:

```php
$apds->watchProximity(0, 300);     // proximity counts
$apds->watchLight(100, 5_000);     // broadband counts at the settings in force
```

Both take a persistence: how many results in a row must be outside. `unwatch()` stops both, or only the one you name.

The light window keeps its light levels when you `configure()` another gain or integration time: it is written again in counts at the new settings, and `lightWindow()` gives it. The proximity window stays in counts.

`$apds->interrupts()` delivers them. Each event carries the reading the chip held when it fired:

```php
use DeptOfScrapyardRobotics\Sensors\APDS9930\APDS9930InterruptEvent;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;

$apds->interrupts()->on(APDS9930InterruptFunction::PROXIMITY, function (APDS9930InterruptEvent $event): void {
    $event->reading->proximity;    // 812
});

$apds->interrupts()->poll();        // checks once, never waits
$apds->interrupts()->wait(1_000);   // blocks for up to a second
```

The dispatcher clears each interrupt it delivers, so the pin is let go again. `clearInterrupts()` does it by hand.

### The INT pin

Wire INT to a GPIO and name it in the config:

```php
'int' => ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 22],
```

The pin is open drain and active low, so the input asks for a pull-up. With it wired, the bus is read only when the pin falls. Without it, every check reads the chip's status.

### On an event loop

```php
$apds->interrupts('door')->attach($loop);
```

Each interrupt is then mailed as an `APDS9930InterruptEvent` named `door.proximity` or `door.light`; handlers still run. A pin on a Linux GPIO line wakes the loop by itself. A pin that cannot, such as one on an FT232H, or no pin at all, is checked by a timer every 10 ms; `attach()` takes another interval as its second argument.

While a result stays outside its window the chip interrupts again on every cycle. To hear once when something arrives and once when it leaves, move the window in the handler:

```php
$apds->watchProximity(0, 300);

$apds->interrupts()->on(APDS9930InterruptFunction::PROXIMITY, fn (APDS9930InterruptEvent $event) => $event->reading->proximity > 300
    ? $apds->watchProximity(200, 0xFFFF)    // arrived: wait for it to fall below 200
    : $apds->watchProximity(0, 300));       // left: wait for it to rise above 300
```

## Errors

Everything throws `APDS9930Exception`, which descends from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`:

- a read or write the chip does not answer: check its power, wiring and address
- another chip at the address: the ID is not `0x39`
- no measurement finished within two cycles
- measuring while it is asleep
- a setting or window the chip does not have

## Testing

```bash
composer install
vendor/bin/pest
```

The suite runs against a fake chip that answers as the one on our bench does, so it needs no hardware.

## Security

See [SECURITY.md](SECURITY.md) for the support policy and how to report a vulnerability.

## License

MIT. See [LICENSE](LICENSE).
