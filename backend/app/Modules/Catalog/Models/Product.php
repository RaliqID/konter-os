<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Identity\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $sku
 * @property string $name
 * @property string $kind
 * @property string $sell_price
 * @property string $cost_price
 * @property bool $is_active
 */
#[Fillable(['sku', 'barcode', 'name', 'category_id', 'kind', 'track_serial', 'sell_price', 'cost_price', 'is_active'])]
final class Product extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'products';

    /**
     * Uang tetap string agar presisi numeric(19,2)/(19,4) tidak hilang (D-006).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => 'string',
            'sell_price' => 'string',
            'cost_price' => 'string',
            'track_serial' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
