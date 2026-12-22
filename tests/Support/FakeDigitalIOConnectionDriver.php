<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Tests\Support;

use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\Digital\LineBias;
use GeneralPurposeIO\Digital\DigitalIOConnectionDriver;
use GeneralPurposeIO\Digital\DigitalIOConnectionFactory;
use LogicException;

/** Hands out one FakeInterruptPin per device and pin; a device named 'ftdi' gives sampled pins. */
final class FakeDigitalIOConnectionDriver extends DigitalIOConnectionDriver
{
    /** @var list<string|int> every device connectTo() opened */
    public array $opened = [];

    /** @var array<string, FakeInterruptPin> */
    public array $inputs = [];

    /** @var array<string, LineBias> */
    public array $biases = [];

    protected function newConnection(int|string $device): DigitalIOConnectionFactory
    {
        $this->opened[] = $device;

        return new FakeDigitalIOConnectionFactory($device, $this);
    }

    protected function getInputTransport(string|int $device, int $pin, LineBias $bias = LineBias::AS_IS, bool $active_low = false): FakeInterruptPin
    {
        $this->biases["{$device}:{$pin}"] = $bias;

        return $this->inputs["{$device}:{$pin}"] ??= new FakeInterruptPin($pin, $device !== 'ftdi');
    }

    protected function getOutputTransport(string|int $device, int $pin): DigitalOutTransport
    {
        throw new LogicException('The APDS9930 only reads its INT pin.');
    }

    protected function closeConnection(mixed $handle): void {}
}
