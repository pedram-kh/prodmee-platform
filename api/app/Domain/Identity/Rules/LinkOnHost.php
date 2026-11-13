<?php

namespace App\Domain\Identity\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A profile link must be https, and a known network's link must be on that network's own host or a
 * subdomain of it (P10 = A). `website` takes any https host.
 */
final readonly class LinkOnHost implements ValidationRule
{
    public function __construct(private ?string $host) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $parts = is_string($value) ? parse_url($value) : false;
        $scheme = is_array($parts) ? ($parts['scheme'] ?? null) : null;
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        $onHost = $this->host === null || $host === $this->host || str_ends_with($host, '.'.$this->host);
        if ($scheme !== 'https' || $host === '' || ! $onHost) {
            $fail('validation.link_host')->translate(['host' => $this->host ?? 'https']);
        }
    }
}
