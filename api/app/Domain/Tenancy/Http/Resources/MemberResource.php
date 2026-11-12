<?php

namespace App\Domain\Tenancy\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A member of the current company. `id` is the membership id.
 *
 * @property-read MemberView $resource
 */
final class MemberResource extends JsonResource
{
    /** @return array{id: string, user: array{id: string, name: string, email: string}, role: string, status: string, jobTitle: string|null} */
    public function toArray(Request $request): array
    {
        $view = $this->resource;
        $membership = $view->membership;

        return [
            'id' => $membership->id,
            'user' => [
                'id' => $membership->user_id,
                'name' => $view->account->name ?? '',
                'email' => $view->account->email ?? '',
            ],
            'role' => $membership->role->value,
            'status' => $membership->status->value,
            'jobTitle' => $membership->job_title,
        ];
    }
}
