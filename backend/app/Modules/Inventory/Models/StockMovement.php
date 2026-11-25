<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $product_id
 * @property string $qty_change
 * @property string $unit_cost
 * @property string $reason
 * @property string $business_date
 */
#[Fillable([
    'branch_id', 'product_id', 'lot_id', 'qty_change', 'unit_cost', 'reason',
    'ref_type', 'ref_id', 'business_date', 'occurred_at', 'created_by',
])]
final class StockMovement extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'stock_movements';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty_change' => 'string',
            'unit_cost' => 'string',
            'occurred_at' => 'datetime',
        ];
    }
}
