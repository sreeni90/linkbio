<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aggregate event counts per day. No visitor data is stored. */
class DailyMetric extends Model
{
    public const VIEW = 'view';

    public const CLICK = 'click';

    public const VIEW_KEY = '_';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day_utc' => 'date', 'count' => 'integer'];
    }
}
