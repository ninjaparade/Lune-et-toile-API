<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of a user (no email) — used for friends and opponents.
 */
class PlayerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'username' => $this->username,
            'name' => $this->name,
            // Which game apps they have, so friends know who can play what.
            'apps' => $this->apps ?? [],
        ];
    }
}
