<?php
namespace App\Domain\Inventory\Models;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InventoryProduct extends Model {
 use BelongsToTenant, HasFactory;
 protected $fillable=['tenant_id','category_id','name','description','sku','barcode','unit','cost_minor','selling_price_minor','currency','reorder_level','is_active'];
 protected function casts(): array { return ['name'=>'array','description'=>'array','cost_minor'=>'integer','selling_price_minor'=>'integer','stock_on_hand'=>'decimal:3','reorder_level'=>'decimal:3','is_active'=>'boolean']; }
 /** @return BelongsTo<InventoryCategory, $this> */
 public function category(): BelongsTo { return $this->belongsTo(InventoryCategory::class,'category_id'); }
 /** @return HasMany<InventoryStockMovement, $this> */
 public function movements(): HasMany { return $this->hasMany(InventoryStockMovement::class,'product_id'); }
 public function isOutOfStock(): bool { return (float)$this->stock_on_hand <= 0; }
 public function isLowStock(): bool { return !$this->isOutOfStock() && (float)$this->reorder_level > 0 && (float)$this->stock_on_hand <= (float)$this->reorder_level; }
}
