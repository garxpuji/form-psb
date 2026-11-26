<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SqlLikeHelper
{
    /**
     * Escape SQL LIKE metacharacters so user search terms cannot trigger wildcard floods.
     */
    public static function escapeWildcards(string $term): string
    {
        return addcslashes($term, '\\%_');
    }

    /**
     * Apply a case-insensitive escaped LIKE filter across multiple columns.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     */
    public static function whereAnyLike(Builder $query, array $columns, string $rawTerm): void
    {
        $trimmed = trim($rawTerm);
        if ($trimmed === '' || $columns === []) {
            return;
        }

        $pattern = '%'.self::escapeWildcards($trimmed).'%';

        $query->where(function (Builder $subQuery) use ($columns, $pattern): void {
            foreach ($columns as $index => $column) {
                if ($index === 0) {
                    $subQuery->where($column, 'like', $pattern);
                } else {
                    $subQuery->orWhere($column, 'like', $pattern);
                }
            }
        });
    }
}
