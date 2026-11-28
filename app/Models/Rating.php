<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'project_id',
    'client_id',
    'developer_id',
    'rating',
    'review'
])]
class Rating extends Model
{
    use HasFactory;

    /**
     * Rating dimiliki oleh satu proyek.
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    /**
     * Rating diberikan oleh satu klien.
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * Rating diterima oleh satu developer.
     */
    public function developer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'developer_id');
    }

    /**
     * Pengaturan tipe data.
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }
}
