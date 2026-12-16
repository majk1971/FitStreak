<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Variable;
use App\Form\ObservationType;
use App\Form\VariableType;
use App\Repository\ObservationRepository;
use App\Repository\VariableRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/variables')]
final class VariableController extends AbstractController
{
    #[Route('', name: 'app_variable_index', methods: ['GET'])]
    public function index(VariableRepository $variableRepository): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        return $this->render('variable/index.html.twig', [
            'variables' => $variableRepository->findBy(['user' => $user], ['name' => 'ASC']),
            'observationForm' => $this->createObservationForm(),
        ]);
    }

    #[Route('/{id}', name: 'app_variable_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Variable $variable,
        Request $request,
        ObservationRepository $observationRepository,
    ): Response {
        $this->denyAccessUnlessOwner($variable);

        $from = $this->parseDate($request->query->getString('from'));
        $to = $this->parseDate($request->query->getString('to'));

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        $today = new \DateTimeImmutable('today');
        $observations = $observationRepository->findByVariableBetweenDates($variable, $from, $to);
        $chartEnd = $to ?? ($from !== null ? $today : null);

        return $this->render('variable/show.html.twig', [
            'variable' => $variable,
            'observations' => $observations,
            'from' => $from,
            'to' => $to,
            'isFiltered' => $from !== null || $to !== null,
            'chartPoints' => array_map(
                static fn (Observation $observation): array => [
                    'x' => $observation->getObservedAt()->format('Y-m-d'),
                    'y' => $observation->getValue(),
                ],
                array_reverse($observations),
            ),
            'chartRange' => [
                'from' => $from?->format('Y-m-d'),
                'to' => $chartEnd?->format('Y-m-d'),
            ],
            'shift' => $this->createShiftLinks($from, $to, $today),
            'presets' => [
                '7 dni' => $today->modify('-6 days'),
                '30 dni' => $today->modify('-29 days'),
                '90 dni' => $today->modify('-89 days'),
            ],
            'observationForm' => $this->createObservationForm(),
        ]);
    }

    #[Route('/new', name: 'app_variable_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        /** @var User $user */
        $user = $this->getUser();

        $variable = new Variable();
        $form = $this->createForm(VariableType::class, $variable);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $variable->setUser($user);
            $entityManager->persist($variable);
            $entityManager->flush();

            $this->addFlash('success', 'Dodano nową zmienną.');

            return $this->redirectToRoute('app_variable_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('variable/new.html.twig', [
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_variable_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Variable $variable,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessOwner($variable);

        $form = $this->createForm(VariableType::class, $variable);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->addFlash('success', 'Zapisano zmiany.');

            return $this->redirectToRoute('app_variable_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('variable/edit.html.twig', [
            'variable' => $variable,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'app_variable_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        Variable $variable,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessOwner($variable);

        if (!$this->isCsrfTokenValid('delete_variable_' . $variable->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }

        $entityManager->remove($variable);
        $entityManager->flush();

        $this->addFlash('success', 'Usunięto zmienną.');

        return $this->redirectToRoute('app_variable_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/observations/new', name: 'app_variable_observation_new', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function newObservation(
        Variable $variable,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessOwner($variable);

        $observation = new Observation();
        $form = $this->createForm(ObservationType::class, $observation);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $variable->addObservation($observation);
            $entityManager->persist($observation);
            $entityManager->flush();

            $this->addFlash('success', sprintf('Dodano wpis do zmiennej „%s”.', $variable->getName()));
        } elseif (!$form->isSubmitted()) {
            $this->addFlash('error', 'Nie przesłano danych wpisu.');
        } else {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }
        }

        if ($request->request->getString('return_route') === 'app_variable_show') {
            return $this->redirectToRoute('app_variable_show', ['id' => $variable->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->redirectToRoute('app_variable_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/observations/{id}/edit', name: 'app_variable_observation_edit', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function editObservation(
        Observation $observation,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $variable = $observation->getVariable();
        $this->denyAccessUnlessOwner($variable);

        if (!$this->isCsrfTokenValid('edit_observation_' . $observation->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }

        $date = $this->parseDate($request->request->getString('observedAt'));
        $value = $request->request->getString('value');

        if ($date === null || !is_numeric($value)) {
            $this->addFlash('error', 'Podaj poprawną datę i wartość wpisu.');
        } else {
            $observation
                ->setObservedAt($date)
                ->setValue((float) $value);
            $entityManager->flush();

            $this->addFlash('success', 'Zapisano zmiany we wpisie.');
        }

        return $this->redirectToVariableShow($variable, $request);
    }

    #[Route('/observations/{id}/delete', name: 'app_variable_observation_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteObservation(
        Observation $observation,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $variable = $observation->getVariable();
        $this->denyAccessUnlessOwner($variable);

        if (!$this->isCsrfTokenValid('delete_observation_' . $observation->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }

        $variable->removeObservation($observation);
        $entityManager->remove($observation);
        $entityManager->flush();

        $this->addFlash('success', 'Usunięto wpis.');

        return $this->redirectToVariableShow($variable, $request);
    }

    private function redirectToVariableShow(Variable $variable, Request $request): Response
    {
        return $this->redirectToRoute('app_variable_show', array_filter([
            'id' => $variable->getId(),
            'from' => $request->request->getString('from'),
            'to' => $request->request->getString('to'),
        ]), Response::HTTP_SEE_OTHER);
    }

        private function createShiftLinks(?\DateTimeImmutable $from, ?\DateTimeImmutable $to, \DateTimeImmutable $today): ?array
    {
        if ($from === null) {
            return null;
        }

        $end = $to ?? $today;
        $days = $from->diff($end)->days + 1;

        return [
            'days' => $days,
            'previous' => [
                'from' => $from->modify("-{$days} days"),
                'to' => $from->modify('-1 day'),
            ],
            'next' => $end < $today ? [
                'from' => $end->modify('+1 day'),
                'to' => $end->modify("+{$days} days"),
            ] : null,
        ];
    }

        private function createObservationForm(): FormInterface
    {
        $observation = (new Observation())->setObservedAt(new \DateTimeImmutable('today'));

        return $this->createForm(ObservationType::class, $observation);
    }

    private function parseDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date ?: null;
    }

    private function denyAccessUnlessOwner(Variable $variable): void
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($variable->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Brak dostępu do tej zmiennej.');
        }
    }
}
