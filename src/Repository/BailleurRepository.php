<?php

namespace App\Repository;

use App\Entity\Bailleur;
use App\Entity\BailleurTerritory;
use App\Entity\Territory;
use App\Entity\User;
use App\Service\ListFilters\SearchBailleur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Bailleur>
 *
 * @method Bailleur|null find($id, $lockMode = null, $lockVersion = null)
 * @method Bailleur|null findOneBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null)
 * @method Bailleur[]    findAll()
 * @method Bailleur[]    findBy(array<string, mixed> $criteria, array<string, mixed>|null $orderBy = null, $limit = null, $offset = null)
 */
class BailleurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Bailleur::class);
    }

    /**
     * @return array<int, Bailleur>
     */
    public function findBailleursByTerritory(User $user, ?Territory $territory): array
    {
        $queryBuilder = $this
            ->createQueryBuilder('b');
        if ($territory || !$user->isSuperAdmin()) {
            $queryBuilder->innerJoin('b.bailleurTerritories', 'bt');
            if (!$user->isSuperAdmin()) {
                $queryBuilder->andWhere('bt.territory IN (:territories)')->setParameter('territories', $user->getPartnersTerritories());
            }
            if ($territory) {
                $queryBuilder->andWhere('bt.territory = :territory')->setParameter('territory', $territory);
            }
        }
        $queryBuilder->orderBy('b.name', \SortDirection::Ascending);

        return $queryBuilder->getQuery()->getResult();
    }

    public function getBailleursByTerritoryQueryBuilder(string $zip): QueryBuilder
    {
        $queryBuilder = $this
            ->createQueryBuilder('b');
        $queryBuilder->innerJoin('b.bailleurTerritories', 'bt')
        ->innerJoin('bt.territory', 't')
        ->where('t.zip = :zip')
        ->setParameter('zip', $zip);
        $queryBuilder->orderBy('b.name', \SortDirection::Ascending);

        return $queryBuilder;
    }

    /**
     * Bailleurs vers lesquels transférer les signalements d'un autre bailleur :
     * présents sur au moins un des territoires donnés, hors bailleur d'origine et bailleurs radiés.
     * Les territoires de chaque bailleur sont chargés dans la même requête (utilisés pour le filtrage côté client).
     *
     * @param array<int, Territory> $territories
     */
    public function getTransferTargetsQueryBuilder(array $territories, Bailleur $excludedBailleur): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->addSelect('bt')
            ->innerJoin('b.bailleurTerritories', 'bt')
            ->where('b.id != :excludedBailleurId')
            ->andWhere('b.name NOT LIKE :radie')
            ->andWhere('b.id IN (SELECT IDENTITY(btFilter.bailleur) FROM '.BailleurTerritory::class.' btFilter WHERE btFilter.territory IN (:territories))')
            ->setParameter('excludedBailleurId', $excludedBailleur->getId())
            ->setParameter('radie', Bailleur::BAILLEUR_RADIE.'%')
            ->setParameter('territories', $territories)
            ->orderBy('b.name', \SortDirection::Ascending);
    }

    /**
     * @return array<int, Bailleur>
     */
    public function findBailleursBy(string $name, Territory $territory): array
    {
        $terms = explode(' ', mb_trim($name));
        $queryBuilder = $this
            ->createQueryBuilder('b')
            ->innerJoin('b.bailleurTerritories', 'bt')
            ->innerJoin('bt.territory', 't')
            ->where('t.id = :territory')
            ->setParameter('territory', $territory->getId());

        foreach ($terms as $index => $term) {
            $placeholder = 'term_'.$index;
            $queryBuilder
                ->andWhere('b.name LIKE :'.$placeholder.' OR b.raisonSociale LIKE :'.$placeholder)
                ->setParameter($placeholder, '%'.$term.'%');
        }

        return $queryBuilder->getQuery()->getResult();
    }

    public function findOneBailleurBy(string $name, Territory $territory, bool $bailleurSanitized = false): ?Bailleur
    {
        $queryBuilder = $this
            ->createQueryBuilder('b')
            ->innerJoin('b.bailleurTerritories', 'bt')
            ->innerJoin('bt.territory', 't')
            ->where('t.id = :territory')
            ->setParameter('territory', $territory->getId());
        if ($bailleurSanitized) {
            $queryBuilder->andWhere('b.name = :name OR b.name = :sanitizedName')
            ->setParameter('name', $name)
            ->setParameter('sanitizedName', Bailleur::BAILLEUR_RADIE.' '.$name);
        } else {
            $queryBuilder->andWhere('b.name = :name')
            ->setParameter('name', $name);
        }

        return $queryBuilder->getQuery()->getOneOrNullResult();
    }

    /**
     * @return array<string, Bailleur>
     */
    public function findBailleursIndexedByName(?bool $raisonSociale = false): array
    {
        $list = $this->createQueryBuilder('b')
            ->leftJoin('b.bailleurTerritories', 'bt')
            ->addSelect('bt')
            ->getQuery()
            ->getResult();
        $indexed = [];
        /** @var Bailleur $bailleur */
        foreach ($list as $bailleur) {
            if ($raisonSociale) {
                /** @var string $name */
                $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtoupper($bailleur->getRaisonSociale()));
            } else {
                /** @var string $name */
                $name = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtoupper($bailleur->getName()));
            }
            $indexed[$name] = $bailleur;
        }

        return $indexed;
    }

    /**
     * @return Paginator<Bailleur>
     */
    public function findFilteredPaginated(SearchBailleur $searchBailleur, int $maxResult): Paginator
    {
        $qb = $this->createQueryBuilder('b');
        $qb->select('b', 'bt')
        ->leftJoin('b.bailleurTerritories', 'bt');

        if (!empty($searchBailleur->getOrderType())) {
            [$orderField, $orderDirection] = explode('-', $searchBailleur->getOrderType());
            $qb->orderBy($orderField, 'DESC' === $orderDirection ? \SortDirection::Descending : \SortDirection::Ascending);
        } else {
            $qb->orderBy('b.name', \SortDirection::Ascending);
        }

        if ($searchBailleur->getQueryName()) {
            $qb->andWhere('LOWER(b.name) LIKE :queryName');
            $qb->setParameter('queryName', '%'.strtolower($searchBailleur->getQueryName()).'%');
        }
        if (null !== $searchBailleur->getTerritory()) {
            $qb->innerJoin('b.bailleurTerritories', 'bt_select')
                ->andWhere('bt_select.territory = :territory')
                ->setParameter('territory', $searchBailleur->getTerritory());
        }

        $firstResult = ($searchBailleur->getPage() - 1) * $maxResult;
        $qb->setFirstResult($firstResult)->setMaxResults($maxResult);

        return new Paginator($qb->getQuery());
    }
}
