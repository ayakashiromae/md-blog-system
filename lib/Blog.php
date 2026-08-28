<?php
declare(strict_types=1);

final class Blog
{
    public function __construct(private string $articlesDirectory, private DateTimeZone $timezone) {}

    public static function parseFrontMatter(string $text, string $source = 'article'): array
    {
        $meta = [];
        $body = $text;
        if (preg_match('/\A---\h*\R(.*?)\R---\h*(?:\R|\z)/s', $text, $m)) {
            $body = substr($text, strlen($m[0]));
            foreach (preg_split('/\R/', $m[1]) ?: [] as $line) {
                if (trim($line) === '' || preg_match('/^\s*#/', $line)) continue;
                if (!preg_match('/^([A-Za-z_][A-Za-z0-9_-]*)\s*:\s*(.*)$/u', $line, $parts)) {
                    error_log("[$source] front matter の行を解釈できません: $line");
                    continue;
                }
                $key = strtolower($parts[1]);
                if (!in_array($key, ['title', 'tags', 'published', 'date', 'description'], true)) {
                    error_log("[$source] 未知の front matter キーを無視しました: $key");
                    continue;
                }
                $value = trim($parts[2]);
                if ($key === 'tags') $meta[$key] = self::parseTags($value);
                elseif ($key === 'published') $meta[$key] = !in_array(strtolower($value), ['false', '0', 'no', 'off'], true);
                elseif (preg_match('/^[+-]?\d+(?:\.\d+)?$/', $value)) $meta[$key] = str_contains($value, '.') ? (float)$value : (int)$value;
                else $meta[$key] = self::unquote($value);
            }
        }
        $meta['tags'] = self::parseTags($meta['tags'] ?? []);
        $meta['published'] = $meta['published'] ?? true;
        return ['meta' => $meta, 'body' => $body];
    }

    public static function parseTags(array|string $value): array
    {
        if (is_array($value)) $parts = $value;
        else {
            $value = trim($value);
            if (str_starts_with($value, '[') && str_ends_with($value, ']')) $value = substr($value, 1, -1);
            $parts = $value === '' ? [] : explode(',', $value);
        }
        $tags = array_map(fn($v) => self::unquote(trim((string)$v)), $parts);
        return array_values(array_unique(array_filter($tags, fn($v) => $v !== '')));
    }

    private static function unquote(string $value): string
    {
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            return substr($value, 1, -1);
        }
        return $value;
    }

    public static function slugFromFilename(string $filename): string
    {
        $name = preg_replace('/\.md$/i', '', basename($filename)) ?? '';
        return preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', $name) ?? $name;
    }

    public static function stripBom(string $text): string
    {
        return str_starts_with($text, "\xEF\xBB\xBF") ? substr($text, 3) : $text;
    }

    public static function stripLeadingHeading(string $body, string $title): string
    {
        if (!preg_match('/\A((?:[ \t]*\R)*)([ \t]*)#\s+(.+?)[ \t]*(\R|\z)/u', $body, $match)) return $body;
        $replacement = trim($match[3]) === trim($title)
            ? $match[1]
            : $match[1] . $match[2] . '## ' . trim($match[3]) . $match[4];
        return $replacement . substr($body, strlen($match[0]));
    }

    public function isVisible(array $article, ?DateTimeImmutable $today = null): bool
    {
        if (($article['published'] ?? true) !== true) return false;
        if (empty($article['date'])) return true;
        $today ??= new DateTimeImmutable('today', $this->timezone);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$article['date'], $this->timezone);
        return $date !== false && $date <= $today;
    }

    public function all(bool $visibleOnly = true): array
    {
        if (!is_dir($this->articlesDirectory)) return [];
        $articles = [];
        $entries = scandir($this->articlesDirectory);
        if ($entries === false) return [];
        foreach ($entries as $entry) {
            if (!preg_match('/\.md$/i', $entry)) continue;
            $path = $this->articlesDirectory . '/' . $entry;
            if (!is_file($path)) continue;
            $text = file_get_contents($path);
            if ($text === false) { error_log('記事を読み込めません: ' . basename($path)); continue; }
            $text = self::stripBom($text);
            $parsed = self::parseFrontMatter($text, basename($path));
            $meta = $parsed['meta'];
            if (trim((string)($meta['title'] ?? '')) === '') { error_log('title がないため記事をスキップしました: ' . basename($path)); continue; }
            $filename = basename($path);
            $date = isset($meta['date']) ? (string)$meta['date'] : null;
            if (!$date && preg_match('/^(\d{4}-\d{2}-\d{2})-/', $filename, $m)) $date = $m[1];
            if ($date && !self::validDate($date)) { error_log("日付が不正なため日付不明として扱います: $filename"); $date = null; }
            $article = array_merge($meta, [
                'filename' => $filename, 'full_slug' => preg_replace('/\.md$/i', '', $filename),
                'slug' => self::slugFromFilename($filename), 'date' => $date,
                'body' => self::stripLeadingHeading($parsed['body'], (string)$meta['title']),
            ]);
            if (!$visibleOnly || $this->isVisible($article)) $articles[] = $article;
        }
        usort($articles, fn($a, $b) => ($b['date'] ?? '') <=> ($a['date'] ?? '') ?: strcmp($a['filename'], $b['filename']));
        return $articles;
    }

    private static function validDate(string $date): bool
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    public function find(string $slug): ?array
    {
        foreach ($this->all() as $article) if ($article['slug'] === $slug || $article['full_slug'] === $slug) return $article;
        return null;
    }

    public function tags(array $articles): array
    {
        $result = [];
        foreach ($articles as $article) foreach ($article['tags'] as $tag) $result[$tag] = ($result[$tag] ?? 0) + 1;
        ksort($result, SORT_NATURAL | SORT_FLAG_CASE); return $result;
    }

    public function archives(array $articles): array
    {
        $result = [];
        foreach ($articles as $a) if ($a['date']) { $month = substr($a['date'], 0, 7); $result[$month] = ($result[$month] ?? 0) + 1; }
        krsort($result); return $result;
    }
}
