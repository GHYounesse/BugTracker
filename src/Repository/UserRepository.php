<?php

namespace App\Repository;

use App\Entity\User;
use App\Security\DemoAccounts;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @method User|null find($id, $lockMode = null, $lockVersion = null)
 * @method User|null findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function save(User $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(User $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * The demo accounts that exist and are active, in the order DemoAccounts lists them.
     *
     * @return User[]
     */
    public function findActiveDemoUsers(): array
    {
        $order = array_flip(array_keys(DemoAccounts::ACCOUNTS));
        $users = $this->findBy(['username' => array_keys($order), 'active' => true]);
        usort($users, static fn (User $a, User $b) => $order[$a->getUsername()] <=> $order[$b->getUsername()]);

        return $users;
    }

    /**
     * Which of the given usernames already exist. Exact match, to agree with the
     * UniqueEntity validator and the unique index the registration form relies on.
     *
     * @param string[] $usernames
     *
     * @return string[]
     */
    public function findTakenUsernames(array $usernames): array
    {
        if ($usernames === []) {
            return [];
        }

        $rows = $this->createQueryBuilder('u')
            ->select('u.username')
            ->where('u.username IN (:names)')
            ->setParameter('names', array_values($usernames))
            ->getQuery()
            ->getScalarResult();

        return array_column($rows, 'username');
    }

    /**
     * Admin user list: optional case-insensitive match on username, email or display name.
     *
     * @return User[]
     */
    public function search(?string $term): array
    {
        $qb = $this->createQueryBuilder('u')->orderBy('u.username', 'ASC');

        $term = trim((string) $term);
        if ($term !== '') {
            $qb->andWhere('LOWER(u.username) LIKE :term OR LOWER(u.email) LIKE :term OR LOWER(u.displayName) LIKE :term')
                ->setParameter('term', '%'.mb_strtolower($term).'%');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Active users matching any of the given usernames, case-insensitively.
     * Used to resolve @mentions in comment text.
     *
     * @param string[] $usernames
     *
     * @return User[]
     */
    public function findActiveByUsernames(array $usernames): array
    {
        $usernames = array_values(array_unique(array_map(mb_strtolower(...), $usernames)));
        if (!$usernames) {
            return [];
        }

        return $this->createQueryBuilder('u')
            ->andWhere('LOWER(u.username) IN (:usernames)')
            ->andWhere('u.active = true')
            ->setParameter('usernames', $usernames)
            ->getQuery()
            ->getResult();
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', \get_class($user)));
        }

        $user->setPassword($newHashedPassword);

        $this->save($user, true);
    }

//    /**
//     * @return User[] Returns an array of User objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('u.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?User
//    {
//        return $this->createQueryBuilder('u')
//            ->andWhere('u.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
