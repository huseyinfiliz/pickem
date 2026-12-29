<?php

namespace HuseyinFiliz\Pickem\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use HuseyinFiliz\Pickem\Api\Resource\Concerns\DeserializesPickemFields;
use HuseyinFiliz\Pickem\Season;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Str;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Season>
 */
class SeasonResource extends AbstractDatabaseResource
{
    use DeserializesPickemFields;

    public function __construct(
        protected Translator $translator
    ) {
    }

    public function type(): string
    {
        return 'pickem-seasons';
    }

    public function model(): string
    {
        return Season::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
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
            Schema\Str::make('slug')
                ->nullable()
                ->maxLength(100)
                ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                ->unique('pickem_seasons', 'slug', true)
                ->validationMessages([
                    'slug.unique' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.slug_unique')
                ])
                ->writable()
                ->deserialize(self::deserializeNullableString(...)),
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
            Schema\Relationship\ToMany::make('weeks')
                ->type('pickem-weeks')
                ->includable()
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('startDate')->column('start_date')
        ];
    }

    public function creating(object $model, OriginalContext $context): ?object
    {
        if (empty($model->slug)) {
            $model->slug = Str::slug((string) $model->name);
        }

        if ('' === $model->slug || Season::where('slug', $model->slug)->exists()) {
            throw new ValidationException(['slug' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.slug_unique')]);
        }

        return $model;
    }

    public function updating(object $model, OriginalContext $context): ?object
    {
        if (empty($model->slug)) {
            throw new ValidationException(['slug' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.slug_unique')]);
        }

        return $model;
    }

    public function saving(object $model, OriginalContext $context): ?object
    {
        if ($model->start_date && $model->end_date && $model->end_date->lt($model->start_date)) {
            throw new ValidationException(['endDate' => 'The end date must be a date after or equal to start date.']);
        }

        return $model;
    }

    public function deleting(object $model, OriginalContext $context): void
    {
        if ($model->weeks()->exists()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.in_use')]);
        }
    }
}
