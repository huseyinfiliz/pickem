<?php

namespace HuseyinFiliz\Pickem\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use HuseyinFiliz\Pickem\Api\Resource\Concerns\DeserializesPickemFields;
use HuseyinFiliz\Pickem\Event;
use HuseyinFiliz\Pickem\Event\EventResultSaved;
use HuseyinFiliz\Pickem\Job\RecalculateUserScoreJob;
use HuseyinFiliz\Pickem\Pick;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Event>
 */
class EventResource extends AbstractDatabaseResource
{
    use DeserializesPickemFields;

    public function __construct(
        protected Translator $translator,
        protected BusDispatcher $bus
    ) {
    }

    public function type(): string
    {
        return 'pickem-events';
    }

    public function model(): string
    {
        return Event::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['homeTeam', 'awayTeam', 'week'])
                ->defaultSort('-matchDate')
                ->paginate(defaultLimit: 20, maxLimit: 100)
                ->meta([
                    Schema\Integer::make('total')
                        ->get(fn (Context $context): int => $context->getSearchResults()?->getTotalResults() ?? 0)
                ])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.view')),
            Endpoint\Create::make()
                ->defaultInclude(['homeTeam', 'awayTeam', 'week'])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage')),
            Endpoint\Update::make()
                ->defaultInclude(['homeTeam', 'awayTeam', 'week'])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage')),
            Endpoint\Delete::make()
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage')),
            Endpoint\Endpoint::make('enterResult')
                ->route('POST', '/{id}/result')
                ->defaultInclude(['homeTeam', 'awayTeam', 'week'])
                ->action(function (Context $context): Event {
                    $context->getActor()->assertCan('pickem.manage');

                    return $this->enterResult($context);
                })
                ->beforeSerialization(function (Context $context, Event $model): void {
                    $model->load(['homeTeam', 'awayTeam', 'week']);
                })
        ];
    }

    public function fields(): array
    {
        $invalidOutcome = $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome');

        return [
            Schema\Integer::make('weekId')
                ->nullable()
                ->rule(Rule::exists('pickem_weeks', 'id'))
                ->validationMessages([
                    'weekId.exists' => $invalidOutcome
                ])
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Integer::make('homeTeamId')
                ->requiredOnCreate()
                ->rule(Rule::exists('pickem_teams', 'id'))
                ->validationMessages([
                    'homeTeamId.exists' => $invalidOutcome
                ])
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Integer::make('awayTeamId')
                ->requiredOnCreate()
                ->rule(Rule::exists('pickem_teams', 'id'))
                ->validationMessages([
                    'awayTeamId.exists' => $invalidOutcome
                ])
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\DateTime::make('matchDate')
                ->requiredOnCreate()
                ->writable()
                ->deserialize(self::deserializeDate(...)),
            Schema\DateTime::make('cutoffDate')
                ->requiredOnCreate()
                ->writable()
                ->deserialize(self::deserializeDate(...)),
            Schema\Boolean::make('allowDraw')
                ->default(fn (): bool => false)
                ->writable(),
            Schema\Str::make('status')
                ->default(fn (): string => Event::STATUS_SCHEDULED)
                ->in([Event::STATUS_SCHEDULED, Event::STATUS_CLOSED, Event::STATUS_FINISHED])
                ->writable(),
            Schema\Integer::make('homeScore')
                ->nullable()
                ->min(0)
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Integer::make('awayScore')
                ->nullable()
                ->min(0)
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Str::make('result')
                ->nullable(),
            Schema\Boolean::make('canPick')
                ->get(fn (Event $event): bool => $event->canPick()),
            Schema\DateTime::make('createdAt'),
            Schema\DateTime::make('updatedAt'),
            Schema\Relationship\ToOne::make('week')
                ->type('pickem-weeks')
                ->includable(),
            Schema\Relationship\ToOne::make('homeTeam')
                ->type('pickem-teams')
                ->includable(),
            Schema\Relationship\ToOne::make('awayTeam')
                ->type('pickem-teams')
                ->includable()
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('matchDate')->column('match_date')
        ];
    }

    public function saving(object $model, OriginalContext $context): ?object
    {
        if ((int) $model->home_team_id === (int) $model->away_team_id) {
            throw new ValidationException(['homeTeamId' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.same_team')]);
        }

        if ($model->cutoff_date && $model->match_date && ! $model->cutoff_date->lt($model->match_date)) {
            throw new ValidationException(['cutoffDate' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        if ((null === $model->home_score) !== (null === $model->away_score)) {
            throw new ValidationException(['scores' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.scores_required')]);
        }

        return $model;
    }

    public function updated(object $model, OriginalContext $context): ?object
    {
        if ($model->isFinished()
            && null !== $model->result
            && $model->wasChanged(['result', 'home_score', 'away_score', 'status'])) {
            $this->events->dispatch(new EventResultSaved($model, $context->getActor()));
        }

        return $model;
    }

    public function delete(object $model, OriginalContext $context): void
    {
        $affectedUserIds = Pick::where('event_id', $model->id)
            ->distinct()
            ->pluck('user_id')
            ->all();

        $model->getConnection()->transaction(function () use ($model): void {
            $model->picks()->delete();
            $model->delete();
        });

        foreach ($affectedUserIds as $userId) {
            $this->bus->dispatch(new RecalculateUserScoreJob((int) $userId));
        }
    }

    protected function enterResult(Context $context): Event
    {
        /** @var Event $event */
        $event = $context->model;
        $attributes = Arr::get($context->body(), 'data.attributes', []);

        $homeScore = Arr::get($attributes, 'homeScore');
        $awayScore = Arr::get($attributes, 'awayScore');

        if (null === $homeScore || '' === $homeScore || null === $awayScore || '' === $awayScore
            || ! is_numeric($homeScore) || ! is_numeric($awayScore)
            || (int) $homeScore < 0 || (int) $awayScore < 0) {
            throw new ValidationException(['scores' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.scores_required')]);
        }

        $event->home_score = (int) $homeScore;
        $event->away_score = (int) $awayScore;

        if (Event::STATUS_FINISHED !== $event->status) {
            $event->status = Event::STATUS_FINISHED;
        }

        $event->save();

        if ($event->isFinished()
            && null !== $event->result
            && $event->wasChanged(['result', 'home_score', 'away_score', 'status'])) {
            $this->events->dispatch(new EventResultSaved($event, $context->getActor()));
        }

        return $event;
    }
}
