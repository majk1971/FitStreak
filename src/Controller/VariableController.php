<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\Variable;
use App\Form\VariableType;
use App\Repository\VariableRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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

    private function denyAccessUnlessOwner(Variable $variable): void
    {
        /** @var User $user */
        $user = $this->getUser();

        if ($variable->getUser()?->getId() !== $user->getId()) {
            throw $this->createAccessDeniedException('Brak dostępu do tej zmiennej.');
        }
    }
}