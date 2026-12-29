<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters picks by event_id, supporting comma-separated event IDs.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class PickEventFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'event';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $raw = is_array($value) ? $value : explode(',', $value);
        $ids = array_values(array_filter(
            array_map(fn ($item): string => trim((string) $item), $raw),
            fn (string $item): bool => '' !== $item && ctype_digit($item)
        ));
        $ids = array_map('intval', $ids);

        if (empty($ids)) {
            $state->getQuery()->whereRaw($negate ? '1 = 1' : '1 = 0');

            return;
        }

        if ($negate) {
            $state->getQuery()->whereNotIn('event_id', $ids);

            return;
        }

        $state->getQuery()->whereIn('event_id', $ids);
    }
}
