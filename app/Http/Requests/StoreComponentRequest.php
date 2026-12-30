<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Models\Component;
use Illuminate\Support\Facades\Gate;

class StoreComponentRequest extends ImageUploadRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Component::class);
    }

    public function prepareForValidation(): void
    {
        if ($this->filled('purchase_cost') && ! is_float($this->input('purchase_cost')) && preg_match('/^[\d.,]+$/', (string) $this->input('purchase_cost'))) {
            $this->merge(['purchase_cost' => Helper::ParseCurrency($this->input('purchase_cost'))]);
        }
    }

    public function rules(): array
    {
        // Read after the item is saved: junk would fail then and invite a second try.
        return array_merge(['purchase_date' => 'nullable|date'], parent::rules());
    }

    public function response(array $errors)
    {
        return $this->redirector->back()->withInput()->withErrors($errors, $this->errorBag);
    }
}
