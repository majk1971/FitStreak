<?php

namespace App\Controller;

use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Variable;
use App\Repository\ObservationRepository;
use App\Repository\UserRepository;
use App\Repository\VariableRepository;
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
        UserRepository $userRepository,
        VariableRepository $variableRepository,
        ObservationRepository $observationRepository
    ): Response {

        if (!$this->getUser()) {
            return $this->redirectToRoute('app_login');
        }

        $today = new \DateTimeImmutable('today');
        $dayOfWeek = (int) $today->format('N');
        $monday = $today->modify('-' . ($dayOfWeek - 1) . ' days');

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

        $user = $this->resolveUser($userRepository);

        if ($user instanceof User) {
            $variables = $variableRepository->findBy(['user' => $user], ['id' => 'ASC']);

            if (!empty($variables)) {
                $observations = $observationRepository->findBy(
                    ['variable' => $variables],
                    ['id' => 'ASC']
                );

                foreach ($observations as $obs) {
                    /** @var Observation $obs */
                    $observedAt = $obs->getObservedAt();
                    if ($observedAt === null) {
                        continue;
                    }

                    $dateKey = $observedAt->format('Y-m-d');
                    if (!isset($weekDays[$dateKey])) {
                        continue;
                    }

                    $var = $obs->getVariable();
                    $varName = (string) $var->getName();
                    $unit = (string) $var->getUnit();

                    if ($this->isMeasurementVariable($varName, $unit)) {
                        $parsed = $this->parseCircumferences($unit);
                        $fullDetails = $this->buildReadableCircumferences($parsed);
                        $weekDays[$dateKey]['weights'][] = [
                            'id' => $obs->getId(),
                            'value' => $obs->getValue(),
                            'details' => $fullDetails,
                            'waist' => $parsed['waist'],
                            'thigh' => $parsed['thigh'],
                            'arm' => $parsed['arm'],
                            'chest' => $parsed['chest'],
                        ];
                    } else {
                        $isMeal = $this->isMealVariable($unit);
                        $macros = $isMeal ? $this->parseMacros($unit) : ['protein' => '', 'carbs' => '', 'fat' => ''];
                        $weekDays[$dateKey]['meals'][] = [
                            'id' => $obs->getId(),
                            'title' => $varName,
                            'kcal' => $obs->getValue(),
                            'unit' => $isMeal ? 'kcal' : ($unit !== '' ? $unit : 'szt.'),
                            'isMeal' => $isMeal,
                            'macros' => $isMeal ? $unit : '',
                            'protein' => $macros['protein'],
                            'carbs' => $macros['carbs'],
                            'fat' => $macros['fat'],
                        ];
                    }
                }
            }
        }

        return $this->render('home/index.html.twig', [
            'weekDays' => array_values($weekDays),
        ]);
    }

    #[Route('/quick-entry', name: 'app_home_quick_entry', methods: ['POST'])]
    public function quickEntry(
        Request $request,
        UserRepository $userRepository,
        VariableRepository $variableRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->json(['error' => 'Nieprawidłowe dane.'], Response::HTTP_BAD_REQUEST);
        }

        if (!$this->isCsrfTokenValid('quick_entry', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Nieprawidłowy token CSRF.'], Response::HTTP_FORBIDDEN);
        }

        $user = $this->resolveUser($userRepository);
        if (!$user instanceof User) {
            return $this->json(['error' => 'Brak użytkownika w bazie.'], Response::HTTP_FORBIDDEN);
        }

        $type = (string) ($data['type'] ?? 'meal');
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', (string) ($data['date'] ?? ''));
        if (!$date) {
            return $this->json(['error' => 'Nieprawidłowa data.'], Response::HTTP_BAD_REQUEST);
        }

        if ($type === 'weight') {
            $weight = $data['weight'] ?? null;
            if (!is_numeric($weight) || (float) $weight <= 0) {
                return $this->json(['error' => 'Podaj poprawną wagę w kg.'], Response::HTTP_BAD_REQUEST);
            }

            $shortUnit = $this->formatCircumferences(
                $data['waist'] ?? '',
                $data['thigh'] ?? '',
                $data['arm'] ?? '',
                $data['chest'] ?? ''
            );
            $fullDetails = $this->buildReadableCircumferences([
                'waist' => $data['waist'] ?? '',
                'thigh' => $data['thigh'] ?? '',
                'arm' => $data['arm'] ?? '',
                'chest' => $data['chest'] ?? '',
            ]);

            $varName = $fullDetails !== '' ? 'Pomiar: ' . $fullDetails : 'Waga';
            $variable = $this->findOrCreateVariable($user, mb_substr($varName, 0, 100), $shortUnit ?: 'kg', $variableRepository, $entityManager);
            $variable->setUnit($shortUnit ?: 'kg');

            $observation = new Observation();
            $observation->setVariable($variable);
            $observation->setObservedAt($date);
            $observation->setValue((float) $weight);

            $entityManager->persist($observation);
            $entityManager->flush();

            return $this->json([
                'id' => $observation->getId(),
                'category' => 'weight',
                'value' => $observation->getValue(),
                'details' => $fullDetails,
                'waist' => $data['waist'] ?? '',
                'thigh' => $data['thigh'] ?? '',
                'arm' => $data['arm'] ?? '',
                'chest' => $data['chest'] ?? '',
            ]);
        }

        $mealName = trim((string) ($data['mealName'] ?? ''));
        $kcal = $data['kcal'] ?? null;
        if ($mealName === '' || !is_numeric($kcal) || (float) $kcal < 0) {
            return $this->json(['error' => 'Podaj nazwę posiłku i poprawną liczbę kcal.'], Response::HTTP_BAD_REQUEST);
        }

        $shortName = mb_substr($mealName, 0, 100);
        $shortMacros = $this->formatMacros($data['protein'] ?? '', $data['carbs'] ?? '', $data['fat'] ?? '');

        $variable = $this->findOrCreateVariable($user, $shortName, $shortMacros ?: 'kcal', $variableRepository, $entityManager);
        if ($shortMacros !== '') {
            $variable->setUnit($shortMacros);
        }

        $observation = new Observation();
        $observation->setVariable($variable);
        $observation->setObservedAt($date);
        $observation->setValue((float) $kcal);

        $entityManager->persist($observation);
        $entityManager->flush();

        return $this->json([
            'id' => $observation->getId(),
            'category' => 'meal',
            'title' => $shortName,
            'kcal' => $observation->getValue(),
            'macros' => $shortMacros,
            'protein' => $data['protein'] ?? '',
            'carbs' => $data['carbs'] ?? '',
            'fat' => $data['fat'] ?? '',
        ]);
    }

    #[Route('/entry/{id}/edit', name: 'app_home_entry_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editEntry(
        Observation $observation,
        Request $request,
        UserRepository $userRepository,
        VariableRepository $variableRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !$this->isCsrfTokenValid('quick_entry', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Błąd autoryzacji żądania.'], Response::HTTP_FORBIDDEN);
        }

        $user = $this->resolveUser($userRepository);
        $var = $observation->getVariable();
        if (!$user instanceof User || $var?->getUser()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Brak dostępu do tego wpisu.'], Response::HTTP_FORBIDDEN);
        }

        if ($this->isMeasurementVariable((string) $var->getName(), (string) $var->getUnit())) {
            $weight = $data['weight'] ?? null;
            if (!is_numeric($weight) || (float) $weight <= 0) {
                return $this->json(['error' => 'Podaj poprawną wagę.'], Response::HTTP_BAD_REQUEST);
            }

            $shortUnit = $this->formatCircumferences(
                $data['waist'] ?? '',
                $data['thigh'] ?? '',
                $data['arm'] ?? '',
                $data['chest'] ?? ''
            );
            $fullDetails = $this->buildReadableCircumferences([
                'waist' => $data['waist'] ?? '',
                'thigh' => $data['thigh'] ?? '',
                'arm' => $data['arm'] ?? '',
                'chest' => $data['chest'] ?? '',
            ]);

            $varName = $fullDetails !== '' ? 'Pomiar: ' . $fullDetails : 'Waga';
            $targetVar = $this->findOrCreateVariable($user, mb_substr($varName, 0, 100), $shortUnit ?: 'kg', $variableRepository, $entityManager);
            $targetVar->setUnit($shortUnit ?: 'kg');

            $observation->setVariable($targetVar);
            $observation->setValue((float) $weight);
            $entityManager->flush();

            return $this->json([
                'id' => $observation->getId(),
                'category' => 'weight',
                'value' => $observation->getValue(),
                'details' => $fullDetails,
                'waist' => $data['waist'] ?? '',
                'thigh' => $data['thigh'] ?? '',
                'arm' => $data['arm'] ?? '',
                'chest' => $data['chest'] ?? '',
            ]);
        }

        $mealName = trim((string) ($data['mealName'] ?? ''));
        $kcal = $data['kcal'] ?? null;
        if ($mealName === '' || !is_numeric($kcal) || (float) $kcal < 0) {
            return $this->json(['error' => 'Podaj nazwę posiłku i poprawną liczbę kcal.'], Response::HTTP_BAD_REQUEST);
        }

        $shortName = mb_substr($mealName, 0, 100);
        $shortMacros = $this->formatMacros($data['protein'] ?? '', $data['carbs'] ?? '', $data['fat'] ?? '');

        $targetVar = $this->findOrCreateVariable($user, $shortName, $shortMacros ?: 'kcal', $variableRepository, $entityManager);
        $targetVar->setUnit($shortMacros ?: 'kcal');

        $observation->setVariable($targetVar);
        $observation->setValue((float) $kcal);
        $entityManager->flush();

        return $this->json([
            'id' => $observation->getId(),
            'category' => 'meal',
            'title' => $shortName,
            'kcal' => $observation->getValue(),
            'macros' => $shortMacros,
            'protein' => $data['protein'] ?? '',
            'carbs' => $data['carbs'] ?? '',
            'fat' => $data['fat'] ?? '',
        ]);
    }

    #[Route('/entry/{id}/delete', name: 'app_home_entry_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteEntry(
        Observation $observation,
        Request $request,
        UserRepository $userRepository,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !$this->isCsrfTokenValid('quick_entry', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Błąd autoryzacji żądania.'], Response::HTTP_FORBIDDEN);
        }

        $user = $this->resolveUser($userRepository);
        if (!$user instanceof User || $observation->getVariable()?->getUser()?->getId() !== $user->getId()) {
            return $this->json(['error' => 'Brak dostępu do tego wpisu.'], Response::HTTP_FORBIDDEN);
        }

        $entityManager->remove($observation);
        $entityManager->flush();

        return $this->json(['deleted' => true]);
    }

    private function isMeasurementVariable(string $name, string $unit): bool
    {
        $lowerName = mb_strtolower($name);
        $lowerUnit = mb_strtolower($unit);

        return $lowerName === 'waga'
            || str_starts_with($lowerName, 'pomiar')
            || $lowerUnit === 'kg'
            || str_contains($lowerUnit, 'cm');
    }

    private function isMealVariable(string $unit): bool
    {
        $trimmed = trim($unit);
        return $trimmed === ''
            || mb_strtolower($trimmed) === 'kcal'
            || (bool) preg_match('/^[BWT]:\s*[0-9.]+g/', $trimmed);
    }

    private function formatCircumferences(mixed $waist, mixed $thigh, mixed $arm, mixed $chest): string
    {
        $parts = [];
        if ($waist !== '' && is_numeric($waist)) {
            $parts[] = 'T:' . (float) $waist;
        }
        if ($thigh !== '' && is_numeric($thigh)) {
            $parts[] = 'U:' . (float) $thigh;
        }
        if ($arm !== '' && is_numeric($arm)) {
            $parts[] = 'R:' . (float) $arm;
        }
        if ($chest !== '' && is_numeric($chest)) {
            $parts[] = 'K:' . (float) $chest;
        }

        if (empty($parts)) {
            return '';
        }

        return mb_substr(implode(' ', $parts) . 'cm', 0, 30);
    }

    private function parseCircumferences(string $unit): array
    {
        $result = ['waist' => '', 'thigh' => '', 'arm' => '', 'chest' => ''];
        if (preg_match('/(?:Talia|T):\s*([0-9.]+)/u', $unit, $m)) {
            $result['waist'] = $m[1];
        }
        if (preg_match('/(?:Udo|U):\s*([0-9.]+)/u', $unit, $m)) {
            $result['thigh'] = $m[1];
        }
        if (preg_match('/(?:Rami[ęe]|R):\s*([0-9.]+)/u', $unit, $m)) {
            $result['arm'] = $m[1];
        }
        if (preg_match('/(?:Klatka|K):\s*([0-9.]+)/u', $unit, $m)) {
            $result['chest'] = $m[1];
        }

        return $result;
    }

    private function buildReadableCircumferences(array $parsed): string
    {
        $parts = [];
        if (($parsed['waist'] ?? '') !== '' && is_numeric($parsed['waist'])) {
            $parts[] = 'Talia: ' . (float) $parsed['waist'] . 'cm';
        }
        if (($parsed['thigh'] ?? '') !== '' && is_numeric($parsed['thigh'])) {
            $parts[] = 'Udo: ' . (float) $parsed['thigh'] . 'cm';
        }
        if (($parsed['arm'] ?? '') !== '' && is_numeric($parsed['arm'])) {
            $parts[] = 'Ramię: ' . (float) $parsed['arm'] . 'cm';
        }
        if (($parsed['chest'] ?? '') !== '' && is_numeric($parsed['chest'])) {
            $parts[] = 'Klatka: ' . (float) $parsed['chest'] . 'cm';
        }

        return implode(' | ', $parts);
    }

    private function formatMacros(mixed $protein, mixed $carbs, mixed $fat): string
    {
        $parts = [];
        if ($protein !== '' && is_numeric($protein)) {
            $parts[] = 'B: ' . (float) $protein . 'g';
        }
        if ($carbs !== '' && is_numeric($carbs)) {
            $parts[] = 'W: ' . (float) $carbs . 'g';
        }
        if ($fat !== '' && is_numeric($fat)) {
            $parts[] = 'T: ' . (float) $fat . 'g';
        }

        return mb_substr(implode(' | ', $parts), 0, 30);
    }

    private function parseMacros(string $unit): array
    {
        $result = ['protein' => '', 'carbs' => '', 'fat' => ''];
        if (preg_match('/B:\s*([0-9.]+)/', $unit, $m)) {
            $result['protein'] = $m[1];
        }
        if (preg_match('/W:\s*([0-9.]+)/', $unit, $m)) {
            $result['carbs'] = $m[1];
        }
        if (preg_match('/T:\s*([0-9.]+)/', $unit, $m)) {
            $result['fat'] = $m[1];
        }

        return $result;
    }

    private function resolveUser(UserRepository $userRepository): ?User
    {
        $user = $this->getUser();
        if ($user instanceof User) {
            return $user;
        }

        return $userRepository->findOneBy([]);
    }

    private function findOrCreateVariable(
        User $user,
        string $name,
        string $unit,
        VariableRepository $variableRepository,
        EntityManagerInterface $entityManager
    ): Variable {
        $existing = $variableRepository->findOneBy(['user' => $user, 'name' => $name]);
        if ($existing instanceof Variable) {
            return $existing;
        }

        $variable = new Variable();
        $variable->setUser($user);
        $variable->setName($name);
        $variable->setUnit($unit);

        $entityManager->persist($variable);

        return $variable;
    }
}
