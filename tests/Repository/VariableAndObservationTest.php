<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\Observation;
use App\Entity\User;
use App\Entity\Variable;
use App\Repository\ObservationRepository;
use App\Repository\VariableRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class VariableAndObservationTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private VariableRepository $variableRepository;
    private ObservationRepository $observationRepository;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->variableRepository = $container->get(VariableRepository::class);
        $this->observationRepository = $container->get(ObservationRepository::class);

        $this->entityManager->createQuery('DELETE FROM App\Entity\Observation')->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\Variable')->execute();
        $this->entityManager->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testPersistUserVariableAndObservations(): void
    {
        $user = (new User())
            ->setEmail('tracker@example.com')
            ->setPassword('hashed_password');

        $variable = (new Variable())
            ->setName('Waga')
            ->setUnit('kg');
        $user->addVariable($variable);

        $day1 = (new Observation())
            ->setObservedAt(new \DateTimeImmutable('2026-12-01'))
            ->setValue(78.4);
        $day2 = (new Observation())
            ->setObservedAt(new \DateTimeImmutable('2026-12-02'))
            ->setValue(78.1);

        $variable->addObservation($day1);
        $variable->addObservation($day2);

        $this->entityManager->persist($user);
        $this->entityManager->persist($variable);
        $this->entityManager->persist($day1);
        $this->entityManager->persist($day2);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $loadedVariable = $this->variableRepository->findOneBy(['name' => 'Waga']);

        self::assertInstanceOf(Variable::class, $loadedVariable);
        self::assertSame('kg', $loadedVariable->getUnit());
        self::assertSame('tracker@example.com', $loadedVariable->getUser()?->getEmail());
        self::assertCount(2, $loadedVariable->getObservations());

        $observations = $this->observationRepository->findBy(
            ['variable' => $loadedVariable],
            ['observedAt' => 'ASC']
        );

        self::assertCount(2, $observations);
        self::assertSame('2026-12-01', $observations[0]->getObservedAt()?->format('Y-m-d'));
        self::assertSame(78.4, $observations[0]->getValue());
        self::assertSame('2026-12-02', $observations[1]->getObservedAt()?->format('Y-m-d'));
        self::assertSame(78.1, $observations[1]->getValue());
    }

    public function testRemovingVariableRemovesItsObservations(): void
    {
        $user = (new User())
            ->setEmail('cascade@example.com')
            ->setPassword('hashed_password');

        $variable = (new Variable())
            ->setName('Kalorie')
            ->setUnit('kcal');
        $user->addVariable($variable);

        $observation = (new Observation())
            ->setObservedAt(new \DateTimeImmutable('2026-12-02'))
            ->setValue(2200.0);
        $variable->addObservation($observation);

        $this->entityManager->persist($user);
        $this->entityManager->persist($variable);
        $this->entityManager->persist($observation);
        $this->entityManager->flush();

        $variableId = $variable->getId();
        $this->entityManager->remove($variable);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertNull($this->variableRepository->find($variableId));
        self::assertCount(0, $this->observationRepository->findAll());
    }

    public function testValidationConstraints(): void
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $emptyVariable = new Variable();
        self::assertGreaterThan(0, $validator->validate($emptyVariable)->count());

        $emptyObservation = new Observation();
        self::assertCount(2, $validator->validate($emptyObservation));
    }
}