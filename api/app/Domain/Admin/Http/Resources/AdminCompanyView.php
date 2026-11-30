<?php

namespace App\Domain\Admin\Http\Resources;

/** A company as the console sees it (P1-07, D3): about it, never into it. */
final readonly class AdminCompanyView
{
    /** @param  list<array{id: string, name: string, displayName: string, email: string}>  $owners */
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
        public string $status,
        public string $createdAt,
        public int $members,
        public array $owners,
    ) {}

    /** @param  array{id: string, name: string, slug: string, status: string, createdAt: string, members: int, owners: list<array{id: string, name: string, displayName: string, email: string}>}  $company */
    public static function of(array $company): self
    {
        return new self($company['id'], $company['name'], $company['slug'], $company['status'], $company['createdAt'], $company['members'], $company['owners']);
    }
}
