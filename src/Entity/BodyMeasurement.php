<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\BodyMeasurementRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BodyMeasurementRepository::class)]
#[ORM\Index(name: 'IDX_BODY_MEASUREMENT_USER_DATE', columns: ['user_id', 'measured_at'])]
class BodyMeasurement
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'bodyMeasurements')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Data pomiaru jest wymagana.')]
    private ?\DateTimeImmutable $measuredAt = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'Waga jest wymagana.')]
    #[Assert\Positive(message: 'Waga musi być dodatnia.')]
    private ?float $weight = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $waist = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $thigh = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $arm = null;

    #[ORM\Column(nullable: true)]
    #[Assert\PositiveOrZero]
    private ?float $chest = null;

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

    public function getMeasuredAt(): ?\DateTimeImmutable
    {
        return $this->measuredAt;
    }

    public function setMeasuredAt(\DateTimeImmutable $measuredAt): static
    {
        $this->measuredAt = $measuredAt;

        return $this;
    }

    public function getWeight(): ?float
    {
        return $this->weight;
    }

    public function setWeight(float $weight): static
    {
        $this->weight = $weight;

        return $this;
    }

    public function getWaist(): ?float
    {
        return $this->waist;
    }

    public function setWaist(?float $waist): static
    {
        $this->waist = $waist;

        return $this;
    }

    public function getThigh(): ?float
    {
        return $this->thigh;
    }

    public function setThigh(?float $thigh): static
    {
        $this->thigh = $thigh;

        return $this;
    }

    public function getArm(): ?float
    {
        return $this->arm;
    }

    public function setArm(?float $arm): static
    {
        $this->arm = $arm;

        return $this;
    }

    public function getChest(): ?float
    {
        return $this->chest;
    }

    public function setChest(?float $chest): static
    {
        $this->chest = $chest;

        return $this;
    }

    public function formatCircumferences(): string
    {
        $parts = [];
        if ($this->waist !== null) {
            $parts[] = 'Talia: ' . $this->waist . 'cm';
        }
        if ($this->thigh !== null) {
            $parts[] = 'Udo: ' . $this->thigh . 'cm';
        }
        if ($this->arm !== null) {
            $parts[] = 'Ramię: ' . $this->arm . 'cm';
        }
        if ($this->chest !== null) {
            $parts[] = 'Klatka: ' . $this->chest . 'cm';
        }

        return implode(' | ', $parts);
    }
}
