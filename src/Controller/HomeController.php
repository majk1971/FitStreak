<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BodyMeasurement;
use App\Entity\Meal;
use App\Entity\User;
use App\Repository\BodyMeasurementRepository;
use App\Repository\MealRepository;
use App\Service\StreakCalculator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(
        MealRepository $mealRepository,
        BodyMeasurementRepository $measurementRepository,
    ): Response {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->redirectToRoute('app_login');
        }

        $today = new \DateTimeImmutable('today');
        $dayOfWeek = (int) $today->format('N');
        $monday = $today->modify('-' . ($dayOfWeek - 1) . ' days');
        $sunday = $monday->modify('+6 days');

        $weekDays = [];
        $dayNames = ['PON', 'WT', 'ŚR', 'CZW', 'PT', 'SOB', 'N'];

        for ($i = 0; $i < 7; $i++) {
            $currentDay = $monday->modify("+{$i} days");
            $dateStr = $currentDay->format('Y-m-d');
            $weekDays[$dateStr] = [
                'label' => $dayNames[$i],
                'date' => $dateStr,
                'displayDate' => $currentDay->format('d.m.Y'),
                'meals' => [],
                'weights' => [],
            ];
        }

        foreach ($mealRepository->findByUserBetweenDates($user, $monday, $sunday) as $meal) {
            $dateKey = $meal->getEatenAt()?->format('Y-m-d');
            if ($dateKey === null || !isset($weekDays[$dateKey])) {
                continue;
            }

            $weekDays[$dateKey]['meals'][] = [
                'id' => $meal->getId(),
                'title' => (string) $meal->getName(),
                'kcal' => $meal->getKcal(),
                'unit' => 'kcal',
                'isMeal' => true,
                'macros' => $meal->formatMacros(),
                'protein' => $meal->getProtein() ?? '',
                'carbs' => $meal->getCarbs() ?? '',
                'fat' => $meal->getFat() ?? '',
            ];
        }

        foreach ($measurementRepository->findByUserBetweenDates($user, $monday, $sunday) as $measurement) {
            $dateKey = $measurement->getMeasuredAt()?->format('Y-m-d');
            if ($dateKey === null || !isset($weekDays[$dateKey])) {
                continue;
            }

            $weekDays[$dateKey]['weights'][] = [
                'id' => $measurement->getId(),
                'value' => $measurement->getWeight(),
                'details' => $measurement->formatCircumferences(),
                'waist' => $measurement->getWaist() ?? '',
                'thigh' => $measurement->getThigh() ?? '',
                'arm' => $measurement->getArm() ?? '',
                'chest' => $measurement->getChest() ?? '',
            ];
        }

        return $this->render('home/index.html.twig', [
            'weekDays' => array_values($weekDays),
        ]);
    }

    #[Route('/quick-entry', name: 'app_home_quick_entry', methods: ['POST'])]
    public function quickEntry(
        Request $request,
        EntityManagerInterface $entityManager,
        StreakCalculator $streakCalculator,
    ): JsonResponse {
        $data = $this->decodeAndAuthorize($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $this->getUser();

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($data['date'] ?? ''));
        if (!$date) {
            return $this->json(['error' => 'Nieprawidłowa data.'], Response::HTTP_BAD_REQUEST);
        }

        $type = (string) ($data['type'] ?? 'meal');

        if ($type === 'weight') {
            $measurement = (new BodyMeasurement())
                ->setUser($user)
                ->setMeasuredAt($date);

            $error = $this->populateMeasurement($measurement, $data);
            if ($error !== null) {
                return $this->json(['error' => $error], Response::HTTP_BAD_REQUEST);
            }

            $entityManager->persist($measurement);
            $entityManager->flush();

            return $this->json($this->serializeMeasurement($measurement) + [
                'streak' => $this->serializeStreak($streakCalculator, $user),
            ]);
        }

        $meal = (new Meal())
            ->setUser($user)
            ->setEatenAt($date);

        $error = $this->populateMeal($meal, $data);
        if ($error !== null) {
            return $this->json(['error' => $error], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->persist($meal);
        $entityManager->flush();

        return $this->json($this->serializeMeal($meal) + [
            'streak' => $this->serializeStreak($streakCalculator, $user),
        ]);
    }

    #[Route('/meals/{id}/edit', name: 'app_home_meal_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editMeal(
        Meal $meal,
        Request $request,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $data = $this->decodeAndAuthorize($request, $meal->getUser(), true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $error = $this->populateMeal($meal, $data);
        if ($error !== null) {
            return $this->json(['error' => $error], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->flush();

        return $this->json($this->serializeMeal($meal));
    }

    #[Route('/meals/{id}/delete', name: 'app_home_meal_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteMeal(
        Meal $meal,
        Request $request,
        EntityManagerInterface $entityManager,
        StreakCalculator $streakCalculator,
    ): JsonResponse {
        $data = $this->decodeAndAuthorize($request, $meal->getUser(), true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $this->getUser();

        $entityManager->remove($meal);
        $entityManager->flush();

        return $this->json([
            'deleted' => true,
            'streak' => $this->serializeStreak($streakCalculator, $user),
        ]);
    }

    #[Route('/measurements/{id}/edit', name: 'app_home_measurement_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editMeasurement(
        BodyMeasurement $measurement,
        Request $request,
        EntityManagerInterface $entityManager,
    ): JsonResponse {
        $data = $this->decodeAndAuthorize($request, $measurement->getUser(), true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $error = $this->populateMeasurement($measurement, $data);
        if ($error !== null) {
            return $this->json(['error' => $error], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->flush();

        return $this->json($this->serializeMeasurement($measurement));
    }

    #[Route('/measurements/{id}/delete', name: 'app_home_measurement_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteMeasurement(
        BodyMeasurement $measurement,
        Request $request,
        EntityManagerInterface $entityManager,
        StreakCalculator $streakCalculator,
    ): JsonResponse {
        $data = $this->decodeAndAuthorize($request, $measurement->getUser(), true);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        /** @var User $user */
        $user = $this->getUser();

        $entityManager->remove($measurement);
        $entityManager->flush();

        return $this->json([
            'deleted' => true,
            'streak' => $this->serializeStreak($streakCalculator, $user),
        ]);
    }

    /**
     * @return array<string, mixed>|JsonResponse
     */
    private function decodeAndAuthorize(Request $request, ?User $owner = null, bool $requireOwner = false): array|JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Nieprawidłowe dane.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->isCsrfTokenValid('quick_entry', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Błąd autoryzacji żądania.'], Response::HTTP_FORBIDDEN);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->json(['error' => 'Wymagane logowanie.'], Response::HTTP_FORBIDDEN);
        }

        if ($requireOwner && $owner?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Brak dostępu do tego wpisu.'], Response::HTTP_FORBIDDEN);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function populateMeal(Meal $meal, array $data): ?string
    {
        $mealName = trim((string) ($data['mealName'] ?? ''));
        $kcal = $data['kcal'] ?? null;
        if ($mealName === '' || !is_numeric($kcal) || (float) $kcal < 0) {
            return 'Podaj nazwę posiłku i poprawną liczbę kcal.';
        }

        $protein = $this->parseOptionalNonNegativeFloat($data['protein'] ?? null);
        $carbs = $this->parseOptionalNonNegativeFloat($data['carbs'] ?? null);
        $fat = $this->parseOptionalNonNegativeFloat($data['fat'] ?? null);
        if ($protein === false || $carbs === false || $fat === false) {
            return 'Wartości makroskładników muszą być nieujemnymi liczbami.';
        }

        $meal
            ->setName(mb_substr($mealName, 0, 100))
            ->setKcal((float) $kcal)
            ->setProtein($protein)
            ->setCarbs($carbs)
            ->setFat($fat);

        return null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function populateMeasurement(BodyMeasurement $measurement, array $data): ?string
    {
        $weight = $data['weight'] ?? null;
        if (!is_numeric($weight) || (float) $weight <= 0) {
            return 'Podaj poprawną wagę w kg.';
        }

        $waist = $this->parseOptionalNonNegativeFloat($data['waist'] ?? null);
        $thigh = $this->parseOptionalNonNegativeFloat($data['thigh'] ?? null);
        $arm = $this->parseOptionalNonNegativeFloat($data['arm'] ?? null);
        $chest = $this->parseOptionalNonNegativeFloat($data['chest'] ?? null);
        if ($waist === false || $thigh === false || $arm === false || $chest === false) {
            return 'Wartości obwodów muszą być nieujemnymi liczbami.';
        }

        $measurement
            ->setWeight((float) $weight)
            ->setWaist($waist)
            ->setThigh($thigh)
            ->setArm($arm)
            ->setChest($chest);

        return null;
    }

    private function parseOptionalNonNegativeFloat(mixed $value): float|null|false
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_numeric($value) || (float) $value < 0) {
            return false;
        }

        return (float) $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMeal(Meal $meal): array
    {
        return [
            'id' => $meal->getId(),
            'category' => 'meal',
            'title' => $meal->getName(),
            'kcal' => $meal->getKcal(),
            'macros' => $meal->formatMacros(),
            'protein' => $meal->getProtein() ?? '',
            'carbs' => $meal->getCarbs() ?? '',
            'fat' => $meal->getFat() ?? '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMeasurement(BodyMeasurement $measurement): array
    {
        return [
            'id' => $measurement->getId(),
            'category' => 'weight',
            'value' => $measurement->getWeight(),
            'details' => $measurement->formatCircumferences(),
            'waist' => $measurement->getWaist() ?? '',
            'thigh' => $measurement->getThigh() ?? '',
            'arm' => $measurement->getArm() ?? '',
            'chest' => $measurement->getChest() ?? '',
        ];
    }

    /**
     * @return array{days: int, activeToday: bool, label: string}
     */
    private function serializeStreak(StreakCalculator $streakCalculator, User $user): array
    {
        $streak = $streakCalculator->calculate($user);

        return [
            'days' => $streak->days,
            'activeToday' => $streak->activeToday,
            'label' => $streak->label(),
        ];
    }
}
