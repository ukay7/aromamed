<?php

namespace App\Http\Requests;

use App\Services\ClinicAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(ClinicAccess::class)->authorize($this->user(), $this->route('module'), $this->route('id') ? 'edit' : 'create');
        abort_if($this->route('module') === 'staff', 405, 'People are added under Users, then set up in Services & hours.');
        return true;
    }

    public function rules(): array
    {
        $module = $this->route('module');
        $definition = app(ClinicAccess::class)->definition($module);
        $rules = collect($definition['fields'])->map(fn (array $field): string => $field['rules'])->all();
        foreach (['clients' => 'email', 'users' => 'email', 'roles' => 'name', 'products' => 'sku', 'website_pages' => 'slug', 'service_categories' => 'name', 'treatment_records' => 'appointment_id'] as $table => $column) {
            if ($module === $table) { $rules[$column] = [...explode('|', $rules[$column]), \App\Services\BranchValidation::unique($table, $column, $this->route('id'))]; }
        }
        if ($module === 'users' && ! $this->route('id')) { $rules['password'] = 'required|string|min:12|max:100'; }
        if ($module === 'consents') { $rules['signature'] = ['bail', ...explode('|', $rules['signature']), new \App\Services\SignatureInk]; }
        if ($module === 'appointments') { $rules['waitlist_id'] = 'nullable|integer|exists:waitlist,id'; $rules['follow_up_id'] = ['nullable', 'integer', \App\Services\BranchValidation::exists('follow_ups')]; }
        if (collect($definition['fields'])->contains('type', 'image')) { $rules['remove_image'] = 'nullable|boolean'; }
        if (in_array($module, ['stock_movements', 'reward_entries'], true)) { $rules['request_id'] = 'required|uuid'; }
        foreach ($definition['fields'] as $name => $field) {
            if (! empty($field['source'])) {
                $key = $field['type'] === 'multireference' ? $name.'.*' : $name;
                $existing = $rules[$key] ?? 'integer';
                $rules[$key] = [...(is_array($existing) ? $existing : explode('|',$existing)), \App\Services\BranchValidation::exists($field['source'])];
            }
        }
        return $rules;
    }
}
