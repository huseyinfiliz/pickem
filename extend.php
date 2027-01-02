<?php

namespace HuseyinFiliz\Pickem;

use Flarum\Api\Context;
use Flarum\Api\JsonApi;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Schema;
use Flarum\Extend;
use Flarum\Search\Database\DatabaseSearchDriver;
use Flarum\User\User;
use HuseyinFiliz\Pickem\Access\EventPolicy;
use HuseyinFiliz\Pickem\Access\PickPolicy;
use HuseyinFiliz\Pickem\Api\Controller;
use HuseyinFiliz\Pickem\Api\Resource;
use HuseyinFiliz\Pickem\Event\EventResultSaved;
use HuseyinFiliz\Pickem\Search\Filter;

return [
    // Frontend Assets
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/resources/less/forum.less')
        ->route('/pickem', 'pickem'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/resources/less/admin.less'),

    // Localization
    new Extend\Locales(__DIR__.'/resources/locale'),

    // API Routes (CRUD and /pickem-events/{id}/result are registered by Extend\ApiResource)
    (new Extend\Routes('api'))
        // Legacy public filter routes proxied to native resource index endpoints
        ->get(
            '/pickem-public-seasons',
            'pickem.public.seasons.index',
            fn (JsonApi $api): Controller\ResourceIndexProxyController => new Controller\ResourceIndexProxyController($api, Resource\SeasonResource::class)
        )
        ->get(
            '/pickem-public-teams',
            'pickem.public.teams.index',
            fn (JsonApi $api): Controller\ResourceIndexProxyController => new Controller\ResourceIndexProxyController($api, Resource\TeamResource::class)
        )
        ->get(
            '/pickem-public-weeks',
            'pickem.public.weeks.index',
            fn (JsonApi $api): Controller\ResourceIndexProxyController => new Controller\ResourceIndexProxyController($api, Resource\WeekResource::class)
        )
        // Admin Tools
        ->post('/pickem/recalculate-all-scores', 'pickem.recalculate_scores', Controller\RecalculateAllScoresController::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(fn () => [
            Schema\Boolean::make('pickem.canManage')->get(fn ($forum, Context $context) => $context->getActor()->can('pickem.manage')),
            Schema\Boolean::make('pickem.canView')->get(fn ($forum, Context $context) => $context->getActor()->can('pickem.view')),
            Schema\Boolean::make('pickem.makePicks')->get(fn ($forum, Context $context) => $context->getActor()->can('pickem.makePicks'))
        ]),

    (new Extend\Settings())
        ->default('huseyinfiliz-pickem.reverse_display', false)
        ->serializeToForum('pickem.reverseDisplay', 'huseyinfiliz-pickem.reverse_display', 'boolval'),

    // Policies
    (new Extend\Policy())
        ->modelPolicy(Event::class, EventPolicy::class)
        ->modelPolicy(Pick::class, PickPolicy::class),

    // User Model Relationships
    (new Extend\Model(User::class))
        ->relationship('pickemPicks', function ($model) {
            return $model->hasMany(Pick::class, 'user_id');
        })
        ->relationship('pickemScores', function ($model) {
            return $model->hasMany(UserScore::class, 'user_id');
        }),

    // Event Listeners
    (new Extend\Event())
        ->listen(EventResultSaved::class, Listener\UpdateUserScoresListener::class),

    // Notifications
    (new Extend\Notification())
        ->type(Notification\EventResultBlueprint::class, ['alert']),

    // JSON:API Resources
    new Extend\ApiResource(Resource\EventResource::class),
    new Extend\ApiResource(Resource\PickResource::class),
    new Extend\ApiResource(Resource\SeasonResource::class),
    new Extend\ApiResource(Resource\TeamResource::class),
    new Extend\ApiResource(Resource\UserScoreResource::class),
    new Extend\ApiResource(Resource\WeekResource::class),

    // Database Searchers and Filters
    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(Event::class, Search\EventSearcher::class)
        ->addFilter(Search\EventSearcher::class, Filter\EventWeekFilter::class)
        ->addFilter(Search\EventSearcher::class, Filter\EventStatusFilter::class)
        ->addFilter(Search\EventSearcher::class, Filter\EventTeamFilter::class)
        ->addSearcher(Pick::class, Search\PickSearcher::class)
        ->addFilter(Search\PickSearcher::class, Filter\PickUserFilter::class)
        ->addFilter(Search\PickSearcher::class, Filter\PickEventFilter::class)
        ->addSearcher(Week::class, Search\WeekSearcher::class)
        ->addFilter(Search\WeekSearcher::class, Filter\WeekSeasonFilter::class)
        ->addSearcher(UserScore::class, Search\UserScoreSearcher::class)
        ->addFilter(Search\UserScoreSearcher::class, Filter\UserScoreUserFilter::class)
];
