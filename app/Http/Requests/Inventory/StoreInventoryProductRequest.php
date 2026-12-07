<?php
namespace App\Http\Requests\Inventory;
use App\Domain\Tenant\Services\CurrentTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class StoreInventoryProductRequest extends FormRequest {
 public function authorize(): bool { return $this->user()?->can('inventory.products.manage')??false; }
 protected function prepareForValidation(): void {
  $this->merge(['name_en'=>trim((string)$this->input('name_en')),'name_ar'=>trim((string)$this->input('name_ar')),'description_en'=>trim((string)$this->input('description_en')),'description_ar'=>trim((string)$this->input('description_ar')),'sku'=>strtoupper(trim((string)$this->input('sku'))),'barcode'=>trim((string)$this->input('barcode'))?:null,'cost_price'=>trim((string)$this->input('cost_price')),'selling_price'=>trim((string)$this->input('selling_price'))?:null,'currency'=>strtoupper(trim((string)$this->input('currency'))),'reorder_level'=>trim((string)$this->input('reorder_level'))]);
 }
 public function rules(): array {
  $tenantId=app(CurrentTenant::class)->idOrFail(); $product=$this->route('product'); $productId=$product?->getKey();
  return [
   'name_en'=>['required','string','max:160'],'name_ar'=>['nullable','string','max:160'],'description_en'=>['nullable','string','max:3000'],'description_ar'=>['nullable','string','max:3000'],
   'sku'=>['required','string','max:64','regex:/^[A-Z0-9][A-Z0-9._-]{0,63}$/',Rule::unique('inventory_products','sku')->where('tenant_id',$tenantId)->ignore($productId)],
   'barcode'=>['nullable','string','max:64','regex:/^[A-Za-z0-9._-]{1,64}$/',Rule::unique('inventory_products','barcode')->where('tenant_id',$tenantId)->ignore($productId)],
   'category_id'=>['nullable','integer',Rule::exists('inventory_categories','id')->where('tenant_id',$tenantId)],
   'unit'=>['required',Rule::in(['piece','pack','box','kg','g','liter','ml','meter','set'])],
   'cost_price'=>['required','regex:/^\d{1,10}(?:\.\d{1,2})?$/'],'selling_price'=>['nullable','regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
   'currency'=>['required','string','size:3','regex:/^[A-Z]{3}$/'],
   'reorder_level'=>['required','numeric','min:0','max:99999999999.999','regex:/^\d{1,11}(?:\.\d{1,3})?$/'],'is_active'=>['nullable','boolean'],
  ];
 }
}
