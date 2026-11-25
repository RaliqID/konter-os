<?php

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $transaction_id
 * @property string|null $product_id
 * @property string $kind
 * @property string $qty
 * @property string $unit_price
 * @property string $unit_cost
 * @property string $line_discount
 * @property string $line_total
 */
#[Fillable([
    'transaction_id', 'product_id', 'kind', 'qty', 'unit_price', 'unit_cost',
    'line_discount', 'line_total', 'digital_transaction_id',
])]
final class TransactionItem extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'transaction_items';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'qty' => 'string',
            'unit_price' => 'string',
            'unit_cost' => 'string',
            'line_discount' => 'string',
            'line_total' => 'string',
        ];
    }
}
