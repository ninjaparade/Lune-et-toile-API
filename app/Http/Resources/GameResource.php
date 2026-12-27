<?php

namespace App\Http\Resources;

use App\Support\Cribbage\Cribbage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameResource extends JsonResource
{
    /** Broadcasts go to both players, so they never carry anyone's cards. */
    public bool $withoutHand = false;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'type' => $this->type,
            'status' => $this->status,
            'created_by' => $this->created_by,
            'white' => $this->white ? new PlayerResource($this->white) : null,
            'black' => $this->black ? new PlayerResource($this->black) : null,
            'invited' => $this->invited ? new PlayerResource($this->invited) : null,
            'moves' => $this->moves,
            'cribbage' => $this->when($this->isCribbage() && $this->state, fn () => Cribbage::view(
                $this->state,
                $this->withoutHand ? null : ($request->user() ? $this->seatOf($request->user()) : null),
            )),
            'result' => $this->result,
            'termination' => $this->termination,
            'chat' => $this->chatEnabled(),
            // Per side, so the same payload works for both players (and broadcasts).
            'next_nudge_at' => [
                'white' => $this->nextNudgeAt('white')?->toIso8601String(),
                'black' => $this->nextNudgeAt('black')?->toIso8601String(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
