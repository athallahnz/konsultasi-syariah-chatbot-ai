<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class RagImportJob extends Model
{
    use HasUuids;

    protected $table = 'rag_import_jobs';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'file_path',
        'original_name',
        'mode',
        'status',
        'progress',
        'message',
        'result',
    ];

    protected $casts = [
        'result' => 'array',
        'cancel_requested' => 'boolean',
    ];
}
