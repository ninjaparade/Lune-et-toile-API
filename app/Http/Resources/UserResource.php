<?php

namespace App\Http\Resources;

use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'record' => $this->record(type: Game::typeFrom($request)),
            'preferences' => $this->gamePreferences(),
            'ad_free' => $this->ad_free,
            'chat_enabled' => $this->chat_enabled,
            'is_demo' => $this->is_demo,
            'show_ads' => $this->showsAds(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
