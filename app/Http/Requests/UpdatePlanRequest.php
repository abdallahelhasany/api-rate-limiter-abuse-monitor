<?php

namespace App\Http\Requests;

use App\Models\Plan;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Plan $plan */
        $plan = $this->route('plan');

        return $this->user()->can('update', $plan);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:160'],
        ];

        foreach (array_keys(config('rate_limits.groups')) as $group) {
            $rules["limits.{$group}.limit"] = ['required', 'integer', 'min:1', 'max:100000'];
            $rules["limits.{$group}.window"] = ['required', 'integer', 'min:5', 'max:86400'];
        }

        return $rules;
    }
}
