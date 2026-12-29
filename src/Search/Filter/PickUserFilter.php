<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters picks by user_id, restricting non-managers to their own picks.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class PickUserFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'user';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $actor = $state->getActor();
        $requestedId = $this->asInt($value);

        if ($actor->hasPermission('pickem.manage') || $actor->id === $requestedId) {
            $state->getQuery()->where('user_id', $negate ? '!=' : '=', $requestedId);

            return;
        }

        $state->getQuery()->where('user_id', $actor->id);
    }
}
