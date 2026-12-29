<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters events where the given team is either the home or away team.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class EventTeamFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'team';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $teamId = $this->asInt($value);

        $state->getQuery()->where(function ($query) use ($teamId, $negate): void {
            if ($negate) {
                $query->where('home_team_id', '!=', $teamId)
                    ->where('away_team_id', '!=', $teamId);

                return;
            }

            $query->where('home_team_id', $teamId)
                ->orWhere('away_team_id', $teamId);
        });
    }
}
