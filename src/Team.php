<?php

namespace HuseyinFiliz\Pickem;

use Flarum\Database\AbstractModel;
use Flarum\Database\ScopeVisibilityTrait;
use Flarum\Http\UrlGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $logo_path
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 *
 * @property string|null $logo_url
 */
class Team extends AbstractModel
{
    use HasFactory;
    use ScopeVisibilityTrait;

    public $timestamps = true;

    protected $table = 'pickem_teams';

    protected $fillable = ['name', 'slug', 'logo_path'];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get home events for this team.
     */
    public function homeEvents()
    {
        return $this->hasMany(Event::class, 'home_team_id');
    }

    /**
     * Get away events for this team.
     */
    public function awayEvents()
    {
        return $this->hasMany(Event::class, 'away_team_id');
    }

    /**
     * Resolve the logo URL whether logo_path is absolute or relative.
     */
    public function getLogoUrlAttribute(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        if (Str::startsWith($this->logo_path, ['http://', 'https://'])) {
            return $this->logo_path;
        }

        $baseUrl = resolve(UrlGenerator::class)->to('forum')->base();

        return rtrim($baseUrl, '/').'/'.ltrim($this->logo_path, '/');
    }
}
