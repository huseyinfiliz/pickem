<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;

/**
 * Filters events by week_id, supporting comma-separated IDs and the literal "null".
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class EventWeekFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'week';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $parts = $this->parseParts($value);
        $hasNull = in_array('null', $parts, true);
        $ids = array_values(array_filter(
            $parts,
            fn (string $part): bool => 'null' !== $part && '' !== $part && ctype_digit($part)
        ));
        $ids = array_map('intval', $ids);

        $state->getQuery()->where(function ($query) use ($ids, $hasNull, $negate): void {
            if ($negate) {
                if (! empty($ids)) {
                    $query->whereNotIn('week_id', $ids);
                }
                if ($hasNull) {
                    $query->whereNotNull('week_id');
                } elseif (empty($ids)) {
                    $query->whereRaw('1 = 1');
                }

                return;
            }

            if (! empty($ids)) {
                $query->whereIn('week_id', $ids);
            } elseif (! $hasNull) {
                $query->whereRaw('1 = 0');
            }

            if ($hasNull) {
                $query->orWhereNull('week_id');
            }
        });
    }

    /**
     * @return string[]
     */
    private function parseParts(string|array $value): array
    {
        $raw = is_array($value) ? $value : explode(',', $value);

        return array_values(array_filter(
            array_map(fn ($item): string => trim((string) $item), $raw),
            fn (string $item): bool => '' !== $item
        ));
    }
}
