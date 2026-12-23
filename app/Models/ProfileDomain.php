<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A custom domain such as links.example.com that shows one profile's
 * published page at its root. A manager proves the workspace controls the
 * host with a DNS TXT record before the host serves anything. Operators can
 * suspend a domain; a suspended host answers 410 until it is restored.
 */
class ProfileDomain extends Model
{
    /** The record name is this prefix, a dot and the hostname. */
    public const RECORD_PREFIX = '_linkbio-challenge';

    public const RECORD_VALUE_PREFIX = 'linkbio-verification=';

    /** Daily rechecks that may fail in a row before the domain stops serving. */
    public const ALLOWED_FAILED_CHECKS = 3;

    protected $guarded = ['id'];

    protected $hidden = ['verification_token'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'suspended_at' => 'datetime',
            'failed_checks' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->verified_hostname !== null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Verified and not suspended: the host shows the profile. */
    public function isActive(): bool
    {
        return $this->isVerified() && ! $this->isSuspended();
    }

    public function recordName(): string
    {
        return self::RECORD_PREFIX.'.'.$this->hostname;
    }

    public function recordValue(): string
    {
        return self::RECORD_VALUE_PREFIX.$this->verification_token;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isSuspended() => 'Suspended',
            $this->isVerified() => 'Verified',
            default => 'Waiting for DNS',
        };
    }

    /** The page address on this domain. The scheme follows APP_URL (https unless the site itself runs on http). */
    public function url(): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'http' ? 'http' : 'https';

        return $scheme.'://'.$this->hostname.'/';
    }

    /** The verified domain row (suspended or not) that a request host belongs to. */
    public static function forHost(string $host): ?self
    {
        return self::query()->where('verified_hostname', strtolower(rtrim($host, '.')))->first();
    }
}
