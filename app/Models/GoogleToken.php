<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleToken extends Model
{
    protected $fillable = [
        'access_token',
        'refresh_token',
        'expires_in',
        'created_at_token',
    ];

    public function isExpired()
    {
        if (!$this->created_at_token || !$this->expires_in) {
            return true;
        }

        return now()->diffInSeconds($this->created_at_token) >= $this->expires_in;
    }
}

