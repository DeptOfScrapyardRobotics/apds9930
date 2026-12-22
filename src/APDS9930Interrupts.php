<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use Closure;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\Digital\WakesOnEdges;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\Pumpable;

/**
 * Delivers the chip's light and proximity interrupts to handlers, and as mail on a loop.
 *
 * watchLight() and watchProximity() say what fires. With the INT pin wired, the chip is read once the pin falls, or
 * while it sits low; with no pin, it is read on every check. One check reads STATUS and the results in one
 * transaction, clears the watched interrupts STATUS reports, and dispatches each. Only those are cleared, so one that
 * fires between the read and the clear keeps the pin low and is read next.
 *
 * poll() never waits and wait() blocks. attach() puts the dispatcher on a loop: a wired pin that wakes the loop wakes
 * it, and a timer checks one that cannot, unwired or sampled.
 */
final class APDS9930Interrupts implements Pumpable, Wakeable
{
    /** @var array<int, list<Closure(APDS9930InterruptEvent): void>> by APDS9930InterruptFunction value */
    private array $handlers = [];

    /** @var list<APDS9930InterruptEvent> found on the loop, mailed on its next pump */
    private array $mail = [];

    private ?LoopInterface $loop = null;

    private ?Timer $sampler = null;

    private float $interval_s = 0.01;

    public function __construct(
        private readonly APDS9930 $chip,
        public readonly string $name,
    ) {}

    /** @param  Closure(APDS9930InterruptEvent): void  $handler */
    public function on(APDS9930InterruptFunction $function, Closure $handler): static
    {
        $this->handlers[$function->value][] = $handler;

        return $this;
    }

    /** Drops one handler, or every handler for the function when none is given. */
    public function off(APDS9930InterruptFunction $function, ?Closure $handler = null): static
    {
        $this->handlers[$function->value] = is_null($handler) ? [] : array_values(array_filter(
            $this->handlers[$function->value] ?? [],
            fn (Closure $registered): bool => $registered !== $handler,
        ));

        return $this;
    }

    /** @return list<Closure(APDS9930InterruptEvent): void> */
    public function handlers(APDS9930InterruptFunction $function): array
    {
        return $this->handlers[$function->value] ?? [];
    }

    /**
     * Checks once, dispatches what fired, never waits. Nothing is read from the bus while nothing is watched, or
     * while a wired pin is high and has not fallen.
     *
     * @return list<APDS9930InterruptEvent>
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function poll(): array
    {
        if ($this->chip->watched() === []) {
            return [];
        }

        if (is_null($input = $this->chip->transport()->interruptPin())) {
            return $this->dispatch(null);
        }

        $fallen = $input->pollEdges(false, true);

        if ($fallen === [] && $input->read()) {
            return [];
        }

        // the newest: an older edge was for something already read and cleared
        return $this->dispatch($fallen === [] ? null : end($fallen)->timestamp);
    }

    /**
     * Blocks until something fires or $timeout_ms passes. With the pin wired it waits in the pin's listen();
     * otherwise it checks every $poll_interval_us.
     *
     * @return list<APDS9930InterruptEvent>
     *
     * @throws APDS9930Exception when the chip does not answer
     */
    public function wait(int $timeout_ms, int $poll_interval_us = 1_000): array
    {
        $deadline = hrtime(true) + $timeout_ms * 1_000_000;

        while (true) {
            if (($events = $this->poll()) !== []) {
                return $events;
            }

            $remaining_ns = $deadline - hrtime(true);

            if ($remaining_ns <= 0) {
                return [];
            }

            $input = $this->chip->transport()->interruptPin();

            if (! is_null($input) && $this->chip->watched() !== []) {
                $edge = $input->listen((int) ceil($remaining_ns / 1_000_000), false, true);

                if (! is_null($edge) && ($events = $this->dispatch($edge->timestamp)) !== []) {
                    return $events;
                }

                continue;
            }

            usleep((int) min($poll_interval_us, ceil($remaining_ns / 1_000)));
        }
    }

    /**
     * Puts the dispatcher on $loop under its name. A wired pin that wakes the loop wakes it; while something is
     * watched on a pin that cannot, a timer named <name>.sampler checks every $interval_s. Handlers run when a check
     * finds something, and the loop mails each event. A first check runs at once, so a pin already low is served.
     *
     * @throws APDS9930Exception when the chip does not answer the first check
     */
    public function attach(LoopInterface $loop, float $interval_s = 0.01): static
    {
        $this->detach();
        [$this->loop, $this->interval_s] = [$loop, $interval_s];
        $loop->resource($this->name, $this);
        $this->settle();
        array_push($this->mail, ...$this->poll());

        return $this;
    }

    /** Takes the dispatcher and its timer off the loop. */
    public function detach(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        $this->sampler?->cancel();
        $this->loop->forget("{$this->name}.sampler");
        $this->loop->forget($this->name);
        [$this->loop, $this->sampler] = [null, null];
    }

    /** The chip calls this when what it watches changes, so the timer follows it. */
    public function rerouted(): void
    {
        $this->settle();
    }

    public function wakes(): array
    {
        $input = $this->chip->transport()->interruptPin();

        return $input instanceof WakesOnEdges && $this->chip->watched() !== [] ? $input->wakes() : [];
    }

    public function woke(array $fired): void
    {
        array_push($this->mail, ...$this->poll());
    }

    public function pump(): array
    {
        [$mail, $this->mail] = [$this->mail, []];

        return $mail;
    }

    /** On a loop, a timer while something is watched on a pin that cannot wake it; none otherwise. */
    private function settle(): void
    {
        if (is_null($this->loop)) {
            return;
        }

        $input = $this->chip->transport()->interruptPin();
        $sampled = $this->chip->watched() !== [] && (! $input instanceof WakesOnEdges || $input->wakes() === []);

        if ($sampled === ! is_null($this->sampler)) {
            return;
        }

        if (! $sampled) {
            $this->sampler->cancel();
            $this->loop->forget("{$this->name}.sampler");
            $this->sampler = null;

            return;
        }

        $this->sampler = $this->loop->every($this->interval_s, function (): void {
            array_push($this->mail, ...$this->poll());
        }, "{$this->name}.sampler");
    }

    /**
     * One read of STATUS and the results; every watched interrupt it reports is cleared and becomes an event. While
     * a wired pin is still low after that, something fired meanwhile and gave no new edge, so it reads again, at most
     * eight times.
     *
     * @param  int|float|null  $edge_ns  when the pin fell, for a check an edge started
     * @return list<APDS9930InterruptEvent>
     */
    private function dispatch(int|float|null $edge_ns): array
    {
        $events = [];

        for ($pass = 0; $pass < 8; $pass++) {
            $reading = $this->chip->results();
            $now = hrtime(true);
            $fired = array_values(array_filter(
                $this->chip->watched(),
                fn (APDS9930InterruptFunction $function): bool => $reading->status->has($function),
            ));

            if ($fired === []) {
                return $events;
            }

            // cleared before the handlers run, so a window a handler moves is judged from a clean flag
            $this->chip->clearInterrupts(...$fired);

            foreach ($fired as $function) {
                $event = new APDS9930InterruptEvent($this->name, $function, $edge_ns ?? $now, $reading);
                $events[] = $event;

                foreach ($this->handlers($function) as $handler) {
                    $handler($event);
                }
            }

            $edge_ns = null;
            $input = $this->chip->transport()->interruptPin();

            if (is_null($input) || $input->read()) {
                return $events;
            }
        }

        return $events;
    }
}
