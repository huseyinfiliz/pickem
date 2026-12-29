<?php

namespace HuseyinFiliz\Pickem\Search;

use Flarum\Search\Database\AbstractSearcher;
use Illuminate\Database\Eloquent\Builder;

abstract class AbstractPickemSearcher extends AbstractSearcher
{
    /**
     * Memoize the total count so reading it for both meta.total and
     * meta.page.total only executes a single COUNT(*) query.
     */
    protected function getTotalResults(Builder $query): \Closure
    {
        $total = null;

        return function () use ($query, &$total): int {
            if (null !== $total) {
                return $total;
            }

            $base = $query->clone()->toBase();

            if ($base->unions) {
                $base = $base
                    ->cloneWithout(['unions', 'unionLimit', 'unionOffset', 'unionOrders'])
                    ->cloneWithoutBindings(['union']);
            }

            return $total = (int) $base->getCountForPagination();
        };
    }
}
