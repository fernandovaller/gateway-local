<?php

declare(strict_types=1);

namespace App\Api;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pagar.me v5 style list pagination: {data: [...], paging: {count, limit, offset}}.
 */
final class Paginator
{
    /**
     * @param callable(object): array $render
     */
    public static function paginate(QueryBuilder $qb, Request $request, string $idField, callable $render): array
    {
        [$size, $offset] = self::pageParams($request);

        $total = (int) (clone $qb)->select(\sprintf('COUNT(%s)', $idField))->getQuery()->getSingleScalarResult();
        $rows = $qb->setMaxResults($size)->setFirstResult($offset)->getQuery()->getResult();

        return [
            'data' => array_map($render, $rows),
            'paging' => [
                'count' => $total,
                'limit' => $size,
                'offset' => $offset,
            ],
        ];
    }

    /**
     * @return array{0: int, 1: int} [size, offset]
     */
    public static function pageParams(Request $request): array
    {
        $size = (int) ($request->query->get('size', 25));
        $page = (int) ($request->query->get('page', 1));
        $size = max(1, min($size ?: 25, 100));
        $page = max(1, $page ?: 1);

        return [$size, ($page - 1) * $size];
    }
}
