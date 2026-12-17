<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\BodyMeasurementRepository;
use App\Repository\MealRepository;
use App\Repository\ObservationRepository;
use App\Streak\StreakStatus;

final class StreakCalculator
{
    public function __construct(
        private readonly ObservationRepository $observationRepository,
        private readonly MealRepository $mealRepository,
        private readonly BodyMeasurementRepository $bodyMeasurementRepository,
    ) {
    }

    public function calculate(User $user, ?\DateTimeImmutable $today = null): StreakStatus
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $todayStr = $today->format('Y-m-d');

        $allDates = array_merge(
            $this->observationRepository->findDistinctActivityDatesByUser($user),
            $this->mealRepository->findDistinctActivityDatesByUser($user),
            $this->bodyMeasurementRepository->findDistinctActivityDatesByUser($user),
        );

        $activeDates = [];
        foreach ($allDates as $dateStr) {
            if ($dateStr <= $todayStr) {
                $activeDates[$dateStr] = true;
            }
        }

        $activeToday = isset($activeDates[$todayStr]);
        $yesterday = $today->modify('-1 day');

        if ($activeToday) {
            $cursor = $today;
        } elseif (isset($activeDates[$yesterday->format('Y-m-d')])) {
            $cursor = $yesterday;
        } else {
            return new StreakStatus(0, false);
        }

        $days = 0;
        while (isset($activeDates[$cursor->format('Y-m-d')])) {
            ++$days;
            $cursor = $cursor->modify('-1 day');
        }

        return new StreakStatus($days, $activeToday);
    }
}
