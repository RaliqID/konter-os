<?php

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $cash_account_id
 * @property string $opened_by
 * @property string $opening_float
 * @property string $business_date
 * @property string $status
 */
#[Fillable(['branch_id', 'cash_account_id', 'opened_by', 'opening_float', 'business_date', 'status'])]
final class CashShift extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'cash_shifts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_float' => 'string',
            'opened_at' => 'datetime',
        ];
    }
}
