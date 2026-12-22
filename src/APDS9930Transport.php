<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use GeneralPurposeIO\Contracts\Digital\DigitalInTransport;
use GeneralPurposeIO\Contracts\I2C\I2CTransport;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\NutsAndBolts\TransactionRunner;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930Register;
use DeptOfScrapyardRobotics\Sensors\APDS9930\Enums\APDS9930SpecialFunction;

/**
 * The chip's registers, and its INT pin. Every conversation starts with a command byte that names a register and steps on from it, or a
 * special function. A read follows it with a repeated START; several writes are one checked transaction, with the bus
 * released between them.
 */
class APDS9930Transport
{
    public function __construct(
        protected readonly I2CTransport $bus,
        protected readonly ?DigitalInTransport $int = null,
    ) {}

    public function bus(): I2CTransport
    {
        return $this->bus;
    }

    /** The input wired to INT, or null when the pin is not wired. The chip pulls it low and lets it go. */
    public function interruptPin(): ?DigitalInTransport
    {
        return $this->int;
    }

    /** @throws APDS9930Exception when the chip does not answer */
    public function read(APDS9930Register $register, int $length = 1): string
    {
        return $this->run((new Transaction)->write($register->command())->read($length), "read of {$register->name}")->reads[0];
    }

    /**
     * @param  list<array{APDS9930Register, string}|array{APDS9930SpecialFunction}>  $writes  each register and the bytes
     *                                                                                      from it on, or a function
     *
     * @throws APDS9930Exception when the chip does not acknowledge one
     */
    public function writes(array $writes): void
    {
        $transaction = new Transaction;

        foreach ($writes as $write) {
            $transaction = $transaction->isEmpty() ? $transaction : $transaction->release();
            $transaction->write($write[0]->command().($write[1] ?? ''));
        }

        $this->run($transaction, 'write of '.implode(', ', array_map(fn (array $write): string => $write[0]->name, $writes)));
    }

    /** Releases the INT pin. The bus connection belongs to its driver and stays open. */
    public function close(): void
    {
        $this->int?->close();
    }

    private function run(Transaction $transaction, string $what): TransactionOutcome
    {
        try {
            $outcome = TransactionRunner::run($this->bus, $transaction);
        } catch (GPIOLevelException $refusal) {
            throw APDS9930Exception::busCannotSend($this->bus::class, $refusal);
        }

        return $outcome->completed ? $outcome : throw APDS9930Exception::refused($what);
    }
}
