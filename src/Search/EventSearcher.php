<?php

namespace HuseyinFiliz\Pickem\Search;

use Flarum\User\User;
use HuseyinFiliz\Pickem\Event;
use Illuminate\Database\Eloquent\Builder;

class EventSearcher extends AbstractPickemSearcher
{
    public function getQuery(User $actor): Builder
    {
        return Event::query();
    }
}
