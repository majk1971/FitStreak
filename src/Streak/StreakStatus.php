<?php

declare(strict_types=1);

namespace App\Streak;

final readonly class StreakStatus
{
    public function __construct(
        public int $days,
        public bool $activeToday,
    ) {
    }

    public function label(): string
    {
        return $this->days === 1 ? '1 dzień z rzędu' : $this->days . ' dni z rzędu';
    }
}
