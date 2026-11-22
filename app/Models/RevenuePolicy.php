<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevenuePolicy extends Model
{
    use HasFactory;

    protected $table = 'revenue_policies';

    protected $fillable = [
        'name',
        'description',
        'instructor_share_pct',
        'platform_fee_pct',
        'is_default',
        'effective_from',
        'effective_until',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'instructor_share_pct' => 'decimal:2',
            'platform_fee_pct' => 'decimal:2',
            'is_default' => 'boolean',
            'effective_from' => 'datetime',
            'effective_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
