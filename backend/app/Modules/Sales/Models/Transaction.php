<?php

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $branch_id
 * @property string $doc_no
 * @property string $shift_id
 * @property string $cashier_id
 * @property string $lifecycle
 * @property string $payment_status
 * @property string $fulfillment
 * @property string $reversal_status
 * @property string $subtotal
 * @property string $discount_total
 * @property string $total
 * @property string $rounding_adjustment
 * @property string $business_date
 */
#[Fillable([
    'doc_no', 'shift_id', 'customer_id', 'cashier_id', 'lifecycle', 'payment_status',
    'fulfillment', 'reversal_status', 'subtotal', 'discount_total', 'tax_scheme',
    'tax_rate', 'tax_base', 'tax_amount', 'dpp_ratio', 'total', 'rounding_adjustment',
    'business_date', 'confirmed_at', 'reverses_transaction_id', 'void_reason',
])]
final class Transaction extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'transactions';

    /**
     * Uang tetap string agar presisi numeric(19,2) tidak hilang (D-006).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'string',
            'discount_total' => 'string',
            'tax_rate' => 'string',
            'tax_base' => 'string',
            'tax_amount' => 'string',
            'dpp_ratio' => 'string',
            'total' => 'string',
            'rounding_adjustment' => 'string',
            'confirmed_at' => 'datetime',
        ];
    }
}
