<?php

namespace HuseyinFiliz\Pickem\Search;

use Flarum\User\User;
use HuseyinFiliz\Pickem\Week;
use Illuminate\Database\Eloquent\Builder;

class WeekSearcher extends AbstractPickemSearcher
{
    public function getQuery(User $actor): Builder
    {
        return Week::query();
    }
}
