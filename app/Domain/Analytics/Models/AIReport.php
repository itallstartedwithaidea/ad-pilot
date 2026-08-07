<?php

namespace App\Domain\Analytics\Models;

use App\Domain\Shared\Traits\BelongsToUser;
use Database\Factories\AIReportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id',
    'title',
    'period_start',
    'period_end',
    'metrics_summary',
    'insights',
    'recommendations',
])]
class AIReport extends Model
{
    /** @use HasFactory<AIReportFactory> */
    use BelongsToUser, HasFactory;

    protected $table = 'ai_reports';

    protected static function newFactory(): AIReportFactory
    {
        return AIReportFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'metrics_summary' => 'array',
            'insights' => 'array',
            'recommendations' => 'array',
        ];
    }
}
