<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930InterruptFunction;
use Voyager\Contracts\Signals\NamedSignal;

/**
 * One interrupt that fired, mailed as <source>.<function>: apds9930.proximity. $timestamp_ns is the INT pin's falling
 * edge, or hrtime(true) when STATUS was read for a pin that is not wired. $reading is what the chip held when STATUS
 * was read: the result that left the window, and both interrupt flags.
 */
final readonly class APDS9930InterruptEvent implements NamedSignal
{
    public function __construct(
        public string $source,
        public APDS9930InterruptFunction $function,
        public int|float $timestamp_ns,
        public APDS9930Reading $reading,
    ) {}

    public function name(): string
    {
        return "{$this->source}.{$this->function->property()}";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return [
            'source' => $this->source,
            'function' => $this->function->value,
            'timestamp_ns' => $this->timestamp_ns,
            'reading' => $this->reading->toArray(),
        ];
    }

    public static function fromData(array $data): static
    {
        return new static(
            $data['source'],
            APDS9930InterruptFunction::from($data['function']),
            $data['timestamp_ns'],
            APDS9930Reading::fromArray($data['reading']),
        );
    }
}
