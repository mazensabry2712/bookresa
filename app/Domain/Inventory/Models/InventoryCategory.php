<?php
namespace App\Domain\Inventory\Models;
use App\Domain\Tenant\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class InventoryCategory extends Model {
 use BelongsToTenant, HasFactory;
 protected $fillable=['tenant_id','name','description','sort_order'];
 protected function casts(): array { return ['name'=>'array','description'=>'array','sort_order'=>'integer']; }
 /** @return HasMany<InventoryProduct, $this> */
 public function products(): HasMany { return $this->hasMany(InventoryProduct::class,'category_id'); }
}
