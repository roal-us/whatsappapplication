<?php

namespace App\Services;

/** Plain `{{variable}}` substitution. Nothing in a template is ever evaluated as code. */
class TemplateRenderer
{
    private const PLACEHOLDER = '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/';

    /** @return list<string> */
    public function variables(string $body): array
    {
        preg_match_all(self::PLACEHOLDER, $body, $matches);

        return array_values(array_unique($matches[1]));
    }

    public function hasMalformedPlaceholder(string $body): bool
    {
        $rest = preg_replace(self::PLACEHOLDER, '', $body);

        return str_contains($rest, '{{') || str_contains($rest, '}}');
    }

    /**
     * @param  array<string, string>  $values
     * @return array{text: string, missing: list<string>} Missing variables stay visible in the text and are always reported.
     */
    public function render(string $body, array $values): array
    {
        $missing = array_values(array_filter($this->variables($body), fn (string $name) => ! isset($values[$name]) || trim((string) $values[$name]) === ''));
        $text = preg_replace_callback(self::PLACEHOLDER, fn (array $match) => in_array($match[1], $missing, true) ? $match[0] : (string) $values[$match[1]], $body);

        return ['text' => $text, 'missing' => $missing];
    }
}
