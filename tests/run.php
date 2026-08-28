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

check(Blog::parseTagGroups([]) === [], 'グループ定義がなければ空配列になる');
$groupDefs = Blog::parseTagGroups(['執筆' => 'PHP, Markdown', '技術' => 'AI, Rust', '空' => 'Go']);
$grouped = Blog::groupTags(['Markdown'=>2, 'PHP'=>4, 'ai'=>3, '近況'=>1], $groupDefs);
check($grouped['執筆'] === ['PHP'=>4, 'Markdown'=>2] && $grouped['技術'] === ['ai'=>3] && $grouped['その他'] === ['近況'=>1], '複数グループとその他を件数降順にグループ化できる');
check(isset($grouped['技術']['ai']), 'タグ名の大文字小文字を区別せずマッチする');
check(array_keys($grouped) === ['執筆', '技術', 'その他'], 'グループは定義順でその他が最後になる');
check(!isset($grouped['空']), '該当タグがないグループは除外される');
check(Blog::groupTags(['未定義'=>2], ['定義済み'=>['PHP']], '分類外') === ['分類外'=>['未定義'=>2]], '未定義タグはカスタムラベルのその他グループに入る');

$oldErrorLog = ini_get('error_log');
$errorLog = tempnam(sys_get_temp_dir(), 'md-blog-error-');
if ($errorLog === false) { fwrite(STDERR, "失敗: エラーログ用ファイルを作成できません\n"); exit(1); }
try {
    ini_set('error_log', $errorLog);
    $duplicate = Blog::groupTags(['PHP'=>2], ['最初'=>['PHP'], '次'=>['php']]);
    $warning = file_get_contents($errorLog);
    check($duplicate === ['最初'=>['PHP'=>2]], '重複定義は最初のグループを採用する');
    check(is_string($warning) && str_contains($warning, '[tag_groups] タグ「php」は複数のグループに定義されています。'), '重複定義をerror_logで警告する');
} finally {
    ini_set('error_log', is_string($oldErrorLog) ? $oldErrorLog : '');
    unlink($errorLog);
}

check(Blog::parseTags('　メモ　, PHP') === ['メモ', 'PHP'], '全角スペース(U+3000)を含むタグをトリムできる');
check(Blog::parseTags("\u{00A0}近況\u{00A0}, PHP") === ['近況', 'PHP'], 'NBSP(U+00A0)を含むタグをトリムできる');

$groupDefsWide = Blog::parseTagGroups(['雑記' => '　メモ　, PHP']);
check($groupDefsWide === ['雑記' => ['メモ', 'PHP']], 'グループ定義側の全角スペースもトリムされる');
$groupedWide = Blog::groupTags(['メモ' => 3], $groupDefsWide);
check(isset($groupedWide['雑記']) && array_key_exists('メモ', $groupedWide['雑記']), '"　メモ　" のように全角スペース入りで定義したタグがグループに正しく分類される');

$groupDefsKana = Blog::parseTagGroups(['開発' => 'Markdown']);
$groupedKana = Blog::groupTags(['ＭＡＲＫＤＯＷＮ' => 2], $groupDefsKana);
check(isset($groupedKana['開発']) && array_key_exists('ＭＡＲＫＤＯＷＮ', $groupedKana['開発']), '全角「ＭＡＲＫＤＯＷＮ」が半角「Markdown」と同一視されてグループに入る(表示名は元の全角のまま)');
check(!isset($groupedKana['その他']), '全角/半角を無視して判定するため未分類の「その他」に落ちない');

echo "全 {$passed} 件のテストに成功しました。\n";
