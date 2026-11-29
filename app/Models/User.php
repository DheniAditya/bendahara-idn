<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'google_id', 'avatar', 'google_token'];

    protected $hidden = ['google_token', 'remember_token'];

    protected function casts(): array
    {
        return [
            'google_token' => 'encrypted:array',
        ];
    }

    public function hasGoogleToken(): bool
    {
        return ! empty($this->google_token['refresh_token'] ?? null)
            || ! empty($this->google_token['access_token'] ?? null);
    }
}
