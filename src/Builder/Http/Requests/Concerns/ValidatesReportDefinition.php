<?php

namespace Said\ReportHub\Builder\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Said\ReportHub\Builder\Sources\DataSource;
use Said\ReportHub\Builder\Sources\DefinitionValidator;
use Said\ReportHub\Builder\Sources\SchemaResolver;
use Said\ReportHub\Builder\Sources\SourceManager;
use Said\ReportHub\Contracts\Report;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forma del JSON con reglas Laravel; semántica contra el esquema real de la
 * fuente con DefinitionValidator, solo si la forma pasó.
 */
trait ValidatesReportDefinition
{
    /**
     * @return array<string, array<int, string>>
     */
    protected function definitionRules(): array
    {
        return [
            'definition' => ['required', 'array'],
            'definition.version' => ['required', 'integer'],
            'definition.columns' => ['required', 'array'],
            'definition.columns.*' => ['array'],
            'definition.columns.*.path' => ['required', 'string'],
            'definition.filters' => ['sometimes', 'array'],
            'definition.filters.*' => ['array'],
            'definition.filters.*.path' => ['required', 'string'],
            'definition.sort' => ['sometimes', 'nullable', 'array'],
            'definition.per_page' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** La fuente que pide `source`; `null` si no existe o no está disponible en central. */
    protected function requestedSource(): ?DataSource
    {
        // Input hostil no-escalar (p. ej. `{"source": []}`): un cast (string)
        // directo sobre un array dispara E_WARNING → ErrorException → 500.
        $key = $this->input('source');
        $key = is_string($key) ? $key : '';
        $source = SourceManager::has($key) ? SourceManager::get($key) : null;

        if ($source !== null && SourceManager::inCentral() && ! $source->availableInCentral()) {
            return null;
        }

        return $source;
    }

    protected function validateDefinitionAgainstSource(Validator $validator, ?DataSource $source): void
    {
        $validator->after(function (Validator $validator) use ($source) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($source === null) {
                $validator->errors()->add('source', __('said-reports::builder.source_unavailable'));

                return;
            }

            $limits = [
                'max_columns' => (int) config('reports.custom.max_columns', 30),
                'max_filters' => (int) config('reports.custom.max_filters', 15),
                'per_page_options' => Report::getPerPageOptions(),
            ];
            $resolver = new SchemaResolver($source, (int) config('reports.custom.max_depth', 2));
            $errors = (new DefinitionValidator($resolver, $limits))->validate((array) $this->input('definition', []));

            foreach ($errors as $key => $messages) {
                foreach ($messages as $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => __('The given data was invalid.'),
            'errors' => $validator->errors(),
        ], Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
