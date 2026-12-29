<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters weeks by season_id.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class WeekSeasonFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'season';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $state->getQuery()->where('season_id', $negate ? '!=' : '=', $this->asInt($value));
    }
}
