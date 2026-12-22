<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

use DeptOfScrapyardRobotics\Sensors\APDS9930\Breakouts\APDS9930Status;

/** The latest results, read together. Each is null when its engine is not enabled. */
final readonly class APDS9930Reading
{
    /**
     * @param  int|null  $proximity  reflected infrared in counts, up to 1023: more is nearer. It is not a distance;
     *                               it depends on the object's size and colour as well.
     * @param  APDS9930Status  $status  the status byte read with them; proximity_saturated says ambient light swamped
     *                                  the proximity detector
     */
    public function __construct(
        public ?APDS9930Light $light,
        public ?int $proximity,
        public APDS9930Status $status,
    ) {}

    /** Decodes STATUS to PDATAH, seven bytes read at once. */
    public static function fromBytes(string $bytes, APDS9930Settings $settings): self
    {
        ['status' => $status, 'ch0' => $ch0, 'ch1' => $ch1, 'proximity' => $proximity] = unpack('Cstatus/vch0/vch1/vproximity', $bytes);

        return new self(
            $settings->light ? APDS9930Light::fromCounts($ch0, $ch1, $settings) : null,
            $settings->proximity ? $proximity : null,
            APDS9930Status::fromByte($status),
        );
    }

    /** @return array{light: array{broadband: int, infrared: int, lux: float, saturated: bool}|null, proximity: int|null, status: int} */
    public function toArray(): array
    {
        return ['light' => $this->light?->toArray(), 'proximity' => $this->proximity, 'status' => $this->status->toByte()];
    }

    /** @param  array{light: array{broadband: int, infrared: int, lux: float, saturated: bool}|null, proximity: int|null, status: int}  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            is_null($data['light']) ? null : new APDS9930Light(...$data['light']),
            $data['proximity'],
            APDS9930Status::fromByte($data['status']),
        );
    }
}
