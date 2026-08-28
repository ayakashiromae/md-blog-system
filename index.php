<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/lib/Blog.php';
require_once __DIR__ . '/lib/Router.php';
require_once __DIR__ . '/lib/View.php';
require_once __DIR__ . '/vendor/Parsedown.php';

function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function url(string $path = ''): string { global $prefix; return ($prefix ?: '') . '/' . ltrim($path, '/'); }
function absoluteUrl(string $path = ''): string { global $config; return rtrim((string)$config['site']['base_url'], '/') . url($path); }
function articleUrl(array $a): string { return url(rawurlencode($a['slug']) . '/'); }
function normalizeBaseUrl(string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return '';
    $parts = parse_url($raw);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) return rtrim($raw, '/');
    $origin = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) $origin .= ':' . $parts['port'];
    return $origin;
}

function friendlyError(string $message): never {
    http_response_code(200);
    echo '<!doctype html><html lang="ja"><meta charset="UTF-8"><meta name="viewport" content="width=device-width"><title>設定が必要です</title><style>body{font-family:system-ui;max-width:720px;margin:4rem auto;padding:1rem;line-height:1.8}div{border:2px solid #c44;padding:1.5rem;border-radius:8px}</style><div><h1>ブログを表示する準備が必要です</h1><p>' . h($message) . '</p><p>README.md の「使い方」と config.ini の記入例を確認してください。</p></div></html>';
    exit;
}

$configPath = __DIR__ . '/config.ini';
if (!is_readable($configPath)) friendlyError('config.ini が見つからないか、読み取れません。config.example.ini をコピーして config.ini を作成してください。');
$iniWarning = null;
set_error_handler(function (int $severity, string $message) use (&$iniWarning): bool {
    $iniWarning = $message;
    return true;
});
try {
    $config = parse_ini_file($configPath, true, INI_SCANNER_TYPED);
} finally {
    restore_error_handler();
}
if ($iniWarning !== null) error_log('config.ini の読み込み警告: ' . $iniWarning);
if ($config === false || !isset($config['site'])) friendlyError('config.ini の書き方に誤りがあります。引用符やセクション名を確認してください。');
$config += ['author' => [], 'links' => [], 'theme' => [], 'tag_groups' => []];
$site = array_merge(['title'=>'Blog','description'=>'','base_url'=>'','path_prefix'=>'','language'=>'ja','timezone'=>'Asia/Tokyo','per_page'=>10,'other_group_label'=>'その他','tag_groups_open'=>false], $config['site']);
$site['base_url'] = normalizeBaseUrl((string)$site['base_url']);
$config['site'] = $site;
try { $timezone = new DateTimeZone((string)$site['timezone']); } catch (Throwable) { friendlyError('config.ini の timezone が正しくありません（例: Asia/Tokyo）。'); }
date_default_timezone_set($timezone->getName());
$prefix = Router::normalizePrefix((string)$site['path_prefix']);
$blog = new Blog(__DIR__ . '/articles', $timezone);
$view = new View(__DIR__ . '/templates');
$articles = $blog->all();
$route = Router::resolve($_SERVER['REQUEST_URI'] ?? '/', $prefix);

function tagsHtml(array $tags): string {
    $out = '';
    foreach ($tags as $tag) $out .= '<a class="tag" href="' . h(url('tag/' . rawurlencode($tag) . '/')) . '">' . h($tag) . '</a>';
    return $out;
}
function cardsHtml(array $items): string {
    if (!$items) return '<p class="empty">まだ記事がありません。articles/ に Markdown ファイルを置くと、ここに表示されます。</p>';
    $week = ['日','月','火','水','木','金','土']; $out = '<div class="cards">';
    foreach ($items as $a) {
        $date = $a['date'] ? new DateTimeImmutable($a['date']) : null;
        $dateHtml = $date ? '<strong>' . h($date->format('m/d')) . '</strong><small>' . $week[(int)$date->format('w')] . '曜日</small>' : '<strong>日付不明</strong>';
        $out .= '<article class="card"><a class="card-main" href="' . h(articleUrl($a)) . '"><time>' . $dateHtml . '</time><span><h2>' . h((string)$a['title']) . '</h2>' . ($a['description'] ? '<p>' . h((string)$a['description']) . '</p>' : '') . '</span></a><div class="card-tags">' . tagsHtml($a['tags']) . '</div></article>';
    }
    return $out . '</div>';
}
function tagsSectionHtml(array $articles, Blog $blog): string {
    global $config;
    $counts = $blog->tags($articles);
    $groupDefs = Blog::parseTagGroups($config['tag_groups'] ?? []);
    $out = '<section class="widget"><h2>タグ</h2>';
    if (!$groupDefs || !$counts) {
        $out .= '<div class="tag-cloud">';
        foreach ($counts as $tag=>$n) $out.='<a class="tag" href="'.h(url('tag/'.rawurlencode($tag).'/')).'">'.h($tag).' ('.$n.')</a>';
        return $out.'</div></section>';
    }
    $configuredLabel = $config['site']['other_group_label'] ?? '';
    $otherLabel = is_string($configuredLabel) && trim($configuredLabel) !== '' ? $configuredLabel : 'その他';
    $groups = Blog::groupTags($counts, $groupDefs, $otherLabel);
    $open = !empty($config['site']['tag_groups_open']) ? ' open' : '';
    foreach ($groups as $group=>$tags) {
        $tagSet = array_fill_keys(array_map(fn($tag) => Blog::tagComparisonKey((string)$tag), array_keys($tags)), true);
        $articleCount = 0;
        foreach ($articles as $article) foreach ($article['tags'] as $tag) {
            if (isset($tagSet[Blog::tagComparisonKey((string)$tag)])) { $articleCount++; break; }
        }
        $out .= '<details class="tag-group"'.$open.'><summary>'.h($group).' ('.$articleCount.')</summary><div class="tag-cloud">';
        foreach ($tags as $tag=>$n) $out.='<a class="tag" href="'.h(url('tag/'.rawurlencode($tag).'/')).'">'.h($tag).' ('.$n.')</a>';
        $out .= '</div></details>';
    }
    return $out.'</section>';
}
function sidebarHtml(array $articles, Blog $blog): string {
    global $config;
    $author = $config['author']; $out = '';
    if (($author['name'] ?? '') !== '' || ($author['bio'] ?? '') !== '' || ($author['icon'] ?? '') !== '') {
        $out .= '<section class="widget profile"><h2>プロフィール</h2>';
        if (($author['icon'] ?? '') !== '') $out .= '<img src="' . h(url('uploads/' . rawurlencode(basename((string)$author['icon'])))) . '" alt="">';
        $out .= '<strong>' . h((string)($author['name'] ?? '')) . '</strong><p>' . nl2br(h((string)($author['bio'] ?? ''))) . '</p></section>';
    }
    $dayCounts=[]; foreach($articles as $a) if($a['date']) $dayCounts[$a['date']] = ($dayCounts[$a['date']]??0)+1;
    $calendarArticles=[]; foreach($articles as $a) if($a['date']) $calendarArticles[$a['date']] = $dayCounts[$a['date']]>1 ? url('day/'.$a['date'].'/') : articleUrl($a);
    $out .= '<section class="widget calendar" data-days="' . h(json_encode($calendarArticles, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?: '{}') . '"><div class="calendar-head"><button type="button" data-prev aria-label="前月">‹</button><h2>カレンダー</h2><button type="button" data-next aria-label="次月">›</button></div><div data-calendar></div></section>';
    $out .= '<section class="widget"><h2>最新記事</h2><ul>'; foreach(array_slice($articles,0,5) as $a) $out.='<li><a href="'.h(articleUrl($a)).'">'.h((string)$a['title']).'</a></li>'; $out.='</ul></section>';
    $out .= '<section class="widget"><h2>月別アーカイブ</h2><ul>'; foreach($blog->archives($articles) as $m=>$n) $out.='<li><a href="'.h(url('archive/'.$m.'/')).'">'.h($m).' ('.$n.')</a></li>'; $out.='</ul></section>';
    return $out . tagsSectionHtml($articles, $blog);
}
function renderPage(string $content, string $title, string $canonical): never {
    global $view,$site,$config,$articles,$blog;
    $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($config['theme']['accent']??'')) ? $config['theme']['accent'] : '#1f8a4c';
    $fontClass = ($config['theme']['font']??'system') === 'serif' ? 'font-serif' : 'font-system';
    $links=''; foreach($config['links'] as $label=>$href) {
        $href = (string)$href;
        $scheme = strtolower((string)parse_url($href, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https', 'mailto'], true)) {
            error_log('[links] 未対応のURLスキームのためリンクを無視しました: ' . (string)$label);
            continue;
        }
        $links.='<a href="'.h($href).'">'.h((string)$label).'</a> ';
    }
    echo $view->render('layout', ['language'=>(string)$site['language'],'pageTitle'=>$title,'siteTitle'=>(string)$site['title'],'description'=>(string)$site['description'],'canonical'=>$canonical,'feedUrl'=>absoluteUrl('feed.xml'),'assetBase'=>url('assets/'),'homeUrl'=>url(),'accentColor'=>$accent,'fontClass'=>$fontClass,'content'=>$content,'sidebar'=>sidebarHtml($articles,$blog),'links'=>$links]); exit;
}
function notFound(): never { http_response_code(404); renderPage('<section><h1>ページが見つかりません</h1><p>URLを確認するか、トップページへ戻ってください。</p></section>','ページが見つかりません',absoluteUrl()); }

if ($route['name'] === 'feed') {
    header('Content-Type: application/rss+xml; charset=UTF-8');
    $xml='<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>'.h((string)$site['title']).'</title><link>'.h(absoluteUrl()).'</link><description>'.h((string)$site['description']).'</description>';
    foreach(array_slice($articles,0,20) as $a){$description=(string)($a['description']?:mb_substr(trim(strip_tags(Parsedown::instance()->setSafeMode(true)->text($a['body']))),0,200));$xml.='<item><title>'.h((string)$a['title']).'</title><link>'.h(absoluteUrl(rawurlencode($a['slug']).'/')).'</link><guid>'.h(absoluteUrl(rawurlencode($a['slug']).'/')).'</guid>'.($a['date']?'<pubDate>'.(new DateTimeImmutable($a['date'],$timezone))->format(DATE_RSS).'</pubDate>':'').'<description>'.h($description).'</description></item>';}
    echo $xml.'</channel></rss>'; exit;
}
if ($route['name'] === 'article') {
    $article=$blog->find($route['slug']); if(!$article) notFound();
    $html=Parsedown::instance()->setSafeMode(true)->text($article['body']);
    $uploads=h(url('uploads/')); $html=preg_replace_callback('#(<img\b[^>]*\bsrc=")([^"/][^"]*)#i',fn($m)=>$m[1].(preg_match('#^(?:https?:|data:)#i',$m[2])?$m[2]:$uploads.$m[2]),$html)??$html;
    $content=$view->render('article',['title'=>(string)$article['title'],'date'=>$article['date']??'日付不明','tags'=>tagsHtml($article['tags']),'body'=>$html]);
    renderPage($content,(string)$article['title'].' | '.$site['title'],absoluteUrl(rawurlencode($article['slug']).'/'));
}
if (in_array($route['name'],['day','tag','archive'],true)) {
    if($route['name']==='day'){$filtered=array_values(array_filter($articles,fn($a)=>$a['date']===$route['date']));$heading=$route['date'].' の記事';}
    elseif($route['name']==='tag'){$routeTagKey=Blog::tagComparisonKey($route['tag']);$filtered=array_values(array_filter($articles,fn($a)=>in_array($routeTagKey,array_map(fn($t)=>Blog::tagComparisonKey((string)$t),$a['tags']),true)));$heading='タグ: '.$route['tag'];}
    else{$filtered=array_values(array_filter($articles,fn($a)=>$a['date']&&str_starts_with($a['date'],$route['month'])));$heading=$route['month'].' の記事';}
    if(!$filtered) notFound(); $content=$view->render('day',['heading'=>$heading,'articles'=>cardsHtml($filtered)]); renderPage($content,$heading.' | '.$site['title'],absoluteUrl(ltrim(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)??'','/')));
}
if ($route['name'] !== 'index') notFound();
$perPage=max(1,(int)$site['per_page']); $page=$route['page']; $pages=max(1,(int)ceil(count($articles)/$perPage)); if($page>$pages) notFound();
$slice=array_slice($articles,($page-1)*$perPage,$perPage); $pager=''; if($pages>1){$pager='<nav class="pager">';for($i=1;$i<=$pages;$i++)$pager.='<a'.($i===$page?' aria-current="page"':'').' href="'.h($i===1?url():url('page/'.$i.'/')).'">'.$i.'</a>';$pager.='</nav>';}
$content=$view->render('index',['heading'=>(string)$site['title'],'description'=>(string)$site['description'],'articles'=>cardsHtml($slice),'pager'=>$pager]); renderPage($content,($page>1?'ページ '.$page.' | ':'').$site['title'],absoluteUrl($page===1?'':'page/'.$page.'/'));
