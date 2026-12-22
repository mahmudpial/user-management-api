<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientReview extends Model
{
    protected $fillable = [
        'name',
        'role',
        'project',
        'stars',
        'quote',
        'ip_address',
    ];

    protected $hidden = [
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'stars' => 'integer',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }
}
