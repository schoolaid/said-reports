<?php

namespace Said\ReportHub\Headers;

/**
 * Columna de estado (badge). El `statuses` mapea el valor interno al texto que ve
 * el usuario; el `tones` le da a cada valor su intención visual.
 *
 * El tono viaja en el payload a propósito: el texto del badge está traducido, así
 * que un cliente que dedujera el color de la cadena mostrada se rompería al cambiar
 * de idioma. Tonos admitidos: `success`, `danger`, `warning`, `neutral`.
 */
class StatusHeader extends AbstractHeader
{
    protected array $statuses;

    protected array $tones;

    /**
     * @param array<string, string> $statuses valor interno => etiqueta traducida
     * @param array<string, string> $tones    valor interno => tono
     */
    public function __construct(
        string $title,
        string $field,
        array $statuses,
        ?string $alignment = 'center',
        array $tones = []
    ) {
        parent::__construct($title, $field, $alignment);
        $this->statuses = $statuses;
        $this->tones = $tones;
    }

    public function getType(): string
    {
        return 'status';
    }

    public function getStatuses(): array
    {
        return $this->statuses;
    }

    public function getTones(): array
    {
        return $this->tones;
    }

    /**
     * Un elemento por estado, con su valor interno, su etiqueta en el idioma de la
     * petición y su tono. El cliente puede casar la celda por `value` (cuando la
     * fila trae el valor interno) o por `label` (cuando trae el texto).
     *
     * @return array<int, array{value: string, label: string, tone: string|null}>
     */
    public function getStatusMap(): array
    {
        $map = [];

        foreach ($this->statuses as $value => $label) {
            $map[] = [
                'value' => (string) $value,
                'label' => $label,
                'tone' => $this->tones[$value] ?? null,
            ];
        }

        return $map;
    }
}
