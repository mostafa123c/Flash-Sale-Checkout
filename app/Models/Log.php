<?php

namespace App\Models;

use App\Models\Traits\HasFilter;
use Illuminate\Database\Eloquent\Model;

class Log extends Model
{
    use HasFilter;

    protected $table = 'application_logs';

    protected $fillable = [
        'type',
        'level',
        'message',
        'context',
    ];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $filterCols = ['type', 'level'];
    protected $filterSort = ['created_at', 'type', 'level'];
    protected $filterDates = ['created_at' => 'created_at'];

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeOfLevel($query, string $level)
    {
        return $query->where('level', $level);
    }

    public function scopeRecent($query, int $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }
}