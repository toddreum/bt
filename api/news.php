<?php
/**
 * BirdTurds Conservative Truth News API
 * v44.3.98 - Added debug mode, better error handling
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, must-revalidate');

// Debug mode - add ?debug=1 to see errors
$DEBUG = isset($_GET['debug']);
if ($DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
}

ini_set('max_execution_time', 30); // Longer timeout

define('CACHE_DIR', __DIR__ . '/cache');
define('CACHE_TTL', 30);
define('FEED_CACHE_TTL', 300);
define('MAX_ARTICLES', 500);

date_default_timezone_set('America/Chicago');

// Ensure cache directory exists
if (!is_dir(CACHE_DIR)) {
    if (!@mkdir(CACHE_DIR, 0755, true)) {
        echo json_encode(['ok' => false, 'error' => 'Cannot create cache directory', 'articles' => []]);
        exit;
    }
}

// TOP 30 FASTEST/MOST RELIABLE FEEDS (reduced from 150+ for speed)
$FEED_URLS = [
  "https://feeds.feedburner.com/breitbart",
  "https://www.dailysignal.com/feed/",
  "https://thefederalist.com/feed/",
  "https://www.nationalreview.com/feed/",
  "https://freebeacon.com/feed/",
  "https://redstate.com/feed",
  "https://www.theblaze.com/rss",
  "https://www.thegatewaypundit.com/feed/",
  "https://dailycaller.com/feed/",
  "https://www.westernjournal.com/feed/",
  "https://pjmedia.com/feed",
  "https://www.dailywire.com/feeds/rss.xml",
  "https://townhall.com/rss/columnists/",
  "https://justthenews.com/rss.xml",
  "https://thepostmillennial.com/rss",
  "https://www.newsmax.com/rss/Newsmax-National/16/",
  "https://amgreatness.com/feed/",
  "https://revolver.news/feed/",
  "https://twitchy.com/feed/",
  "https://www.bizpacreview.com/feed/",
  "https://citizenfreepress.com/feed",
  "https://www.lifesitenews.com/feed/",
  "https://humanevents.com/index.rss",
  "https://therightscoop.com/feed/",
  "https://ijr.com/feed/",
  "https://www.wnd.com/feed/",
  "https://newsbusters.org/blog/feed",
  "https://www.judicialwatch.org/feed/",
  "https://www.washingtontimes.com/rss/headlines/news/politics/",
  "https://feeds.feedburner.com/americanthinker"
];

$BLOCK_HOSTS = ['facebook.com','instagram.com','tiktok.com','youtube.com','rumble.com','amazon.com','spotify.com'];
$SPAM_WORDS = ['giveaway','sweepstakes','free iphone','click here','limited time','buy now'];

// Check cache first
$cacheFile = CACHE_DIR . '/news_fast.json';
if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < CACHE_TTL)) {
    readfile($cacheFile);
    exit;
}

// PARALLEL FETCH using curl_multi
$allArticles = fetchAllFeedsParallel($FEED_URLS);

// Debug info
if ($DEBUG) {
    echo json_encode([
        'debug' => true,
        'feeds_count' => count($FEED_URLS),
        'articles_before_sort' => count($allArticles),
        'cache_dir' => CACHE_DIR,
        'cache_writable' => is_writable(CACHE_DIR),
        'php_version' => PHP_VERSION,
        'curl_available' => function_exists('curl_init')
    ]);
    exit;
}

// If no articles loaded, try fallback
if (count($allArticles) === 0) {
    // Try loading from any cached feeds
    foreach ($FEED_URLS as $url) {
        $feedCache = CACHE_DIR . '/feed_' . md5($url) . '.json';
        if (file_exists($feedCache)) {
            $cached = @json_decode(file_get_contents($feedCache), true);
            if ($cached && is_array($cached)) {
                $allArticles = array_merge($allArticles, $cached);
            }
        }
    }
}

// Still no articles? Return error
if (count($allArticles) === 0) {
    echo json_encode(['ok' => false, 'error' => 'No feeds loaded', 'count' => 0, 'articles' => []]);
    exit;
}

usort($allArticles, fn($a, $b) => $b['ts'] - $a['ts']);
$allArticles = dedupe($allArticles);
$allArticles = spreadSources($allArticles, 20);
$allArticles = array_slice($allArticles, 0, MAX_ARTICLES);

$out = json_encode(['ok' => true, 'count' => count($allArticles), 'articles' => $allArticles], JSON_UNESCAPED_SLASHES);
@file_put_contents($cacheFile, $out);
echo $out;

// PARALLEL FETCH - Much faster!
function fetchAllFeedsParallel($urls) {
    $mh = curl_multi_init();
    $handles = [];
    
    foreach ($urls as $i => $url) {
        // Check feed cache first
        $feedCache = CACHE_DIR . '/feed_' . md5($url) . '.json';
        if (file_exists($feedCache) && (time() - filemtime($feedCache) < FEED_CACHE_TTL)) {
            continue; // Will load from cache after
        }
        
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3, // 3 second timeout per feed
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'Mozilla/5.0 Chrome/120.0.0.0',
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = ['ch' => $ch, 'url' => $url];
    }
    
    // Execute all requests in parallel
    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh);
    } while ($running > 0);
    
    $allArticles = [];
    
    // Process results
    foreach ($handles as $i => $h) {
        $content = curl_multi_getcontent($h['ch']);
        curl_multi_remove_handle($mh, $h['ch']);
        curl_close($h['ch']);
        
        if ($content) {
            $articles = parseFeed($content, $h['url']);
            if ($articles) {
                $allArticles = array_merge($allArticles, $articles);
                // Cache this feed
                @file_put_contents(CACHE_DIR . '/feed_' . md5($h['url']) . '.json', json_encode($articles));
            }
        }
    }
    
    curl_multi_close($mh);
    
    // Load cached feeds
    foreach ($urls as $url) {
        $feedCache = CACHE_DIR . '/feed_' . md5($url) . '.json';
        if (file_exists($feedCache)) {
            $cached = json_decode(file_get_contents($feedCache), true);
            if ($cached) $allArticles = array_merge($allArticles, $cached);
        }
    }
    
    return $allArticles;
}

function parseFeed($content, $url) {
    global $BLOCK_HOSTS, $SPAM_WORDS;
    
    if (substr($content, 0, 2) === "\x1f\x8b") $content = @gzdecode($content);
    
    libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($content);
    if (!$xml) return [];
    
    $items = $xml->channel->item ?? $xml->entry ?? [];
    $source = trim((string)($xml->channel->title ?? $xml->title ?? ''));
    $isCFP = stripos($url, 'citizenfreepress') !== false;
    
    $articles = [];
    foreach ($items as $item) {
        $a = parseItem($item, $source, $isCFP);
        if ($a) $articles[] = $a;
    }
    
    return $articles;
}

function parseItem($item, $feedSource, $isCFP) {
    global $BLOCK_HOSTS, $SPAM_WORDS;
    
    $link = '';
    if (isset($item->link)) {
        if (is_object($item->link)) {
            foreach ($item->link as $l) { if (isset($l['href'])) { $link = (string)$l['href']; break; } }
        } else {
            $link = trim((string)$item->link);
        }
    }
    if (!$link) return null;
    
    $parsed = @parse_url($link);
    $host = strtolower($parsed['host'] ?? '');
    
    foreach ($BLOCK_HOSTS as $b) { if (stripos($host, $b) !== false) return null; }
    
    $title = trim(strip_tags(html_entity_decode((string)($item->title ?? ''), ENT_QUOTES, 'UTF-8')));
    $title = preg_replace('/\s+/', ' ', $title);
    if (strlen($title) < 15) return null;
    
    $tl = strtolower($title);
    foreach ($SPAM_WORDS as $s) { if (stripos($tl, $s) !== false) return null; }
    
    $ts = time();
    foreach (['pubDate', 'published', 'updated'] as $f) {
        if (isset($item->$f) && ($t = strtotime((string)$item->$f))) { $ts = $t; break; }
    }
    // FIX v44.3.98: Relaxed date filter - allow articles from last 30 days minimum
    $thirtyDaysAgo = strtotime('-30 days');
    if ($ts < $thirtyDaysAgo) return null;
    
    $excerpt = '';
    foreach (['description', 'summary'] as $f) {
        if (isset($item->$f)) { $excerpt = (string)$item->$f; break; }
    }
    $excerpt = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($excerpt, ENT_QUOTES, 'UTF-8'))));
    $excerpt = mb_substr($excerpt, 0, 200);
    
    $img = getImage($item);
    $src = getSource($host, $feedSource, $isCFP);
    
    $d = date('j', $ts);
    $s = 'th';
    if (!in_array($d % 100, [11,12,13])) {
        switch ($d % 10) { case 1: $s='st'; break; case 2: $s='nd'; break; case 3: $s='rd'; break; }
    }
    $date = date('M.', $ts) . ' ' . $d . $s . ', ' . date('Y', $ts);
    
    return [
        'title' => $title,
        'link' => $link,
        'originalLink' => $link,
        'date' => $date,
        'ts' => $ts,
        'excerpt' => $excerpt,
        'image' => $img,
        'source' => $src
    ];
}

function getImage($item) {
    $ns = $item->getNamespaces(true);
    if (isset($ns['media'])) {
        $m = $item->children($ns['media']);
        if (isset($m->content['url'])) return (string)$m->content['url'];
        if (isset($m->thumbnail['url'])) return (string)$m->thumbnail['url'];
    }
    if (isset($item->enclosure['url'])) {
        $type = (string)($item->enclosure['type'] ?? '');
        if (stripos($type, 'image') !== false) return (string)$item->enclosure['url'];
    }
    $desc = (string)($item->description ?? '');
    if (preg_match('/<img[^>]+src=["\']([^"\']+)["\']/', $desc, $m)) return $m[1];
    return '';
}

function getSource($host, $feed, $isCFP) {
    if ($isCFP) return 'CFP';
    $map = [
        'breitbart.com'=>'Breitbart','dailysignal.com'=>'Daily Signal','thefederalist.com'=>'Federalist',
        'nationalreview.com'=>'NatReview','townhall.com'=>'Townhall','freebeacon.com'=>'Free Beacon',
        'newsmax.com'=>'Newsmax','justthenews.com'=>'JustTheNews','redstate.com'=>'RedState',
        'theblaze.com'=>'The Blaze','thegatewaypundit.com'=>'Gateway Pundit','dailycaller.com'=>'Daily Caller',
        'westernjournal.com'=>'Western Journal','pjmedia.com'=>'PJ Media','dailywire.com'=>'Daily Wire',
        'revolver.news'=>'Revolver','citizenfreepress.com'=>'CFP','lifesitenews.com'=>'LifeSite',
        'humanevents.com'=>'Human Events','wnd.com'=>'WND','bizpacreview.com'=>'BizPac',
        'newsbusters.org'=>'NewsBusters','judicialwatch.org'=>'Judicial Watch','washingtontimes.com'=>'Wash Times',
        'americanthinker.com'=>'Am Thinker','thepostmillennial.com'=>'Post Millennial','amgreatness.com'=>'Am Greatness'
    ];
    foreach ($map as $d => $n) { if (stripos($host, $d) !== false) return $n; }
    $clean = preg_replace('/^www\./', '', $host);
    return ucfirst(explode('.', $clean)[0] ?? 'News');
}

function dedupe($articles) {
    $seen = [];
    $out = [];
    foreach ($articles as $a) {
        $hash = md5(strtolower(preg_replace('/[^a-z0-9]/', '', substr($a['title'], 0, 50))));
        if (isset($seen[$hash])) continue;
        $seen[$hash] = true;
        $out[] = $a;
    }
    return $out;
}

function spreadSources($articles, $gap = 20) {
    $result = [];
    $recent = [];
    $pending = $articles;
    
    while (count($pending) > 0) {
        $found = false;
        for ($i = 0; $i < min(count($pending), 50); $i++) {
            if (!in_array($pending[$i]['source'], array_slice($recent, -$gap))) {
                $result[] = $pending[$i];
                $recent[] = $pending[$i]['source'];
                array_splice($pending, $i, 1);
                $found = true;
                break;
            }
        }
        if (!$found && count($pending) > 0) {
            $result[] = array_shift($pending);
            $recent[] = $result[count($result) - 1]['source'];
        }
    }
    return $result;
}
