<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'role' => $this->role->value,
            'locale' => $this->locale,
            'rating' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'is_driver' => $this->driver()->exists(),
        ];
    }
}
