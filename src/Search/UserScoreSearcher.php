<?php

namespace HuseyinFiliz\Pickem\Search;

use Flarum\User\User;
use HuseyinFiliz\Pickem\UserScore;
use Illuminate\Database\Eloquent\Builder;

class UserScoreSearcher extends AbstractPickemSearcher
{
    public function getQuery(User $actor): Builder
    {
        return UserScore::query()
            ->whereNull('season_id')
            ->orderBy('total_points', 'desc')
            ->orderBy('correct_picks', 'desc');
    }
}
