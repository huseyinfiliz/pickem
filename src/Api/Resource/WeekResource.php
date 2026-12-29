<?php

namespace HuseyinFiliz\Pickem\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use HuseyinFiliz\Pickem\Api\Resource\Concerns\DeserializesPickemFields;
use HuseyinFiliz\Pickem\Week;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Validation\Rule;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Week>
 */
class WeekResource extends AbstractDatabaseResource
{
    use DeserializesPickemFields;

    public function __construct(
        protected Translator $translator
    ) {
    }

    public function type(): string
    {
        return 'pickem-weeks';
    }

    public function model(): string
    {
        return Week::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->defaultInclude(['season'])
                ->defaultSort('-startDate')
                ->paginate(defaultLimit: 500, maxLimit: 500)
                ->before(fn (Context $context) => self::assertCanViewOrManage($context)),
            Endpoint\Create::make()
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage')),
            Endpoint\Update::make()
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage')),
            Endpoint\Delete::make()
                ->before(fn (Context $context) => $context->getActor()->assertCan('pickem.manage'))
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('name')
                ->requiredOnCreate()
                ->maxLength(100)
                ->writable(),
            Schema\Integer::make('seasonId')
                ->nullable()
                ->rule(Rule::exists('pickem_seasons', 'id'))
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\Integer::make('weekNumber')
                ->nullable()
                ->writable()
                ->deserialize(self::deserializeNullableInt(...)),
            Schema\DateTime::make('startDate')
                ->nullable()
                ->writable()
                ->deserialize(self::deserializeDate(...)),
            Schema\DateTime::make('endDate')
                ->nullable()
                ->writable()
                ->deserialize(self::deserializeDate(...)),
            Schema\DateTime::make('createdAt'),
            Schema\DateTime::make('updatedAt'),
            Schema\Relationship\ToOne::make('season')
                ->type('pickem-seasons')
                ->includable(),
            Schema\Relationship\ToMany::make('events')
                ->type('pickem-events')
                ->includable()
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('startDate')->column('start_date')
        ];
    }

    public function deleting(object $model, OriginalContext $context): void
    {
        if ($model->events()->exists()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.in_use')]);
        }
    }
}
