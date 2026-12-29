<?php

namespace HuseyinFiliz\Pickem\Search;

use Flarum\Search\SearchCriteria;
use Flarum\User\User;
use HuseyinFiliz\Pickem\Pick;
use Illuminate\Database\Eloquent\Builder;

class PickSearcher extends AbstractPickemSearcher
{
    public function getQuery(User $actor): Builder
    {
        return Pick::query();
    }

    protected function prepareQuery(SearchCriteria $criteria, Builder $query, int $offset, ?int $limit): Builder
    {
        if (! array_key_exists('user', $criteria->filters)) {
            $query->where('user_id', $criteria->actor->id);
        }

        return parent::prepareQuery($criteria, $query, $offset, $limit);
    }
}
