<?php

namespace App\Actions\LinkBio\Domains;

use App\Models\ProfileDomain;
use App\Support\ActivityLogger;

/**
 * Daily recheck of verified domains. A domain whose TXT record has been
 * missing for ALLOWED_FAILED_CHECKS checks in a row stops serving and must be
 * verified again, so a host that changed hands is not kept. A failed lookup
 * (timeout) does not count against the domain.
 */
class RecheckProfileDomains
{
    public function __construct(private VerifyProfileDomain $verify) {}

    /** @return array{checked: int, lapsed: int} */
    public function handle(): array
    {
        $checked = 0;
        $lapsed = 0;

        ProfileDomain::query()->whereNotNull('verified_hostname')->whereNull('suspended_at')
            ->with(['workspace', 'profile'])->orderBy('id')->each(function (ProfileDomain $domain) use (&$checked, &$lapsed) {
                $present = $this->verify->recordPresent($domain);
                $checked++;

                if ($present === null) {
                    return;
                }

                if ($present) {
                    $domain->forceFill(['last_checked_at' => now(), 'failed_checks' => 0])->save();

                    return;
                }

                $failures = $domain->failed_checks + 1;
                if ($failures < ProfileDomain::ALLOWED_FAILED_CHECKS) {
                    $domain->forceFill(['last_checked_at' => now(), 'failed_checks' => $failures])->save();

                    return;
                }

                $domain->forceFill([
                    'last_checked_at' => now(),
                    'failed_checks' => $failures,
                    'verified_hostname' => null,
                    'verified_at' => null,
                ])->save();
                ActivityLogger::record($domain->workspace, null, 'domain.lapsed', $domain->profile, ['name' => $domain->hostname]);
                $lapsed++;
            });

        return ['checked' => $checked, 'lapsed' => $lapsed];
    }
}
