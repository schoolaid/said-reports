<?php

namespace Said\ReportHub\Builder\Http\Requests;

use Said\ReportHub\Builder\Http\Requests\Concerns\ValidatesReportDefinition;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Said\ReportHub\Builder\Models\CustomReport;
use Said\ReportHub\Builder\Sources\SourceManager;

/**
 * `source` no se acepta: cambiar de fuente es otro reporte.
 */
class UpdateCustomReportRequest extends FormRequest
{
    use ValidatesReportDefinition;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('update', $this->customReport());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ] + $this->definitionRules();
    }

    public function withValidator(Validator $validator): void
    {
        $key = (string) $this->customReport()->source;

        $this->validateDefinitionAgainstSource($validator, SourceManager::has($key) ? SourceManager::get($key) : null);
    }

    /**
     * SubstituteBindings está excluido en esta superficie: el slug llega crudo.
     */
    public function customReport(): CustomReport
    {
        return CustomReport::query()->custom()->where('slug', (string) $this->route('report'))->firstOrFail();
    }
}
