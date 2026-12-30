<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** A trader who signs in to his own books and nothing else; not a dashboard user (guard «trader»). */
class TraderAccount extends Authenticatable
{
    protected $guarded = [];
    protected $hidden = ['password', 'remember_token'];
    protected $casts = ['active' => 'boolean'];
}
