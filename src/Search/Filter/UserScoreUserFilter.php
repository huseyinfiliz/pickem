<?php

namespace HuseyinFiliz\Pickem\Search\Filter;

use Flarum\Search\Database\DatabaseSearchState;
use Flarum\Search\Filter\FilterInterface;
use Flarum\Search\SearchState;
use Flarum\Search\ValidateFilterTrait;
use HuseyinFiliz\Pickem\UserScore;

/**
 * Filters leaderboard scores by user_id.
 *
 * @implements FilterInterface<DatabaseSearchState>
 */
class UserScoreUserFilter implements FilterInterface
{
    use ValidateFilterTrait;

    public function getFilterKey(): string
    {
        return 'user';
    }

    public function filter(SearchState $state, string|array $value, bool $negate): void
    {
        $query = $state->getQuery();
        $query->where('user_id', $negate ? '!=' : '=', $this->asInt($value));

        // Compare against the full leaderboard before restricting the results to one user.
        if (! $negate) {
            $query->addSelect(['global_rank' => UserScore::query()
                ->from('pickem_user_scores as other')
                ->selectRaw('COUNT(*) + 1')
                ->whereNull('other.season_id')
                ->where(function ($ahead) {
                    $ahead->whereColumn('other.total_points', '>', 'pickem_user_scores.total_points')
                        ->orWhere(function ($tied) {
                            $tied->whereColumn('other.total_points', 'pickem_user_scores.total_points')
                                ->whereColumn('other.correct_picks', '>', 'pickem_user_scores.correct_picks');
                        });
                })]);
        }
    }
}
