<?php

namespace Tests\Unit;

use App\Support\LinkBio\Hostname;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HostnameTest extends TestCase
{
    public function test_pasted_addresses_are_reduced_to_a_lower_case_host(): void
    {
        $this->assertSame('links.example.com', Hostname::normalize(' https://Links.Example.COM/ '));
        $this->assertSame('links.example.com', Hostname::normalize('links.example.com.'));
        $this->assertSame('bio.xn--mnchen-3ya.de', Hostname::normalize('bio.xn--mnchen-3ya.de'));
    }

    public function test_unicode_names_become_punycode_when_intl_is_available(): void
    {
        if (! function_exists('idn_to_ascii')) {
            $this->assertNull(Hostname::normalize('bio.münchen.de', $problem));
            $this->assertStringContainsString('xn--', $problem);

            return;
        }
        $this->assertSame('bio.xn--mnchen-3ya.de', Hostname::normalize('bio.münchen.de'));
    }

    #[DataProvider('bad')]
    public function test_bad_values_are_refused_with_a_reason(string $value): void
    {
        $this->assertNull(Hostname::normalize($value, $problem));
        $this->assertNotEmpty($problem);
    }

    public static function bad(): array
    {
        return [
            'empty' => [''],
            'single label' => ['localhost'],
            'path' => ['links.example.com/me'],
            'port' => ['links.example.com:8443'],
            'user' => ['me@links.example.com'],
            'ipv4' => ['10.0.0.1'],
            'ipv6' => ['[::1]'],
            'underscore' => ['my_links.example.com'],
            'leading hyphen' => ['-links.example.com'],
            'numeric tld' => ['links.example.123'],
            'too long' => [str_repeat('a', 60).'.'.str_repeat('b', 60).'.'.str_repeat('c', 60).'.example.com'],
            'space' => ['links example.com'],
        ];
    }

    public function test_the_sites_own_host_is_refused(): void
    {
        config(['app.url' => 'https://bio.example.org']);

        $this->assertNull(Hostname::normalize('bio.example.org', $problem));
        $this->assertSame('links.example.org', Hostname::normalize('links.example.org'));
    }
}
