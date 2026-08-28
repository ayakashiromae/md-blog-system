<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/Blog.php';

$passed = 0;
function check(bool $condition, string $name): void {
    global $passed;
    if (!$condition) { fwrite(STDERR, "失敗: $name\n"); exit(1); }
    echo "成功: $name\n"; $passed++;
}

$sample = "---\ntitle: テスト記事\ntags: [PHP, 日本語]\npublished: false\ndate: 2026-08-01\ndescription: 説明文\nunknown: ignored\n---\n本文";
$parsed = Blog::parseFrontMatter($sample, 'test.md');
check($parsed['meta']['title'] === 'テスト記事' && $parsed['meta']['tags'] === ['PHP', '日本語'] && $parsed['meta']['published'] === false && $parsed['body'] === '本文', 'front matterを解析できる');
check(Blog::parseTags('[a, b]') === Blog::parseTags('a, b'), 'タグの配列記法とカンマ記法が同じ結果になる');
check(Blog::slugFromFilename('2026-08-01-hello-world.md') === 'hello-world', 'ファイル名からslugを導出できる');
check(Blog::stripLeadingHeading("# 記事タイトル\n\n本文", '記事タイトル') === "\n本文", '本文先頭のタイトルと同じh1を削除できる');
check(Blog::stripLeadingHeading("# はじめに\n\n本文", '記事タイトル') === "## はじめに\n\n本文", '本文先頭の異なるh1をh2へ降格できる');
check(Blog::stripBom("\xEF\xBB\xBF本文") === '本文', 'UTF-8 BOMを除去できる');

$blog = new Blog(__DIR__ . '/missing', new DateTimeZone('Asia/Tokyo'));
$today = new DateTimeImmutable('2026-08-10', new DateTimeZone('Asia/Tokyo'));
check(!$blog->isVisible(['published'=>true,'date'=>'2026-08-11'], $today), '未来の記事は予約公開になる');
check(!$blog->isVisible(['published'=>false,'date'=>'2026-08-01'], $today), 'published:falseは非表示になる');
check($blog->isVisible(['published'=>true,'date'=>'2026-08-01'], $today), '過去の記事は表示される');

$temporaryDirectory = sys_get_temp_dir() . '/md-blog-test-' . bin2hex(random_bytes(8));
if (!mkdir($temporaryDirectory, 0700)) { fwrite(STDERR, "失敗: 一時ディレクトリを作成できません\n"); exit(1); }
try {
    file_put_contents($temporaryDirectory . '/bom.md', "\xEF\xBB\xBF---\ntitle: BOM記事\ndate: 2020-01-01\n---\n本文");
    file_put_contents($temporaryDirectory . '/TEST.MD', "---\ntitle: 大文字拡張子\ndate: 2020-01-02\n---\n本文");
    $temporaryBlog = new Blog($temporaryDirectory, new DateTimeZone('Asia/Tokyo'));
    $temporaryArticles = $temporaryBlog->all();
    $temporaryTitles = array_column($temporaryArticles, 'title');
    check(in_array('BOM記事', $temporaryTitles, true), 'BOM付き記事を読み込める');
    check(in_array('大文字拡張子', $temporaryTitles, true), '大文字の.MD拡張子を読み込める');
} finally {
    foreach (scandir($temporaryDirectory) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') unlink($temporaryDirectory . '/' . $entry);
    }
    rmdir($temporaryDirectory);
}
echo "全 {$passed} 件のテストに成功しました。\n";
