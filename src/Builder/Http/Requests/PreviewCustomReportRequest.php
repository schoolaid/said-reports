<?php

namespace Said\ReportHub\Builder\Http\Requests;

use Said\ReportHub\Builder\Http\Requests\Concerns\ValidatesReportDefinition;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Said\ReportHub\Builder\Models\CustomReport;

/**
 * Preview de una definición sin persistirla. Lo puede pedir quien puede crear,
 * quien tiene permiso de editar, o el autor de `report` (slug opcional) al
 * editar el suyo — siempre que `source` coincida con la fuente de ese reporte.
 */
class PreviewCustomReportRequest extends FormRequest
{
    use ValidatesReportDefinition;

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null) {
            return false;
        }

        if ($user->can('create', CustomReport::class)) {
            return true;
        }

        // Quien puede editar cualquiera: la política lo responde sobre una fila sin autor.
        if ($user->can('update', new CustomReport)) {
            return true;
        }

        // Input hostil no-escalar (p. ej. `{"report": []}`): un cast (string)
        // directo sobre un array dispara E_WARNING → ErrorException → 500.
        $slug = $this->input('report');
        $slug = is_string($slug) ? $slug : '';
        $own = $slug === '' ? null : CustomReport::query()->custom()->where('slug', $slug)->first();

        $source = $this->input('source');
        $source = is_string($source) ? $source : '';

        // La autoría del slug `report` solo autoriza el preview de SU fuente:
        // sin este check, un autor podía usar cualquier `report` propio para
        // previsualizar cualquier `source`.
        return $own !== null && $own->source === $source && $user->can('update', $own);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string'],
            'report' => ['sometimes', 'nullable', 'string'],
            'filters' => ['sometimes', 'array'],
        ] + $this->definitionRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateDefinitionAgainstSource($validator, $this->requestedSource());
    }
}
