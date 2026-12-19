<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectRisk extends Model
{
    protected $fillable = ['score'];

    protected function casts(): array
    {
        return ['score' => 'integer'];
    }

    public static function level(int $score): string
    {
        return match (true) {
            $score >= 60 => 'High',
            $score >= 30 => 'Medium',
            default => 'Low',
        };
    }
}
