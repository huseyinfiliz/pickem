<?php

namespace HuseyinFiliz\Pickem\Api\Resource;

use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Foundation\ValidationException;
use HuseyinFiliz\Pickem\Api\Resource\Concerns\DeserializesPickemFields;
use HuseyinFiliz\Pickem\Team;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Str;
use Tobyz\JsonApiServer\Context as OriginalContext;

/**
 * @extends AbstractDatabaseResource<Team>
 */
class TeamResource extends AbstractDatabaseResource
{
    use DeserializesPickemFields;

    public function __construct(
        protected Translator $translator
    ) {
    }

    public function type(): string
    {
        return 'pickem-teams';
    }

    public function model(): string
    {
        return Team::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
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
                ->unique('pickem_teams', 'slug', true)
                ->validationMessages([
                    'slug.unique' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.slug_unique')
                ])
                ->writable()
                ->deserialize(self::deserializeNullableString(...)),
            Schema\Str::make('logoPath')
                ->nullable()
                ->maxLength(255)
                ->rule('url')
                ->writable()
                ->deserialize(self::deserializeNullableString(...)),
            Schema\Str::make('logoUrl')
                ->nullable(),
            Schema\DateTime::make('createdAt'),
            Schema\DateTime::make('updatedAt')
        ];
    }

    public function creating(object $model, OriginalContext $context): ?object
    {
        if (empty($model->slug)) {
            $model->slug = Str::slug((string) $model->name);
        }

        if ('' === $model->slug || Team::where('slug', $model->slug)->exists()) {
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

    public function deleting(object $model, OriginalContext $context): void
    {
        if ($model->homeEvents()->exists() || $model->awayEvents()->exists()) {
            throw new ValidationException(['message' => $this->translator->trans('huseyinfiliz-pickem.lib.messages.in_use')]);
        }
    }
}
