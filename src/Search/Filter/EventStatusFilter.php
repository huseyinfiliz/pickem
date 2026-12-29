<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters events by status (scheduled, closed, finished).
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class EventStatusFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'status';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $state->getQuery()->where('status', $negate ? '!=' : '=', $this->asString($value));
    }
}
