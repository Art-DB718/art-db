<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Diacritics-insensitive LIKE for Filament table search.
 *
 * On PostgreSQL uses the `unaccent` extension (see the
 * enable_unaccent_extension migration). On other drivers falls back to a
 * plain case-insensitive LIKE so local SQLite dev keeps working — accents
 * still count there, but this project only really needs it on prod.
 *
 * Relation columns (dot notation, e.g. `artist.last_name`) are matched
 * with whereHas so joins are not required in the base query.
 */
class SearchNormalizer
{
    public static function apply(Builder $query, array $columns, string $search): Builder
    {
        $driver = $query->getConnection()->getDriverName();
        $isPgsql = $driver === 'pgsql';
        $like    = $isPgsql ? 'ILIKE' : 'LIKE';
        $wrapCol = fn (string $col) => $isPgsql
            ? "unaccent(lower({$col}))"
            : "lower({$col})";
        $wrapVal = $isPgsql ? 'unaccent(lower(?))' : 'lower(?)';

        $needle = '%'.$search.'%';

        $query->where(function ($q) use ($columns, $wrapCol, $wrapVal, $like, $needle) {
            foreach ($columns as $col) {
                if (str_contains($col, '.')) {
                    [$relation, $attr] = explode('.', $col, 2);
                    $q->orWhereHas($relation, function ($sub) use ($attr, $wrapCol, $wrapVal, $like, $needle) {
                        $sub->whereRaw(
                            sprintf('%s %s %s', $wrapCol($attr), $like, $wrapVal),
                            [$needle],
                        );
                    });
                } else {
                    $q->orWhereRaw(
                        sprintf('%s %s %s', $wrapCol($col), $like, $wrapVal),
                        [$needle],
                    );
                }
            }
        });

        return $query;
    }

    /**
     * Tokenized variant: splits $search on whitespace, then requires EACH
     * token to match AT LEAST ONE of $columns (AND across tokens, OR across
     * columns). Lets `Tatiana Šeliga` find a contact with first_name=Tatiana
     * last_name=Šeliga — standard contact-finder behaviour, which single-
     * column LIKE can't deliver.
     */
    public static function applyTokenized(Builder $query, array $columns, string $search): Builder
    {
        $tokens = preg_split('/\s+/', trim($search)) ?: [];
        $tokens = array_values(array_filter($tokens, fn ($t) => $t !== ''));
        if (empty($tokens)) {
            return $query;
        }
        // Single token? Reuse the plain OR path so we don't pay for the
        // AND wrapper and the plan stays identical.
        if (count($tokens) === 1) {
            return self::apply($query, $columns, $tokens[0]);
        }

        $driver = $query->getConnection()->getDriverName();
        $isPgsql = $driver === 'pgsql';
        $like    = $isPgsql ? 'ILIKE' : 'LIKE';
        $wrapCol = fn (string $col) => $isPgsql
            ? "unaccent(lower({$col}))"
            : "lower({$col})";
        $wrapVal = $isPgsql ? 'unaccent(lower(?))' : 'lower(?)';

        $query->where(function ($outer) use ($tokens, $columns, $wrapCol, $wrapVal, $like) {
            foreach ($tokens as $tok) {
                $needle = '%'.$tok.'%';
                $outer->where(function ($inner) use ($columns, $wrapCol, $wrapVal, $like, $needle) {
                    foreach ($columns as $col) {
                        if (str_contains($col, '.')) {
                            [$relation, $attr] = explode('.', $col, 2);
                            $inner->orWhereHas($relation, function ($sub) use ($attr, $wrapCol, $wrapVal, $like, $needle) {
                                $sub->whereRaw(
                                    sprintf('%s %s %s', $wrapCol($attr), $like, $wrapVal),
                                    [$needle],
                                );
                            });
                        } else {
                            $inner->orWhereRaw(
                                sprintf('%s %s %s', $wrapCol($col), $like, $wrapVal),
                                [$needle],
                            );
                        }
                    }
                });
            }
        });

        return $query;
    }
}
