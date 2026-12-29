<?php

namespace App\Http\Requests;

use App\Support\LeadQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PersonalViewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $view = $this->route('view');
        if ($view) {
            abort_unless($view->user_id === $this->user()->id && $view->module === 'leads', 404);
        }

        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $filters = LeadQuery::filterRules();
        $rules = [
            'name' => ['required', 'string', 'max:60', Rule::unique('personal_views', 'name')
                ->where('user_id', $this->user()->id)->where('module', 'leads')->ignore($this->route('view'))],
            'filters' => ['required', 'array:'.implode(',', array_keys($filters))],
            'columns' => ['required', 'array', 'list', 'min:1', 'max:'.count(LeadQuery::COLUMNS)],
            'columns.*' => ['required', 'string', 'distinct:strict', Rule::in(array_keys(LeadQuery::COLUMNS))],
            'sort' => ['required', 'string', Rule::in(LeadQuery::SORTS)],
            'direction' => ['required', 'string', Rule::in(['asc', 'desc'])],
        ];

        foreach ($filters as $field => $definition) {
            $rules['filters.'.$field] = $definition;
        }

        return $rules;
    }

    /** @return array<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->input('columns.0') !== 'name') {
                $validator->errors()->add('columns', 'Keep the lead name as the first column.');
            }
        }];
    }
}
