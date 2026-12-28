<?php

namespace Said\ReportHub\Headers;

/**
 * Header that emits raw HTML. The frontend renders the value with v-html.
 *
 * IMPORTANT: The report's formatter is responsible for escaping any user/DB
 * data embedded in the HTML string (use Laravel's e() helper). Only tags
 * authored by the backend should be left unescaped.
 *
 * On export (Excel/PDF):
 * - By default, HTML tags are stripped automatically. Block tags (<br>,
 *   </p>, </div>, </li>, </tr>) are replaced with " | " for readability.
 * - You can override the exported value by setting a callback with
 *   exportUsing() or a static string with exportAs().
 */
class HtmlHeader extends AbstractHeader
{
    /**
     * Callback used to transform the HTML value into a plain-text value
     * for Excel/PDF export. Signature: fn(string $html, array $row): string
     *
     * @var callable|null
     */
    protected $exportCallback = null;

    public function getType(): string
    {
        return 'html';
    }

    /**
     * Provide a callback to generate the exported (plain-text) value from
     * the HTML cell. The callback receives the raw HTML string and the full
     * row as an array, and must return a string.
     *
     * Example:
     *   (new HtmlHeader('headers.transport', 'transport_type'))
     *       ->exportUsing(fn ($html, $row) => $row['transport_plain'] ?? strip_tags($html));
     */
    public function exportUsing(callable $callback): static
    {
        $this->exportCallback = $callback;

        return $this;
    }

    /**
     * Replace the HTML value with a fixed string on export. Useful when the
     * HTML representation doesn't translate well to Excel/PDF and you want
     * to emit a marker (e.g. "Ver en plataforma").
     */
    public function exportAs(string $text): static
    {
        $this->exportCallback = fn () => $text;

        return $this;
    }

    public function getExportCallback(): ?callable
    {
        return $this->exportCallback;
    }
}
