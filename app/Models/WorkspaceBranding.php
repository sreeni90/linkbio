<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agency branding for a workspace: the agency's name, website, logo and
 * accent colour. Members see it in the app; published pages can show a
 * "Page by" credit. Only the branding action writes these fields.
 */
#[Hidden(['logo_path'])]
class WorkspaceBranding extends Model
{
    protected $guarded = ['id'];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** A short, stable fingerprint of the logo file, used in its public address. */
    public function logoHash(): ?string
    {
        return $this->logo_path ? substr(sha1($this->logo_path), 0, 12) : null;
    }
}
