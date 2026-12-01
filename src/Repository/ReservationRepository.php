<?php

namespace App\Repository;

use App\Entity\Reservation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    /** Statut → colonne booléenne du MCD. */
    private const CHAMPS = [
        Reservation::STATUT_ATTENTE => 'isEnAttente',
        Reservation::STATUT_ENREGISTREE => 'isEnregistree',
        Reservation::STATUT_CONFIRMEE => 'isConfirmee',
        Reservation::STATUT_PRETE => 'isPrete',
        Reservation::STATUT_TERMINEE => 'isTerminee',
        Reservation::STATUT_ANNULEE => 'isAnnulee',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** @param string[] $statuts */
    private function filtrerStatuts(QueryBuilder $qb, array $statuts): QueryBuilder
    {
        $or = $qb->expr()->orX();
        foreach ($statuts as $statut) {
            $or->add($qb->expr()->eq('r.'.self::CHAMPS[$statut], 'true'));
        }

        return $qb->andWhere($or);
    }

    /** Places déjà prises sur un créneau (enregistrées, confirmées, prêtes). */
    public function placesOccupees(\DateTimeImmutable $creneau, ?Reservation $exclure = null): int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COALESCE(SUM(r.nbPlace), 0)')
            ->where('r.dateHeureResa = :c')
            ->setParameter('c', $creneau, Types::DATETIME_IMMUTABLE);
        $this->filtrerStatuts($qb, Reservation::STATUTS_OCCUPANTS);
        if ($exclure?->getId()) {
            $qb->andWhere('r.id != :ex')->setParameter('ex', $exclure->getId());
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** @return array<string,int> heure « H:i » => places occupées, pour une journée */
    public function placesOccupeesDuJour(\DateTimeImmutable $jour): array
    {
        $debut = $jour->setTime(0, 0);
        $qb = $this->createQueryBuilder('r')
            ->select('r.dateHeureResa AS creneau', 'SUM(r.nbPlace) AS total')
            ->where('r.dateHeureResa >= :d1 AND r.dateHeureResa < :d2')
            ->setParameter('d1', $debut, Types::DATETIME_IMMUTABLE)
            ->setParameter('d2', $debut->modify('+1 day'), Types::DATETIME_IMMUTABLE)
            ->groupBy('r.dateHeureResa');
        $this->filtrerStatuts($qb, Reservation::STATUTS_OCCUPANTS);

        $resultat = [];
        foreach ($qb->getQuery()->getArrayResult() as $ligne) {
            $dt = $ligne['creneau'] instanceof \DateTimeInterface ? $ligne['creneau'] : new \DateTimeImmutable($ligne['creneau']);
            $resultat[$dt->format('H:i')] = (int) $ligne['total'];
        }

        return $resultat;
    }

    /** @return int[] identifiants des tables déjà prises sur un créneau */
    public function tablesOccupees(\DateTimeImmutable $creneau, ?Reservation $exclure = null): array
    {
        $qb = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.tableResto) AS tid')
            ->where('r.dateHeureResa = :c')
            ->andWhere('r.tableResto IS NOT NULL')
            ->setParameter('c', $creneau, Types::DATETIME_IMMUTABLE);
        $this->filtrerStatuts($qb, Reservation::STATUTS_OCCUPANTS);
        if ($exclure?->getId()) {
            $qb->andWhere('r.id != :ex')->setParameter('ex', $exclure->getId());
        }

        return array_map('intval', array_column($qb->getQuery()->getScalarResult(), 'tid'));
    }

    /**
     * @param string[] $statuts
     *
     * @return Reservation[]
     */
    public function rechercher(array $statuts, ?\DateTimeImmutable $jour = null, ?\DateTimeImmutable $depuis = null, bool $recentsDabord = false): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c', 't')
            ->join('r.client', 'c')
            ->leftJoin('r.tableResto', 't')
            ->orderBy('r.dateHeureResa', $recentsDabord ? 'DESC' : 'ASC')
            ->addOrderBy('r.id', 'ASC');
        $this->filtrerStatuts($qb, $statuts);

        if ($jour) {
            $debut = $jour->setTime(0, 0);
            $qb->andWhere('r.dateHeureResa >= :d1 AND r.dateHeureResa < :d2')
                ->setParameter('d1', $debut, Types::DATETIME_IMMUTABLE)
                ->setParameter('d2', $debut->modify('+1 day'), Types::DATETIME_IMMUTABLE);
        } elseif ($depuis) {
            $qb->andWhere('r.dateHeureResa >= :depuis')->setParameter('depuis', $depuis, Types::DATETIME_IMMUTABLE);
        }

        return $qb->getQuery()->getResult();
    }

    /** @param string[] $statuts */
    public function compter(array $statuts, ?\DateTimeImmutable $depuis = null): int
    {
        $qb = $this->createQueryBuilder('r')->select('COUNT(r.id)');
        $this->filtrerStatuts($qb, $statuts);
        if ($depuis) {
            $qb->andWhere('r.dateHeureResa >= :depuis')->setParameter('depuis', $depuis, Types::DATETIME_IMMUTABLE);
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /** @return Reservation[] */
    public function parEmail(string $email): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('c', 't')
            ->join('r.client', 'c')
            ->leftJoin('r.tableResto', 't')
            ->where('c.email = :e')
            ->setParameter('e', mb_strtolower(trim($email)))
            ->orderBy('r.dateHeureResa', 'DESC')
            ->setMaxResults(30)
            ->getQuery()
            ->getResult();
    }

    /**
     * Réservations non confirmées dont l'heure d'arrivée est dans moins de 5 minutes (ou dépassée).
     *
     * @return Reservation[]
     */
    public function aAnnuler(\DateTimeImmutable $limite): array
    {
        $qb = $this->createQueryBuilder('r')
            ->addSelect('c')
            ->join('r.client', 'c')
            ->where('r.dateHeureResa <= :limite')
            ->setParameter('limite', $limite, Types::DATETIME_IMMUTABLE);
        $this->filtrerStatuts($qb, [Reservation::STATUT_ATTENTE, Reservation::STATUT_ENREGISTREE]);

        return $qb->getQuery()->getResult();
    }

    /** Réservations actives (hors terminées/annulées) à venir pour une table. */
    public function actifsAVenirPourTable(int $tableId, \DateTimeImmutable $depuis): int
    {
        $qb = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('IDENTITY(r.tableResto) = :t')
            ->andWhere('r.dateHeureResa >= :depuis')
            ->setParameter('t', $tableId)
            ->setParameter('depuis', $depuis, Types::DATETIME_IMMUTABLE);
        $this->filtrerStatuts($qb, Reservation::STATUTS_OCCUPANTS);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }
}
