<?php

namespace DeptOfScrapyardRobotics\Sensors\APDS9930;

/** One light measurement: both channels in counts, and the light level in lux. */
final readonly class APDS9930Light
{
    /**
     * @param  int  $broadband  Ch0: visible and infrared
     * @param  int  $infrared  Ch1: mostly infrared
     * @param  float  $lux  the light level
     * @param  bool  $saturated  whether a channel is at its ceiling, so $lux is not to be trusted: lower the gain or
     *                           the integration time
     */
    public function __construct(
        public int $broadband,
        public int $infrared,
        public float $lux,
        public bool $saturated,
    ) {}

    /**
     * The datasheet's lux equation: the infrared in Ch1 taken out of Ch0 two ways, the larger kept, times lux per count.
     */
    public static function fromCounts(int $broadband, int $infrared, APDS9930Settings $settings): self
    {
        $adjusted = max($broadband - 1.862 * $infrared, 0.746 * $broadband - 1.291 * $infrared, 0.0);

        return new self(
            $broadband,
            $infrared,
            $adjusted * $settings->glass_attenuation * 52 / ($settings->integrationMilliseconds() * $settings->effectiveGain()),
            max($broadband, $infrared) >= $settings->ceiling(),
        );
    }

    /** @return array{broadband: int, infrared: int, lux: float, saturated: bool} */
    public function toArray(): array
    {
        return ['broadband' => $this->broadband, 'infrared' => $this->infrared, 'lux' => $this->lux, 'saturated' => $this->saturated];
    }
}
