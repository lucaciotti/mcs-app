<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\Models\Product
 *
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property string $unit
 * @property bool $enabled
 * @property bool $exclude_inventory_valuation
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \OwenIt\Auditing\Models\Audit> $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\InventoryMeasurement> $inventoryMeasurement
 * @property-read int|null $inventory_measurement_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ProductStock> $stocks
 * @property-read int|null $stocks_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ProductStockArchive> $stocks_archive
 * @property-read int|null $stocks_archive_count
 * @method static \Illuminate\Database\Eloquent\Builder|Product newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Product newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Product query()
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereDescription($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Product extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasFactory;

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'enabled' => 'boolean',
        'exclude_inventory_valuation' => 'boolean',
    ];

    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /**
     * Prodotti che entrano nella valorizzazione dell'inventario.
     */
    public function scopeIncludedInValuation(Builder $query): Builder
    {
        return $query->where('exclude_inventory_valuation', false);
    }

    /**
     * Prodotti esclusi dalla valorizzazione (es. imballaggi).
     */
    public function scopeExcludedFromValuation(Builder $query): Builder
    {
        return $query->where('exclude_inventory_valuation', true);
    }

    /**
     * Un prodotto e' inventariabile se e' abilitato oppure se e' un prodotto
     * escluso dalla valorizzazione: questi ultimi vanno misurati anche da
     * disabilitati.
     */
    public function scopeMeasurable(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('enabled', true)
                ->orWhere('exclude_inventory_valuation', true);
        });
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(ProductStock::class, 'product_id', 'id');
    }

    public function stocks_archive(): HasMany
    {
        return $this->hasMany(ProductStockArchive::class, 'product_id', 'id');
    }

    public function inventoryMeasurement(): HasMany
    {
        return $this->hasMany(InventoryMeasurement::class, 'product_id', 'id');
    }
}
