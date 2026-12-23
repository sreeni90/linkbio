<?php

namespace App\Support\LinkBio\Dns;

/**
 * Reads TXT records. The only network lookup custom domains need; the server
 * never fetches a web page to verify a domain.
 */
interface DnsResolver
{
    /**
     * The TXT strings published at $name. Long records split into several
     * strings are joined. Returns null when the lookup itself failed (for
     * example a timeout), and an empty list when there are no TXT records.
     *
     * @return list<string>|null
     */
    public function txt(string $name): ?array;
}
