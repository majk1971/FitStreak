<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class UserRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private UserRepository $userRepository;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->userRepository = $container->get(UserRepository::class);

        $this->entityManager->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
    }

    public function testPersistAndFindUser(): void
    {
        $passwordHasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = (new User())->setEmail('jan@example.com');
        $user->setPassword($passwordHasher->hashPassword($user, 'Secret123!'));

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $loaded = $this->userRepository->findOneBy(['email' => 'jan@example.com']);

        self::assertInstanceOf(User::class, $loaded);
        self::assertNotNull($loaded->getId());
        self::assertSame('jan@example.com', $loaded->getUserIdentifier());
        self::assertSame(['ROLE_USER'], $loaded->getRoles());
        self::assertTrue($passwordHasher->isPasswordValid($loaded, 'Secret123!'));

        $loaded->setRoles(['ROLE_ADMIN']);
        self::assertEqualsCanonicalizing(['ROLE_ADMIN', 'ROLE_USER'], $loaded->getRoles());
    }

    public function testUpgradePassword(): void
    {
        $user = (new User())
            ->setEmail('upgrade@example.com')
            ->setPassword('old_hash');

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->userRepository->upgradePassword($user, 'new_hash');
        $this->entityManager->clear();

        $loaded = $this->userRepository->findOneBy(['email' => 'upgrade@example.com']);

        self::assertInstanceOf(User::class, $loaded);
        self::assertSame('new_hash', $loaded->getPassword());
    }

    public function testUpgradePasswordRejectsUnsupportedUser(): void
    {
        $otherUser = new class implements PasswordAuthenticatedUserInterface {
            public function getPassword(): ?string
            {
                return 'hash';
            }
        };

        $this->expectException(UnsupportedUserException::class);
        $this->userRepository->upgradePassword($otherUser, 'new_hash');
    }

    public function testValidationAndUniqueEmail(): void
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);

        $blankUser = new User();
        self::assertGreaterThan(0, $validator->validate($blankUser)->count());

        $invalidEmailUser = (new User())->setEmail('niepoprawny-email');
        self::assertGreaterThan(0, $validator->validate($invalidEmailUser)->count());

        $existing = (new User())
            ->setEmail('duplikat@example.com')
            ->setPassword('hash');
        $this->entityManager->persist($existing);
        $this->entityManager->flush();

        $duplicate = (new User())
            ->setEmail('duplikat@example.com')
            ->setPassword('hash');
        $violations = $validator->validate($duplicate);

        self::assertCount(1, $violations);
        self::assertSame('email', $violations[0]->getPropertyPath());
    }

    public function testSerializeDoesNotExposeRawPasswordHash(): void
    {
        $rawHash = '$2y$13$super_tajny_hash_hasla_testowego';
        $user = (new User())
            ->setEmail('session@example.com')
            ->setPassword($rawHash);

        $serialized = serialize($user);

        self::assertStringNotContainsString($rawHash, $serialized);
    }
}