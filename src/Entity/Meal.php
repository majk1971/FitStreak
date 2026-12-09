<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MealRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MealRepository::class)]
#[ORM\Index(name: 'IDX_MEAL_USER_DATE', columns: ['user_id', 'eaten_at'])]
class Meal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'meals')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Data posiłku jest wymagana.')]
    private ?\DateTimeImmutable $eatenAt = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Nazwa posiłku jest wymagana.')]
    #[Assert\Length(max: 100)]
    private ?string $name = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Liczba kalorii jest wymagana.')]
    #[Assert\PositiveOrZero(message: 'Liczba kalorii nie może być ujemna.')]
    private ?float $kcal = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $protein = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $carbs = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $fat = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getEatenAt(): ?\DateTimeImmutable
    {
        return $this->eatenAt;
    }

    public function setEatenAt(\DateTimeImmutable $eatenAt): static
    {
        $this->eatenAt = $eatenAt;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getKcal(): ?float
    {
        return $this->kcal;
    }

    public function setKcal(float $kcal): static
    {
        $this->kcal = $kcal;

        return $this;
    }

    public function getProtein(): ?float
    {
        return $this->protein;
    }

    public function setProtein(?float $protein): static
    {
        $this->protein = $protein;

        return $this;
    }

    public function getCarbs(): ?float
    {
        return $this->carbs;
    }

    public function setCarbs(?float $carbs): static
    {
        $this->carbs = $carbs;

        return $this;
    }

    public function getFat(): ?float
    {
        return $this->fat;
    }

    public function setFat(?float $fat): static
    {
        $this->fat = $fat;

        return $this;
    }

    public function formatMacros(): string
    {
        $parts = [];
        if ($this->protein !== null) {
            $parts[] = 'B: ' . $this->protein . 'g';
        }
        if ($this->carbs !== null) {
            $parts[] = 'W: ' . $this->carbs . 'g';
        }
        if ($this->fat !== null) {
            $parts[] = 'T: ' . $this->fat . 'g';
        }

        return implode(' | ', $parts);
    }
}
