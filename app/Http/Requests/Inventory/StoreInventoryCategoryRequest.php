<?php
namespace App\Http\Requests\Inventory;
use Illuminate\Foundation\Http\FormRequest;
class StoreInventoryCategoryRequest extends FormRequest {
 public function authorize(): bool { return $this->user()?->can('inventory.categories.manage')??false; }
 protected function prepareForValidation(): void { $this->merge(['name_en'=>trim((string)$this->input('name_en')),'name_ar'=>trim((string)$this->input('name_ar')),'description_en'=>trim((string)$this->input('description_en')),'description_ar'=>trim((string)$this->input('description_ar'))]); }
 public function rules(): array { return ['name_en'=>['required','string','max:160'],'name_ar'=>['nullable','string','max:160'],'description_en'=>['nullable','string','max:1000'],'description_ar'=>['nullable','string','max:1000'],'sort_order'=>['nullable','integer','min:0','max:65535']]; }
}
