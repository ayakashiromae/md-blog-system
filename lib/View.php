<?php
declare(strict_types=1);

final class View
{
    public function __construct(private string $directory) {}

    public function render(string $template, array $data = []): string
    {
        $path = $this->directory . '/' . basename($template) . '.html';
        $source = is_readable($path) ? file_get_contents($path) : false;
        if ($source === false) {
            throw new RuntimeException('テンプレートを読み込めません: ' . basename($path));
        }

        // {{{name}}} is deliberately raw; {{name}} is escaped by default.
        $source = preg_replace_callback('/\{\{\{([A-Za-z0-9_]+)\}\}\}/',
            fn(array $m): string => (string)($data[$m[1]] ?? ''), $source);
        return preg_replace_callback('/\{\{([A-Za-z0-9_]+)\}\}/',
            fn(array $m): string => htmlspecialchars((string)($data[$m[1]] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $source) ?? '';
    }
}
