<?php

namespace Said\ReportHub\Builder\Http\Requests;

use Said\ReportHub\Builder\Http\Requests\Concerns\ValidatesReportDefinition;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Said\ReportHub\Builder\Models\CustomReport;

class StoreCustomReportRequest extends FormRequest
{
    use ValidatesReportDefinition;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', CustomReport::class);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'source' => ['required', 'string'],
        ] + $this->definitionRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateDefinitionAgainstSource($validator, $this->requestedSource());
    }
}
