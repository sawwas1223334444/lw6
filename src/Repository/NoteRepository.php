<?php

namespace App\Repository;

use App\Entity\Note;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Note>
 */
class NoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Note::class);
    }

    /**
     * Поиск заметок с фильтрацией и сортировкой
     */
    public function findBySearchAndSort(?string $search, ?string $sort, ?string $order): array
    {
        $qb = $this->createQueryBuilder('n');

        // Поиск по title и content
        if ($search && !empty($search)) {
            $qb->andWhere('n.title LIKE :search OR n.content LIKE :search')
               ->setParameter('search', '%' . $search . '%');
        }

        // Сортировка
        if ($sort && in_array($sort, ['createdAt', 'title'])) {
            $direction = $order === 'desc' ? 'DESC' : 'ASC';
            $qb->orderBy('n.' . $sort, $direction);
        } else {
            $qb->orderBy('n.createdAt', 'DESC');
        }

        return $qb->getQuery()->getResult();
    }
}