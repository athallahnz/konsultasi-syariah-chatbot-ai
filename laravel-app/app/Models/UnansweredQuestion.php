<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UnansweredQuestion extends Model
{
    protected $fillable = [
        'user_id',
        'session_id',
        'question',
        'abstain',
        'reason',
        'best_score',
        'status',
        'notes',
    ];
}
