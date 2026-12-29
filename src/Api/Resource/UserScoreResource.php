<?php

namespace HuseyinFiliz\Pickem\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Http\RequestUtil;
use HuseyinFiliz\Pickem\UserScore;
use Illuminate\Support\Arr;

/**
 * @extends AbstractDatabaseResource<UserScore>
 */
class UserScoreResource extends AbstractDatabaseResource
{
    public function type(): string
    {
        return 'pickem-user-scores';
    }

    public function model(): string
    {
        return UserScore::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['user'])
                ->paginate(defaultLimit: 20, maxLimit: 100)
                ->meta([
                    Schema\Integer::make('total')
                        ->get(fn (Context $context): int => $context->getSearchResults()?->getTotalResults() ?? 0)
                ])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.view'))
                ->after(function (Context $context, iterable $models): iterable {
                    if (Arr::get($context->request->getQueryParams(), 'filter.user')) {
                        return $models;
                    }

                    $limit = max(1, min(100, (int) Arr::get($context->request->getQueryParams(), 'page.limit', 20)));
                    $offset = RequestUtil::extractOffset($context->request, $limit);

                    $rank = $offset + 1;
                    foreach ($models as $score) {
                        $score->calculatedRank = $rank++;
                    }

                    return $models;
                })
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('userId'),
            Schema\Integer::make('seasonId')->nullable(),
            Schema\Integer::make('totalPoints'),
            Schema\Integer::make('totalPicks'),
            Schema\Integer::make('correctPicks'),
            Schema\Number::make('accuracy')->get(fn (UserScore $score): float => $score->getAccuracyPercentage()),
            Schema\Integer::make('rank')->get(fn (UserScore $score): int => $score->calculatedRank ?? $score->calculateRank()),
            Schema\DateTime::make('createdAt')->nullable(),
            Schema\DateTime::make('updatedAt')->nullable(),
            Schema\Relationship\ToOne::make('user')->type('users')->includable(),
            Schema\Relationship\ToOne::make('season')->type('pickem-seasons')->includable()
        ];
    }
}
