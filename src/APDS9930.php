<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use GeneralPurposeIO\Contracts\IntegratedCircuits\Sensor;
use GeneralPurposeIO\IntegratedCircuits\Bootable;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Enable;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Persistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930ProximityOffset;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Status;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Concerns\ConjuresAPDS9930;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930LightPersistence;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Register;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930SpecialFunction;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Timing;

/**
 * Avago's APDS-9930 ambient light and proximity sensor on I2C. Once booted it measures over and over on its own;
 * measure() reads the latest results, waiting only when none has finished since the last change of settings. collect()
 * is the same without the wait, for an event loop.
 *
 * Every change of settings stops both engines and starts them again, which clears the chip's valid flags, so a reading
 * never holds a result from the settings before.
 *
 * watchLight() and watchProximity() have the chip pull its INT pin low when a result leaves a window; interrupts()
 * delivers those to handlers, and as mail on an event loop.
 */
class APDS9930 extends Bootable implements Sensor
{
    use ConjuresAPDS9930;

    private APDS9930Settings $settings;

    /** What ENABLE holds. */
    private APDS9930Enable $enable;

    private APDS9930Persistence $persistence;

    /**
     * The watched light window as Ch0 counts per millisecond of integration at a gain of 1, so it can be written
     * again at another sensitivity. INF is a high threshold at the top of the counts: no light is above it.
     *
     * @var array{float, float}|null
     */
    private ?array $light_window = null;

    private ?APDS9930Interrupts $interrupts = null;

    /** @param  APDS9930Settings  $boot_settings  what boot writes */
    public function __construct(
        protected readonly APDS9930Transport $transport,
        APDS9930Settings $boot_settings = new APDS9930Settings,
        bool $boot_now = false,
    ) {
        $this->settings = $boot_settings;
        $this->enable = APDS9930Enable::none();
        $this->persistence = APDS9930Persistence::none();

        parent::__construct($boot_now);
    }

    public function transport(): APDS9930Transport
    {
        return $this->transport;
    }

    /**
     * The latest results, waiting for the first ones after a change of settings.
     *
     * @throws APDS9930Exception when the chip is asleep, does not answer, or finishes nothing in two cycles
     */
    public function measure(): APDS9930Reading
    {
        $limit = 2 * $this->settings->cycleMicroseconds() + APDS9930Timing::POWER_ON->microseconds();
        $started = hrtime(true);

        while (is_null($reading = $this->collect())) {
            if (hrtime(true) - $started >= $limit * 1_000) {
                throw APDS9930Exception::noResult($limit);
            }

            usleep(APDS9930Timing::POLL->microseconds());
        }

        return $reading;
    }

    /**
     * The latest results, from one read, or null while the first ones after a change of settings are still being taken.
     * The chip latches proximity saturation; it is cleared here once read, unless proximity is being watched, when
     * clearInterrupts() clears it with the interrupt.
     *
     * @throws APDS9930Exception when the chip is asleep or does not answer
     */
    public function collect(): ?APDS9930Reading
    {
        if (! $this->enable->power) {
            throw APDS9930Exception::asleep();
        }

        $reading = $this->results();

        if (($this->settings->light && ! $reading->status->light_valid) || ($this->settings->proximity && ! $reading->status->proximity_valid)) {
            return null;
        }

        if ($reading->status->proximity_saturated && ! $this->enable->proximity_interrupt) {
            $this->transport->writes([[APDS9930SpecialFunction::CLEAR_PROXIMITY_INTERRUPT]]);
        }

        return $reading;
    }

    /**
     * STATUS and the data registers from one read, whatever the valid flags say: what the interrupt dispatcher reads
     * to learn what fired, and the result it fired for.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function results(): APDS9930Reading
    {
        return APDS9930Reading::fromBytes($this->transport->read(APDS9930Register::STATUS, 7), $this->settings);
    }

    /**
     * Writes the settings with both engines stopped, then starts the ones they enable. Watches stay in force, except on
     * an engine the settings turn off. The light window is written again in counts at the new gain and integration
     * time, so it keeps the light levels it was set at; the proximity window stays in counts, which have no unit to
     * convert by.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function configure(APDS9930Settings $settings): void
    {
        $enable = $settings->enable()->withInterrupts(
            $settings->light && $this->enable->light_interrupt,
            $settings->proximity && $this->enable->proximity_interrupt,
        );

        if (! $enable->light_interrupt) {
            $this->light_window = null;
        }

        $this->transport->writes([
            [APDS9930Register::ENABLE, chr((new APDS9930Enable(power: true))->toByte())],
            [APDS9930Register::ATIME, $settings->times()],
            [APDS9930Register::CONFIG, pack('C3', $settings->configuration()->toByte(), $settings->pulses, $settings->control()->toByte())],
            [APDS9930Register::POFFSET, chr((new APDS9930ProximityOffset($settings->proximity_offset))->toByte())],
            ...(is_null($this->light_window) ? [] : [[APDS9930Register::AILT, pack('v2', ...$this->lightThresholds($settings))]]),
            [APDS9930SpecialFunction::CLEAR_BOTH_INTERRUPTS],
            [APDS9930Register::ENABLE, chr($enable->toByte())],
        ]);

        [$this->settings, $this->enable] = [$settings, $enable];
        $this->interrupts?->rerouted();
    }

    /** The settings the driver last wrote, or will write at boot. */
    public function settings(): APDS9930Settings
    {
        return $this->settings;
    }

    /**
     * Pulls the INT pin low when Ch0 leaves a window, given in counts at the settings in force, and holds it until
     * the interrupt is cleared: interrupts() clears each one it delivers, clearInterrupts() clears by hand. When the
     * gain or the integration time changes, configure() writes the window again so it keeps the same light levels; a
     * high threshold of 65535 stays at the top.
     *
     * @throws APDS9930Exception when it is asleep, light is not enabled, the window is not one, or the chip does not
     *                           answer
     */
    public function watchLight(int $low, int $high, APDS9930LightPersistence $persistence = APDS9930LightPersistence::OUTSIDE_1): void
    {
        $this->watch(
            APDS9930InterruptFunction::LIGHT,
            $low,
            $high,
            new APDS9930Persistence($persistence, $this->persistence->proximity),
        );

        $per_count = $this->settings->integrationMilliseconds() * $this->settings->effectiveGain();
        $this->light_window = [$low / $per_count, $high === 0xFFFF ? INF : $high / $per_count];
    }

    /**
     * The watched light window in counts at the settings in force, low then high, or null when light is not watched.
     *
     * @return array{int, int}|null
     */
    public function lightWindow(): ?array
    {
        return is_null($this->light_window) ? null : $this->lightThresholds($this->settings);
    }

    /**
     * Pulls the INT pin low when proximity leaves a window, in counts, and holds it until the interrupt is cleared:
     * interrupts() clears each one it delivers, clearInterrupts() clears by hand.
     *
     * @param  int  $persistence  results in a row outside the window, 1 to 15, or 0 to interrupt every cycle
     *
     * @throws APDS9930Exception when it is asleep, proximity is not enabled, the window is not one, or the chip does
     *                           not answer
     */
    public function watchProximity(int $low, int $high, int $persistence = 1): void
    {
        $this->watch(
            APDS9930InterruptFunction::PROXIMITY,
            $low,
            $high,
            new APDS9930Persistence($this->persistence->light, $persistence),
        );
    }

    /**
     * Stops watching the ones named, or both when none is, and clears them, so the INT pin is let go unless the other
     * holds it.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function unwatch(APDS9930InterruptFunction ...$functions): void
    {
        $functions = $functions === [] ? APDS9930InterruptFunction::cases() : $functions;
        $enable = $this->enable->withInterrupts(
            $this->enable->light_interrupt && ! in_array(APDS9930InterruptFunction::LIGHT, $functions, true),
            $this->enable->proximity_interrupt && ! in_array(APDS9930InterruptFunction::PROXIMITY, $functions, true),
        );

        $this->transport->writes([
            [APDS9930Register::ENABLE, chr($enable->toByte())],
            [APDS9930InterruptFunction::clearing(...$functions)],
        ]);

        $this->enable = $enable;

        if (! $enable->light_interrupt) {
            $this->light_window = null;
        }

        $this->interrupts?->rerouted();
    }

    /**
     * The interrupts the chip is watching for, proximity first. None while it is asleep: its watches wait for wake().
     *
     * @return list<APDS9930InterruptFunction>
     */
    public function watched(): array
    {
        return $this->enable->power ? $this->enable->interrupts() : [];
    }

    /**
     * Clears the interrupts named, or both when none is, which lets the INT pin go until the next crossing. Clearing
     * proximity also clears a latched proximity saturation.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function clearInterrupts(APDS9930InterruptFunction ...$functions): void
    {
        $this->transport->writes([[APDS9930InterruptFunction::clearing(...$functions)]]);
    }

    /** The chip's interrupt dispatcher. $name keys its mail and its place on a loop; apds9930 when not given. */
    public function interrupts(?string $name = null): APDS9930Interrupts
    {
        $this->interrupts ??= new APDS9930Interrupts($this, $name ?? 'apds9930');

        return $this->interrupts;
    }

    /**
     * The status byte. The chip sets its interrupt flags against its thresholds whether or not they are being watched,
     * so read them only for what is.
     */
    public function status(): APDS9930Status
    {
        return APDS9930Status::fromByte(ord($this->transport->read(APDS9930Register::STATUS)));
    }

    /**
     * Stops the chip; it keeps its registers and its watches, which wake() puts back in force. An interrupt it was
     * holding is cleared, so the INT pin is let go while it sleeps.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function sleep(): void
    {
        $enable = APDS9930Enable::none()->withInterrupts($this->enable->light_interrupt, $this->enable->proximity_interrupt);

        $this->transport->writes([
            [APDS9930Register::ENABLE, chr($enable->toByte())],
            [APDS9930SpecialFunction::CLEAR_BOTH_INTERRUPTS],
        ]);

        $this->enable = $enable;
        $this->interrupts?->rerouted();
    }

    /**
     * Starts it again with its settings and its watches.
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function wake(): void
    {
        $this->configure($this->settings);
    }

    /** Takes the dispatcher off its loop and releases the INT pin. The bus connection belongs to its driver. */
    public function close(): void
    {
        $this->interrupts?->detach();
        $this->transport->close();
    }

    /**
     * Power-on settle, the ID, then the settings.
     *
     * @throws APDS9930Exception when the chip is missing, or is another one
     */
    protected function _boot(): void
    {
        usleep(APDS9930Timing::POWER_ON->microseconds());

        if (($id = ord($this->transport->read(APDS9930Register::ID))) !== 0x39) {
            throw APDS9930Exception::wrongChip($id);
        }

        $this->configure($this->settings);
    }

    /**
     * The light window's two thresholds in counts at $settings' gain and integration time, low then high. A level past
     * the top of the counts is held at 65535.
     *
     * @return array{int, int}
     */
    private function lightThresholds(APDS9930Settings $settings): array
    {
        $per_count = $settings->integrationMilliseconds() * $settings->effectiveGain();
        $counts = fn (float $level): int => is_infinite($level) ? 0xFFFF : min(0xFFFF, (int) round($level * $per_count));

        return [$counts($this->light_window[0]), $counts($this->light_window[1])];
    }

    private function watch(APDS9930InterruptFunction $function, int $low, int $high, APDS9930Persistence $persistence): void
    {
        $light = $function === APDS9930InterruptFunction::LIGHT;

        match (true) {
            ! $this->enable->power => throw APDS9930Exception::asleep(),
            ! ($light ? $this->enable->light : $this->enable->proximity) => throw APDS9930Exception::notMeasuring($function->property()),
            $low < 0 || $high > 0xFFFF || $low > $high => throw APDS9930Exception::thresholdOutOfRange($low, $high),
            default => null,
        };

        $enable = $this->enable->withInterrupts($light || $this->enable->light_interrupt, ! $light || $this->enable->proximity_interrupt);

        $this->transport->writes([
            [$light ? APDS9930Register::AILT : APDS9930Register::PILT, pack('v2', $low, $high)],
            [APDS9930Register::PERS, chr($persistence->toByte())],
            [APDS9930InterruptFunction::clearing($function)],
            [APDS9930Register::ENABLE, chr($enable->toByte())],
        ]);

        [$this->persistence, $this->enable] = [$persistence, $enable];
        $this->interrupts?->rerouted();
    }
}
