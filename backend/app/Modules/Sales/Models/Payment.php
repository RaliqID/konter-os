<?php

namespace App\Modules\Sales\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $transaction_id
 * @property string $method
 * @property string $cash_account_id
 * @property string $amount
 */
#[Fillable(['transaction_id', 'method', 'cash_account_id', 'amount', 'paid_at', 'reference'])]
final class Payment extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'payments';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'string',
            'paid_at' => 'datetime',
        ];
    }
}
