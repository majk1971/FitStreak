<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Service\StreakCalculator;
use App\Streak\StreakStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class StreakExtension extends AbstractExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly StreakCalculator $streakCalculator,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('current_streak', [$this, 'getCurrentStreak']),
        ];
    }

    public function getCurrentStreak(): ?StreakStatus
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->streakCalculator->calculate($user) : null;
    }
}
