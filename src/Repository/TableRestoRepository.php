<?php

namespace App\Repository;

use App\Entity\TableResto;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TableResto>
 */
class TableRestoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TableResto::class);
    }

    /** @return TableResto[] */
    public function toutes(): array
    {
        $tables = $this->createQueryBuilder('t')->addSelect('s')->leftJoin('t.serveur', 's')->getQuery()->getResult();
        usort($tables, fn (TableResto $a, TableResto $b) => strnatcmp($a->getNumero(), $b->getNumero()));

        return $tables;
    }
}
