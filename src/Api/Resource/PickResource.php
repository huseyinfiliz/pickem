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
use HuseyinFiliz\Pickem\Job\RecalculateUserScoreJob;
use HuseyinFiliz\Pickem\Pick;
use Illuminate\Contracts\Bus\Dispatcher as BusDispatcher;
use Illuminate\Contracts\Translation\Translator;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Pick>
 */
class PickResource extends AbstractDatabaseResource
{
    use DeserializesPickemFields;

    public function __construct(
        protected Translator $translator,
        protected BusDispatcher $bus
    ) {
    }

    public function type(): string
    {
        return 'pickem-picks';
    }

    public function model(): string
    {
        return Pick::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['event', 'event.homeTeam', 'event.awayTeam', 'event.week', 'user'])
                ->defaultSort('-createdAt')
                ->paginate(defaultLimit: 20, maxLimit: 100)
                ->meta([
                    Schema\Integer::make('total')
                        ->get(fn (Context $context): int => $context->getSearchResults()?->getTotalResults() ?? 0)
                ])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.makePicks')),
            Endpoint\Create::make()
                ->defaultInclude(['event', 'event.homeTeam', 'event.awayTeam', 'event.week', 'user'])
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.makePicks')),
            Endpoint\Update::make()
                ->authenticated()
                ->defaultInclude(['event', 'event.homeTeam', 'event.awayTeam', 'event.week', 'user']),
            Endpoint\Delete::make()
                ->authenticated()
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('userId'),
            Schema\Integer::make('eventId')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Str::make('selectedOutcome')
                ->requiredOnCreate()
                ->writable(),
            Schema\Boolean::make('isCorrect')
                ->nullable(),
            Schema\DateTime::make('createdAt'),
            Schema\DateTime::make('updatedAt'),
            Schema\Relationship\ToOne::make('user')
                ->type('users')
                ->includable(),
            Schema\Relationship\ToOne::make('event')
                ->type('pickem-events')
                ->includable()
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('createdAt')->column('created_at'),
            SortColumn::make('updatedAt')->column('updated_at')
        ];
    }

    public function create(object $model, OriginalContext $context): object
    {
        $actor = $context->getActor();
        $eventId = $model->event_id;
        $selectedOutcome = (string) $model->selected_outcome;

        if (! $eventId || '' === $selectedOutcome) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        $event = Event::with(['homeTeam', 'awayTeam', 'week'])->findOrFail($eventId);
        $this->assertValidOutcomeForEvent($event, $selectedOutcome);

        $pick = Pick::firstOrNew([
            'user_id' => $actor->id,
            'event_id' => $event->id
        ]);

        $isUpdate = $pick->exists;
        $recalculateScore = false;

        $pick->selected_outcome = $selectedOutcome;

        if ($isUpdate && $pick->isDirty('selected_outcome')) {
            $pick->is_correct = null;

            if ($event->isFinished() || $event->isClosed()) {
                $recalculateScore = true;
            }
        }

        $pick->save();

        if ($recalculateScore) {
            $this->bus->dispatch(new RecalculateUserScoreJob($actor->id));
        }

        $pick->setRelation('event', $event);
        $pick->setRelation('user', $actor);

        return $pick;
    }

    public function updating(object $model, OriginalContext $context): ?object
    {
        $model->loadMissing('event');
        $event = $model->event;

        // Check cutoff before policy so clients receive the localized validation error.
        if (! $event || ! $event->canPick()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        $context->getActor()->assertCan('edit', $model);

        if ($model->isDirty('selected_outcome')) {
            $this->assertValidOutcomeForEvent($event, (string) $model->selected_outcome);
            $model->is_correct = null;
        }

        return $model;
    }

    public function updated(object $model, OriginalContext $context): ?object
    {
        if ($model->wasChanged('selected_outcome') && $model->event && $model->event->isFinished()) {
            $this->bus->dispatch(new RecalculateUserScoreJob($model->user_id));
        }

        return $model;
    }

    public function delete(object $model, OriginalContext $context): void
    {
        $model->loadMissing('event');

        // Check cutoff before policy so clients receive the localized validation error.
        if (! $model->event || ! $model->event->canPick()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        $context->getActor()->assertCan('delete', $model);

        $userId = $model->user_id;
        $model->delete();

        $this->bus->dispatch(new RecalculateUserScoreJob($userId));
    }

    protected function assertValidOutcomeForEvent(Event $event, string $selectedOutcome): void
    {
        if (! $event->canPick()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        $validOutcomes = [Event::RESULT_HOME, Event::RESULT_AWAY, Event::RESULT_DRAW];
        if (! in_array($selectedOutcome, $validOutcomes, true)) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }

        if (Event::RESULT_DRAW === $selectedOutcome && ! $event->allow_draw) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.invalid_outcome')]);
        }
    }
}
