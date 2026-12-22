<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A creator page. Visitors only ever see the published snapshot; the row and
 * its links are the private draft.
 */
#[Hidden(['avatar_path'])]
class Profile extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    // Only the actions write these fields, after validation.
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'colors_json' => 'array',
            'draft_revision' => 'integer',
            'published_revision' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(Link::class)->orderBy('position')->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ProfileVersion::class);
    }

    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(ProfileVersion::class, 'published_version_id');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(DailyMetric::class);
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED && $this->published_version_id !== null;
    }

    /** True when the draft differs from what visitors see. */
    public function hasUnpublishedChanges(): bool
    {
        return ! $this->isPublished() || $this->published_revision !== $this->draft_revision;
    }

    /** The four colours in use: the preset, overridden by the creator's checked choices. */
    public function colors(): array
    {
        $theme = config('linkbio.themes.'.$this->theme_key) ?? config('linkbio.themes.paper');
        $base = array_intersect_key($theme, array_flip(['background', 'text', 'button', 'button_text']));

        return array_merge($base, array_intersect_key($this->colors_json ?? [], $base));
    }

    public function publicUrl(): string
    {
        return route('public.profile', $this->handle);
    }
}
