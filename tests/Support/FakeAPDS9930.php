<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930\Tests\Support;

use GeneralPurposeIO\Contracts\NutsAndBolts\SegmentKind;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transaction;
use GeneralPurposeIO\Contracts\NutsAndBolts\TransactionOutcome;
use GeneralPurposeIO\Contracts\NutsAndBolts\Transacts;
use GeneralPurposeIO\I2C\I2CTransport;

/**
 * The chip as the one on fnk answers: a command byte before every register, auto-increment, ID 0x39. Enabling an
 * engine clears its valid flag, which comes back after $reads_per_result reads of STATUS; the data registers keep the
 * old result meanwhile. A special function clears its interrupt flag, and the proximity one PSAT.
 *
 * Each result is judged against its window whether or not its interrupt is enabled, as the chip does: outside it for
 * the count PERS asks, or every cycle at a count of 0, sets the flag. The INT pin is low while an enabled flag is set.
 */
final class FakeAPDS9930 extends I2CTransport implements Transacts
{
    /** @var array<int, int> */
    public array $registers;

    /** @var list<list<string>> each transaction's conversations: "w 00 01", "r 13 7", "f 07" */
    public array $transactions = [];

    /** @var array{int, int, int} Ch0, Ch1 and proximity counts, as the chip on fnk read them at gain 1 and 51.9 ms */
    public array $counts = [281, 36, 42];

    public int $reads_per_result = 2;

    /** Whether it finishes measurements at all. */
    public bool $measures = true;

    public bool $present = true;

    public ?FakeInterruptPin $pin = null;

    private int $left = 0;

    /** @var array{int, int} results in a row outside the window: light, proximity */
    private array $outside = [0, 0];

    public function __construct(int $address = 0x39)
    {
        parent::__construct($address);

        $this->registers = array_fill(0, 0x20, 0);
        $this->registers[0x01] = $this->registers[0x02] = $this->registers[0x03] = 0xFF;
        $this->registers[0x12] = 0x39;
    }

    public function transact(Transaction $transaction): TransactionOutcome
    {
        $this->transactions[] = [];

        if (! $this->present) {
            return TransactionOutcome::refused(0);
        }

        [$pointer, $reads] = [0, []];

        foreach ($transaction->segments() as $segment) {
            match ($segment->kind) {
                SegmentKind::WRITE => $pointer = $this->written($segment->bytes),
                SegmentKind::READ => $reads[] = $this->bytes($pointer, $segment->length),
                SegmentKind::RELEASE => null,
            };
        }

        return TransactionOutcome::completed($reads);
    }

    /** Wires the INT pin, which then follows the flags. */
    public function attach(FakeInterruptPin $pin): void
    {
        $this->pin = $pin;
        $this->drivePin();
    }

    /** One whole cycle finishes: the enabled engines' results land, are judged, and the pin follows. */
    public function land(): void
    {
        $enable = $this->registers[0x00];

        if (($enable & 0x01) === 0) {
            return;
        }

        $this->registers[0x13] |= $enable >> 1 & 0x03;
        array_splice($this->registers, 0x14, 6, array_values(unpack('C*', pack('v3', ...$this->counts))));
        $persistence = $this->registers[0x0C];

        if (($enable & 0x02) !== 0) {
            $this->judge(0, $this->counts[0], 0x04, $persistence & 0x0F, 0x10);
        }

        if (($enable & 0x04) !== 0) {
            $this->judge(1, $this->counts[2], 0x08, $persistence >> 4, 0x20);
        }

        $this->drivePin();
    }

    /** Each conversation of the last transaction. */
    public function last(): array
    {
        return $this->transactions[array_key_last($this->transactions)];
    }

    public function handle(): string
    {
        return 'fake';
    }

    public function probe(): bool
    {
        return $this->present;
    }

    public function read(int $len): array|false
    {
        return false;
    }

    public function write(array|string $data): int
    {
        return -1;
    }

    public function writeRead(array|string $bytes_to_write, int $bytes_to_read): array|false
    {
        return false;
    }

    public function bulkWrite(array|string $messages): array|false
    {
        return false;
    }

    protected function release(): void {}

    private function written(string $bytes): int
    {
        $command = ord($bytes[0]);
        $pointer = $command & 0x1F;

        if (($command & 0xE0) === 0xE0) {
            $this->log(sprintf('f %02X', $pointer));
            $this->registers[0x13] &= match ($pointer) {
                0x05 => ~0x60,
                0x06 => ~0x10,
                0x07 => ~0x70,
            };
            $this->drivePin();

            return $pointer;
        }

        if (($command & 0xE0) !== 0xA0) {
            throw new \LogicException(sprintf('Command byte 0x%02X does not select a register with auto-increment.', $command));
        }

        if (strlen($bytes) > 1) {
            $this->log(sprintf('w %02X %s', $pointer, strtoupper(bin2hex(substr($bytes, 1)))));

            foreach (unpack('C*', $bytes, 1) as $offset => $byte) {
                $this->store($pointer + $offset - 1, $byte);
            }
        }

        return $pointer;
    }

    private function store(int $register, int $byte): void
    {
        if ($register === 0x00 && (($byte & ~$this->registers[0x00]) & 0x06) !== 0) {
            $this->registers[0x13] &= ~0x03;
            $this->left = $this->reads_per_result;
        }

        $this->registers[$register] = $byte;
        $this->drivePin();
    }

    /** $engine 0 is light and 1 proximity; $window is the register its low threshold starts at. */
    private function judge(int $engine, int $count, int $window, int $persistence, int $flag): void
    {
        ['low' => $low, 'high' => $high] = unpack('vlow/vhigh', pack('C4', ...array_slice($this->registers, $window, 4)));
        $this->outside[$engine] = $count < $low || $count > $high ? $this->outside[$engine] + 1 : 0;

        // APERS counts 1, 2, 3, then 5 to 60 in fives; PPERS counts 1 to 15
        $needed = $engine === 0 && $persistence > 3 ? ($persistence - 3) * 5 : $persistence;

        if ($persistence === 0 || $this->outside[$engine] >= $needed) {
            $this->registers[0x13] |= $flag;
        }
    }

    private function drivePin(): void
    {
        $this->pin?->drive(($this->registers[0x00] & $this->registers[0x13] & 0x30) === 0);
    }

    private function bytes(int $pointer, int $length): string
    {
        $this->log("r ".sprintf('%02X', $pointer)." {$length}");

        if ($pointer === 0x13 && $this->measures && $this->left-- <= 0) {
            $this->land();
        }

        return pack('C*', ...array_slice($this->registers, $pointer, $length));
    }

    private function log(string $conversation): void
    {
        $this->transactions[array_key_last($this->transactions)][] = $conversation;
    }
}
