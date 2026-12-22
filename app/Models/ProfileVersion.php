<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** An immutable published snapshot. */
class ProfileVersion extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Published versions are immutable.'));
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function snapshot(): array
    {
        return json_decode($this->snapshot_json, true, 16, JSON_THROW_ON_ERROR);
    }

    /** The visible link with this key, or null. */
    public function linkFor(string $key): ?array
    {
        foreach ($this->snapshot()['links'] ?? [] as $link) {
            if (hash_equals($link['key'], $key)) {
                return $link;
            }
        }

        return null;
    }
}
