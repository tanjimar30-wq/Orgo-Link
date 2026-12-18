<?php
declare(strict_types=1);
/* Local image previews, generated on demand when GD is available. */
if (isset($_GET['thumb'])) {
    $name=(string)$_GET['thumb'];
    if (!preg_match('/^[a-f0-9]{36}\.(jpg|png|webp)$/D',$name)) {http_response_code(404);exit;}
    $src=__DIR__.'/uploads/'.$name;
    if (!is_file($src)) {http_response_code(404);exit;}
    $cache=__DIR__.'/uploads/thumbs'; $dst=$cache.'/'.pathinfo($name,PATHINFO_FILENAME).'.jpg';
    if (!is_file($dst) && function_exists('imagecreatefromstring')) {
        $bytes=file_get_contents($src); $im=$bytes!==false?@imagecreatefromstring($bytes):false;
        if ($im) {
            $w=imagesx($im);$h=imagesy($im);$scale=min(1,1080/max($w,$h));
            $out=imagecreatetruecolor(max(1,(int)($w*$scale)),max(1,(int)($h*$scale)));
            imagefill($out,0,0,imagecolorallocate($out,255,255,255));
            imagecopyresampled($out,$im,0,0,0,0,imagesx($out),imagesy($out),$w,$h);
            if (is_dir($cache)||@mkdir($cache,0755,true)) @imagejpeg($out,$dst,82);
            imagedestroy($out);
        }
        if ($im) imagedestroy($im);
    }
    $file=is_file($dst)?$dst:$src;
    header('Content-Type: '.($file===$dst?'image/jpeg':(['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][pathinfo($name,PATHINFO_EXTENSION)])));
    header('Cache-Control: public, max-age=604800, immutable');readfile($file);exit;
}
function thumbUrl(string $url): string {
    return preg_match('~^uploads/([a-f0-9]{36}\.(?:jpg|png|webp))$~D',$url,$m)?'?thumb='.rawurlencode($m[1]):$url;
}

/* ---------- LOGO (SVG) ---------- */
if (isset($_GET['logo'])) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=31536000');
    echo '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0f9b8e"/><stop offset="1" stop-color="#7b3fe4"/></linearGradient></defs><rect width="64" height="64" rx="16" fill="url(#g)"/><text x="32" y="43" font-family="Arial,Helvetica,sans-serif" font-size="28" font-weight="800" fill="#fff" text-anchor="middle">OL</text></svg>';
    exit;
}

/* ---------- DEFAULT OG JPEG IMAGE ---------- */
if (isset($_GET['ogimg'])) {
    $cache = __DIR__ . '/og_default.jpg';
    if (!is_file($cache)) {
        if (function_exists('imagecreatetruecolor')) {
            $w = 600; $h = 315;
            $im = imagecreatetruecolor($w, $h);
            for ($y = 0; $y < $h; $y++) {
                $col = imagecolorallocate($im, (int)(10 + 20 * ($y / $h)), (int)(40 + 120 * ($y / $h)), (int)(80 + 100 * ($y / $h)));
                imageline($im, 0, $y, $w, $y, $col);
            }
            $white = imagecolorallocate($im, 255, 255, 255);
            $cyan = imagecolorallocate($im, 125, 245, 229);
            imagestring($im, 5, 135, 110, 'ORGO LINK', $white);
            imagestring($im, 3, 185, 155, 'Social Community & News', $cyan);
            imagestring($im, 3, 200, 185, 'Fast · Secure · Modern', $white);
            imagejpeg($im, $cache, 90);
            imagedestroy($im);
        } else {
            file_put_contents($cache, base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
        }
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    readfile($cache);
    exit;
}

session_start();
date_default_timezone_set('Asia/Dhaka');

/* ---------- DATABASE ---------- */
$db = new PDO('sqlite:' . __DIR__ . '/.freeder.sqlite');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');
$db->exec('PRAGMA busy_timeout = 5000');
try { $db->query('PRAGMA journal_mode = WAL')->fetch(); } catch (Throwable $e) {}

$db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, name TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password TEXT NOT NULL, bio TEXT NOT NULL DEFAULT '', color TEXT NOT NULL DEFAULT '#1877f2', role TEXT NOT NULL DEFAULT 'member', status TEXT NOT NULL DEFAULT 'active', avatar_url TEXT NOT NULL DEFAULT '', cover_url TEXT NOT NULL DEFAULT '', location TEXT NOT NULL DEFAULT '', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS pages(id INTEGER PRIMARY KEY, name TEXT NOT NULL, description TEXT NOT NULL DEFAULT '', logo_url TEXT NOT NULL DEFAULT '', created_by INTEGER NOT NULL REFERENCES users(id), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS page_follows(user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,page_id INTEGER NOT NULL REFERENCES pages(id) ON DELETE CASCADE,PRIMARY KEY(user_id,page_id));
CREATE TABLE IF NOT EXISTS posts(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, page_id INTEGER NULL REFERENCES pages(id) ON DELETE CASCADE, body TEXT NOT NULL, image_url TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'visible', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS likes(user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE, PRIMARY KEY(user_id,post_id));
CREATE TABLE IF NOT EXISTS follows(follower_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, followed_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, PRIMARY KEY(follower_id,followed_id));
CREATE TABLE IF NOT EXISTS comments(id INTEGER PRIMARY KEY, post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, parent_id INTEGER NULL REFERENCES comments(id) ON DELETE CASCADE, body TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'visible', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY, reporter_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, item_type TEXT NOT NULL, item_id INTEGER NOT NULL, reason TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'open', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS listings(id INTEGER PRIMARY KEY,seller_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,title TEXT NOT NULL,description TEXT NOT NULL,price REAL NOT NULL,image_url TEXT NOT NULL DEFAULT '',status TEXT NOT NULL DEFAULT 'active',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS conversations(id INTEGER PRIMARY KEY,user_a INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,user_b INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,status TEXT NOT NULL DEFAULT 'active',UNIQUE(user_a,user_b));
CREATE TABLE IF NOT EXISTS message_requests(id INTEGER PRIMARY KEY,sender_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,recipient_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,body TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS messages(id INTEGER PRIMARY KEY,conversation_id INTEGER NOT NULL REFERENCES conversations(id) ON DELETE CASCADE,sender_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,body TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT NOT NULL DEFAULT '');
CREATE TABLE IF NOT EXISTS video_views(id INTEGER PRIMARY KEY, post_id INTEGER NOT NULL REFERENCES posts(id) ON DELETE CASCADE, owner_id INTEGER NOT NULL, viewer_id INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS monetization_apps(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE, nid_number TEXT NOT NULL DEFAULT '', mobile TEXT NOT NULL DEFAULT '', mfs_number TEXT NOT NULL DEFAULT '', mfs_company TEXT NOT NULL DEFAULT '', nid_image TEXT NOT NULL DEFAULT '', status TEXT NOT NULL DEFAULT 'pending', invited_by INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS notifications(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, actor_id INTEGER NULL, type TEXT NOT NULL DEFAULT '', item_id INTEGER NULL, message TEXT NOT NULL, link TEXT NOT NULL DEFAULT '', is_read INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS ads(id INTEGER PRIMARY KEY, title TEXT NOT NULL DEFAULT '', ad_type TEXT NOT NULL DEFAULT 'image', image_url TEXT NOT NULL DEFAULT '', ad_width INTEGER NOT NULL DEFAULT 300, ad_height INTEGER NOT NULL DEFAULT 250, target_url TEXT NOT NULL DEFAULT '', adsense_code TEXT NOT NULL DEFAULT '', placement TEXT NOT NULL DEFAULT 'feed', active INTEGER NOT NULL DEFAULT 1, clicks INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE IF NOT EXISTS ad_impressions(id INTEGER PRIMARY KEY, ad_id INTEGER NOT NULL REFERENCES ads(id) ON DELETE CASCADE, post_owner_id INTEGER NULL, viewer_id INTEGER NULL, placement TEXT NOT NULL DEFAULT 'feed', created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);");

$db->exec("INSERT OR IGNORE INTO settings(k,v) VALUES
  ('active_users','10000'),
  ('apk_url',''),
  ('site_desc','আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হন — দ্রুত, নিরাপদ ও সুন্দর।'),
  ('site_title','ORGO LINK'),
  ('mon_min_followers','5000'),
  ('mon_min_video_views','500000'),
  ('mon_days','30'),
  ('ad_frequency','4'),
  ('ad_payout_shows','1000'),
  ('ad_payout_amount','50'),
  ('adsense_global_code','')");

function addCols(PDO $db, string $t, array $c): void {
    $have = array_column($db->query("PRAGMA table_info($t)")->fetchAll(), 'name');
    foreach ($c as $n => $d) if (!in_array($n, $have, true)) $db->exec("ALTER TABLE $t ADD COLUMN $n $d");
}
$T = "TEXT NOT NULL DEFAULT ''";
addCols($db, 'users', ['avatar_url' => $T, 'cover_url' => $T, 'location' => $T, 'work' => $T, 'education' => $T, 'hometown' => $T, 'website' => $T, 'post_vis' => "TEXT NOT NULL DEFAULT 'public'", 'comment_vis' => "TEXT NOT NULL DEFAULT 'everyone'", 'msg_vis' => "TEXT NOT NULL DEFAULT 'everyone'", 'about_vis' => "TEXT NOT NULL DEFAULT 'public'", 'friend_vis' => "TEXT NOT NULL DEFAULT 'public'", 'search_vis' => "TEXT NOT NULL DEFAULT 'everyone'"]);
addCols($db, 'pages', ['cover_url' => $T, 'category' => $T, 'website' => $T, 'address' => $T, 'phone' => $T]);
addCols($db, 'posts', ['page_id' => 'INTEGER NULL', 'shared_post_id' => 'INTEGER NULL']);
addCols($db, 'listings', ['category' => "TEXT NOT NULL DEFAULT 'অন্যান্য'"]);
addCols($db, 'messages', ['kind' => "TEXT NOT NULL DEFAULT 'text'", 'listing_id' => 'INTEGER NULL', 'offer_price' => 'REAL NULL', 'image_url' => $T, 'read_at' => 'TEXT NULL']);
$db->exec('CREATE TABLE IF NOT EXISTS blocks(blocker_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, blocked_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE, PRIMARY KEY(blocker_id,blocked_id))');
$db->exec('CREATE INDEX IF NOT EXISTS i_msg ON messages(conversation_id,id); CREATE INDEX IF NOT EXISTS i_cm ON comments(post_id,id); CREATE INDEX IF NOT EXISTS i_post ON posts(page_id,user_id,id); CREATE INDEX IF NOT EXISTS i_vv ON video_views(owner_id,created_at); CREATE INDEX IF NOT EXISTS i_notif ON notifications(user_id,is_read,id); CREATE INDEX IF NOT EXISTS i_adimp ON ad_impressions(post_owner_id,created_at)');

if ((int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
    $seed = $db->prepare('INSERT INTO users(name,username,email,password,bio,color) VALUES(?,?,?,?,?,?)');
    foreach ([['Nadia Rahman','nadia','nadia@example.test','Finding small joys in ordinary days.','#8067d8'],['Arif Hasan','arif','arif@example.test','Books, tea, and better questions.','#e18b57'],['Mira Sen','mira','mira@example.test','Making things and learning as I go.','#4d9a85'],['Samiul Karim','samiul','samiul@example.test','A little more curious every day.','#d56579']] as $p)
        $seed->execute([$p[0], $p[1], $p[2], password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), $p[3], $p[4]]);
    $post = $db->prepare('INSERT INTO posts(user_id,body) VALUES(?,?)');
    foreach ([[1,'A good community starts with listening. What is something kind someone did for you this week?'],[2,'Weekend reading list: one book you would happily read again.'],[3,'Made time for a slow morning today.'],[4,'What are you learning lately?']] as $p) $post->execute($p);
}

/* ---------- HELPERS ---------- */
function e(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function go(string $to): never { header('Location: ' . $to); exit; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24)); return $_SESSION['csrf']; }
function flash(string $s): void { $_SESSION['flash'] = $s; }
function hid(string $action): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="' . e($action) . '">'; }
function jout(array $d, int $code = 200): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function baseUrl(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https://' : 'http://') . $host . ($dir ? $dir . '/' : '/');
}
function absUrl(string $path): string {
    if ($path === '') return '';
    if (preg_match('~^https?://~i', $path)) return $path;
    return baseUrl() . ltrim($path, '/');
}
function userUrl(string $username, int $id = 0): string {
    return $username !== '' ? '?u=' . rawurlencode($username) : '?page=profile&id=' . $id;
}
function postUrl(int $pid): string { return '?p=' . $pid; }
function pageUrl(int $pgid): string { return '?pg=' . $pgid; }
function itemUrl(int $id): string { return '?item=' . $id; }
function ago(string $ts): string {
    $t = strtotime($ts . ' UTC'); $d = time() - $t;
    if ($d < 60) return 'এইমাত্র'; if ($d < 3600) return intdiv($d, 60) . ' মিনিট'; if ($d < 86400) return intdiv($d, 3600) . ' ঘণ্টা';
    if ($d < 604800) return intdiv($d, 86400) . ' দিন'; return date('d M Y', $t);
}
function setting(PDO $db, string $k, string $def = ''): string {
    try {
        $q = $db->prepare('SELECT v FROM settings WHERE k=?');
        $q->execute([$k]);
        $r = $q->fetchColumn();
        return $r === false ? $def : (string)$r;
    } catch (Throwable $e) { return $def; }
}
function setSetting(PDO $db, string $k, string $v): void {
    $db->prepare('INSERT OR REPLACE INTO settings(k,v) VALUES(?,?)')->execute([$k, $v]);
}
function saveImage(string $key, bool $video = false): string {
    if (empty($_FILES[$key]) || $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$key]; $max = $video ? 100 : 8;
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('ফাইলটি সার্ভারের সীমার চেয়ে বড় (সীমা: ' . ini_get('upload_max_filesize') . ')।');
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > $max * 1024 * 1024) throw new RuntimeException($max . ' MB এর কম সাইজের ফাইল দিন।');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($video) $types += ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov'];
    if (!isset($types[$mime])) throw new RuntimeException($video ? 'JPG, PNG, WEBP ছবি অথবা MP4, WEBM, MOV ভিডিও দিন।' : 'JPG, PNG বা WEBP ছবি দিন।');
    $dir = __DIR__ . '/uploads'; if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('uploads ফোল্ডার তৈরি করা যায়নি।');
    $name = bin2hex(random_bytes(18)) . '.' . $types[$mime]; if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new RuntimeException('আপলোড ব্যর্থ হয়েছে।');
    return 'uploads/' . $name;
}
function media(string $url, string $cls, int $pid = 0): string {
    if (preg_match('/\.(mp4|webm|mov)$/i', $url)) {
        return '<div class="vidwrap" data-vpid="' . $pid . '"><video class="' . $cls . ' fbvid" src="' . e($url) . '" muted loop playsinline preload="metadata" controls controlsList="nodownload noplaybackrate noremoteplayback" disablePictureInPicture oncontextmenu="return false"></video><button type="button" class="vmute" title="সাউন্ড চালু/বন্ধ">🔇</button></div>';
    }
    return '<a href="' . e($url) . '" target="_blank" rel="noopener"><img class="' . $cls . '" loading="lazy" decoding="async" referrerpolicy="no-referrer" src="' . e(thumbUrl($url)) . '" alt=""></a>';
}
function isBlocked(PDO $db, int $a, int $b): bool { return cnt($db, 'SELECT COUNT(*) FROM blocks WHERE (blocker_id=? AND blocked_id=?) OR (blocker_id=? AND blocked_id=?)', [$a, $b, $b, $a]) > 0; }
function msgReason(PDO $db, int $from, int $to): string {
    if (isBlocked($db, $from, $to)) return 'এই ব্যবহারকারীকে মেসেজ পাঠানো যাবে না।';
    $q = $db->prepare('SELECT msg_vis FROM users WHERE id=?'); $q->execute([$to]); $v = (string)$q->fetchColumn();
    if ($v === 'nobody') return 'এই ব্যবহারকারী নতুন মেসেজ রিকোয়েস্ট নিচ্ছেন না।';
    if ($v === 'followers' && !cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$from, $to])) return 'শুধু ফলোয়াররা এঁকে মেসেজ রিকোয়েস্ট পাঠাতে পারে। আগে ফলো করুন।';
    return '';
}
function canCommentOn(PDO $db, int $meId, int $pid): bool {
    $q = $db->prepare("SELECT p.user_id,p.page_id,u.comment_vis FROM posts p JOIN users u ON u.id=p.user_id WHERE p.id=? AND p.status='visible'"); $q->execute([$pid]); $r = $q->fetch();
    if (!$r) return false; if ($r['page_id'] || (int)$r['user_id'] === $meId) return true;
    if (isBlocked($db, $meId, (int)$r['user_id']) || $r['comment_vis'] === 'nobody') return false;
    if ($r['comment_vis'] === 'followers') return cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$meId, (int)$r['user_id']]) > 0;
    return true;
}
function openConversation(PDO $db, int $one, int $two): int {
    $a = min($one, $two); $b = max($one, $two);
    $db->prepare('INSERT OR IGNORE INTO conversations(user_a,user_b) VALUES(?,?)')->execute([$a, $b]);
    $q = $db->prepare('SELECT id FROM conversations WHERE user_a=? AND user_b=?'); $q->execute([$a, $b]); return (int)$q->fetchColumn();
}
function av(array $u, string $cls = ''): string {
    if (!empty($u['avatar_url'])) return '<img class="av ' . $cls . '" loading="lazy" decoding="async" src="' . e($u['avatar_url']) . '" alt="">';
    return '<span class="av ' . $cls . '" style="--av:' . e($u['color'] ?? '#1877f2') . '">' . e(mb_strtoupper(mb_substr((string)($u['name'] ?? '?'), 0, 1))) . '</span>';
}
function pgav(array $pg, string $cls = ''): string { return av(['name' => $pg['name'], 'avatar_url' => $pg['logo_url'], 'color' => '#42b72a'], $cls); }
function ic(string $n): string {
    $p = [
      'home' => 'M12 3 2 12h3v8h5v-6h4v6h5v-8h3z',
      'flag' => 'M5 3v18h2v-7h5.6l.4 2h7V5h-6.600L13 3z',
      'shop' => 'M4 4h16l2 6v2h-1v8H3v-8H2v-2zm2 8v6h5v-4h2v4h5v-6z',
      'chat' => 'M12 2C6.500 2 2 6 2 11c0 2.700 1.300 5.100 3.400 6.700V22l3.600-2c.9.2 1.900.3 3 .3 5.500 0 10-4 10-9s-4.500-9-10-9z',
      'bell' => 'M12 22a2 2 0 0 0 2-2h-4a2 2 0 0 0 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4a1.5 1.5 0 0 0-3 0v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z'
    ];
    return '<svg viewBox="0 0 24 24"><path d="' . $p[$n] . '"/></svg>';
}
function canManage(array $me, array $pg): bool { return $me['role'] === 'admin' || (int)$pg['created_by'] === $me['id']; }
function getPage(PDO $db, int $id): ?array { $q = $db->prepare('SELECT * FROM pages WHERE id=?'); $q->execute([$id]); return $q->fetch() ?: null; }
function cnt(PDO $db, string $sql, array $p): int { $q = $db->prepare($sql); $q->execute($p); return (int)$q->fetchColumn(); }
function url(string $v): string { $v = trim($v); if ($v !== '' && !preg_match('~^https?://~i', $v)) $v = 'https://' . $v; return mb_substr($v, 0, 200); }
function followBtn(string $kind, int $id, bool $on): string { return '<button type="button" class="btn' . ($on ? ' g' : '') . ' fbtn" data-kind="' . $kind . '" data-id="' . $id . '">' . ($on ? '✓ ফলো করছেন' : 'ফলো করুন') . '</button>'; }

function marketCategories(PDO $db): array {
    $defaults = ['মোবাইল ফোন','ল্যাপটপ/কম্পিউটার','মটর সাইকেল','গাড়ি','পোষা প্রাণী','ইলেকট্রনিক্স','ফ্যাশন','বাড়ি/ফ্ল্যাট','চাকরি','অন্যান্য'];
    $rows = $db->query("SELECT DISTINCT category FROM listings WHERE category!='' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_unique(array_merge($defaults, array_map('strval', $rows))));
}
function addNotif(PDO $db, int $userId, ?int $actorId, string $type, ?int $itemId, string $message, string $link): void {
    if ($userId <= 0 || ($actorId !== null && $userId === $actorId)) return;
    try {
        $db->prepare('INSERT INTO notifications(user_id,actor_id,type,item_id,message,link) VALUES(?,?,?,?,?,?)')
           ->execute([$userId, $actorId, $type, $itemId, $message, $link]);
    } catch (Throwable $e) {}
}
function notifCount(PDO $db, int $userId): int {
    return cnt($db, 'SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$userId]);
}
function videoViews30d(PDO $db, int $ownerId, int $days = 30): int {
    $cutoff = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    return cnt($db, 'SELECT COUNT(*) FROM video_views WHERE owner_id=? AND created_at>=?', [$ownerId, $cutoff]);
}
function adImpressionsCount(PDO $db, ?int $ownerId = null, int $days = 30): int {
    $cutoff = gmdate('Y-m-d H:i:s', time() - $days * 86400);
    if ($ownerId !== null) {
        return cnt($db, 'SELECT COUNT(*) FROM ad_impressions WHERE post_owner_id=? AND created_at>=?', [$ownerId, $cutoff]);
    }
    return cnt($db, 'SELECT COUNT(*) FROM ad_impressions WHERE created_at>=?', [$cutoff]);
}
function calcAdEarnings(int $shows, int $perShows, float $amount): float {
    if ($shows <= 0 || $perShows <= 0 || $amount <= 0) return 0.0;
    return round(($shows / $perShows) * $amount, 2);
}
function isImageUrl(string $u): bool {
    return $u !== '' && !preg_match('/\.(mp4|webm|mov)$/i', $u);
}

/* ---------- ADS RENDERER ---------- */
function fetchActiveAds(PDO $db, string $placement = 'feed'): array {
    $st = $db->prepare("SELECT * FROM ads WHERE active=1 AND (placement=? OR placement='all') ORDER BY id DESC");
    $st->execute([$placement]);
    return $st->fetchAll();
}
function renderAdCard(PDO $db, array $ad, int $ownerId = 0, string $placement = 'feed'): string {
    $aid = (int)$ad['id'];
    $w = max(80, min(1200, (int)($ad['ad_width'] ?? 300)));
    $h = max(40, min(900, (int)($ad['ad_height'] ?? 250)));
    $h = '<div class="card fb-ad-card" data-ad-id="' . $aid . '" data-owner-id="' . $ownerId . '" data-placement="' . e($placement) . '">';
    $h .= '<div class="fb-ad-top"><span class="fb-ad-badge">Sponsored · বিজ্ঞাপন</span><span class="fb-ad-size">' . $w . '×' . $h . '</span></div>';
    if (!empty($ad['title'])) $h .= '<div class="fb-ad-title">' . e($ad['title']) . '</div>';
    if (($ad['ad_type'] ?? 'image') === 'adsense') {
        $code = trim((string)($ad['adsense_code'] ?? ''));
        if ($code === '') $code = trim(setting($db, 'adsense_global_code', ''));
        $h .= '<div class="fb-ad-slot" style="min-height:' . min($h, 280) . 'px">' . ($code !== '' ? $code : '<div class="meta">Google AdSense কোড সেট করা হয়নি।</div>') . '</div>';
    } else {
        $img = (string)($ad['image_url'] ?? '');
        $target = (string)($ad['target_url'] ?? '');
        $clickHref = '?api=ad_click&id=' . $aid;
        $imgTag = '<img src="' . e(thumbUrl($img)) . '" alt="' . e($ad['title'] ?: 'Ad') . '" loading="lazy" decoding="async" style="width:100%;max-width:' . $w . 'px;aspect-ratio:' . $w . '/' . $h . ';object-fit:cover;border-radius:10px;display:block;margin:0 auto">';
        $h .= '<div class="fb-ad-media">';
        $h .= $target !== '' ? '<a href="' . e($clickHref) . '" target="_blank" rel="noopener sponsored">' . $imgTag . '</a>' : $imgTag;
        $h .= '</div>';
    }
    $h .= '</div>';
    return $h;
}

function fetchPosts(PDO $db, int $meId, string $where, array $params, int $limit = 30, bool $public = false): array {
    $mi = $meId;
    $sql = "SELECT p.*,u.name,u.username,u.color,u.avatar_url,u.comment_vis cvis,pg.name page_name,pg.logo_url page_logo,pg.created_by page_owner,
      (SELECT COUNT(*) FROM follows f WHERE f.follower_id=$mi AND f.followed_id=p.user_id) ifol,
      (SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id) likes,
      (SELECT COUNT(*) FROM comments c WHERE c.post_id=p.id AND c.status='visible') comments,
      (SELECT COUNT(*) FROM likes l WHERE l.post_id=p.id AND l.user_id=?) liked
      FROM posts p JOIN users u ON u.id=p.user_id LEFT JOIN pages pg ON pg.id=p.page_id
      WHERE p.status='visible' AND u.status='active' AND $where";
    if (!$public) {
        $sql .= " AND (p.page_id IS NOT NULL OR p.user_id=$mi OR ((u.post_vis='public' OR (u.post_vis='followers' AND EXISTS(SELECT 1 FROM follows f2 WHERE f2.follower_id=$mi AND f2.followed_id=u.id))) AND NOT EXISTS(SELECT 1 FROM blocks b WHERE (b.blocker_id=$mi AND b.blocked_id=u.id) OR (b.blocker_id=u.id AND b.blocked_id=$mi))))";
    }
    $sql .= " ORDER BY p.id DESC LIMIT $limit";
    $q = $db->prepare($sql); $q->execute(array_merge([$meId], $params)); return $q->fetchAll();
}
function feedWhere(int $meId, string $f): array {
    if ($f === 'following') return ['(p.user_id=? OR (p.page_id IS NULL AND p.user_id IN (SELECT followed_id FROM follows WHERE follower_id=?)) OR p.page_id IN (SELECT page_id FROM page_follows WHERE user_id=?))', [$meId, $meId, $meId]];
    return ['1=1', []];
}
function commentHtml(array $c, string $inner = ''): string {
    $top = empty($c['parent_id']);
    $uLink = userUrl((string)($c['username'] ?? ''), (int)$c['user_id']);
    return '<div class="cm" data-cid="' . (int)$c['id'] . '">' . av($c, 's') . '<div class="cmb"><div class="bub"><a class="nm" href="' . e($uLink) . '">' . e($c['name']) . '</a><div>' . nl2br(e($c['body'])) . '</div></div><div class="cmeta">' . e(ago($c['created_at'])) . ($top ? ' · <a href="#" class="rep-btn" data-cid="' . (int)$c['id'] . '">উত্তর দিন</a>' : '') . '</div>' . ($top ? '<div class="replies">' . $inner . '</div>' : '') . '</div></div>';
}
function renderSharedBox(PDO $db, int $sid): string {
    if (!$sid) return '';
    $q = $db->prepare("SELECT p.*,u.name,u.username,u.color,u.avatar_url,pg.name page_name,pg.logo_url page_logo FROM posts p JOIN users u ON u.id=p.user_id LEFT JOIN pages pg ON pg.id=p.page_id WHERE p.id=? AND p.status='visible'");
    $q->execute([$sid]); $sp = $q->fetch();
    if (!$sp) return '';
    $isP = !empty($sp['page_id']);
    $link = $isP ? pageUrl((int)$sp['page_id']) : userUrl((string)$sp['username'], (int)$sp['user_id']);
    $h = '<div class="sharedbox"><div class="ph">' . ($isP ? pgav(['name' => $sp['page_name'], 'logo_url' => $sp['page_logo']], 's') : av($sp, 's')) . '<div class="grow"><a class="nm" href="' . e($link) . '">' . e($isP ? $sp['page_name'] : $sp['name']) . '</a><div class="meta">' . e(ago($sp['created_at'])) . '</div></div></div>';
    if (trim((string)$sp['body']) !== '') $h .= '<div class="pb">' . nl2br(e($sp['body'])) . '</div>';
    if ($sp['image_url'] !== '') $h .= media($sp['image_url'], 'pimg', (int)$sp['id']);
    return $h . '</div>';
}
function postCard(PDO $db, array $p, array $me, bool $public = false): string {
    $id = (int)$p['id']; $isPage = !empty($p['page_id']); $uid = (int)$p['user_id'];
    $link = $isPage ? pageUrl((int)$p['page_id']) : userUrl((string)$p['username'], $uid);
    $canC = !$public && ($isPage || $uid === ($me['id'] ?? 0) || $p['cvis'] === 'everyone' || ($p['cvis'] === 'followers' && !empty($p['ifol'])));
    $canDel = !$public && ($uid === ($me['id'] ?? 0) || ($me['role'] ?? '') === 'admin' || (int)($p['page_owner'] ?? 0) === ($me['id'] ?? 0));
    $h = '<article class="card post" data-pid="' . $id . '" data-owner="' . $uid . '" data-author="' . e($isPage ? $p['page_name'] : $p['name']) . '"><div class="ph">' . ($isPage ? pgav(['name' => $p['page_name'], 'logo_url' => $p['page_logo']]) : av($p)) . '<div class="grow"><a class="nm" href="' . e($link) . '">' . e($isPage ? $p['page_name'] : $p['name']) . '</a><div class="meta">' . e(ago($p['created_at'])) . ($isPage ? '' : ' · <a href="' . e($link) . '">@' . e($p['username']) . '</a>') . ' · <a href="' . e(postUrl($id)) . '">🌐</a></div></div>';
    if (!$public && ($canDel || $uid !== ($me['id'] ?? 0))) {
        $h .= '<details class="dd"><summary class="more">•••</summary><div class="menu">';
        if ($canDel) $h .= '<button type="button" class="mitem delp">🗑️ পোস্ট ডিলিট করুন</button>';
        if ($uid !== ($me['id'] ?? 0)) $h .= '<form method="post">' . hid('report') . '<input type="hidden" name="post_id" value="' . $id . '"><select name="reason"><option>Spam</option><option>Harassment</option><option>Inappropriate content</option><option>Other</option></select> <button class="btn g">রিপোর্ট</button></form>';
        $h .= '</div></details>';
    }
    $h .= '</div>';
    if (trim((string)$p['body']) !== '') $h .= '<div class="pb">' . nl2br(e($p['body'])) . '</div>';
    if ($p['image_url'] !== '') $h .= media($p['image_url'], 'pimg', $id);
    if (!empty($p['shared_post_id'])) $h .= renderSharedBox($db, (int)$p['shared_post_id']);
    $likes = (int)$p['likes'];
    $h .= '<div class="cnt"><span class="lcw"' . ($likes ? '' : ' style="visibility:hidden"') . '>👍 <b class="lc">' . $likes . '</b></span><span><b class="cc">' . (int)$p['comments'] . '</b> মন্তব্য</span></div>';
    $h .= '<div class="acts">';
    if (!$public) $h .= '<button type="button" class="act lk' . (!empty($p['liked']) ? ' liked' : '') . '">👍 লাইক</button><button type="button" class="act cbtn">💬 মন্তব্য</button>';
    $h .= '<button type="button" class="act shbtn" data-pid="' . $id . '" data-url="' . e(baseUrl() . '?p=' . $id) . '">↗️ শেয়ার</button></div>';
    $q = $db->prepare("SELECT c.*,u.name,u.username,u.color,u.avatar_url FROM comments c JOIN users u ON u.id=c.user_id WHERE c.post_id=? AND c.status='visible' ORDER BY c.id LIMIT 300");
    $q->execute([$id]); $top = []; $rep = [];
    foreach ($q->fetchAll() as $c) { if ($c['parent_id']) $rep[(int)$c['parent_id']][] = $c; else $top[] = $c; }
    $h .= '<div class="cms"><div class="cms-list">';
    foreach ($top as $c) { $in = ''; foreach ($rep[(int)$c['id']] ?? [] as $r) $in .= commentHtml($r); $h .= commentHtml($c, $in); }
    $h .= '</div>';
    if ($canC) $h .= '<form class="cf" data-ajax="comment">' . av($me, 's') . '<input type="hidden" name="post_id" value="' . $id . '"><input name="body" maxlength="500" placeholder="মন্তব্য লিখুন…" autocomplete="off" required><button class="sendb" type="submit" title="মন্তব্য পাঠান">পাঠান</button></form>';
    elseif (!$public) $h .= '<div class="meta cfn">🔒 এই পোস্টে মন্তব্য সীমিত করা হয়েছে।</div>';
    return $h . '</div></article>';
}
function composer(array $me, int $pageId = 0, string $ph = ''): string {
    return '<form class="card compose procomp" data-ajax="new_post" enctype="multipart/form-data"><div class="crow">' . av($me) . '<textarea name="body" rows="1" maxlength="3000" placeholder="' . e($ph ?: 'আপনি কী ভাবছেন?') . '"></textarea><label class="pick ico" title="ছবি / ভিডিও">🖼️<input type="file" name="image" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" hidden></label></div><div class="prev"></div>' . ($pageId ? '<input type="hidden" name="page_id" value="' . $pageId . '">' : '') . '<div class="uprog"><div class="upfill"></div><span class="uptxt">0%</span></div><div class="cbar"><span class="meta">📷 ছবি বা 🎬 ভিডিও</span><button class="btn" type="submit">পোস্ট করুন</button></div></form>';
}
function convOf(PDO $db, int $cid, int $meId): ?array {
    $q = $db->prepare('SELECT c.*,u.id peer_id,u.name,u.username,u.color,u.avatar_url FROM conversations c JOIN users u ON u.id=CASE WHEN c.user_a=? THEN c.user_b ELSE c.user_a END WHERE c.id=? AND (c.user_a=? OR c.user_b=?)');
    $q->execute([$meId, $cid, $meId, $meId]); return $q->fetch() ?: null;
}
function peerSeenMax(PDO $db, int $cid, int $meId): int {
    return (int)cnt($db, 'SELECT MAX(id) FROM messages WHERE conversation_id=? AND sender_id!=? AND read_at IS NOT NULL', [$cid, $meId]);
}
function fetchMsgs(PDO $db, int $cid, int $after): array {
    $q = $db->prepare('SELECT * FROM (SELECT m.*,u.name,u.username,u.color,u.avatar_url,l.title ltitle,l.image_url limg,l.price lprice FROM messages m JOIN users u ON u.id=m.sender_id LEFT JOIN listings l ON l.id=m.listing_id WHERE m.conversation_id=? AND m.id>? ORDER BY m.id DESC LIMIT 80) ORDER BY id');
    $q->execute([$cid, $after]); return $q->fetchAll();
}
function msgHtml(array $m, int $meId, int $peerSeen = 0): string {
    $mine = (int)$m['sender_id'] === $meId;
    $seen = $mine && ((int)$m['id'] <= $peerSeen || !empty($m['read_at']));
    $tick = $mine ? '<span class="wtick' . ($seen ? ' seen' : '') . '" data-mid="' . (int)$m['id'] . '">' . ($seen ? '✓✓' : '✓') . '</span>' : '';
    $h = '<div class="msg ' . ($mine ? 'mine' : 'theirs') . '" data-id="' . (int)$m['id'] . '">' . ($mine ? '' : av($m, 'xs')) . '<div class="mc" title="' . e(date('d M, h:i A', strtotime($m['created_at'] . ' UTC'))) . '">';
    if ($m['kind'] === 'offer') {
        $h .= '<div class="offer"><div class="oh">💰 ' . ($mine ? 'আপনি দাম অফার করেছেন' : 'আপনার পণ্যে দাম অফার এসেছে') . '</div>' . ($m['limg'] ? '<img src="' . e($m['limg']) . '" alt="">' : '') . '<div class="ob"><div class="ot">' . e($m['ltitle'] ?? 'পণ্য (মুছে ফেলা হয়েছে)') . '</div><div class="meta">বিক্রেতার দাম: ৳' . number_format((float)($m['lprice'] ?? 0), 0) . '</div><div class="op">প্রস্তাবিত দাম: <b>৳' . number_format((float)$m['offer_price'], 0) . '</b></div>' . ($m['body'] !== '' ? '<div class="on">' . nl2br(e($m['body'])) . '</div>' : '') . '</div></div>';
    } else {
        if ($m['image_url'] !== '') $h .= media($m['image_url'], 'mimg', 0);
        if ($m['body'] !== '') $h .= '<div class="bubble">' . nl2br(e($m['body'])) . ' ' . $tick . '</div>';
        else $h .= '<div class="bubble">' . $tick . '</div>';
    }
    return $h . '</div></div>';
}
function convList(PDO $db, int $meId, int $active): string {
    $q = $db->prepare("SELECT c.id,u.name,u.username,u.color,u.avatar_url,lm.body lb,lm.kind lk,lm.image_url li,lm.sender_id ls,lm.created_at lt,
      (SELECT COUNT(*) FROM messages m WHERE m.conversation_id=c.id AND m.sender_id!=? AND m.read_at IS NULL) unread
      FROM conversations c JOIN users u ON u.id=CASE WHEN c.user_a=? THEN c.user_b ELSE c.user_a END
      LEFT JOIN messages lm ON lm.id=(SELECT MAX(id) FROM messages WHERE conversation_id=c.id)
      WHERE (c.user_a=? OR c.user_b=?) AND lm.id IS NOT NULL ORDER BY lm.id DESC");
    $q->execute([$meId, $meId, $meId, $meId]); $h = '';
    foreach ($q->fetchAll() as $c) {
        $t = $c['lk'] === 'offer' ? '💰 দামের অফার' : ($c['lb'] === '' ? '📷 মিডিয়া' : mb_strimwidth((string)$c['lb'], 0, 36, '…'));
        $h .= '<a class="ci' . ((int)$c['id'] === $active ? ' act' : '') . ($c['unread'] ? ' unread' : '') . '" href="?page=messages&c=' . (int)$c['id'] . '">' . av($c, 'm') . '<div class="grow"><b>' . e($c['name']) . '</b><div class="meta">' . ((int)$c['ls'] === $meId ? 'আপনি: ' : '') . e($t) . ' · ' . e(ago($c['lt'])) . '</div></div>' . ($c['unread'] ? '<i class="dot"></i>' : '') . '</a>';
    }
    return $h ?: '<p class="meta pad">কোনো চ্যাট নেই। উপরে সার্চ করে কাউকে মেসেজ দিন।</p>';
}
function unreadTotal(PDO $db, int $me): int {
    return cnt($db, "SELECT (SELECT COUNT(*) FROM messages m JOIN conversations c ON c.id=m.conversation_id WHERE (c.user_a=? OR c.user_b=?) AND m.sender_id!=? AND m.read_at IS NULL)+(SELECT COUNT(*) FROM message_requests WHERE recipient_id=? AND status='pending')", [$me, $me, $me, $me]);
}

/* ---------- CURRENT USER & CLEAN ROUTES ---------- */
csrf();
$me = null;
if (!empty($_SESSION['user']['id'])) {
    $q = $db->prepare('SELECT id,name,username,role,status,avatar_url,color FROM users WHERE id=?'); $q->execute([(int)$_SESSION['user']['id']]); $me = $q->fetch() ?: null;
    if (!$me || $me['status'] === 'banned') { $_SESSION = []; $me = null; } else $me['id'] = (int)$me['id'];
}
$isAjax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
$adminCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
$page = (string)($_GET['page'] ?? 'home');

$uParam = trim((string)($_GET['u'] ?? ''));
if ($uParam !== '') {
    $q = $db->prepare("SELECT id FROM users WHERE LOWER(username)=LOWER(?) LIMIT 1"); $q->execute([$uParam]);
    $uidByU = (int)$q->fetchColumn();
    $page = 'profile'; $_GET['id'] = $uidByU;
} elseif (isset($_GET['p'])) {
    $page = 'post'; $_GET['id'] = (int)$_GET['p'];
} elseif (isset($_GET['pg'])) {
    $page = 'page'; $_GET['id'] = (int)$_GET['pg'];
} elseif (isset($_GET['item'])) {
    $page = 'market'; $_GET['item'] = (int)$_GET['item'];
}

/* ---------- SEO / OPEN GRAPH META BUILDER ---------- */
function buildMeta(PDO $db, string $page, ?array $me): array {
    $site = setting($db, 'site_title', 'ORGO LINK');
    $descDef = setting($db, 'site_desc', 'আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হন — দ্রুত, নিরাপদ ও সুন্দর।');
    $title = $site . ' — আধুনিক সোশ্যাল প্ল্যাটফর্ম';
    $desc = $descDef;
    $image = absUrl('?ogimg=1');
    $url = baseUrl() . (($_SERVER['QUERY_STRING'] ?? '') ? '?' . $_SERVER['QUERY_STRING'] : '');
    $type = 'website';

    if ($page === 'profile' && !empty($_GET['id'])) {
        $q = $db->prepare('SELECT * FROM users WHERE id=? AND status="active"'); $q->execute([(int)$_GET['id']]); $u = $q->fetch();
        if ($u) {
            $followers = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [(int)$u['id']]);
            $loc = trim((string)$u['location']) !== '' ? trim((string)$u['location']) : 'ORGO LINK';
            $title = $u['name'] . ' | ' . $loc;
            $parts = [$u['name'], $loc . '.', number_format($followers) . ' followers'];
            if (trim((string)$u['bio']) !== '') $parts[] = '· ' . mb_strimwidth(trim((string)$u['bio']), 0, 120, '…');
            $desc = implode(' ', $parts);
            if (isImageUrl((string)$u['avatar_url'])) $image = absUrl($u['avatar_url']);
            elseif (isImageUrl((string)$u['cover_url'])) $image = absUrl($u['cover_url']);
            else $image = absUrl('?ogimg=1');
            $url = baseUrl() . userUrl((string)$u['username'], (int)$u['id']);
            $type = 'profile';
        }
    } elseif ($page === 'post' && !empty($_GET['id'])) {
        $q = $db->prepare('SELECT p.*,u.name,u.username,u.avatar_url,pg.name page_name,pg.logo_url page_logo FROM posts p JOIN users u ON u.id=p.user_id LEFT JOIN pages pg ON pg.id=p.page_id WHERE p.id=? AND p.status="visible"');
        $q->execute([(int)$_GET['id']]); $p = $q->fetch();
        if ($p) {
            $author = !empty($p['page_id']) ? $p['page_name'] : $p['name'];
            $body = trim((string)$p['body']);
            $likes = cnt($db, 'SELECT COUNT(*) FROM likes WHERE post_id=?', [(int)$p['id']]);
            $cmts = cnt($db, "SELECT COUNT(*) FROM comments WHERE post_id=? AND status='visible'", [(int)$p['id']]);
            $title = $author . ' | ORGO LINK';
            $desc = ($body !== '' ? mb_strimwidth($body, 0, 130, '…') . ' ' : '') . '· ' . number_format($likes) . ' likes · ' . number_format($cmts) . ' comments';
            if (isImageUrl((string)$p['image_url'])) $image = absUrl($p['image_url']);
            elseif (isImageUrl((string)($p['page_logo'] ?? ''))) $image = absUrl($p['page_logo']);
            elseif (isImageUrl((string)$p['avatar_url'])) $image = absUrl($p['avatar_url']);
            else $image = absUrl('?ogimg=1');
            $url = baseUrl() . postUrl((int)$p['id']);
            $type = 'article';
        }
    } elseif ($page === 'page' && !empty($_GET['id'])) {
        $q = $db->prepare('SELECT * FROM pages WHERE id=?'); $q->execute([(int)$_GET['id']]); $pg = $q->fetch();
        if ($pg) {
            $fc = cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE page_id=?', [(int)$pg['id']]);
            $loc = trim((string)$pg['address']) !== '' ? trim((string)$pg['address']) : (trim((string)$pg['category']) !== '' ? trim((string)$pg['category']) : 'Dhaka');
            $title = $pg['name'] . ' | ' . $loc;
            $parts = [$pg['name'] . ',', $loc . '.', number_format($fc) . ' followers'];
            if (trim((string)$pg['description']) !== '') $parts[] = '· ' . mb_strimwidth(trim((string)$pg['description']), 0, 120, '…');
            $desc = implode(' ', $parts);
            if (isImageUrl((string)$pg['cover_url'])) $image = absUrl($pg['cover_url']);
            elseif (isImageUrl((string)$pg['logo_url'])) $image = absUrl($pg['logo_url']);
            else $image = absUrl('?ogimg=1');
            $url = baseUrl() . pageUrl((int)$pg['id']);
            $type = 'website';
        }
    } elseif ($page === 'market' && !empty($_GET['item'])) {
        $q = $db->prepare('SELECT * FROM listings WHERE id=?'); $q->execute([(int)$_GET['item']]); $it = $q->fetch();
        if ($it) {
            $title = $it['title'] . ' — ৳' . number_format((float)$it['price'], 0) . ' | ' . $site;
            $desc = '[' . $it['category'] . '] ' . mb_strimwidth((string)$it['description'], 0, 140, '…');
            if (isImageUrl((string)$it['image_url'])) $image = absUrl($it['image_url']);
            else $image = absUrl('?ogimg=1');
            $url = baseUrl() . itemUrl((int)$it['id']);
            $type = 'product';
        }
    }
    return ['title' => $title, 'desc' => $desc, 'image' => $image, 'url' => $url, 'type' => $type];
}
function metaTags(array $m): string {
    $h = '<title>' . e($m['title']) . '</title>';
    $h .= '<meta name="description" content="' . e($m['desc']) . '">';
    $h .= '<meta property="og:site_name" content="ORGO LINK">';
    $h .= '<meta property="og:type" content="' . e($m['type']) . '">';
    $h .= '<meta property="og:title" content="' . e($m['title']) . '">';
    $h .= '<meta property="og:description" content="' . e($m['desc']) . '">';
    $h .= '<meta property="og:image" content="' . e($m['image']) . '">';
    $h .= '<meta property="og:image:width" content="600">';
    $h .= '<meta property="og:image:height" content="315">';
    $h .= '<meta property="og:url" content="' . e($m['url']) . '">';
    $h .= '<meta name="twitter:card" content="summary_large_image">';
    $h .= '<meta name="twitter:title" content="' . e($m['title']) . '">';
    $h .= '<meta name="twitter:description" content="' . e($m['desc']) . '">';
    $h .= '<meta name="twitter:image" content="' . e($m['image']) . '">';
    return $h;
}

$db->exec("CREATE TABLE IF NOT EXISTS live_events(id INTEGER PRIMARY KEY,conversation_id INTEGER NOT NULL,sender_id INTEGER NOT NULL,recipient_id INTEGER NOT NULL,kind TEXT NOT NULL,payload TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);");

/* ---------- API ---------- */
if (isset($_GET['api'])) {
    $api = (string)$_GET['api'];
    if ($api === 'ad_click') {
        $aid = (int)($_GET['id'] ?? 0);
        if ($aid > 0) {
            $q = $db->prepare('SELECT target_url FROM ads WHERE id=?'); $q->execute([$aid]);
            $tUrl = (string)$q->fetchColumn();
            $db->prepare('UPDATE ads SET clicks = clicks + 1 WHERE id=?')->execute([$aid]);
            if ($tUrl !== '' && preg_match('~^https?://~i', $tUrl)) go($tUrl);
        }
        go('?page=home');
    }
    if ($api === 'ad_imp') {
        $aid = (int)($_GET['ad_id'] ?? 0);
        $owner = (int)($_GET['owner_id'] ?? 0);
        $pl = preg_replace('/[^a-z_]/', '', (string)($_GET['pl'] ?? 'feed'));
        $key = $aid . ':' . $owner . ':' . $pl;
        if ($aid > 0 && empty($_SESSION['ad_imp_seen'][$key])) {
            $_SESSION['ad_imp_seen'][$key] = 1;
            $viewer = $me['id'] ?? null;
            $db->prepare('INSERT INTO ad_impressions(ad_id,post_owner_id,viewer_id,placement) VALUES(?,?,?,?)')
               ->execute([$aid, $owner > 0 ? $owner : null, $viewer, $pl ?: 'feed']);
        }
        session_write_close();
        jout(['ok' => true]);
    }
    if ($api === 'view_video') {
        $vpid = (int)($_GET['pid'] ?? 0);
        if ($vpid > 0 && empty($_SESSION['viewed_vids'][$vpid])) {
            $q = $db->prepare("SELECT user_id FROM posts WHERE id=? AND status='visible'"); $q->execute([$vpid]); $owner = (int)$q->fetchColumn();
            if ($owner > 0) {
                $_SESSION['viewed_vids'][$vpid] = 1;
                $viewer = $me['id'] ?? null;
                $db->prepare('INSERT INTO video_views(post_id,owner_id,viewer_id) VALUES(?,?,?)')->execute([$vpid, $owner, $viewer]);
            }
        }
        session_write_close();
        jout(['ok' => true]);
    }
    session_write_close();
    if (!$me) jout(['ok' => false, 'error' => 'login'], 401);
    $mid = $me['id'];
    if ($api === 'incoming') {
        $q=$db->prepare("SELECT e.conversation_id,e.payload,u.name,u.avatar_url,u.color FROM live_events e JOIN users u ON u.id=e.sender_id WHERE e.recipient_id=? AND e.kind='offer' AND e.created_at>datetime('now','-45 seconds') AND NOT EXISTS(SELECT 1 FROM live_events x WHERE x.conversation_id=e.conversation_id AND x.id>e.id AND x.kind IN ('end','decline','answer')) ORDER BY e.id DESC LIMIT 1");
        $q->execute([$mid]); jout(['ok'=>true,'call'=>$q->fetch()?:null]);
    }
    if ($api === 'live') {
        $cid=(int)($_REQUEST['cid']??0);
        $conv=convOf($db,$cid,$mid);
        if (!$conv || $conv['status'] !== 'active' || isBlocked($db,$mid,(int)$conv['peer_id'])) jout(['ok'=>false],403);
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            if (!hash_equals(csrf(),(string)($_POST['csrf']??''))) jout(['ok'=>false],403);
            $kind=(string)($_POST['kind']??''); $payload=(string)($_POST['payload']??'');
            if (!in_array($kind,['typing','offer','answer','ice','end','decline'],true) || strlen($payload)>100000) jout(['ok'=>false],400);
            $db->prepare('INSERT INTO live_events(conversation_id,sender_id,recipient_id,kind,payload) VALUES(?,?,?,?,?)')->execute([$cid,$mid,$conv['peer_id'],$kind,$payload]);
            $db->exec("DELETE FROM live_events WHERE created_at < datetime('now','-1 day')");
            jout(['ok'=>true]);
        }
        $q=$db->prepare("SELECT id,kind,payload FROM live_events WHERE conversation_id=? AND recipient_id=? AND id>? AND created_at>datetime('now','-60 seconds') ORDER BY id LIMIT 200");
        $q->execute([$cid,$mid,(int)($_GET['after']??0)]); jout(['ok'=>true,'events'=>$q->fetchAll()]);
    }
    if ($api === 'sync') {
        $out = ['ok' => true, 'posts' => [], 'comments' => []];
        $cq = $db->prepare("SELECT c.*,u.name,u.username,u.color,u.avatar_url FROM comments c JOIN users u ON u.id=c.user_id WHERE c.post_id=? AND c.id>? AND c.status='visible' ORDER BY c.id LIMIT 50");
        $sq = $db->prepare("SELECT (SELECT COUNT(*) FROM likes WHERE post_id=?) l,(SELECT COUNT(*) FROM comments WHERE post_id=? AND status='visible') c,(SELECT COUNT(*) FROM likes WHERE post_id=? AND user_id=?) m");
        foreach (array_slice(array_filter(explode(',', (string)($_GET['p'] ?? ''))), 0, 50) as $pr) {
            $x = explode(':', $pr); $pid = (int)$x[0]; $last = (int)($x[1] ?? 0);
            $sq->execute([$pid, $pid, $pid, $mid]); $s = $sq->fetch();
            $out['posts'][(string)$pid] = ['likes' => (int)$s['l'], 'comments' => (int)$s['c'], 'liked' => (bool)$s['m']];
            $cq->execute([$pid, $last]);
            foreach ($cq->fetchAll() as $c) $out['comments'][] = ['pid' => $pid, 'id' => (int)$c['id'], 'parent' => (int)($c['parent_id'] ?? 0), 'html' => commentHtml($c)];
        }
        jout($out);
    }
    if ($api === 'newposts') {
        [$w, $pr] = feedWhere($mid, (string)($_GET['feed'] ?? 'home'));
        $rows = fetchPosts($db, $mid, "$w AND p.id>?", array_merge($pr, [(int)($_GET['after'] ?? 0)]), 20);
        jout(['ok' => true, 'items' => array_map(fn($p) => ['id' => (int)$p['id'], 'html' => postCard($db, $p, $me)], $rows)]);
    }
    if ($api === 'msgs') {
        $cid = (int)($_GET['cid'] ?? 0); if (!convOf($db, $cid, $mid)) jout(['ok' => false], 404);
        $db->prepare("UPDATE messages SET read_at=datetime('now') WHERE conversation_id=? AND sender_id!=? AND read_at IS NULL")->execute([$cid, $mid]);
        $seenMax = peerSeenMax($db, $cid, $mid);
        $items = array_map(fn($m) => ['id' => (int)$m['id'], 'html' => msgHtml($m, $mid, $seenMax)], fetchMsgs($db, $cid, (int)($_GET['after'] ?? 0)));
        jout(['ok' => true, 'items' => $items, 'seen_max' => $seenMax]);
    }
    if ($api === 'convs') jout(['ok' => true, 'html' => convList($db, $mid, (int)($_GET['active'] ?? 0)), 'n' => unreadTotal($db, $mid), 'nn' => notifCount($db, $mid)]);
    if ($api === 'badge') jout(['ok' => true, 'n' => unreadTotal($db, $mid), 'nn' => notifCount($db, $mid)]);
    if ($api === 'usearch') {
        $s = '%' . trim((string)($_GET['q'] ?? '')) . '%';
        $q = $db->prepare("SELECT id,name,username,color,avatar_url FROM users WHERE id!=? AND status='active' AND (name LIKE ? OR username LIKE ?) LIMIT 10"); $q->execute([$mid, $s, $s]);
        $h = ''; foreach ($q->fetchAll() as $u) $h .= '<a class="ci" href="?page=messages&to=' . (int)$u['id'] . '">' . av($u, 'm') . '<div class="grow"><b>' . e($u['name']) . '</b><div class="meta">@' . e($u['username']) . '</div></div></a>';
        jout(['ok' => true, 'html' => $h ?: '<p class="meta pad">কাউকে পাওয়া যায়নি।</p>']);
    }
    jout(['ok' => false], 404);
}

if (!$adminCount && $page !== 'setup') go('?page=setup');
if ($adminCount && $page === 'setup') go('?page=landing');

/* ---------- AJAX ACTIONS ---------- */
function ajaxAction(PDO $db, array $me, string $a): array {
    $mid = $me['id'];
    switch ($a) {
        case 'like':
            $pid = (int)$_POST['post_id']; if (!cnt($db, "SELECT COUNT(*) FROM posts WHERE id=? AND status='visible'", [$pid])) throw new RuntimeException('পোস্ট পাওয়া যায়নি।');
            if (cnt($db, 'SELECT COUNT(*) FROM likes WHERE user_id=? AND post_id=?', [$mid, $pid])) { $db->prepare('DELETE FROM likes WHERE user_id=? AND post_id=?')->execute([$mid, $pid]); $liked = false; }
            else {
                $db->prepare('INSERT OR IGNORE INTO likes(user_id,post_id) VALUES(?,?)')->execute([$mid, $pid]); $liked = true;
                $q = $db->prepare("SELECT user_id,page_id FROM posts WHERE id=?"); $q->execute([$pid]); $pr = $q->fetch();
                if ($pr && !$pr['page_id'] && (int)$pr['user_id'] !== $mid) {
                    addNotif($db, (int)$pr['user_id'], $mid, 'like', $pid, $me['name'] . ' আপনার পোস্টে লাইক দিয়েছেন', '?p=' . $pid);
                }
            }
            return ['ok' => true, 'liked' => $liked, 'likes' => cnt($db, 'SELECT COUNT(*) FROM likes WHERE post_id=?', [$pid])];
        case 'comment':
            $pid = (int)$_POST['post_id']; $body = trim((string)($_POST['body'] ?? '')); $parent = (int)($_POST['parent_id'] ?? 0);
            if ($body === '' || mb_strlen($body) > 500) throw new RuntimeException('মন্তব্য ১–৫০০ অক্ষরের হতে হবে।');
            if (!cnt($db, "SELECT COUNT(*) FROM posts WHERE id=? AND status='visible'", [$pid])) throw new RuntimeException('পোস্ট পাওয়া যায়নি।');
            if (!canCommentOn($db, $mid, $pid)) throw new RuntimeException('এই পোস্টে মন্তব্য করার অনুমতি নেই।');
            $parentAuthor = 0;
            if ($parent) { $q = $db->prepare('SELECT id,parent_id,user_id FROM comments WHERE id=? AND post_id=?'); $q->execute([$parent, $pid]); $pc = $q->fetch(); if (!$pc) throw new RuntimeException('মন্তব্য পাওয়া যায়নি।'); $parentAuthor = (int)$pc['user_id']; $parent = (int)($pc['parent_id'] ?: $pc['id']); }
            $db->prepare('INSERT INTO comments(post_id,user_id,parent_id,body) VALUES(?,?,?,?)')->execute([$pid, $mid, $parent ?: null, $body]); $cid = (int)$db->lastInsertId();
            $q = $db->prepare('SELECT c.*,u.name,u.username,u.color,u.avatar_url FROM comments c JOIN users u ON u.id=c.user_id WHERE c.id=?'); $q->execute([$cid]); $cRow = $q->fetch();
            $pq = $db->prepare('SELECT user_id,page_id FROM posts WHERE id=?'); $pq->execute([$pid]); $pr = $pq->fetch();
            if ($pr && !$pr['page_id'] && (int)$pr['user_id'] !== $mid) {
                addNotif($db, (int)$pr['user_id'], $mid, 'comment', $pid, $me['name'] . ' আপনার পোস্টে কমেন্ট করেছেন', '?p=' . $pid);
            }
            if ($parentAuthor > 0 && $parentAuthor !== $mid && (!$pr || $parentAuthor !== (int)$pr['user_id'])) {
                addNotif($db, $parentAuthor, $mid, 'reply', $pid, $me['name'] . ' আপনার কমেন্টে উত্তর দিয়েছেন', '?p=' . $pid);
            }
            return ['ok' => true, 'id' => $cid, 'parent' => $parent, 'html' => commentHtml($cRow), 'comments' => cnt($db, "SELECT COUNT(*) FROM comments WHERE post_id=? AND status='visible'", [$pid])];
        case 'new_post':
            $body = trim((string)($_POST['body'] ?? '')); $img = saveImage('image', true); $pgid = (int)($_POST['page_id'] ?? 0);
            if ($body === '' && $img === '') throw new RuntimeException('কিছু লিখুন বা ছবি/ভিডিও দিন।');
            if (mb_strlen($body) > 3000) throw new RuntimeException('পোস্ট সর্বোচ্চ ৩০০০ অক্ষরের হতে পারে।');
            $pg = null;
            if ($pgid) { $pg = getPage($db, $pgid); if (!$pg || !canManage($me, $pg)) throw new RuntimeException('এই পেজে পোস্ট করার অনুমতি নেই।'); }
            $db->prepare('INSERT INTO posts(user_id,page_id,body,image_url) VALUES(?,?,?,?)')->execute([$mid, $pgid ?: null, $body, $img]); $id = (int)$db->lastInsertId();
            if ($pgid && $pg) {
                $fq = $db->prepare('SELECT user_id FROM page_follows WHERE page_id=? AND user_id!=?'); $fq->execute([$pgid, $mid]);
                foreach ($fq->fetchAll(PDO::FETCH_COLUMN) as $followerId) {
                    addNotif($db, (int)$followerId, $mid, 'page_post', $id, $pg['name'] . ' নতুন পোস্ট করেছেন', '?p=' . $id);
                }
            }
            return ['ok' => true, 'id' => $id, 'html' => postCard($db, fetchPosts($db, $mid, 'p.id=?', [$id], 1)[0], $me)];
        case 'share_post':
            $pid = (int)$_POST['post_id']; $note = trim((string)($_POST['note'] ?? ''));
            $q = $db->prepare("SELECT user_id,page_id FROM posts WHERE id=? AND status='visible'"); $q->execute([$pid]); $orig = $q->fetch();
            if (!$orig) throw new RuntimeException('পোস্ট পাওয়া যায়নি।');
            if (mb_strlen($note) > 1000) throw new RuntimeException('নোট ১০০০ অক্ষরের মধ্যে দিন।');
            $db->prepare('INSERT INTO posts(user_id,body,shared_post_id) VALUES(?,?,?)')->execute([$mid, $note, $pid]);
            $id = (int)$db->lastInsertId();
            if (!$orig['page_id'] && (int)$orig['user_id'] !== $mid) {
                addNotif($db, (int)$orig['user_id'], $mid, 'share', $id, $me['name'] . ' আপনার পোস্ট শেয়ার করেছেন', '?p=' . $id);
            }
            return ['ok' => true, 'id' => $id, 'html' => postCard($db, fetchPosts($db, $mid, 'p.id=?', [$id], 1)[0], $me)];
        case 'delete_post':
            $pid = (int)$_POST['post_id']; $q = $db->prepare('SELECT p.user_id,pg.created_by po FROM posts p LEFT JOIN pages pg ON pg.id=p.page_id WHERE p.id=?'); $q->execute([$pid]); $r = $q->fetch();
            if (!$r || ((int)$r['user_id'] !== $mid && $me['role'] !== 'admin' && (int)($r['po'] ?? 0) !== $mid)) throw new RuntimeException('অনুমতি নেই।');
            $db->prepare('DELETE FROM posts WHERE id=?')->execute([$pid]); return ['ok' => true];
        case 'follow':
            $t = (int)$_POST['user_id']; if ($t === $mid) throw new RuntimeException('নিজেকে ফলো করা যায় না।');
            if (cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$mid, $t])) { $db->prepare('DELETE FROM follows WHERE follower_id=? AND followed_id=?')->execute([$mid, $t]); $on = false; }
            else {
                $db->prepare('INSERT OR IGNORE INTO follows(follower_id,followed_id) VALUES(?,?)')->execute([$mid, $t]); $on = true;
                addNotif($db, $t, $mid, 'follow', $mid, $me['name'] . ' আপনাকে ফলো করেছেন', userUrl($me['username'], $mid));
            }
            return ['ok' => true, 'following' => $on, 'followers' => cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [$t])];
        case 'page_follow':
            $t = (int)$_POST['page_id'];
            if (cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE user_id=? AND page_id=?', [$mid, $t])) { $db->prepare('DELETE FROM page_follows WHERE user_id=? AND page_id=?')->execute([$mid, $t]); $on = false; }
            else { $db->prepare('INSERT OR IGNORE INTO page_follows(user_id,page_id) VALUES(?,?)')->execute([$mid, $t]); $on = true; }
            return ['ok' => true, 'following' => $on, 'followers' => cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE page_id=?', [$t])];
        case 'market_offer':
            $price = (float)($_POST['price'] ?? 0); $note = trim((string)($_POST['note'] ?? ''));
            $q = $db->prepare("SELECT * FROM listings WHERE id=? AND status='active'"); $q->execute([(int)$_POST['listing_id']]); $l = $q->fetch();
            if (!$l) throw new RuntimeException('পণ্যটি পাওয়া যায়নি।');
            if ((int)$l['seller_id'] === $mid) throw new RuntimeException('নিজের পণ্যে অফার করা যায় না।');
            if (isBlocked($db, $mid, (int)$l['seller_id'])) throw new RuntimeException('অফার পাঠানো যাবে না।');
            if ($price <= 0 || $price > 1e9 || mb_strlen($note) > 300) throw new RuntimeException('সঠিক দাম লিখুন।');
            $cid = openConversation($db, $mid, (int)$l['seller_id']);
            $db->prepare("INSERT INTO messages(conversation_id,sender_id,body,kind,listing_id,offer_price) VALUES(?,?,?,'offer',?,?)")->execute([$cid, $mid, $note, (int)$l['id'], $price]);
            addNotif($db, (int)$l['seller_id'], $mid, 'offer', (int)$l['id'], $me['name'] . ' আপনার পণ্যে ৳' . number_format($price, 0) . ' দাম অফার করেছেন', '?page=messages&c=' . $cid);
            return ['ok' => true, 'cid' => $cid];
        case 'message_send':
            $cid = (int)$_POST['conversation_id']; $conv = convOf($db, $cid, $mid); if (!$conv || $conv['status'] !== 'active') throw new RuntimeException('চ্যাটটি পাওয়া যায়নি।');
            if (isBlocked($db, $mid, (int)$conv['peer_id'])) throw new RuntimeException('এই চ্যাটে মেসেজ পাঠানো যাবে না।');
            $body = trim((string)($_POST['body'] ?? '')); $img = saveImage('image', true); if ($body === '' && $img === '') throw new RuntimeException('মেসেজ লিখুন।');
            $db->prepare('INSERT INTO messages(conversation_id,sender_id,body,image_url) VALUES(?,?,?,?)')->execute([$cid, $mid, mb_substr($body, 0, 2000), $img]); $id = (int)$db->lastInsertId();
            $seenMax = peerSeenMax($db, $cid, $mid);
            return ['ok' => true, 'items' => array_map(fn($m) => ['id' => (int)$m['id'], 'html' => msgHtml($m, $mid, $seenMax)], fetchMsgs($db, $cid, $id - 1))];
    }
    throw new RuntimeException('অজানা অ্যাকশন।');
}

/* ---------- POST ACTIONS ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { $m = 'ফাইল অনেক বড়। সার্ভারের সীমা: ' . ini_get('post_max_size') . '।'; if ($isAjax) jout(['ok' => false, 'error' => $m]); flash($m); go($_SERVER['HTTP_REFERER'] ?? '?page=home'); }
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { if ($isAjax) jout(['ok' => false, 'error' => 'সেশন শেষ, পেজ রিফ্রেশ করুন।'], 403); http_response_code(403); exit('Session expired. Please go back and try again.'); }
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($isAjax) { if (!$me) throw new RuntimeException('আগে লগইন করুন।'); jout(ajaxAction($db, $me, $action)); }
        if ($action === 'setup' && !$adminCount) {
            $name = trim((string)$_POST['name']); $email = strtolower(trim((string)$_POST['email'])); $pass = (string)$_POST['password'];
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 12) throw new RuntimeException('নাম, সঠিক ইমেইল এবং ১২+ অক্ষরের পাসওয়ার্ড দিন।');
            $db->prepare("INSERT INTO users(name,username,email,password,role) VALUES(?,?,?,?, 'admin')")->execute([$name, 'admin_' . bin2hex(random_bytes(3)), $email, password_hash($pass, PASSWORD_DEFAULT)]);
            flash('অ্যাডমিন তৈরি হয়েছে। লগইন করুন।'); go('?page=login');
        } elseif ($action === 'register') {
            $name = trim((string)$_POST['name']); $handle = strtolower(trim((string)$_POST['username'])); $email = strtolower(trim((string)$_POST['email'])); $pass = (string)$_POST['password'];
            if ($name === '' || !preg_match('/^[a-z0-9_]{3,24}$/', $handle) || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) throw new RuntimeException('ইউজারনেম ৩–২৪ (a-z, 0-9, _), সঠিক ইমেইল ও ৮+ অক্ষরের পাসওয়ার্ড দিন।');
            $db->prepare('INSERT INTO users(name,username,email,password) VALUES(?,?,?,?)')->execute([$name, $handle, $email, password_hash($pass, PASSWORD_DEFAULT)]); flash('অ্যাকাউন্ট তৈরি হয়েছে। লগইন করুন।'); go('?page=login');
        } elseif ($action === 'login') {
            $id = trim((string)$_POST['identity']); $q = $db->prepare('SELECT * FROM users WHERE username=? OR email=?'); $q->execute([$id, strtolower($id)]); $u = $q->fetch();
            if (!$u || !password_verify((string)$_POST['password'], $u['password']) || $u['status'] === 'banned') throw new RuntimeException('লগইন তথ্য সঠিক নয়।');
            session_regenerate_id(true); $_SESSION['user'] = ['id' => (int)$u['id']]; go('?page=home');
        } elseif ($action === 'logout') { $_SESSION = []; session_regenerate_id(true); go('?page=login');
        } elseif (!$me) { throw new RuntimeException('আগে লগইন করুন।');
        } elseif ($action === 'profile_avatar') {
            $av = saveImage('avatar'); if ($av === '') throw new RuntimeException('ছবি নির্বাচন করুন।');
            $db->prepare('UPDATE users SET avatar_url=? WHERE id=?')->execute([$av, $me['id']]);
            flash('প্রোফাইল ছবি আপডেট হয়েছে।'); go(userUrl($me['username'], $me['id']));
        } elseif ($action === 'mon_apply') {
            $followers = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [$me['id']]);
            $minFol = (int)setting($db, 'mon_min_followers', '5000');
            $minViews = (int)setting($db, 'mon_min_video_views', '500000');
            $monDays = (int)setting($db, 'mon_days', '30');
            $views = videoViews30d($db, $me['id'], $monDays);
            $q = $db->prepare('SELECT * FROM monetization_apps WHERE user_id=?'); $q->execute([$me['id']]); $ex = $q->fetch();
            $invited = $ex && !empty($ex['invited_by']);
            if ($ex && $ex['status'] === 'approved') throw new RuntimeException('আপনার অ্যাকাউন্ট আগেই মনিটাইজড।');
            if (!$invited && ($followers < $minFol || $views < $minViews)) throw new RuntimeException('মনিটাইজেশনের শর্ত এখনো পূরণ হয়নি।');
            $nidNo = trim((string)($_POST['nid_number'] ?? '')); $mob = trim((string)($_POST['mobile'] ?? ''));
            $mfsNo = trim((string)($_POST['mfs_number'] ?? '')); $mfsCo = trim((string)($_POST['mfs_company'] ?? ''));
            if ($nidNo === '' || $mob === '' || $mfsNo === '' || !in_array($mfsCo, ['বিকাশ (bKash)', 'নগদ (Nagad)', 'রকেট (Rocket)'], true)) throw new RuntimeException('NID নম্বর, মোবাইল, MFS নাম্বার ও কোম্পানি সঠিকভাবে দিন।');
            $nidImg = saveImage('nid_image');
            if ($nidImg === '' && empty($ex['nid_image'])) throw new RuntimeException('NID কার্ডের ছবি আপলোড করুন।');
            if ($nidImg === '') $nidImg = (string)$ex['nid_image'];
            $db->prepare('INSERT OR REPLACE INTO monetization_apps(user_id,nid_number,mobile,mfs_number,mfs_company,nid_image,status,invited_by,created_at) VALUES(?,?,?,?,?,?,\'pending\',?,datetime(\'now\'))')
               ->execute([$me['id'], mb_substr($nidNo, 0, 40), mb_substr($mob, 0, 20), mb_substr($mfsNo, 0, 20), $mfsCo, $nidImg, $invited ? ($ex['invited_by'] ?? null) : null]);
            flash('মনিটাইজেশন আবেদন জমা হয়েছে। অ্যাডমিন যাচাই করবেন।'); go('?page=monetize');
        } elseif ($action === 'create_page' || $action === 'page_edit') {
            if ($action === 'create_page' && $me['role'] !== 'admin') throw new RuntimeException('শুধু অ্যাডমিন নিউজ পেজ তৈরি করতে পারে।');
            $name = trim((string)$_POST['name']); if ($name === '' || mb_strlen($name) > 80) throw new RuntimeException('পেজের নাম দিন (সর্বোচ্চ ৮০ অক্ষর)।');
            $f = [$name, mb_substr(trim((string)$_POST['description']), 0, 600), mb_substr(trim((string)$_POST['category']), 0, 60), url((string)$_POST['website']), mb_substr(trim((string)$_POST['address']), 0, 200), mb_substr(trim((string)$_POST['phone']), 0, 40)];
            $logo = saveImage('logo'); $cover = saveImage('cover');
            if ($action === 'create_page') {
                $db->prepare('INSERT INTO pages(name,description,category,website,address,phone,logo_url,cover_url,created_by) VALUES(?,?,?,?,?,?,?,?,?)')->execute(array_merge($f, [$logo, $cover, $me['id']]));
                flash('পেজ তৈরি হয়েছে।'); go('?pg=' . (int)$db->lastInsertId());
            }
            $pid = (int)$_POST['page_id']; $pg = getPage($db, $pid); if (!$pg || !canManage($me, $pg)) throw new RuntimeException('অনুমতি নেই।');
            $db->prepare('UPDATE pages SET name=?,description=?,category=?,website=?,address=?,phone=?,logo_url=?,cover_url=? WHERE id=?')->execute(array_merge($f, [$logo ?: $pg['logo_url'], $cover ?: $pg['cover_url'], $pid]));
            flash('পেজ আপডেট হয়েছে।'); go('?pg=' . $pid);
        } elseif ($action === 'profile_save') {
            $name = trim((string)$_POST['name']); if ($name === '') throw new RuntimeException('নাম দিন।');
            $av = saveImage('avatar'); $cv = saveImage('cover');
            $db->prepare('UPDATE users SET name=?,bio=?,work=?,education=?,location=?,hometown=?,website=?,avatar_url=?,cover_url=? WHERE id=?')->execute([mb_substr($name, 0, 60), mb_substr(trim((string)$_POST['bio']), 0, 500), mb_substr(trim((string)$_POST['work']), 0, 120), mb_substr(trim((string)$_POST['education']), 0, 120), mb_substr(trim((string)$_POST['location']), 0, 120), mb_substr(trim((string)$_POST['hometown']), 0, 120), url((string)$_POST['website']), $av ?: $db->query('SELECT avatar_url FROM users WHERE id=' . $me['id'])->fetchColumn(), $cv ?: $db->query('SELECT cover_url FROM users WHERE id=' . $me['id'])->fetchColumn(), $me['id']]);
            flash('প্রোফাইল আপডেট হয়েছে।'); go('?page=profile&id=' . $me['id']);
        } elseif ($action === 'listing') {
            $title = trim((string)$_POST['title']); $desc = trim((string)$_POST['description']); $price = (float)$_POST['price']; $image = saveImage('image');
            $cat = mb_substr(trim((string)($_POST['category'] ?? '')), 0, 60); if ($cat === '') $cat = 'অন্যান্য';
            if ($title === '' || $desc === '' || $price <= 0 || $image === '') throw new RuntimeException('নাম, বিবরণ, দাম ও পণ্যের ছবি দিন।');
            $db->prepare('INSERT INTO listings(seller_id,title,description,price,image_url,category) VALUES(?,?,?,?,?,?)')->execute([$me['id'], mb_substr($title, 0, 100), mb_substr($desc, 0, 1000), $price, $image, $cat]); flash('পণ্য তালিকাভুক্ত হয়েছে।'); go('?page=market');
        } elseif ($action === 'listing_sold') {
            $db->prepare("UPDATE listings SET status='sold' WHERE id=? AND seller_id=?")->execute([(int)$_POST['id'], $me['id']]); go('?page=market');
        } elseif ($action === 'message_start') {
            $t = (int)$_POST['user_id']; $body = trim((string)$_POST['body']); if ($body === '' || $t === $me['id']) throw new RuntimeException('মেসেজ লিখুন।');
            if (isBlocked($db, $me['id'], $t)) throw new RuntimeException('এই ব্যবহারকারীকে মেসেজ পাঠানো যাবে না।');
            $mutual = cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$me['id'], $t]) && cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$t, $me['id']]);
            if ($mutual) { $cid = openConversation($db, $me['id'], $t); $db->prepare('INSERT INTO messages(conversation_id,sender_id,body) VALUES(?,?,?)')->execute([$cid, $me['id'], $body]); go('?page=messages&c=' . $cid); }
            $why = msgReason($db, $me['id'], $t); if ($why !== '') throw new RuntimeException($why);
            if (cnt($db, "SELECT COUNT(*) FROM message_requests WHERE sender_id=? AND recipient_id=? AND status='pending'", [$me['id'], $t])) throw new RuntimeException('আগের রিকোয়েস্ট এখনো অপেক্ষমান।');
            $db->prepare('INSERT INTO message_requests(sender_id,recipient_id,body) VALUES(?,?,?)')->execute([$me['id'], $t, $body]);
            addNotif($db, $t, $me['id'], 'msg_req', $t, $me['name'] . ' আপনাকে মেসেজ রিকোয়েস্ট পাঠিয়েছেন', '?page=messages&tab=req');
            flash('মেসেজ রিকোয়েস্ট পাঠানো হয়েছে।'); go('?page=messages');
        } elseif ($action === 'request_accept') {
            $q = $db->prepare("SELECT * FROM message_requests WHERE id=? AND recipient_id=? AND status='pending'"); $q->execute([(int)$_POST['request_id'], $me['id']]); $req = $q->fetch(); $cid = 0;
            if ($req) { $cid = openConversation($db, $me['id'], (int)$req['sender_id']); $db->prepare("UPDATE message_requests SET status='accepted' WHERE id=?")->execute([$req['id']]); $db->prepare('INSERT INTO messages(conversation_id,sender_id,body) VALUES(?,?,?)')->execute([$cid, $req['sender_id'], $req['body']]); }
            go($cid ? '?page=messages&c=' . $cid : '?page=messages');
        } elseif ($action === 'request_reject') {
            $db->prepare("UPDATE message_requests SET status='rejected' WHERE id=? AND recipient_id=? AND status='pending'")->execute([(int)$_POST['request_id'], $me['id']]); go('?page=messages&tab=req');
        } elseif ($action === 'notif_read_all') {
            $db->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$me['id']]); go('?page=notifications');
        } elseif ($action === 'notif_read') {
            $nid = (int)$_POST['id']; $q = $db->prepare('SELECT link FROM notifications WHERE id=? AND user_id=?'); $q->execute([$nid, $me['id']]); $lnk = (string)$q->fetchColumn();
            $db->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([$nid, $me['id']]);
            go($lnk !== '' ? $lnk : '?page=notifications');
        } elseif ($action === 'settings_username') {
            $h = strtolower(trim((string)$_POST['username'])); if (!preg_match('/^[a-z0-9_]{3,24}$/', $h)) throw new RuntimeException('ইউজারনেম ৩–২৪ অক্ষর (a-z, 0-9, _) হতে হবে।');
            if (cnt($db, 'SELECT COUNT(*) FROM users WHERE username=? AND id!=?', [$h, $me['id']])) throw new RuntimeException('এই ইউজারনেম আগে থেকেই আছে।');
            $db->prepare('UPDATE users SET username=? WHERE id=?')->execute([$h, $me['id']]); flash('ইউজারনেম বদলানো হয়েছে।'); go('?page=settings');
        } elseif ($action === 'settings_account' || $action === 'settings_password' || $action === 'delete_account') {
            $q = $db->prepare('SELECT password FROM users WHERE id=?'); $q->execute([$me['id']]); $hash = (string)$q->fetchColumn();
            if (!password_verify((string)($_POST['password'] ?? ''), $hash)) throw new RuntimeException('বর্তমান পাসওয়ার্ড সঠিক নয়।');
            if ($action === 'settings_account') {
                $name = trim((string)$_POST['name']); $email = strtolower(trim((string)$_POST['email']));
                if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('সঠিক নাম ও ইমেইল দিন।');
                if (cnt($db, 'SELECT COUNT(*) FROM users WHERE email=? AND id!=?', [$email, $me['id']])) throw new RuntimeException('এই ইমেইল আগে থেকেই ব্যবহৃত।');
                $db->prepare('UPDATE users SET name=?,email=? WHERE id=?')->execute([mb_substr($name, 0, 60), $email, $me['id']]); flash('অ্যাকাউন্ট তথ্য আপডেট হয়েছে।'); go('?page=settings');
            } elseif ($action === 'settings_password') {
                $n = (string)$_POST['new_password']; if (strlen($n) < 8) throw new RuntimeException('নতুন পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।');
                if ($n !== (string)$_POST['confirm_password']) throw new RuntimeException('নতুন পাসওয়ার্ড দুটি মিলছে না।');
                $db->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($n, PASSWORD_DEFAULT), $me['id']]); session_regenerate_id(true); flash('পাসওয়ার্ড বদলানো হয়েছে।'); go('?page=settings');
            } else {
                if ($me['role'] === 'admin') throw new RuntimeException('অ্যাডমিন অ্যাকাউন্ট ডিলিট করা যাবে না।');
                if (cnt($db, 'SELECT COUNT(*) FROM pages WHERE created_by=?', [$me['id']])) throw new RuntimeException('আপনার তৈরি পেজ আছে, অ্যাডমিনকে জানান।');
                $db->prepare('DELETE FROM users WHERE id=?')->execute([$me['id']]); $_SESSION = []; session_regenerate_id(true); go('?page=register');
            }
        } elseif ($action === 'settings_privacy') {
            $ok = ['post_vis' => ['public', 'followers', 'me'], 'comment_vis' => ['everyone', 'followers', 'nobody'], 'msg_vis' => ['everyone', 'followers', 'nobody'], 'about_vis' => ['public', 'followers', 'me'], 'friend_vis' => ['public', 'followers', 'me'], 'search_vis' => ['everyone', 'followers', 'nobody']]; $v = [];
            foreach ($ok as $k => $list) { $x = (string)($_POST[$k] ?? ''); if (!in_array($x, $list, true)) throw new RuntimeException('অবৈধ মান।'); $v[] = $x; }
            $db->prepare('UPDATE users SET post_vis=?,comment_vis=?,msg_vis=?,about_vis=?,friend_vis=?,search_vis=? WHERE id=?')->execute([...$v, $me['id']]); flash('প্রাইভেসি সেটিংস সেভ হয়েছে।'); go('?page=settings');
        } elseif ($action === 'block' || $action === 'unblock') {
            $t = (int)$_POST['user_id'];
            if ($action === 'unblock') { $db->prepare('DELETE FROM blocks WHERE blocker_id=? AND blocked_id=?')->execute([$me['id'], $t]); flash('আনব্লক করা হয়েছে।'); go('?page=settings'); }
            if ($t === $me['id'] || !cnt($db, 'SELECT COUNT(*) FROM users WHERE id=?', [$t])) throw new RuntimeException('ব্লক করা যাচ্ছে না।');
            $db->prepare('INSERT OR IGNORE INTO blocks(blocker_id,blocked_id) VALUES(?,?)')->execute([$me['id'], $t]);
            $db->prepare('DELETE FROM follows WHERE (follower_id=? AND followed_id=?) OR (follower_id=? AND followed_id=?)')->execute([$me['id'], $t, $t, $me['id']]); flash('ব্লক করা হয়েছে।'); go('?page=home');
        } elseif ($action === 'report') {
            $reason = trim((string)$_POST['reason']); if (!in_array($reason, ['Spam', 'Harassment', 'Inappropriate content', 'Other'], true)) $reason = 'Other';
            $db->prepare('INSERT INTO reports(reporter_id,item_type,item_id,reason) VALUES(?,?,?,?)')->execute([$me['id'], 'post', (int)$_POST['post_id'], $reason]); flash('ধন্যবাদ, মডারেটরদের জানানো হয়েছে।'); go($_SERVER['HTTP_REFERER'] ?? '?page=home');
        } elseif ($action === 'admin_settings' && $me['role'] === 'admin') {
            foreach (['active_users', 'apk_url', 'site_desc', 'site_title'] as $k) {
                if (isset($_POST[$k])) setSetting($db, $k, trim((string)$_POST[$k]));
            }
            flash('সাইট সেটিংস সেভ হয়েছে।'); go('?page=admin&tab=settings');
        } elseif ($action === 'admin_mon_settings' && $me['role'] === 'admin') {
            setSetting($db, 'mon_min_followers', (string)max(0, (int)$_POST['mon_min_followers']));
            setSetting($db, 'mon_min_video_views', (string)max(0, (int)$_POST['mon_min_video_views']));
            setSetting($db, 'mon_days', (string)max(1, (int)$_POST['mon_days']));
            setSetting($db, 'ad_payout_shows', (string)max(1, (int)($_POST['ad_payout_shows'] ?? 1000)));
            setSetting($db, 'ad_payout_amount', (string)max(0, (float)($_POST['ad_payout_amount'] ?? 50)));
            flash('মনিটাইজেশন ও অ্যাড পে-আউট রেট আপডেট হয়েছে।'); go('?page=admin&tab=monetize');
        } elseif ($action === 'admin_ad_config' && $me['role'] === 'admin') {
            setSetting($db, 'ad_frequency', (string)max(1, min(20, (int)($_POST['ad_frequency'] ?? 4))));
            setSetting($db, 'adsense_global_code', trim((string)($_POST['adsense_global_code'] ?? '')));
            flash('অ্যাড ডিসপ্লে সেটিংস সেভ হয়েছে।'); go('?page=admin&tab=ads');
        } elseif ($action === 'admin_ad_create' && $me['role'] === 'admin') {
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 120);
            $adType = (($_POST['ad_type'] ?? 'image') === 'adsense') ? 'adsense' : 'image';
            $placement = in_array($_POST['placement'] ?? 'feed', ['feed', 'video', 'all'], true) ? (string)$_POST['placement'] : 'feed';
            $preset = trim((string)($_POST['size_preset'] ?? '300x250'));
            if ($preset !== 'custom' && preg_match('/^(\d{2,4})x(\d{2,4})$/', $preset, $sm)) {
                $w = (int)$sm[1]; $h = (int)$sm[2];
            } else {
                $w = (int)($_POST['ad_width'] ?? 300); $h = (int)($_POST['ad_height'] ?? 250);
            }
            $w = max(80, min(1200, $w)); $h = max(40, min(900, $h));
            $targetUrl = url((string)($_POST['target_url'] ?? ''));
            $adsenseCode = trim((string)($_POST['adsense_code'] ?? ''));
            $img = '';
            if ($adType === 'image') {
                $img = saveImage('ad_image', false);
                if ($img === '') throw new RuntimeException('ইমেজ অ্যাডের জন্য একটি ছবি আপলোড করুন।');
            } elseif ($adsenseCode === '' && trim(setting($db, 'adsense_global_code', '')) === '') {
                throw new RuntimeException('Google AdSense কোড দিন।');
            }
            $db->prepare('INSERT INTO ads(title,ad_type,image_url,ad_width,ad_height,target_url,adsense_code,placement,active) VALUES(?,?,?,?,?,?,?,?,1)')
               ->execute([$title ?: 'Sponsored Ad', $adType, $img, $w, $h, $targetUrl, $adsenseCode, $placement]);
            flash('নতুন অ্যাড যুক্ত হয়েছে (' . $w . '×' . $h . ')।'); go('?page=admin&tab=ads');
        } elseif ($action === 'admin_ad_toggle' && $me['role'] === 'admin') {
            $db->prepare('UPDATE ads SET active = CASE WHEN active=1 THEN 0 ELSE 1 END WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
            flash('অ্যাড স্ট্যাটাস পরিবর্তন হয়েছে।'); go('?page=admin&tab=ads');
        } elseif ($action === 'admin_ad_delete' && $me['role'] === 'admin') {
            $db->prepare('DELETE FROM ads WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
            flash('অ্যাড ডিলিট করা হয়েছে।'); go('?page=admin&tab=ads');
        } elseif ($action === 'admin_mon_invite' && $me['role'] === 'admin') {
            $target = trim((string)($_POST['target'] ?? ''));
            $q = $db->prepare('SELECT id,name FROM users WHERE id=? OR LOWER(username)=LOWER(?) OR LOWER(email)=LOWER(?) LIMIT 1');
            $q->execute([(int)$target, $target, $target]); $tu = $q->fetch();
            if (!$tu) throw new RuntimeException('ইউজার পাওয়া যায়নি।');
            $uidT = (int)$tu['id'];
            $db->prepare("INSERT INTO monetization_apps(user_id,nid_number,mobile,mfs_number,mfs_company,nid_image,status,invited_by) VALUES(?, '', '', '', '', '', 'invited', ?) ON CONFLICT(user_id) DO UPDATE SET invited_by=excluded.invited_by, status=CASE WHEN status='approved' THEN 'approved' ELSE 'invited' END")
               ->execute([$uidT, $me['id']]);
            addNotif($db, $uidT, $me['id'], 'mon_invite', null, '🎉 অ্যাডমিন আপনাকে মনিটাইজেশনের জন্য আমন্ত্রণ জানিয়েছেন!', '?page=monetize');
            flash($tu['name'] . ' কে মনিটাইজেশনের জন্য ইনভাইট পাঠানো হয়েছে।'); go('?page=admin&tab=monetize');
        } elseif ($action === 'admin_mon_approve' && $me['role'] === 'admin') {
            $aid = (int)$_POST['id']; $q = $db->prepare('SELECT user_id FROM monetization_apps WHERE id=?'); $q->execute([$aid]); $uidT = (int)$q->fetchColumn();
            if ($uidT > 0) {
                $db->prepare("UPDATE monetization_apps SET status='approved' WHERE id=?")->execute([$aid]);
                addNotif($db, $uidT, $me['id'], 'mon_approved', null, '✅ অভিনন্দন! আপনার মনিটাইজেশন আবেদন অনুমোদিত হয়েছে।', '?page=monetize');
            }
            flash('মনিটাইজেশন অনুমোদিত হয়েছে।'); go('?page=admin&tab=monetize');
        } elseif ($action === 'admin_mon_reject' && $me['role'] === 'admin') {
            $aid = (int)$_POST['id']; $q = $db->prepare('SELECT user_id FROM monetization_apps WHERE id=?'); $q->execute([$aid]); $uidT = (int)$q->fetchColumn();
            if ($uidT > 0) {
                $db->prepare("UPDATE monetization_apps SET status='rejected' WHERE id=?")->execute([$aid]);
                addNotif($db, $uidT, $me['id'], 'mon_rejected', null, 'আপনার মনিটাইজেশন আবেদন প্রত্যাখ্যান করা হয়েছে।', '?page=monetize');
            }
            flash('আবেদন প্রত্যাখ্যান করা হয়েছে।'); go('?page=admin&tab=monetize');
        } elseif (str_starts_with($action, 'admin_') && $me['role'] === 'admin') {
            $id = (int)($_POST['id'] ?? 0);
            if ($action === 'admin_post') $db->prepare("UPDATE posts SET status='hidden' WHERE id=?")->execute([$id]);
            if ($action === 'admin_user') $db->prepare("UPDATE users SET status=CASE WHEN status='banned' THEN 'active' ELSE 'banned' END WHERE id=? AND role!='admin'")->execute([$id]);
            if ($action === 'admin_report') $db->prepare("UPDATE reports SET status='reviewed' WHERE id=?")->execute([$id]);
            if ($action === 'admin_page_delete') $db->prepare('DELETE FROM pages WHERE id=?')->execute([$id]);
            flash('সম্পন্ন হয়েছে।'); go('?page=admin&tab=' . rawurlencode((string)($_GET['tab'] ?? 'overview')));
        }
    } catch (Throwable $ex) {
        $msg = $ex instanceof PDOException ? 'ডাটাবেস সমস্যা হয়েছে বা তথ্য আগে থেকেই আছে।' : $ex->getMessage();
        if ($isAjax) jout(['ok' => false, 'error' => $msg]);
        flash($msg); go($_SERVER['HTTP_REFERER'] ?? ('?page=' . $page));
    }
}

/* ---------- OPEN CHAT FROM ?to=ID ---------- */
if ($me && $page === 'messages' && ($to = (int)($_GET['to'] ?? 0)) > 0 && $to !== $me['id'] && cnt($db, "SELECT COUNT(*) FROM users WHERE id=? AND status='active'", [$to])) {
    $a = min($me['id'], $to); $b = max($me['id'], $to);
    $q = $db->prepare('SELECT id FROM conversations WHERE user_a=? AND user_b=?'); $q->execute([$a, $b]); if ($cid = (int)$q->fetchColumn()) go('?page=messages&c=' . $cid);
    if (cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$me['id'], $to]) && cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$to, $me['id']])) go('?page=messages&c=' . openConversation($db, $me['id'], $to));
}

$notice = (string)($_SESSION['flash'] ?? ''); unset($_SESSION['flash']);
$meta = buildMeta($db, $page, $me);

/* ============================================================
   CSS
   ============================================================ */
const CSS = <<<'CSS'
:root{--bg:#eef2f6;--ink:#0f172a;--muted:#64748b;--blue:#0f9b8e;--blue2:#0d7f8a;--purple:#7b3fe4;--hover:#f1f5f9;--line:#e2e8f0;--green:#42b72a;--red:#e41e3f;--card:#ffffff}
*{box-sizing:border-box}
body{margin:0;background:radial-gradient(circle at 10% 10%,rgba(15,155,142,.08),transparent 35%),radial-gradient(circle at 90% 20%,rgba(123,63,228,.08),transparent 35%),var(--bg);color:var(--ink);font:15px/1.45 system-ui,-apple-system,"Segoe UI","Noto Sans Bengali",Kalpurush,sans-serif;min-height:100vh}
a{color:inherit;text-decoration:none}button,input,textarea,select{font:inherit}button{cursor:pointer}h1,h2,h3{margin:0}
.top{position:sticky;top:0;z-index:40;height:58px;background:rgba(255,255,255,.9);backdrop-filter:blur(14px);border-bottom:1px solid rgba(226,232,240,.8);box-shadow:0 4px 20px rgba(15,23,42,.06);display:flex;align-items:center;justify-content:space-between;padding:0 14px;gap:8px}
.tl{display:flex;align-items:center;gap:10px;flex:1}
.brand{display:flex;align-items:center;gap:8px;font-size:21px;letter-spacing:-.5px;color:#12384f}.brand img{width:38px;height:38px;border-radius:11px;box-shadow:0 4px 12px rgba(15,155,142,.28)}.brand b{font-weight:800}.brand span{font-weight:300;color:var(--blue)}
.sform input{background:var(--bg);border:1px solid var(--line);border-radius:20px;padding:9px 14px;width:250px;outline:0;transition:.2s}.sform input:focus{border-color:var(--blue);background:#fff;box-shadow:0 0 0 3px rgba(15,155,142,.12)}
.mainnav{display:flex;flex:2.4;justify-content:center;gap:4px;height:100%}.mainnav a{flex:0 1 88px;display:grid;place-items:center;color:var(--muted);border-bottom:3px solid transparent;position:relative;transition:.2s;border-radius:8px 8px 0 0}
.mainnav svg{width:24px;height:24px;fill:currentColor}.mainnav a.on{color:var(--blue);border-color:var(--blue);background:linear-gradient(180deg,transparent,rgba(15,155,142,.07))}.mainnav a:hover:not(.on){background:var(--hover);color:var(--ink)}
.badge{position:absolute;top:7px;left:calc(50% + 6px);background:var(--red);color:#fff;border-radius:10px;font-size:11px;padding:0 5px;min-width:18px;text-align:center;box-shadow:0 2px 6px rgba(228,30,63,.45);line-height:18px}.badge.z{display:none}
.tr{flex:1;display:flex;justify-content:flex-end;align-items:center;gap:8px}
.dd{position:relative}.dd summary{list-style:none;cursor:pointer}.dd summary::-webkit-details-marker{display:none}
.menu{position:absolute;right:0;top:calc(100% + 8px);background:#fff;border:1px solid var(--line);border-radius:12px;box-shadow:0 14px 36px rgba(15,23,42,.18);padding:8px;min-width:230px;z-index:50;animation:popIn .18s ease}
@keyframes popIn{from{opacity:0;transform:translateY(-6px) scale(.97)}to{opacity:1;transform:none}}
.menu a,.menu button.mi,.menu button.mitem{display:block;width:100%;text-align:left;background:none;border:0;padding:9px 11px;border-radius:8px;font-weight:600;transition:.15s}.menu a:hover,.menu button.mi:hover,.menu button.mitem:hover{background:var(--hover);color:var(--blue)}
.more{padding:4px 10px;border-radius:50%;color:var(--muted)}.more:hover{background:var(--hover)}
.wrap{max-width:1320px;margin:0 auto;display:grid;grid-template-columns:300px minmax(0,680px) 300px;gap:18px;justify-content:center;padding:18px 10px}
.wrap.one{display:block;max-width:960px;padding:0 0 20px}.wrap.wide{display:block;max-width:1160px}.wrap.mid{display:block;max-width:760px;padding:16px 10px}
.side{position:sticky;top:74px;align-self:start;max-height:calc(100vh - 86px);overflow:auto}
.card{background:var(--card);border:1px solid rgba(226,232,240,.85);border-radius:14px;box-shadow:0 4px 18px rgba(15,23,42,.05);padding:15px 17px;margin-bottom:15px;transition:transform .22s ease,box-shadow .22s ease}
.post:hover{box-shadow:0 10px 28px rgba(15,23,42,.08)}
.pad{padding:14px 16px}.meta{font-size:13px;color:var(--muted)}.grow{flex:1;min-width:0}
.sn a{display:flex;align-items:center;gap:10px;padding:10px;border-radius:10px;font-weight:600;transition:.18s}.sn a:hover{background:#fff;box-shadow:0 4px 12px rgba(15,23,42,.06);transform:translateX(3px);color:var(--blue)}
.av{width:40px;height:40px;border-radius:50%;background:var(--av,#1877f2);color:#fff;display:inline-grid;place-items:center;font-weight:700;object-fit:cover;flex:none;box-shadow:0 2px 8px rgba(15,23,42,.12)}
.av.s{width:32px;height:32px;font-size:13px}.av.xs{width:28px;height:28px;font-size:12px}.av.m{width:52px;height:52px;font-size:20px}.av.l{width:164px;height:164px;font-size:60px;border:5px solid #fff;box-shadow:0 10px 28px rgba(15,23,42,.18)}
.avwrap{position:relative;display:inline-block;z-index:6}
.avcam{position:absolute;right:6px;bottom:6px;width:36px;height:36px;border-radius:50%;background:#fff;border:2px solid var(--line);font-size:16px;display:grid;place-items:center;cursor:pointer;box-shadow:0 4px 10px rgba(0,0,0,.2)}
.btn{background:linear-gradient(135deg,var(--blue),var(--blue2));color:#fff;border:0;border-radius:9px;padding:8px 16px;font-weight:700;display:inline-block;transition:.18s;box-shadow:0 4px 12px rgba(15,155,142,.22)}.btn:hover{transform:translateY(-1px);filter:brightness(1.04)}.btn.g{background:#eef2f6;color:var(--ink);box-shadow:none}.btn.g:hover{background:#e2e8f0}
.btn.danger,.danger.btn{background:var(--red)!important;color:#fff!important;box-shadow:0 4px 12px rgba(228,30,63,.28)}
.field{width:100%;padding:11px 13px;border:1px solid var(--line);border-radius:10px;margin:5px 0 12px;background:#fff;outline:0;transition:.18s}.field:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(15,155,142,.12)}
.compose{position:relative;overflow:hidden}
.compose::before{content:"";position:absolute;inset:0;padding:2px;border-radius:14px;background:linear-gradient(120deg,rgba(15,155,142,.35),rgba(123,63,228,.28),rgba(15,155,142,.35));-webkit-mask:linear-gradient(#fff 0 0) content-box,linear-gradient(#fff 0 0);-webkit-mask-composite:xor;mask-composite:exclude;pointer-events:none;opacity:.55}
.compose .crow{display:flex;gap:10px;align-items:center}
.compose textarea{flex:1;border:1px solid var(--line);background:#f8fafc;border-radius:22px;padding:10px 16px;resize:none;outline:0;height:48px;min-height:48px;line-height:26px;font-size:15px;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;transition:height .18s,border-color .18s,white-space .18s}
.compose textarea::placeholder{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;color:#64748b}
.compose:focus-within textarea,.compose.open textarea{height:92px;border-radius:14px;border-color:var(--blue);background:#fff;white-space:normal;overflow-y:auto}
.compose:focus-within textarea::placeholder,.compose.open textarea::placeholder{white-space:normal}
.compose .cbar{display:none}.compose:focus-within .cbar,.compose.open .cbar{display:flex}
.cbar{display:flex;align-items:center;gap:10px;border-top:1px solid var(--line);margin-top:12px;padding-top:10px}.pick{cursor:pointer;font-weight:700;color:#16a34a;padding:6px 10px;border-radius:8px}.pick:hover{background:#dcfce7}.cbar .btn{margin-left:auto}
.uprog{display:none;height:24px;background:#e2e8f0;border-radius:12px;margin-top:10px;position:relative;overflow:hidden}
.uprog.on{display:block}
.upfill{height:100%;width:0%;background:linear-gradient(90deg,#0f9b8e,#38bdf8);transition:width .15s}
.uptxt{position:absolute;inset:0;display:grid;place-items:center;font-size:12px;font-weight:800;color:#0f172a}
.quickbar{display:flex;gap:10px;overflow-x:auto;padding:2px 0 12px;scrollbar-width:none}.quickbar::-webkit-scrollbar{display:none}
.qcard{min-width:105px;height:136px;border-radius:14px;background:linear-gradient(160deg,#0f9b8e,#0b6b82);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;font-weight:700;font-size:13px;padding:10px;text-align:center;box-shadow:0 8px 20px rgba(15,155,142,.22);transition:.22s;border:0}
.qcard:nth-child(2){background:linear-gradient(160deg,#7b3fe4,#4f46e5)}
.qcard:nth-child(3){background:linear-gradient(160deg,#f97316,#e11d74)}
.qcard:nth-child(4){background:linear-gradient(160deg,#0ea5e9,#2563eb)}
.qcard:hover{transform:translateY(-4px) scale(1.02)}
.qcard .qi{font-size:26px}
.srchbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.srchbar input[type=text],.srchbar input[type=search],.srchbar input:not([type]){flex:1;min-width:160px;padding:11px 14px;border:1px solid var(--line);border-radius:12px;background:#f8fafc;outline:0;transition:.18s}
.srchbar input:focus,.srchbar select:focus{border-color:var(--blue);background:#fff;box-shadow:0 0 0 3px rgba(15,155,142,.12)}
.srchbar select{padding:11px 12px;border:1px solid var(--line);border-radius:12px;background:#f8fafc;outline:0;max-width:220px}
.ph{display:flex;align-items:center;gap:10px}.nm{font-weight:700}.nm:hover{text-decoration:underline;color:var(--blue)}.pb{margin:12px 0;white-space:normal;font-size:15.5px}
.pimg{display:block;width:calc(100% + 34px);margin:8px -17px;max-height:560px;object-fit:cover;background:#e2e8f0}
.vidwrap{position:relative;width:calc(100% + 34px);margin:8px -17px;background:#000;overflow:hidden;-webkit-touch-callout:none;user-select:none}
.vidwrap video.pimg{width:100%;margin:0;max-height:600px;object-fit:contain;display:block}
.vmute{position:absolute;right:12px;top:12px;width:36px;height:36px;border-radius:50%;border:0;background:rgba(0,0,0,.62);color:#fff;font-size:16px;display:grid;place-items:center;z-index:3}
.sharedbox{border:1px solid var(--line);border-radius:12px;padding:12px;margin:10px 0;background:#f8fafc}
.sharedbox .pimg{width:calc(100% + 24px);margin:8px -12px}
.sharedbox .vidwrap{width:calc(100% + 24px);margin:8px -12px}
.cnt{display:flex;justify-content:space-between;color:var(--muted);font-size:14px;padding:7px 0}.acts{display:flex;border-top:1px solid var(--line);border-bottom:1px solid var(--line);padding:3px 0;gap:4px}
.act{flex:1;background:none;border:0;padding:9px;border-radius:8px;color:var(--muted);font-weight:700;transition:.16s}.act:hover{background:var(--hover);color:var(--ink)}.act.liked{color:var(--blue);animation:popLike .25s ease}
@keyframes popLike{0%{transform:scale(.85)}60%{transform:scale(1.12)}100%{transform:scale(1)}}
.cms{padding-top:8px}.cm{display:flex;gap:8px;margin:8px 0}.cmb{min-width:0}.bub{background:#f1f5f9;border-radius:18px;padding:7px 12px;display:inline-block;max-width:100%;word-break:break-word}.bub .nm{font-size:13px;display:block}
.cmeta{font-size:12px;color:var(--muted);padding:2px 12px}.cmeta a{font-weight:700}.replies{margin-top:2px}
.cf{display:flex;gap:8px;align-items:center;margin-top:8px}
.cf input[name=body]{flex:1;min-width:0;background:#f1f5f9;border:0;border-radius:20px;padding:9px 14px;outline:0}
.cf .sendb{background:linear-gradient(135deg,var(--blue),var(--blue2));color:#fff;border:0;border-radius:20px;padding:9px 16px;font-weight:700;font-size:14px;flex:none;white-space:nowrap;cursor:pointer}
.ptabs{display:flex;gap:4px;border-top:1px solid var(--line);margin-top:8px}.ptabs a{padding:14px 16px;font-weight:700;color:var(--muted);border-bottom:3px solid transparent}.ptabs a.on{color:var(--blue);border-color:var(--blue)}

/* Cover photo & profile header stacking (fixed for mobile & desktop) */
.cover{min-height:220px;height:300px;background:linear-gradient(135deg,#087fbd,#0f9b8e) center/cover no-repeat;border-radius:0 0 12px 12px;position:relative;z-index:1;overflow:hidden;display:block}
.phead{background:#fff;border:1px solid var(--line);box-shadow:0 8px 24px rgba(15,23,42,.07);border-radius:0 0 14px 14px;padding:0 24px;margin-bottom:16px;position:relative;z-index:3}
.pmain{display:flex;gap:16px;align-items:flex-end;margin-top:-58px;flex-wrap:wrap;padding-bottom:12px;position:relative;z-index:4}
.pmain h1{font-size:30px}.pbtns{display:flex;gap:8px;flex-wrap:wrap}

.about p{display:flex;gap:12px;margin:12px 0}.about b{min-width:110px;color:var(--muted);font-weight:600}.pcols{padding:0 8px}
.row{display:flex;align-items:center;gap:10px;margin:10px 0}.pg{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}.pgc{background:#fff;border-radius:12px;box-shadow:0 4px 16px rgba(15,23,42,.06);overflow:hidden}.pgc .cv{height:100px;background:#c9d3e3 center/cover}.pgc .in{padding:12px;margin-top:-34px}.pgc .av{border:3px solid #fff}
.mg{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:14px}.mi{background:#fff;border-radius:12px;box-shadow:0 4px 16px rgba(15,23,42,.06);overflow:hidden}.mi>img{width:100%;aspect-ratio:1;object-fit:cover;display:block;background:#e2e8f0}.mi .in{padding:10px 12px}.price{font-size:19px;font-weight:800}
.mi details summary{list-style:none}.mi details summary::-webkit-details-marker{display:none}.mi .btn{width:100%;text-align:center}.mi form{margin-top:8px}.mi .field{margin:4px 0 6px;padding:8px}
.msgr{display:grid;grid-template-columns:360px 1fr;background:#fff;border-radius:14px;box-shadow:0 8px 28px rgba(15,23,42,.08);height:calc(100vh - 94px);min-height:460px;overflow:hidden}
.clist{border-right:1px solid var(--line);display:flex;flex-direction:column;min-height:0}.clist h2{padding:14px 16px 4px}.csr{padding:6px 12px}.csr input{width:100%;background:var(--bg);border:0;border-radius:20px;padding:9px 14px;outline:0}
.ctabs{display:flex;gap:6px;padding:4px 12px}.ctabs a{padding:6px 12px;border-radius:16px;font-weight:700;color:var(--muted)}.ctabs a.on{background:#e0f5f2;color:var(--blue)}.lst{overflow:auto;flex:1;padding:4px 8px}
.ci{display:flex;align-items:center;gap:10px;padding:8px;border-radius:10px}.ci:hover,.ci.act{background:#f1f5f9}.ci.unread b{font-weight:800}.ci.unread .meta{color:var(--ink);font-weight:700}.dot{width:12px;height:12px;border-radius:50%;background:var(--blue)}
.thread{display:flex;flex-direction:column;min-height:0;height:100%;position:relative}
.thead{padding:10px 14px;border-bottom:1px solid var(--line);display:flex;gap:10px;align-items:center;background:#fff;z-index:2}.back{display:none;font-size:22px;color:var(--blue)}
#msgs{flex:1;min-height:0;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:4px;background:linear-gradient(180deg,#f8fafc,#eef2f6)}
.msg{display:flex;align-items:flex-end;gap:6px}.msg.mine{justify-content:flex-end}.mc{max-width:75%;display:flex;flex-direction:column}.mine .mc{align-items:flex-end}
.bubble{padding:8px 12px;border-radius:18px;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.08);word-break:break-word}.mine .bubble{background:linear-gradient(135deg,#0f9b8e,#0b7e8a);color:#fff}
.wtick{display:inline-block;margin-left:5px;font-size:12px;font-weight:800;opacity:.85}.wtick.seen{color:#7df5e5;opacity:1}
.mine .bubble .wtick{color:rgba(255,255,255,.82)}.mine .bubble .wtick.seen{color:#a7f3d0}
.mimg{max-width:260px;max-height:300px;border-radius:14px;margin-bottom:2px}
.offer{width:250px;border:1px solid var(--line);border-radius:14px;overflow:hidden;background:#fff;margin:4px 0}.oh{background:#e0f5f2;color:var(--blue);padding:6px 10px;font-size:12px;font-weight:700}.offer img{width:100%;height:170px;object-fit:cover;display:block}.ob{padding:8px 10px}.ot{font-weight:700}.op{margin-top:4px;color:#1c7b3a}.op b{font-size:18px}.on{margin-top:4px;font-size:14px;background:var(--bg);padding:6px 8px;border-radius:8px}
.composer{flex:none;display:flex;gap:8px;padding:10px;border-top:1px solid var(--line);align-items:center;background:#fff;position:sticky;bottom:0;z-index:2}
.composer input[type=text]{flex:1;background:var(--bg);border:0;border-radius:20px;padding:10px 14px;outline:0;min-width:0}
.composer .sendb{background:none;border:0;color:var(--blue);padding:4px;display:grid;place-items:center;flex:none;cursor:pointer}
.composer .sendb svg{width:28px;height:28px;fill:currentColor}
.mid-note{margin:auto;text-align:center;color:var(--muted);padding:20px}
dialog{border:0;border-radius:16px;padding:20px;width:min(540px,94vw);max-height:92vh;box-shadow:0 24px 60px rgba(0,0,0,.32)}dialog::backdrop{background:rgba(15,23,42,.58);backdrop-filter:blur(3px)}dialog label{font-weight:600;font-size:14px}
.toast{position:fixed;z-index:99;top:68px;left:50%;transform:translateX(-50%);background:#0f172a;color:#fff;padding:11px 18px;border-radius:10px;box-shadow:0 12px 32px rgba(0,0,0,.3);opacity:0;pointer-events:none;transition:.25s}.toast.show{opacity:1;pointer-events:auto}.toast a{color:#7df5e5;font-weight:700}
.auth{max-width:1000px;margin:60px auto;padding:0 16px;display:flex;gap:40px;align-items:center;justify-content:space-between}.auth .lg{flex:1}.auth h1{font-size:54px;color:#12384f;letter-spacing:-1px}.auth h1 span{font-weight:300}.auth .lg p{font-size:24px;max-width:500px}.auth .card{flex:0 0 400px;padding:22px}
.pill{background:#e0f5f2;color:var(--blue);border-radius:99px;padding:3px 10px;font-size:12px;font-weight:700}.pill.gold{background:#fef3c7;color:#b45309}.pill.red{background:#fee2e2;color:#b91c1c}.pill.green{background:#dcfce7;color:#15803d}
.table{width:100%;border-collapse:collapse}.table td,.table th{text-align:left;padding:9px;border-bottom:1px solid var(--line);vertical-align:top}.danger{color:var(--red)}
.anav{display:flex;gap:8px;margin:0 0 14px;flex-wrap:wrap}.anav a{background:#fff;padding:8px 14px;border-radius:9px;font-weight:700;border:1px solid var(--line)}.anav a.on{background:linear-gradient(135deg,var(--blue),var(--blue2));color:#fff;border-color:transparent}
.alogo{width:120px;height:120px;border-radius:24px;display:block;margin-bottom:6px}
.navprof,.sbtn{display:none}.navprof .av{width:30px;height:30px}.navprof.on .av{outline:2px solid var(--blue)}
.nocm .cbtn,.nocm .rep-btn{display:none}.cfn{padding:8px 4px}
.pick.ico{font-size:26px;padding:2px 6px;color:inherit}.prev{position:relative}.prev img,.prev video{max-width:100%;max-height:280px;border-radius:12px;margin-top:10px;display:block}
.rmprev{position:absolute;top:14px;right:6px;background:rgba(0,0,0,.65);color:#fff;border:0;border-radius:50%;width:28px;height:28px}
video.pimg{background:#000;max-height:600px;object-fit:contain}video.mimg{background:#000;max-width:260px}
.camc{position:absolute;right:14px;bottom:14px;background:#fff;border:0;border-radius:50%;width:40px;height:40px;font-size:18px;box-shadow:0 2px 8px rgba(0,0,0,.25);z-index:4}
.set h3{margin-bottom:6px}.set label{display:block;font-weight:700;font-size:14px;margin-top:10px}
.pubbar{background:linear-gradient(135deg,#0f9b8e,#0d7f8a);color:#fff;padding:10px 16px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;position:sticky;top:0;z-index:50}
.pubbar a{background:#fff;color:#0f9b8e;padding:6px 14px;border-radius:8px;font-weight:800;font-size:14px}
.shprev{border:1px solid var(--line);border-radius:12px;overflow:hidden;margin:10px 0;background:#f8fafc}
.shprev img{width:100%;max-height:210px;object-fit:cover;display:block;background:#e2e8f0}
.shprev .in{padding:10px 12px}
.shprev .in b{display:block;font-size:15px;margin-bottom:3px}
.shprev .in small{color:var(--muted);font-size:12px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.nlist{display:flex;flex-direction:column;gap:8px}
.nitem{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;background:#fff;border:1px solid var(--line);transition:.18s}
.nitem.unread{background:#e6fffb;border-color:rgba(15,155,142,.35)}
.nitem:hover{transform:translateX(2px);box-shadow:0 6px 18px rgba(15,23,42,.07)}
.nitem .nic{width:42px;height:42px;border-radius:50%;background:#e0f5f2;color:var(--blue);display:grid;place-items:center;font-size:19px;flex:none}
.nitem .grow b{display:block;font-size:14.5px}
.bar{height:12px;background:#e2e8f0;border-radius:999px;overflow:hidden;margin:6px 0 4px}.bar>span{display:block;height:100%;background:linear-gradient(90deg,#0f9b8e,#38bdf8);border-radius:999px}
@keyframes fadeUp{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
.post{animation:fadeUp .35s ease both}

/* Facebook-style Ad Cards */
.fb-ad-card{border:1px solid #bae6fd;background:linear-gradient(180deg,#ffffff 0%,#f0f9ff 100%);position:relative}
.fb-ad-top{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px}
.fb-ad-badge{font-size:11px;font-weight:800;letter-spacing:.04em;color:#0369a1;background:#e0f2fe;padding:3px 9px;border-radius:999px}
.fb-ad-size{font-size:11px;color:var(--muted);font-weight:700}
.fb-ad-title{font-weight:700;font-size:15px;margin-bottom:8px;color:var(--ink)}
.fb-ad-media{text-align:center}
.fb-ad-slot{display:grid;place-items:center;width:100%;overflow:hidden;border-radius:10px;background:#f8fafc;border:1px dashed #cbd5e1;padding:6px}

@media(max-width:1100px){.wrap{grid-template-columns:240px minmax(0,1fr)}.rside{display:none}}
@media(max-width:800px){
.wrap{display:block;padding:8px 0 76px}.wrap.one{padding-bottom:76px}.lside{display:none}.sform{display:none}.card{border-radius:10px;margin:0 8px 10px}
.mainnav{position:fixed;bottom:0;left:0;right:0;height:58px;background:rgba(255,255,255,.97);backdrop-filter:blur(12px);border-top:1px solid var(--line);z-index:40;flex:none;overflow-x:auto}.mainnav a{flex:0 0 58px;border-bottom:0;border-top:3px solid transparent}.mainnav a.on{border-top-color:var(--blue)}
.cover{display:block!important;visibility:visible!important;opacity:1!important;height:185px;min-height:185px;border-radius:0;margin:0;width:100%;position:relative;z-index:1}
.av.l{width:114px;height:114px;font-size:42px;border-width:4px}
.pmain{margin-top:-50px;flex-direction:column;align-items:center;text-align:center;position:relative;z-index:5}
.pmain h1{font-size:22px}.phead{padding:0 12px;border-radius:0;position:relative;z-index:4;background:#fff}
.pbtns{justify-content:center}.ptabs{justify-content:center}
.msgr{grid-template-columns:1fr;height:calc(100vh - 58px - 58px);border-radius:0;margin:0}.msgr.hasc{position:fixed;top:0;left:0;right:0;z-index:60;border-radius:0;box-shadow:none;background:#fff;height:100vh}.msgr.hasc .clist{display:none}.msgr:not(.hasc) .thread{display:none}.back{display:inline}.mc{max-width:82%}
.auth{display:block;margin:20px auto}.auth h1{font-size:40px}.auth .lg p{font-size:18px}.auth .card{margin-top:20px}
.navprof{display:grid}.sbtn{display:grid;font-size:21px;padding:6px}.brand{font-size:20px}
.composer{padding-bottom:calc(10px + env(safe-area-inset-bottom))}.compose textarea{font-size:15px}
}
.land{min-height:100vh;background:linear-gradient(-45deg,#050a1f,#0a1a3e,#062b4a,#050a1f);background-size:400% 400%;animation:gshift 18s ease infinite;color:#e8ecf6;overflow-x:hidden;position:relative;font-family:system-ui,-apple-system,"Segoe UI","Noto Sans Bengali",sans-serif}
@keyframes gshift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.orb{position:absolute;border-radius:50%;filter:blur(70px);opacity:.45;z-index:0;animation:flt 10s ease-in-out infinite;pointer-events:none}
.orb.a{width:400px;height:400px;background:#0f9b8e;top:-100px;left:-100px}
.orb.b{width:350px;height:350px;background:#7b3fe4;top:30%;right:-100px;animation-delay:-3s}
.orb.c{width:300px;height:300px;background:#e11d74;bottom:-80px;left:30%;animation-delay:-6s}
@keyframes flt{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(20px,-40px) scale(1.15)}}
.lhero{position:relative;z-index:2;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:40px 20px}
.lhero-logo{width:100px;height:100px;border-radius:26px;background:rgba(255,255,255,.08);backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,.15);display:grid;place-items:center;margin-bottom:20px;animation:pop .6s cubic-bezier(.2,.9,.3,1.4)}
.lhero-logo img{width:76px;height:76px;border-radius:18px}
@keyframes pop{0%{transform:scale(0);opacity:0}100%{transform:scale(1);opacity:1}}
.ltitle{font-size:clamp(36px,8vw,72px);font-weight:800;letter-spacing:-2px;margin:0;background:linear-gradient(90deg,#fff,#7df5e5,#b78cff);-webkit-background-clip:text;background-clip:text;color:transparent;animation:up .7s .1s both}
.ltitle span{font-weight:300}
@keyframes up{0%{transform:translateY(20px);opacity:0}100%{transform:translateY(0);opacity:1}}
.lsub{font-size:clamp(15px,2.5vw,20px);color:#a8b3c9;max-width:620px;margin:14px auto 0;animation:up .7s .2s both}
.lbtns{display:flex;gap:14px;margin-top:30px;flex-wrap:wrap;justify-content:center;animation:up .7s .3s both}
.hbtn{display:inline-flex;align-items:center;gap:8px;padding:14px 30px;border-radius:14px;font-weight:700;font-size:16px;transition:.2s;text-decoration:none;border:0;cursor:pointer}
.hbtn.primary{background:linear-gradient(135deg,#0f9b8e,#0d7f8a);color:#fff;box-shadow:0 8px 24px rgba(15,155,142,.35)}
.hbtn.primary:hover{transform:translateY(-2px);box-shadow:0 12px 32px rgba(15,155,142,.5)}
.hbtn.ghost{background:rgba(255,255,255,.07);color:#fff;border:1px solid rgba(255,255,255,.2);backdrop-filter:blur(6px)}
.hbtn.ghost:hover{background:rgba(255,255,255,.14)}
.hbtn.big{padding:18px 44px;font-size:18px}
.lstats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;max-width:900px;margin:40px auto 0;padding:0 20px;position:relative;z-index:2;width:100%}
.lstat{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:16px;padding:22px 14px;text-align:center;backdrop-filter:blur(8px)}
.lstat .num{font-size:34px;font-weight:800;color:#7df5e5}
.lstat .lbl{font-size:13px;color:#a8b3c9;margin-top:4px}
.lfeats{max-width:1100px;margin:0 auto;padding:70px 20px;position:relative;z-index:2}
.lfeats h2{text-align:center;font-size:clamp(26px,4vw,38px);margin-bottom:36px;font-weight:800}
.lfeats h2 span{background:linear-gradient(90deg,#7df5e5,#b78cff);-webkit-background-clip:text;background-clip:text;color:transparent}
.fgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}
.fc{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:18px;padding:24px;backdrop-filter:blur(8px);transition:.3s}
.fc:hover{transform:translateY(-6px);border-color:rgba(15,155,142,.5);box-shadow:0 16px 40px rgba(0,0,0,.3)}
.fc .fi{font-size:36px;margin-bottom:10px}
.fc h3{margin:0 0 8px;font-size:18px}
.fc p{margin:0;color:#a8b3c9;font-size:14px;line-height:1.6}
.ldl{max-width:800px;margin:0 auto;padding:40px 20px 70px;text-align:center;position:relative;z-index:2}
.ldl h2{font-size:clamp(24px,4vw,34px);margin:0 0 12px;font-weight:800}
.ldl p{color:#a8b3c9;margin:0 0 24px}
.lfoot{background:rgba(0,0,0,.3);border-top:1px solid rgba(255,255,255,.08);padding:40px 20px 20px;position:relative;z-index:2}
.fcols{max-width:1100px;margin:0 auto;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:30px}
.fcols h4{margin:0 0 12px;font-size:15px;color:#7df5e5}
.fcols a{display:block;color:#a8b3c9;font-size:14px;padding:5px 0;transition:.2s}
.fcols a:hover{color:#fff}
.fcols p{color:#a8b3c9;font-size:14px;line-height:1.7;margin:0}
.fcopy{max-width:1100px;margin:30px auto 0;padding-top:20px;border-top:1px solid rgba(255,255,255,.08);text-align:center;color:#7b87a0;font-size:13px}
.reveal{opacity:0;transform:translateY(30px);transition:.7s cubic-bezier(.2,.9,.3,1)}
.reveal.in{opacity:1;transform:none}
@media(max-width:600px){.lhero{min-height:auto;padding:60px 20px 30px}.lhero-logo{width:80px;height:80px}.lhero-logo img{width:60px;height:60px}}

/* Mobile navigation and the sky-blue interface */
:root{--bg:#f2f9ff;--card:#fff;--ink:#15334a;--muted:#537086;--blue:#087fbd;--blue2:#126b9d;--line:#d5eaf6;--hover:#e7f5ff;--purple:#398ac2}
body{background:#f2f9ff;background-image:radial-gradient(ellipse at 8% 4%,#d5efff 0,transparent 34%),radial-gradient(ellipse at 94% 24%,#e1f4ff 0,transparent 32%);background-attachment:fixed}
.top{background:rgba(255,255,255,.96);border-color:var(--line)}
.brand,.brand span{color:#087fbd}.card,.pgc,.mi{border-color:var(--line);box-shadow:0 5px 20px rgba(25,105,155,.07)}
.homeintro{position:relative;isolation:isolate;overflow:hidden;margin:0 0 14px;padding:22px 22px 20px;border:1px solid #bde5fa;border-radius:20px;background:linear-gradient(115deg,#fff 8%,#e5f6ff 60%,#c6ebff);color:#15334a}
.homeintro:before{content:"";position:absolute;z-index:-1;inset:0;background:repeating-linear-gradient(120deg,transparent 0 24px,rgba(38,158,219,.09) 25px 26px,transparent 27px 49px);mask-image:linear-gradient(90deg,transparent 30%,#000);pointer-events:none}
.homeintro:after{content:"";position:absolute;z-index:-1;width:120px;height:120px;border:1px solid #71c7f0;border-radius:50%;right:-32px;top:-52px;box-shadow:0 0 0 16px #8ed8f733,0 0 0 33px #8ed8f722;animation:skyFloat 7s ease-in-out infinite;pointer-events:none}
.homeintro .eyebrow{font-size:11px;font-weight:800;letter-spacing:.13em;color:#096c9d}.homeintro h1{font-size:clamp(24px,4vw,34px);line-height:1.2;letter-spacing:-.035em;margin:7px 0 4px}.homeintro p{margin:0;color:#426880;font-size:14px}
@keyframes skyFloat{50%{transform:translate(-8px,9px)}}
.quickbar{gap:8px;scroll-snap-type:x proximity;overscroll-behavior-x:contain}.qcard{scroll-snap-align:start;background:#fff;border-color:var(--line);color:var(--ink)}.qcard:hover{border-color:#83c9ed;background:#f4fbff;transform:translateY(-2px)}
.btn:not(.g){background:linear-gradient(120deg,#087fbd,#159bd3)}
.mobile-settings{display:none}
@media(max-width:800px){
 html,body{height:auto;min-height:100%;overflow-x:clip;overflow-y:auto}
 body{padding-bottom:calc(64px + env(safe-area-inset-bottom,0px));background-attachment:scroll}
 .top{backdrop-filter:none;-webkit-backdrop-filter:none;position:sticky;top:0;height:54px;z-index:35}
 .mainnav{position:fixed;top:auto;bottom:0;left:0;right:0;width:100%;height:calc(58px + env(safe-area-inset-bottom,0px));padding-bottom:env(safe-area-inset-bottom,0px);display:flex;align-items:stretch;justify-content:space-around;gap:0;overflow:visible;z-index:45;background:#fff;border-top:1px solid #cbe7f6;box-shadow:0 -4px 18px #2479a312}
 .mainnav a{flex:1 1 0;min-width:0;border:0;border-top:3px solid transparent;border-radius:0;display:grid;place-items:center;padding:0;touch-action:manipulation}
 .mainnav a.on{border-top-color:var(--blue);background:#eaf7ff}.mainnav svg{width:23px;height:23px}
 .navprof .av{width:30px;height:30px}.wrap,.wrap.one,.wrap.mid,.wrap.wide{display:block;min-height:0;height:auto;max-height:none;overflow:visible;padding:10px 0 12px;margin:0 auto}
 .wrap>section,.wrap>div{min-width:0;height:auto;overflow:visible}.homeintro{margin:0 8px 12px;padding:17px;border-radius:16px}
 .mobile-settings{display:grid;place-items:center;width:38px;height:38px;border:1px solid var(--line);border-radius:12px;background:#edf8ff;color:var(--blue);font-size:20px}
 .menu{z-index:55}.pbtns{gap:8px;position:relative;z-index:2}.pbtns .btn{min-height:42px;display:inline-flex;align-items:center;justify-content:center}
 dialog{max-height:calc(100dvh - 28px);overflow-y:auto;overscroll-behavior:contain;width:min(540px,94vw)}
 .card{margin-left:8px;margin-right:8px}.quickbar{padding:2px 8px 10px}
}
@media(prefers-reduced-motion:reduce){*,*:before,*:after{animation-duration:.01ms!important;animation-iteration-count:1!important;scroll-behavior:auto!important;transition-duration:.01ms!important}}

/* Animated typing indicator below all messages */
.liveTyping{display:inline-flex;align-items:center;gap:8px;padding:8px 14px;margin:6px 14px 4px;border-radius:18px;background:#ffffff;border:1px solid #d5eaf6;box-shadow:0 4px 14px rgba(8,127,189,.1);color:#087fbd;font-size:12.5px;font-weight:700;align-self:flex-start;animation:fadeUp .2s ease}
.liveTyping[hidden],.chatProgress[hidden]{display:none}
.typingDots{display:inline-flex;align-items:center;gap:4px}
.typingDots i{display:block;width:7px;height:7px;border-radius:50%;background:linear-gradient(135deg,#087fbd,#159bd3);animation:dotBounce 1.15s infinite ease-in-out}
.typingDots i:nth-child(2){animation-delay:.18s}
.typingDots i:nth-child(3){animation-delay:.36s}
@keyframes dotBounce{0%,60%,100%{transform:translateY(0) scale(.85);opacity:.5}30%{transform:translateY(-5px) scale(1.15);opacity:1}}
.chatProgress{padding:6px 14px;background:#e2f4ff;color:#126b9d;font-size:13px}

/* Incoming Call & Modern Audio/Video Call UI (inspired by sample screens) */
.incomingCall{position:fixed;top:64px;right:12px;z-index:95;background:linear-gradient(135deg,#191438,#2a185c);color:#fff;padding:12px 16px;border-radius:16px;border:1px solid rgba(183,140,255,.35);box-shadow:0 12px 30px rgba(25,20,56,.45);display:flex;align-items:center;gap:10px;animation:callPop .35s ease-out,callGlow 1.6s ease-in-out infinite}
.incomingCall:before{content:'☎';display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:rgba(34,197,94,.22);color:#4ade80;animation:ringIcon .8s ease-in-out infinite}
.callPanel .callLabel{display:inline-flex;align-items:center;gap:9px;font-size:16px;font-weight:700;letter-spacing:.2px}
.callPanel .callLabel:before{content:'';width:10px;height:10px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.65);animation:callPulse 1.3s infinite}
@keyframes ringIcon{0%,100%{transform:rotate(-18deg)}50%{transform:rotate(18deg)}}
@keyframes callPulse{0%{box-shadow:0 0 0 0 rgba(34,197,94,.65)}70%{box-shadow:0 0 0 10px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
@keyframes callGlow{0%,100%{box-shadow:0 10px 26px rgba(42,24,92,.5)}50%{box-shadow:0 12px 34px rgba(123,63,228,.65)}}
@keyframes callPop{from{opacity:0;transform:scale(.92) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}

.callPanel{position:fixed;inset:0;z-index:1000;background:radial-gradient(circle at top,#24154d 0%,#110d24 100%);display:grid;place-items:center;padding:14px;color:#fff}
.callInner{background:linear-gradient(180deg,rgba(35,23,74,.95),rgba(17,13,36,.98));border:1px solid rgba(255,255,255,.14);border-radius:28px;padding:26px 22px;width:min(420px,100%);min-height:min(540px,88dvh);display:flex;flex-direction:column;align-items:center;justify-content:space-between;text-align:center;box-shadow:0 24px 70px rgba(0,0,0,.55);animation:callPop .26s ease-out}
.callPeerBox{display:flex;flex-direction:column;align-items:center;gap:10px;margin-top:10px}
.callAvatarRing{width:128px;height:128px;border-radius:50%;padding:4px;background:linear-gradient(135deg,#8b5cf6,#06b6d4);box-shadow:0 0 0 10px rgba(139,92,246,.16),0 16px 36px rgba(0,0,0,.45);display:grid;place-items:center;animation:avatarPulse 2.2s ease-in-out infinite}
@keyframes avatarPulse{0%,100%{box-shadow:0 0 0 8px rgba(139,92,246,.16),0 16px 36px rgba(0,0,0,.45)}50%{box-shadow:0 0 0 18px rgba(139,92,246,.05),0 18px 40px rgba(0,0,0,.55)}}
.callPeerAv{width:100%;height:100%;border-radius:50%;object-fit:cover;background:var(--av,#7b3fe4);color:#fff;font-size:48px;font-weight:800;display:grid;place-items:center}
.callPeerName{font-size:22px;font-weight:800;margin-top:4px}
.callSub{font-size:13px;color:#c4b5fd}
.callVideos{display:flex;gap:8px;margin:10px 0;width:100%}
.callVideos video{width:48%;background:#17344b;border-radius:12px;min-height:70px}
.callActions{display:flex;gap:12px;flex-wrap:wrap;justify-content:center;width:100%;margin-top:14px}
.callActions .btn{min-height:46px;border-radius:999px;padding:10px 20px;background:rgba(255,255,255,.14);color:#fff;box-shadow:none;border:1px solid rgba(255,255,255,.16)}
.callActions .btn:hover{background:rgba(255,255,255,.24)}
.callActions .btn.endCallBtn{background:linear-gradient(135deg,#ef4444,#dc2626)!important;border-color:transparent;box-shadow:0 8px 22px rgba(239,68,68,.45)!important}
.callActions .btn.acceptCallBtn{background:linear-gradient(135deg,#22c55e,#16a34a)!important;border-color:transparent;box-shadow:0 8px 22px rgba(34,197,94,.45)!important}
.callActions .btn.isMuted{background:#f59e0b!important;color:#0f172a!important}

.callBtn{width:42px;height:42px;display:grid;place-items:center;border:1px solid #c4e9fc;border-radius:50%;background:#e6f6ff;color:#087fbd;transition:transform .2s,background .2s;flex:none}.callBtn svg{width:21px;height:21px;fill:currentColor}.callBtn:hover,.callBtn:focus-visible{transform:scale(1.09);background:#c9edff;box-shadow:0 0 0 5px #38bdf822}.callBtn:active{transform:scale(.94)}

/* Full-screen Video Call + Picture-in-Picture Local Preview */
.callPanel.videoCall{padding:0;background:#0d0b1a}
.callPanel.videoCall .callInner{width:100%;height:100%;max-width:none;min-height:100%;border-radius:0;border:0;background:#0d0b1a;color:#fff;position:relative;padding:0;overflow:hidden;display:block}
.callPanel.videoCall .callPeerBox{position:absolute;top:16px;left:16px;z-index:3;align-items:flex-start;margin-top:0;background:rgba(17,13,36,.62);backdrop-filter:blur(10px);padding:10px 14px;border-radius:16px;border:1px solid rgba(255,255,255,.14)}
.callPanel.videoCall .callAvatarRing{display:none}
.callPanel.videoCall .callPeerName{font-size:16px;margin-top:0}
.callPanel.videoCall .callVideos{position:absolute;inset:0;margin:0;display:block;height:100%}
.callPanel.videoCall .remoteVideo{width:100%;height:100%;object-fit:contain;background:#0d0b1a;border-radius:0}
.callPanel.videoCall .localVideo{position:absolute;right:16px;top:68px;width:min(28%,150px);aspect-ratio:3/4;height:auto;min-height:0;object-fit:cover;border:2px solid rgba(255,255,255,.85);border-radius:16px;box-shadow:0 12px 30px rgba(0,0,0,.55);z-index:3}
.callPanel.videoCall .callActions{position:absolute;bottom:calc(22px + env(safe-area-inset-bottom,0px));left:12px;right:12px;width:auto;justify-content:center;z-index:4;background:rgba(17,13,36,.68);backdrop-filter:blur(12px);padding:10px 14px;border-radius:999px;border:1px solid rgba(255,255,255,.14)}
.callPanel:not(.videoCall) .callVideos video{display:none}
img{content-visibility:auto}.av,.brand img,.fb-ad-card img{content-visibility:visible}
@media(prefers-reduced-motion:reduce){.callBtn,.callAvatarRing,.typingDots i{transition:none;animation:none}}
CSS;

/* ============================================================
   JS
   ============================================================ */
const JS = <<<'JS'
const CSRF=document.querySelector('meta[name=csrf]')?.content||'';
const $=(s,r=document)=>r.querySelector(s),$$=(s,r=document)=>[...r.querySelectorAll(s)];
let tt;function toast(m,l){const t=$('#toast');if(!t)return;t.textContent=m;if(l){const a=document.createElement('a');a.href=l[0];a.textContent=' '+l[1];t.append(a)}t.classList.add('show');clearTimeout(tt);tt=setTimeout(()=>t.classList.remove('show'),4000)}
if($('#toast')&&$('#toast').textContent.trim())toast($('#toast').textContent);

if(typeof IntersectionObserver!=='undefined'){
  const io=new IntersectionObserver(es=>{es.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:.15});
  $$('.reveal').forEach(el=>io.observe(el));
  const cio=new IntersectionObserver(es=>{es.forEach(e=>{if(e.isIntersecting){animCount(e.target);cio.unobserve(e.target)}})},{threshold:.3});
  $$('.lstat .num[data-target]').forEach(el=>cio.observe(el));
}else{$$('.lstat .num[data-target]').forEach(animCount)}
function animCount(el){const target=+el.dataset.target;if(!target){el.textContent='0';return}let cur=0;const step=Math.max(1,Math.ceil(target/60));const timer=setInterval(()=>{cur+=step;if(cur>=target){cur=target;clearInterval(timer)}el.textContent=cur.toLocaleString('en-US')},25)}

/* Ad impression tracking on feed scroll / visibility */
function initAds(root=document){
  const ads=$$('.fb-ad-card',root);
  if(!ads.length || typeof IntersectionObserver==='undefined')return;
  const aio=new IntersectionObserver(es=>{
    es.forEach(en=>{
      if(en.isIntersecting && en.intersectionRatio>=.5){
        const el=en.target;
        if(!el.dataset.impSent){
          el.dataset.impSent='1';
          const adId=el.dataset.adId||0;
          const ownerId=el.dataset.ownerId||0;
          const pl=el.dataset.placement||'feed';
          if(+adId>0){
            fetch('?api=ad_imp&ad_id='+encodeURIComponent(adId)+'&owner_id='+encodeURIComponent(ownerId)+'&pl='+encodeURIComponent(pl),{headers:{'X-Requested-With':'fetch'}}).catch(()=>{});
          }
        }
        aio.unobserve(el);
      }
    });
  },{threshold:[.5]});
  ads.forEach(a=>{if(!a.dataset.aobs){a.dataset.aobs='1';aio.observe(a)}});
}
initAds();

document.addEventListener('contextmenu',e=>{if(e.target.closest('video,.vidwrap'))e.preventDefault()});

function initVideos(root=document){
  const vids=$$('video.fbvid',root);
  if(!vids.length)return;
  vids.forEach(v=>{
    if(v.dataset.bound)return;
    v.dataset.bound='1';
    v.addEventListener('timeupdate',()=>{
      if(v.currentTime>=2 && !v.dataset.counted){
        v.dataset.counted='1';
        const wrap=v.closest('.vidwrap');
        const pid=wrap?.dataset.vpid||0;
        if(pid && +pid>0){fetch('?api=view_video&pid='+pid,{headers:{'X-Requested-With':'fetch'}}).catch(()=>{});}
      }
    });
  });
  if(typeof IntersectionObserver!=='undefined'){
    const vio=new IntersectionObserver(es=>{
      es.forEach(en=>{
        const v=en.target;
        if(en.isIntersecting && en.intersectionRatio>=.55){v.play().catch(()=>{})}
        else if(!v.paused && !v.dataset.userPaused){v.pause()}
      });
    },{threshold:[0,.55,.8]});
    vids.forEach(v=>{if(!v.dataset.obs){v.dataset.obs='1';vio.observe(v)}});
  }
}
document.addEventListener('click',e=>{
  const vm=e.target.closest('.vmute');
  if(vm){
    const v=vm.closest('.vidwrap').querySelector('video');
    if(v){v.muted=!v.muted;vm.textContent=v.muted?'🔇':'🔊';if(!v.muted)v.play().catch(()=>{})}
  }
});
document.addEventListener('play',e=>{if(e.target.matches('video.fbvid'))e.target.dataset.userPaused='';},true);
document.addEventListener('pause',e=>{if(e.target.matches('video.fbvid')&&!e.target.ended)e.target.dataset.userPaused='1';},true);
initVideos();

document.addEventListener('change',e=>{
  const avInp=e.target.closest('#avatarInput');
  if(avInp && avInp.files[0]){
    const f=avInp.closest('form');
    if(f){toast('প্রোফাইল ছবি আপলোড হচ্ছে...');f.submit()}
  }
});

async function send(fd,action){fd.set('csrf',CSRF);fd.set('action',action);let j;try{const r=await fetch(location.href.split('#')[0],{method:'POST',body:fd,headers:{'X-Requested-With':'fetch'}});j=await r.json()}catch(e){j={ok:false,error:'সার্ভারে সমস্যা হয়েছে।'}}if(!j.ok)toast(j.error||'ত্রুটি');return j}
async function get(q){try{const r=await fetch('?api='+q,{headers:{'X-Requested-With':'fetch'}});return r.ok?await r.json():null}catch(e){return null}}
function setLike(po,on,n){$('.lk',po).classList.toggle('liked',on);$('.lc',po).textContent=n;$('.lcw',po).style.visibility=n>0?'visible':'hidden'}
function applyCounts(po,s){if(s.likes!==undefined&&Date.now()-(po._t||0)>2500)setLike(po,s.liked,s.likes);if(s.comments!==undefined)$('.cc',po).textContent=s.comments}
function addComment(po,id,parent,html){if(!po||$('.cm[data-cid="'+id+'"]',po))return;const h=parent?$('.cm[data-cid="'+parent+'"] .replies',po):$('.cms-list',po);if(h)h.insertAdjacentHTML('beforeend',html)}
function addMsg(box,id,html){if($('.msg[data-id="'+id+'"]',box))return;const typ=$('#typingState',box);if(typ)typ.insertAdjacentHTML('beforebegin',html);else box.insertAdjacentHTML('beforeend',html)}
function updateTicks(maxSeen){if(!maxSeen)return;$$('.msg.mine .wtick',document).forEach(t=>{if(+t.dataset.mid<=maxSeen){t.classList.add('seen');t.textContent='✓✓'}})}
function badge(n){const b=$('#msgBadge');if(!b)return;b.textContent=n;b.classList.toggle('z',!n)}
function nbadge(n){const b=$('#notifBadge');if(!b)return;b.textContent=n;b.classList.toggle('z',!n)}

// Sound effects are unlocked after the first user gesture (browser autoplay policy).
let audioContext=null,lastUnread=null,lastNotif=null,incomingKey='',ringTimer=null;
function enableTone(){try{audioContext ||= new (window.AudioContext||window.webkitAudioContext)();if(audioContext.state==='suspended')audioContext.resume()}catch(e){}}
document.addEventListener('pointerdown',enableTone,{once:true});
function tone(freq=700,duration=.14,delay=0,type='sine',volume=.055){
 try{if(!audioContext||audioContext.state!=='running')return;const t=audioContext.currentTime+delay,o=audioContext.createOscillator(),g=audioContext.createGain();o.type=type;o.frequency.setValueAtTime(freq,t);g.gain.setValueAtTime(.0001,t);g.gain.exponentialRampToValueAtTime(volume,t+.018);g.gain.exponentialRampToValueAtTime(.0001,t+duration);o.connect(g);g.connect(audioContext.destination);o.start(t);o.stop(t+duration+.02)}catch(e){}
}
function soundMessage(){tone(740,.10,0,'sine',.045);tone(980,.13,.11,'sine',.04)}
function chime(){soundMessage()}
function soundNotification(){tone(520,.13,0,'triangle',.045);tone(780,.18,.14,'triangle',.05)}
function soundCall(){tone(440,.28,0,'sine',.06);tone(560,.28,.32,'sine',.06);tone(440,.28,.64,'sine',.06)}
function startRinging(){if(ringTimer)return;soundCall();ringTimer=setInterval(soundCall,1900)}
function stopRinging(){if(ringTimer){clearInterval(ringTimer);ringTimer=null}}
const oldBadge=badge,oldNbadge=nbadge;
badge=function(n){if(lastUnread!==null&&n>lastUnread)soundMessage();lastUnread=n;oldBadge(n)};
nbadge=function(n){if(lastNotif!==null&&n>lastNotif)soundNotification();lastNotif=n;oldNbadge(n)};
if(CSRF && !document.querySelector('#msgs'))setInterval(async()=>{
 if(document.hidden)return;const j=await get('incoming'),c=j?.call;let el=document.querySelector('#incomingCall');
 if(!c){el?.remove();incomingKey='';stopRinging();return}
 const key=c.conversation_id+':'+c.payload;if(key===incomingKey)return;incomingKey=key;startRinging();el?.remove();
 el=document.createElement('a');el.id='incomingCall';el.className='incomingCall';el.href='?page=messages&c='+Number(c.conversation_id);
 const label=document.createElement('span');label.textContent=c.name+' কল করছেন — গ্রহণ করতে খুলুন';el.append(label);document.body.append(el);
},2000);

// Conversation presence, animated typing & modern peer-to-peer calls.
(()=>{
const box=document.querySelector('#msgs');if(!box)return;
const cid=box.dataset.cid, typing=document.querySelector('#typingState');
const thead=document.querySelector('.thead');
const peerName=thead?.querySelector('.nm')?.textContent?.trim()||'ব্যবহারকারী';
const peerAvEl=thead?.querySelector('.av');
const peerAvSrc=peerAvEl?.tagName==='IMG'?peerAvEl.src:'';
const peerAvColor=peerAvEl?.style?.getPropertyValue('--av')||'#7b3fe4';
const peerInitial=(peerName[0]||'?').toUpperCase();

let cursor=0,typingAt=0,typingTimer,pc=null,stream=null,remote=null,pending=[],panel=null,active=false,micMuted=false,camOff=false;
async function emit(kind,payload=''){
 const f=new FormData();f.set('cid',cid);f.set('csrf',CSRF);f.set('kind',kind);f.set('payload',payload);
 try{await fetch('?api=live',{method:'POST',body:f})}catch(e){}
}
const input=document.querySelector('.composer[data-ajax="message_send"] input[name=body]');
input?.addEventListener('input',()=>{if(Date.now()-typingAt>1400){typingAt=Date.now();emit('typing')}});
function closeCall(notify=true){stopRinging();if(notify&&active)emit('end');active=false;micMuted=false;camOff=false;if(pc){pc.onicecandidate=null;pc.close();pc=null}stream?.getTracks().forEach(t=>t.stop());stream=null;remote=null;pending=[];panel?.remove();panel=null}
function buildAvatarHtml(){
  if(peerAvSrc)return '<img class="callPeerAv" src="'+peerAvSrc.replace(/"/g,'&quot;')+'" alt="">';
  return '<div class="callPeerAv" style="--av:'+peerAvColor.replace(/"/g,'&quot;')+'">'+peerInitial+'</div>';
}
function dialog(label,sub=''){
  panel?.remove();panel=document.createElement('div');panel.className='callPanel';
  panel.innerHTML='<div class="callInner"><div class="callPeerBox"><div class="callAvatarRing">'+buildAvatarHtml()+'</div><div class="callPeerName">'+peerName.replace(/</g,'&lt;')+'</div><b class="callLabel"></b><div class="callSub"></div></div><div class="callVideos"><audio class="remoteAudio" autoplay></audio><video class="remoteVideo" autoplay playsinline muted></video><video class="localVideo" autoplay playsinline muted></video></div><div class="callActions"></div></div>';
  document.body.append(panel);
  panel.querySelector('.callLabel').textContent=label;
  panel.querySelector('.callSub').textContent=sub;
  return panel;
}
function button(label,fn,cls=''){const b=document.createElement('button');b.className='btn'+(cls?' '+cls:'');b.type='button';b.textContent=label;b.onclick=fn;panel.querySelector('.callActions').append(b);return b}
function toggleMute(){
  if(!stream)return;
  micMuted=!micMuted;
  stream.getAudioTracks().forEach(t=>t.enabled=!micMuted);
  const btn=panel?.querySelector('.muteBtn');
  if(btn){btn.textContent=micMuted?'🔇 আনমিউট':'🎙️ মিউট';btn.classList.toggle('isMuted',micMuted)}
}
function toggleCam(){
  if(!stream)return;
  camOff=!camOff;
  stream.getVideoTracks().forEach(t=>t.enabled=!camOff);
  const btn=panel?.querySelector('.camBtn');
  if(btn){btn.textContent=camOff?'📷 ক্যামেরা চালু':'📹 ক্যামেরা বন্ধ';btn.classList.toggle('isMuted',camOff)}
}
async function setup(video){
 if(panel)panel.classList.toggle('videoCall',video);
 const audioConstraints={echoCancellation:true,noiseSuppression:true,autoGainControl:true,channelCount:2};
 const videoConstraints=video?{width:{ideal:1280},height:{ideal:720},frameRate:{ideal:30,max:30},facingMode:'user'}:false;
 stream=await navigator.mediaDevices.getUserMedia({audio:audioConstraints,video:videoConstraints});
 const iceServers=[
  {urls:['stun:stun.l.google.com:19302','stun:stun1.l.google.com:19302','stun:stun.cloudflare.com:3478']},
  {urls:['turn:openrelay.metered.ca:80','turn:openrelay.metered.ca:80?transport=tcp','turn:openrelay.metered.ca:443?transport=tcp'],username:'openrelayproject',credential:'openrelayproject'}
 ];
 pc=new RTCPeerConnection({iceServers,iceCandidatePoolSize:10,bundlePolicy:'max-bundle'});
 stream.getTracks().forEach(t=>pc.addTrack(t,stream));
 pc.onicecandidate=e=>{if(e.candidate)emit('ice',JSON.stringify(e.candidate.toJSON?e.candidate.toJSON():e.candidate))};
 pc.ontrack=e=>{
  if(!remote)remote=new MediaStream();
  if(!remote.getTracks().some(t=>t.id===e.track.id))remote.addTrack(e.track);
  const v=panel?.querySelector('.remoteVideo'),a=panel?.querySelector('.remoteAudio');
  if(v){v.srcObject=remote;v.muted=true;v.playsInline=true;v.play().catch(()=>{});}
  if(a){a.srcObject=remote;a.muted=false;a.volume=1;a.autoplay=true;a.play().catch(()=>{
   if(panel&&!panel.querySelector('.enableAudio')){const b=document.createElement('button');b.className='btn enableAudio';b.type='button';b.textContent='🔊 অডিও চালু করুন';b.onclick=()=>a.play().then(()=>b.remove()).catch(()=>toast('ফোনের মিডিয়া ভলিউম ও ব্রাউজার সাউন্ড পরীক্ষা করুন।'));panel.querySelector('.callActions').append(b)}
  });}
 };
 pc.onconnectionstatechange=()=>{if(!panel||!pc)return;const st=pc.connectionState;const sub=panel.querySelector('.callSub');if(st==='connected'){panel.querySelector('.callLabel').textContent='কল সংযুক্ত ✓';if(sub)sub.textContent='HD কানেকশন সক্রিয়';}else if(st==='disconnected'){panel.querySelector('.callLabel').textContent='সংযোগ দুর্বল…';if(sub)sub.textContent='পুনরায় সংযোগের চেষ্টা চলছে';}else if(st==='failed'){panel.querySelector('.callLabel').textContent='সংযোগ ব্যর্থ';}};
 const v=panel?.querySelector('.localVideo');if(v){v.srcObject=stream;v.muted=true;v.playsInline=true;v.play().catch(()=>{});}
 active=true;
 for(const sender of pc.getSenders()){try{const p=sender.getParameters();p.encodings=p.encodings?.length?p.encodings:[{}];if(sender.track?.kind==='video'){p.encodings[0].maxBitrate=1800000;p.encodings[0].maxFramerate=30;}else if(sender.track?.kind==='audio'){p.encodings[0].maxBitrate=64000;}await sender.setParameters(p);}catch(e){}}
}
function attachCallControls(video){
  const act=panel?.querySelector('.callActions');
  if(!act)return;
  act.innerHTML='';
  const mb=button('🎙️ মিউট',toggleMute,'muteBtn');
  mb.classList.toggle('isMuted',micMuted);
  if(video){
    const cb=button('📹 ক্যামেরা বন্ধ',toggleCam,'camBtn');
    cb.classList.toggle('isMuted',camOff);
  }
  button('📵 কল শেষ',()=>closeCall(),'endCallBtn');
}
async function setRemote(desc){await pc.setRemoteDescription(desc);for(const c of pending)await pc.addIceCandidate(c).catch(()=>{});pending=[]}
document.querySelectorAll('[data-call]').forEach(b=>b.onclick=async()=>{
  if(active)return;
  const video=b.dataset.call==='video';
  dialog(video?'ভিডিও কল করা হচ্ছে…':'অডিও কল করা হচ্ছে…','সংযোগ স্থাপন হচ্ছে');
  button('📵 বাতিল',()=>closeCall(),'endCallBtn');
  try{
    await setup(video);
    const offer=await pc.createOffer();await pc.setLocalDescription(offer);
    await emit('offer',JSON.stringify({desc:pc.localDescription,video}));
    attachCallControls(video);
  }catch(e){
    closeCall(false);
    toast(location.protocol!=='https:'&&location.hostname!=='localhost'?'কলের জন্য HTTPS সাইট প্রয়োজন।':'মাইক্রোফোন/ক্যামেরার অনুমতি দিন এবং অন্য অ্যাপের মাইক ব্যবহার বন্ধ করুন।');
  }
});
async function receive(ev){
 const data=ev.payload?JSON.parse(ev.payload):null;
 if(ev.kind==='typing'&&typing){typing.hidden=false;box.scrollTop=box.scrollHeight;clearTimeout(typingTimer);typingTimer=setTimeout(()=>typing.hidden=true,3200)}
 if(ev.kind==='offer'&&!active){
  stopRinging();soundCall();
  dialog('ইনকামিং '+(data.video?'ভিডিও':'অডিও')+' কল','কল গ্রহণ বা বাতিল করুন');
  button('✓ গ্রহণ',async()=>{
    stopRinging();
    try{
      await setup(data.video);
      await setRemote(data.desc);
      const a=await pc.createAnswer();await pc.setLocalDescription(a);
      await emit('answer',JSON.stringify(pc.localDescription));
      panel.querySelector('.callLabel').textContent='কল চলছে';
      const sub=panel.querySelector('.callSub');if(sub)sub.textContent='সংযুক্ত';
      attachCallControls(data.video);
    }catch(e){closeCall()}
  },'acceptCallBtn');
  button('✕ বাতিল',()=>{stopRinging();emit('decline');closeCall(false)},'endCallBtn');
 }
 if(ev.kind==='answer'&&pc){
  await setRemote(data);
  if(panel){
    panel.querySelector('.callLabel').textContent='কল চলছে';
    const sub=panel.querySelector('.callSub');if(sub)sub.textContent='সংযুক্ত';
    attachCallControls(panel.classList.contains('videoCall'));
  }
 }
 if(ev.kind==='ice'){if(pc?.remoteDescription)await pc.addIceCandidate(data).catch(()=>{});else pending.push(data)}
 if(ev.kind==='end'||ev.kind==='decline')closeCall(false);
}
let busy=false;setInterval(async()=>{if(busy)return;busy=true;try{const r=await fetch('?api=live&cid='+cid+'&after='+cursor);const j=await r.json();for(const ev of j.events||[]){cursor=+ev.id;try{await receive(ev)}catch(e){}}}catch(e){}finally{busy=false}},1200);
window.addEventListener('pagehide',()=>{stream?.getTracks().forEach(t=>t.stop())});
const form=document.querySelector('.composer[data-ajax="message_send"]');
if(form){const progress=document.createElement('div');progress.className='chatProgress';progress.hidden=true;form.before(progress);
 form.addEventListener('submit',e=>{const file=form.querySelector('input[type=file]')?.files[0];if(!file)return;e.preventDefault();e.stopImmediatePropagation();if(form.dataset.busy)return;form.dataset.busy=1;const fd=new FormData(form);fd.set('csrf',CSRF);fd.set('action','message_send');progress.hidden=false;progress.textContent='আপলোড ০%';const x=new XMLHttpRequest();x.open('POST',location.href.split('#')[0]);x.setRequestHeader('X-Requested-With','fetch');x.upload.onprogress=ev=>{if(ev.lengthComputable)progress.textContent='আপলোড '+Math.round(ev.loaded/ev.total*100)+'%'};x.onload=()=>{try{const j=JSON.parse(x.responseText);if(!j.ok)throw Error(j.error||'পাঠানো যায়নি');H.message_send(form,j)}catch(err){toast(err.message)}finally{progress.hidden=true;delete form.dataset.busy}};x.onerror=()=>{progress.hidden=true;delete form.dataset.busy;toast('আপলোড ব্যর্থ হয়েছে')};x.send(fd)},true);
}
})();

const H={
 comment(f,j){const po=f.closest('.post');addComment(po,j.id,j.parent,j.html);f.reset();if(f.classList.contains('rf'))f.remove();applyCounts(po,{comments:j.comments})},
 new_post(f,j){const feed=$('#feed');if(feed&&!$('.post[data-pid="'+j.id+'"]')){$('#empty')?.remove();feed.insertAdjacentHTML('afterbegin',j.html);initVideos(feed)}f.reset();f.classList.remove('open');$('.prev',f).innerHTML='';$('.uprog',f).classList.remove('on');document.activeElement?.blur();toast('পোস্ট হয়েছে ✓')},
 share_post(f,j){const feed=$('#feed');if(feed&&!$('.post[data-pid="'+j.id+'"]')){$('#empty')?.remove();feed.insertAdjacentHTML('afterbegin',j.html);initVideos(feed)}f.closest('dialog')?.close();toast('টাইমলাইনে শেয়ার হয়েছে ✓')},
 message_send(f,j){const box=$('#msgs');j.items.forEach(i=>addMsg(box,i.id,i.html));f.reset();box.scrollTop=box.scrollHeight},
 market_offer(f,j){f.reset();f.closest('details').open=false;toast('অফার বিক্রেতার মেসেঞ্জারে পাঠানো হয়েছে।',['?page=messages&c='+j.cid,'মেসেঞ্জার দেখুন'])}
};

document.addEventListener('submit',async e=>{
  const f=e.target.closest('form[data-ajax]');if(!f)return;e.preventDefault();if(f.dataset.busy)return;
  const action=f.dataset.ajax;
  const hasFile=f.querySelector('input[type=file]')?.files?.length>0;
  if(action==='new_post'&&hasFile){
    f.dataset.busy=1;
    const fd=new FormData(f);fd.set('csrf',CSRF);fd.set('action',action);
    const prog=$('.uprog',f),fill=$('.upfill',f),txt=$('.uptxt',f),btn=f.querySelector('button[type=submit]');
    prog.classList.add('on');fill.style.width='0%';txt.textContent='0%';if(btn)btn.disabled=true;
    const xhr=new XMLHttpRequest();
    xhr.open('POST',location.href.split('#')[0],true);
    xhr.setRequestHeader('X-Requested-With','fetch');
    xhr.upload.onprogress=ev=>{
      if(ev.lengthComputable){
        const p=Math.round((ev.loaded/ev.total)*100);
        fill.style.width=p+'%';txt.textContent='আপলোড '+p+'%';
      }
    };
    xhr.onload=()=>{
      f.dataset.busy=0;if(btn)btn.disabled=false;
      let j;try{j=JSON.parse(xhr.responseText)}catch(err){j={ok:false,error:'সার্ভার রেসপন্স ত্রুটি'}}
      if(j.ok&&H.new_post){fill.style.width='100%';txt.textContent='১০০% সম্পন্ন ✓';setTimeout(()=>{prog.classList.remove('on');H.new_post(f,j)},250)}
      else{prog.classList.remove('on');toast(j.error||'আপলোড ব্যর্থ')}
    };
    xhr.onerror=()=>{f.dataset.busy=0;if(btn)btn.disabled=false;prog.classList.remove('on');toast('নেটওয়ার্ক সমস্যা')};
    xhr.send(fd);
    return;
  }
  f.dataset.busy=1;const bs=$$('button',f);bs.forEach(b=>b.disabled=true);
  const j=await send(new FormData(f),action);
  bs.forEach(b=>b.disabled=false);delete f.dataset.busy;
  if(j.ok&&H[action])H[action](f,j);
});

function openShare(url, title, desc, img){
  const inp=$('#shLink'); if(inp) inp.value=url;
  const wa=$('#shWa'); if(wa) wa.href='https://wa.me/?text='+encodeURIComponent(title+'\n'+desc+'\n'+url);
  const fb=$('#shFb'); if(fb) fb.href='https://www.facebook.com/sharer/sharer.php?u='+encodeURIComponent(url);
  const tg=$('#shTg'); if(tg) tg.href='https://t.me/share/url?url='+encodeURIComponent(url)+'&text='+encodeURIComponent(title+' - '+desc);
  const pv=$('#shPrev');
  if(pv){
    pv.innerHTML='<div class="shprev"><img src="'+img+'" alt=""><div class="in"><b>'+title+'</b><small>'+desc+'</small></div></div>';
    pv.style.display='block';
  }
  const dlg=$('#shareDlg'); if(dlg) dlg.showModal();
}
document.addEventListener('click',async e=>{
 const t=e.target;
 document.querySelectorAll('details.dd[open]').forEach(d=>{if(!d.contains(t))d.open=false});
 const dp=t.closest('.delp');if(dp){if(!confirm('পোস্টটি ডিলিট করবেন?'))return;const po=dp.closest('.post'),fd=new FormData();fd.set('post_id',po.dataset.pid);const j=await send(fd,'delete_post');if(j.ok){po.remove();toast('পোস্ট ডিলিট হয়েছে')}return}
 const rm=t.closest('.rmprev');if(rm){const f=rm.closest('form');$('input[type=file]',f).value='';$('.prev',f).innerHTML='';return}
 const lk=t.closest('.lk');if(lk){const po=lk.closest('.post'),was=lk.classList.contains('liked'),n=+$('.lc',po).textContent;po._t=Date.now();setLike(po,!was,Math.max(0,n+(was?-1:1)));const fd=new FormData();fd.set('post_id',po.dataset.pid);const j=await send(fd,'like');if(j.ok)setLike(po,j.liked,j.likes);else setLike(po,was,n);return}
 const cb=t.closest('.cbtn');if(cb){$('.cf input[name=body]',cb.closest('.post'))?.focus();return}
 const shb=t.closest('.shbtn');if(shb){
   const url=shb.dataset.url||location.origin+location.pathname+'?p='+shb.dataset.pid;
   const po=shb.closest('.post');
   const img=po?.querySelector('.pimg,.vidwrap img,.av')?.src||location.origin+location.pathname+'?ogimg=1';
   const title=(po?.dataset.author||'ORGO LINK')+' — ORGO LINK';
   const desc=po?.querySelector('.pb')?.textContent?.trim().slice(0,120)||'ORGO LINK পোস্টটি দেখুন';
   const f=$('#shForm');
   if(f){f.style.display='block';f.querySelector('input[name=post_id]').value=shb.dataset.pid}
   openShare(url,title,desc,img);
   return;
 }
 const cp=t.closest('#shCopy');if(cp){const inp=$('#shLink');inp.select();navigator.clipboard?.writeText(inp.value).then(()=>toast('লিংক কপি হয়েছে ✓')).catch(()=>{document.execCommand('copy');toast('লিংক কপি হয়েছে ✓')});return}
 const rb=t.closest('.rep-btn');if(rb){e.preventDefault();const cm=rb.closest('.cm');let f=$('.rf',cm);if(!f){f=document.createElement('form');f.className='cf rf';f.dataset.ajax='comment';f.innerHTML='<input type="hidden" name="post_id" value="'+cm.closest('.post').dataset.pid+'"><input type="hidden" name="parent_id" value="'+rb.dataset.cid+'"><input name="body" maxlength="500" placeholder="উত্তর লিখুন…" autocomplete="off" required><button class="sendb" type="submit">পাঠান</button>';$('.cmb',cm).append(f)}$('input[name=body]',f).focus();return}
 const fb=t.closest('.fbtn');if(fb){const pg=fb.dataset.kind==='page',fd=new FormData();fd.set(pg?'page_id':'user_id',fb.dataset.id);const j=await send(fd,pg?'page_follow':'follow');if(j.ok){const sel='[data-kind="'+fb.dataset.kind+'"][data-id="'+fb.dataset.id+'"]';$$('.fbtn'+sel).forEach(b=>{b.textContent=j.following?'✓ ফলো করছেন':'ফলো করুন';b.classList.toggle('g',j.following)});$$('.fcount'+sel).forEach(x=>x.textContent=j.followers)}return}
 const op=t.closest('[data-open]');if(op){const dlg=$(op.dataset.open);if(dlg && !dlg.open){e.preventDefault();dlg.showModal()}return}
 if(t.closest('[data-close]'))t.closest('dialog').close();else if(t.tagName==='DIALOG'){const r=t.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)t.close()}
});
document.addEventListener('change',e=>{const f=e.target.closest('form.compose');if(!f||e.target.type!=='file')return;const pv=$('.prev',f),fl=e.target.files[0];pv.innerHTML='';if(!fl)return;f.classList.add('open');const u=URL.createObjectURL(fl),el=document.createElement(fl.type.startsWith('video')?'video':'img');el.src=u;if(el.tagName==='VIDEO'){el.controls=true;el.muted=true}pv.append(el);pv.insertAdjacentHTML('beforeend','<button type="button" class="rmprev">✕</button>')});

const box=$('#msgs');if(box)box.scrollTop=box.scrollHeight;
(()=>{const v=window.visualViewport,m=$('.msgr.hasc');if(!v||!m)return;const fit=()=>{if(innerWidth>800)return;m.style.height=v.height+'px';m.style.top=v.offsetTop+'px';if(box)box.scrollTop=box.scrollHeight};v.addEventListener('resize',fit);v.addEventListener('scroll',fit);fit();$('.composer input[name=body]')?.addEventListener('focus',()=>setTimeout(()=>{if(box)box.scrollTop=box.scrollHeight},300))})();

let b1=0,b2=0,b3=0;
setInterval(async()=>{if(document.hidden||b1||!CSRF)return;b1=1;try{
 const ps=$$('.post').slice(0,50);
 if(ps.length){const p=ps.map(po=>po.dataset.pid+':'+Math.max(0,...$$('.cm',po).map(c=>+c.dataset.cid))).join(',');const j=await get('sync&p='+p);if(j&&j.ok){for(const k in j.posts){const po=$('.post[data-pid="'+k+'"]');if(po)applyCounts(po,j.posts[k])}j.comments.forEach(c=>addComment($('.post[data-pid="'+c.pid+'"]'),c.id,c.parent,c.html))}}
 const feed=$('#feed[data-feed]');if(feed&&['home','following'].includes(feed.dataset.feed)){const top=Math.max(0,...$$('.post',feed).map(p=>+p.dataset.pid));const j=await get('newposts&feed='+feed.dataset.feed+'&after='+top);if(j&&j.ok)j.items.reverse().forEach(i=>{if(!$('.post[data-pid="'+i.id+'"]')){$('#empty')?.remove();feed.insertAdjacentHTML('afterbegin',i.html);initVideos(feed)}})}
}finally{b1=0}},3500);
setInterval(async()=>{const bx=$('#msgs');if(document.hidden||!bx||b2||!CSRF)return;b2=1;try{const last=Math.max(0,...$$('.msg',bx).map(m=>+m.dataset.id));const j=await get('msgs&cid='+bx.dataset.cid+'&after='+last);if(j&&j.ok){const near=bx.scrollHeight-bx.scrollTop-bx.clientHeight<150;j.items.forEach(i=>addMsg(bx,i.id,i.html));if(j.items.some(i=>i.html.includes('msg theirs')))chime();if(j.items.length&&near)bx.scrollTop=bx.scrollHeight;updateTicks(j.seen_max)}}finally{b2=0}},2000);
setInterval(async()=>{if(document.hidden||b3||!CSRF)return;b3=1;try{const cl=$('#convlist');if(cl&&$('#uresults').hidden){const j=await get('convs&active='+cl.dataset.active);if(j&&j.ok){cl.innerHTML=j.html;badge(j.n);nbadge(j.nn)}}else{const j=await get('badge');if(j&&j.ok){badge(j.n);nbadge(j.nn)}}}finally{b3=0}},4000);
const us=$('#usearch');if(us){let d;us.addEventListener('input',()=>{clearTimeout(d);d=setTimeout(async()=>{const q=us.value.trim(),r=$('#uresults'),c=$('#convlist');if(!q){r.hidden=true;if(c)c.hidden=false;return}const j=await get('usearch&q='+encodeURIComponent(q));if(j&&j.ok){r.innerHTML=j.html;r.hidden=false;if(c)c.hidden=true}},250)})}
JS;

/* ============================================================
   LAYOUT FUNCTIONS
   ============================================================ */
function siteFooter(): string {
    return '<footer class="lfoot"><div class="fcols"><div><h4>ORGO LINK</h4><p>আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হওয়ার আধুনিক প্ল্যাটফর্ম।</p></div><div><h4>আইনি</h4><a href="?page=terms">Terms And Conditions</a><a href="?page=privacy">Privacy Policy</a></div><div><h4>সহায়তা</h4><a href="?page=contact">Contact Us</a><a href="?page=about">About Us</a></div><div><h4>লিংক</h4><a href="?page=login">লগইন</a><a href="?page=register">সাইনআপ</a></div></div><div class="fcopy">© ' . date('Y') . ' ORGO LINK. All rights reserved.</div></footer>';
}
function appFooter(): string {
    return '<footer style="text-align:center;padding:20px;color:var(--muted);font-size:13px;border-top:1px solid var(--line);margin-top:20px"><a href="?page=terms" style="margin:0 8px">Terms And Conditions</a> · <a href="?page=privacy" style="margin:0 8px">Privacy Policy</a> · <a href="?page=contact" style="margin:0 8px">Contact Us</a> · <a href="?page=about" style="margin:0 8px">About Us</a><div style="margin-top:8px">© ' . date('Y') . ' ORGO LINK. All rights reserved.</div></footer>';
}
function shareDialog(): string {
    return '<dialog id="shareDlg"><h2>↗️ শেয়ার করুন</h2><div id="shPrev"></div><div class="row"><input id="shLink" class="field" style="margin:0" readonly><button type="button" class="btn" id="shCopy">কপি</button></div><div class="row" style="flex-wrap:wrap"><a id="shWa" target="_blank" rel="noopener" class="btn" style="background:#25D366;color:#fff">📱 WhatsApp</a><a id="shFb" target="_blank" rel="noopener" class="btn" style="background:#1877f2;color:#fff">📘 Facebook</a><a id="shTg" target="_blank" rel="noopener" class="btn" style="background:#229ED9;color:#fff">✈️ Telegram</a></div><hr style="border:0;border-top:1px solid var(--line);margin:14px 0"><form id="shForm" data-ajax="share_post"><input type="hidden" name="post_id" value="0"><label>নিজের টাইমলাইনে শেয়ার করুন (ঐচ্ছিক)</label><textarea class="field" name="note" rows="2" maxlength="1000" placeholder="কিছু লিখতে পারেন..."></textarea><button class="btn" type="submit">টাইমলাইনে শেয়ার করুন</button> <button type="button" class="btn g" data-close>বাতিল</button></form></dialog>';
}
function layoutTop(PDO $db, ?array $me, string $page, string $notice, array $meta): void {
    echo '<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content"><meta name="theme-color" content="#ffffff"><link rel="icon" href="?logo=1"><meta name="csrf" content="' . e(csrf()) . '">' . metaTags($meta) . '<style>' . CSS . '</style></head><body>';
    echo '<div id="toast" class="toast">' . e($notice) . '</div>';
    if (!$me) return;
    $apk = setting($db, 'apk_url', '');
    $nav = [
      ['home', 'হোম', '?page=home', 'home', ['home', 'search']],
      ['news', 'নিউজ', '?page=news', 'flag', ['news', 'page']],
      ['market', 'মার্কেটপ্লেস', '?page=market', 'shop', ['market']],
      ['messages', 'মেসেঞ্জার', '?page=messages', 'chat', ['messages']],
      ['notifications', 'নোটিফিকেশন', '?page=notifications', 'bell', ['notifications']]
    ];
    echo '<header class="top"><div class="tl"><a class="brand" href="?page=home"><img src="?logo=1" alt=""><b>ORGO <span>LINK</span></b></a></div><nav class="mainnav">';
    foreach ($nav as $n) {
        echo '<a href="' . $n[2] . '" title="' . $n[1] . '" class="' . (in_array($page, $n[4], true) ? 'on' : '') . '">' . ic($n[3]);
        if ($n[0] === 'messages') echo '<span id="msgBadge" class="badge z"></span>';
        if ($n[0] === 'notifications') echo '<span id="notifBadge" class="badge z"></span>';
        echo '</a>';
    }
    echo '<a aria-label="প্রোফাইল" class="navprof' . ($page === 'profile' && (int)($_GET['id'] ?? $me['id']) === $me['id'] ? ' on' : '') . '" href="' . e(userUrl($me['username'], $me['id'])) . '">' . av($me, 'xs') . '</a>';
    echo '</nav><div class="tr"><a class="mobile-settings" href="?page=settings" aria-label="সেটিংস" title="সেটিংস">⚙</a><details class="dd"><summary>' . av($me) . '</summary><div class="menu"><a href="' . e(userUrl($me['username'], $me['id'])) . '">👤 ' . e($me['name']) . '</a><a href="?page=monetize">💰 মনিটাইজেশন</a><a href="?page=settings">⚙️ সেটিংস</a>' . ($apk !== '' ? '<a href="' . e($apk) . '" target="_blank" rel="noopener">📥 অ্যাপ ডাউনলোড</a>' : '') . ($me['role'] === 'admin' ? '<a href="?page=admin">🛡️ অ্যাডমিন প্যানেল</a>' : '') . '<form method="post">' . hid('logout') . '<button class="mitem">↪ লগআউট</button></form></div></details></div></header>';
}
function sideLeft(PDO $db, array $me): string {
    $apk = setting($db, 'apk_url', '');
    $h = '<aside class="side lside sn"><a href="' . e(userUrl($me['username'], $me['id'])) . '">' . av($me) . ' ' . e($me['name']) . '</a><a href="?page=home">🏠 হোম</a><a href="?page=news">📰 নিউজ (পেজ)</a><a href="?page=market">🛍️ মার্কেটপ্লেস</a><a href="?page=messages">💬 মেসেঞ্জার</a><a href="?page=notifications">🔔 নোটিফিকেশন</a><a href="?page=monetize">💰 মনিটাইজেশন</a><a href="?page=settings">⚙️ সেটিংস</a>';
    if ($apk !== '') $h .= '<a href="' . e($apk) . '" target="_blank" rel="noopener">📥 অ্যাপ ডাউনলোড</a>';
    if ($me['role'] === 'admin') $h .= '<a href="?page=admin">🛡️ অ্যাডমিন</a>';
    return $h . '</aside>';
}
function sideRight(PDO $db, array $me): string {
    $h = '<aside class="side rside"><div class="card"><b>পরিচিত হতে পারেন</b>';
    $q = $db->prepare("SELECT * FROM users WHERE status='active' AND id!=? AND id NOT IN (SELECT followed_id FROM follows WHERE follower_id=?) ORDER BY id DESC LIMIT 5"); $q->execute([$me['id'], $me['id']]);
    foreach ($q->fetchAll() as $u) $h .= '<div class="row">' . av($u) . '<a class="grow nm" href="' . e(userUrl($u['username'], (int)$u['id'])) . '">' . e($u['name']) . '</a>' . followBtn('user', (int)$u['id'], false) . '</div>';
    $h .= '</div><div class="card"><b>পেজ সাজেশন</b>';
    $q = $db->prepare('SELECT * FROM pages WHERE id NOT IN (SELECT page_id FROM page_follows WHERE user_id=?) ORDER BY id DESC LIMIT 4'); $q->execute([$me['id']]);
    foreach ($q->fetchAll() as $pg) $h .= '<div class="row">' . pgav($pg) . '<a class="grow nm" href="' . e(pageUrl((int)$pg['id'])) . '">' . e($pg['name']) . '</a>' . followBtn('page', (int)$pg['id'], false) . '</div>';
    return $h . '</div></aside>';
}
function feedHtml(PDO $db, array $me, array $rows, string $f, string $empty, bool $public = false): string {
    $h = '<div id="feed" data-feed="' . e($f) . '">';
    $ads = !$public ? fetchActiveAds($db, 'feed') : [];
    $freq = max(1, (int)setting($db, 'ad_frequency', '4'));
    $adIdx = 0;
    $count = 0;
    foreach ($rows as $p) {
        $h .= postCard($db, $p, $me, $public);
        $count++;
        if ($ads && ($count % $freq === 0)) {
            $ad = $ads[$adIdx % count($ads)];
            $adIdx++;
            $h .= renderAdCard($db, $ad, (int)($p['user_id'] ?? 0), 'feed');
        }
    }
    if ($ads && $count > 0 && $count < $freq) {
        $h .= renderAdCard($db, $ads[0], (int)($rows[0]['user_id'] ?? 0), 'feed');
    }
    return $h . ($rows ? '' : '<div id="empty" class="card pad"><h3>' . e($empty) . '</h3></div>') . '</div>';
}
function dlgClose(): string { return '<button type="button" class="btn g" data-close>বাতিল</button>'; }
function imgInputs(array $labels): string { $h = ''; foreach ($labels as $n => $l) $h .= '<label>' . e($l) . '<input class="field" type="file" name="' . $n . '" accept="image/jpeg,image/png,image/webp"></label>'; return $h; }

/* ============================================================
   LANDING PAGE
   ============================================================ */
function landingPage(PDO $db, string $notice, array $meta): void {
    $activeUsers = (int)setting($db, 'active_users', '10000');
    $apk = setting($db, 'apk_url', '');
    $siteDesc = setting($db, 'site_desc', 'আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হন — দ্রুত, নিরাপদ ও সুন্দর।');
    $pageCount = (int)$db->query('SELECT COUNT(*) FROM pages')->fetchColumn();
    $userCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE status='active'")->fetchColumn();
    $postCount = (int)$db->query("SELECT COUNT(*) FROM posts WHERE status='visible'")->fetchColumn();
    ?>
<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0a1a3e">
<link rel="icon" href="?logo=1">
<meta name="csrf" content="<?= e(csrf()) ?>">
<?= metaTags($meta) ?>
<style><?= CSS ?></style>
</head>
<body>
<div id="toast" class="toast"><?= e($notice) ?></div>
<div class="land">
  <div class="orb a"></div>
  <div class="orb b"></div>
  <div class="orb c"></div>
  <section class="lhero">
    <div class="lhero-logo"><img src="?logo=1" alt="ORGO LINK"></div>
    <h1 class="ltitle">ORGO <span>LINK</span></h1>
    <p class="lsub"><?= e($siteDesc) ?></p>
    <div class="lbtns">
      <a href="?page=register" class="hbtn primary">🚀 শুরু করুন</a>
      <a href="?page=login" class="hbtn ghost">লগইন</a>
      <?php if ($apk !== ''): ?>
      <a href="<?= e($apk) ?>" target="_blank" rel="noopener" class="hbtn ghost">📥 অ্যাপ ডাউনলোড</a>
      <?php endif; ?>
    </div>
    <div class="lstats">
      <div class="lstat"><div class="num" data-target="<?= $activeUsers ?>">0</div><div class="lbl">সক্রিয় ব্যবহারকারী</div></div>
      <div class="lstat"><div class="num" data-target="<?= $userCount ?>">0</div><div class="lbl">নিবন্ধিত সদস্য</div></div>
      <div class="lstat"><div class="num" data-target="<?= $postCount ?>">0</div><div class="lbl">মোট পোস্ট</div></div>
      <div class="lstat"><div class="num" data-target="<?= $pageCount ?>">0</div><div class="lbl">পেজ</div></div>
    </div>
  </section>
  <section class="lfeats">
    <h2 class="reveal">আমাদের সিস্টেমের <span>সুবিধা</span></h2>
    <div class="fgrid">
      <div class="fc reveal"><div class="fi">📱</div><h3>মোবাইল অ্যাপ</h3><p>Android অ্যাপ ডাউনলোড করে যেকোনো সময়, যেকোনো জায়গা থেকে সংযুক্ত থাকুন।</p></div>
      <div class="fc reveal"><div class="fi">⚡</div><h3>রিয়েল-টাইম আপডেট</h3><p>পোস্ট, লাইক, কমেন্ট ও মেসেজ সাথে সাথে আপডেট পাবেন — কোনো রিফ্রেশ ছাড়াই।</p></div>
      <div class="fc reveal"><div class="fi">💬</div><h3>নিরাপদ মেসেঞ্জার</h3><p>বন্ধু ও পরিবারের সাথে চ্যাট করুন, ছবি-ভিডিও শেয়ার করুন, দামের অফার পাঠান।</p></div>
      <div class="fc reveal"><div class="fi">🛍️</div><h3>মার্কেটপ্লেস</h3><p>পণ্য কিনুন-বিক্রি করুন, দামের অফার দিন — সবকিছু এক জায়গায়।</p></div>
      <div class="fc reveal"><div class="fi">🔒</div><h3>প্রাইভেসি কন্ট্রোল</h3><p>কে আপনার পোস্ট দেখবে, কে কমেন্ট করবে, কে মেসেজ পাঠাবে — সব আপনি নিয়ন্ত্রণ করুন।</p></div>
      <div class="fc reveal"><div class="fi">📰</div><h3>পেজ ও নিউজ</h3><p>আপনার প্রিয় পেজ ফলো করুন, নিউজ ও আপডেট পান এক জায়গায়।</p></div>
      <div class="fc reveal"><div class="fi">🖼️</div><h3>ছবি ও ভিডিও</h3><p>পোস্টে ছবি ও ভিডিও শেয়ার করুন — সহজ ও দ্রুত।</p></div>
      <div class="fc reveal"><div class="fi">🛡️</div><h3>নিরাপত্তা</h3><p>ব্লক, রিপোর্ট ও মডারেশন সিস্টেম — নিরাপদ কমিউনিটি নিশ্চিত করুন।</p></div>
    </div>
  </section>
  <?php if ($apk !== ''): ?>
  <section class="ldl reveal">
    <h2>অ্যাপ ডাউনলোড করুন</h2>
    <p>আমাদের Android অ্যাপ ইনস্টল করে আরও দ্রুত অভিজ্ঞতা নিন।</p>
    <a href="<?= e($apk) ?>" target="_blank" rel="noopener" class="hbtn primary big">📥 APK ডাউনলোড করুন</a>
  </section>
  <?php endif; ?>
  <?= siteFooter() ?>
</div>
<script><?= JS ?></script>
</body>
</html>
    <?php
}

/* ============================================================
   STATIC PAGES
   ============================================================ */
function staticPage(string $which, string $notice, array $meta): void {
    $titles = ['terms' => 'Terms And Conditions', 'privacy' => 'Privacy Policy', 'contact' => 'Contact Us', 'about' => 'About Us'];
    $content = [
        'terms' => '<h2>Terms And Conditions</h2><p>ORGO LINK ব্যবহার করার আগে নিম্নলিখিত শর্তাবলী মনোযোগ সহকারে পড়ুন।</p><h3>১. ব্যবহারের শর্ত</h3><p>আপনি এই প্ল্যাটফর্ম ব্যবহার করে সম্মতি দিচ্ছেন যে আপনি কোনো আপত্তিকর, হয়রানিমূলক বা অবৈধ কন্টেন্ট পোস্ট করবেন না।</p><h3>২. অ্যাকাউন্ট</h3><p>আপনার অ্যাকাউন্টের নিরাপত্তা আপনার দায়িত্ব। পাসওয়ার্ড কারো সাথে শেয়ার করবেন না।</p><h3>৩. কন্টেন্ট</h3><p>আপনি যা পোস্ট করবেন তার দায়িত্ব আপনার। আমরা আপত্তিকর কন্টেন্ট মুছে ফেলার অধিকার রাখি।</p><h3>৪. পরিবর্তন</h3><p>আমরা যেকোনো সময় এই শর্তাবলী পরিবর্তন করার অধিকার রাখি।</p>',
        'privacy' => '<h2>Privacy Policy</h2><p>ORGO LINK আপনার গোপনীয়তাকে গুরুত্ব দেয়।</p><h3>১. তথ্য সংগ্রহ</h3><p>আমরা আপনার নাম, ইমেইল, ইউজারনেম এবং আপনার দেওয়া অন্যান্য তথ্য সংগ্রহ করি।</p><h3>২. তথ্যের ব্যবহার</h3><p>আপনার তথ্য শুধুমাত্র প্ল্যাটফর্ম পরিচালনা ও উন্নয়নের জন্য ব্যবহার করা হয়। আমরা তৃতীয় পক্ষের কাছে আপনার তথ্য বিক্রি করি না।</p><h3>৩. কুকিজ</h3><p>লগইন সেশন বজায় রাখার জন্য আমরা কুকিজ ব্যবহার করি।</p><h3>৪. নিরাপত্তা</h3><p>আপনার পাসওয়ার্ড এনক্রিপ্টেড অবস্থায় সংরক্ষিত থাকে।</p>',
        'contact' => '<h2>Contact Us</h2><p>আমাদের সাথে যোগাযোগ করতে নিচের তথ্য ব্যবহার করুন।</p><h3>📧 ইমেইল</h3><p>support@orgolink.example</p><h3>📞 ফোন</h3><p>+৮৮০ ১XXX-XXXXXX</p><h3>📍 ঠিকানা</h3><p>ঢাকা, বাংলাদেশ</p><h3>💬 মেসেঞ্জার</h3><p>সাইটে লগইন করে আমাদের অ্যাডমিনের সাথে মেসেজ করুন।</p>',
        'about' => '<h2>About Us</h2><p>ORGO LINK একটি আধুনিক সোশ্যাল নেটওয়ার্কিং প্ল্যাটফর্ম যা মানুষকে যুক্ত করার জন্য তৈরি।</p><h3>আমাদের লক্ষ্য</h3><p>সহজ, নিরাপদ ও সুন্দর একটি কমিউনিটি তৈরি করা যেখানে সবাই নিজের কথা শেয়ার করতে পারবে।</p><h3>আমাদের বৈশিষ্ট্য</h3><p>পোস্ট, কমেন্ট, লাইক, মেসেঞ্জার, মার্কেটপ্লেস, পেজ — সবকিছু এক জায়গায়।</p><h3>প্রযুক্তি</h3><p>PHP 8+, SQLite, রিয়েল-টাইম AJAX — সম্পূর্ণ আধুনিক স্ট্যাক।</p>',
    ];
    ?>
<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#0a1a3e">
<link rel="icon" href="?logo=1">
<?= metaTags($meta) ?>
<style>
body{margin:0;background:linear-gradient(-45deg,#050a1f,#0a1a3e,#062b4a,#050a1f);background-size:400% 400%;animation:gshift 18s ease infinite;color:#e8ecf6;font:16px/1.7 system-ui,-apple-system,"Segoe UI","Noto Sans Bengali",sans-serif;min-height:100vh}
@keyframes gshift{0%{background-position:0% 50%}50%{background-position:100% 50%}100%{background-position:0% 50%}}
.wrap{max-width:800px;margin:0 auto;padding:30px 20px}
.topbar{display:flex;align-items:center;gap:10px;padding:20px 0}
.topbar a{color:#7df5e5;font-weight:600;text-decoration:none}
.card{background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);border-radius:18px;padding:32px;backdrop-filter:blur(10px)}
.card h2{font-size:28px;margin:0 0 16px;background:linear-gradient(90deg,#fff,#7df5e5);-webkit-background-clip:text;background-clip:text;color:transparent}
.card h3{font-size:18px;margin:24px 0 8px;color:#7df5e5}
.card p{color:#a8b3c9;margin:8px 0}
.card a{color:#7df5e5}
.back{display:inline-block;margin-top:20px;color:#a8b3c9;text-decoration:none}
.back:hover{color:#fff}
</style>
</head>
<body>
<div class="wrap">
  <div class="topbar"><a href="?page=home">← হোমে ফিরুন</a></div>
  <div class="card"><?= $content[$which] ?><a class="back" href="?page=home">← হোমে ফিরুন</a></div>
</div>
</body>
</html>
    <?php
}

/* ============================================================
   PUBLIC SHARED VIEW
   ============================================================ */
function publicView(PDO $db, string $page, string $notice, array $meta): void {
    layoutTop($db, null, $page, $notice, $meta);
    echo '<div class="pubbar"><span>🔗 ORGO LINK — <b>' . e($meta['title']) . '</b></span><div><a href="?page=login">লগইন</a> <a href="?page=register" style="margin-left:6px">সাইনআপ</a></div></div>';
    echo '<main class="wrap one" style="padding-top:14px">';
    if ($page === 'post' && !empty($_GET['id'])) {
        $rows = fetchPosts($db, 0, 'p.id=?', [(int)$_GET['id']], 1, true);
        echo $rows ? postCard($db, $rows[0], [], true) : '<div class="card pad">পোস্ট পাওয়া যায়নি।</div>';
    } elseif ($page === 'profile' && !empty($_GET['id'])) {
        $q = $db->prepare('SELECT * FROM users WHERE id=? AND status="active"'); $q->execute([(int)$_GET['id']]); $u = $q->fetch();
        if (!$u) echo '<div class="card pad">প্রোফাইল পাওয়া যায়নি।</div>';
        else {
            $fr = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [(int)$u['id']]);
            echo '<div class="cover" style="' . ($u['cover_url'] ? 'background-image:url(' . e($u['cover_url']) . ')' : '') . '"></div><div class="phead"><div class="pmain">' . av($u, 'l') . '<div class="grow"><h1>' . e($u['name']) . '</h1><div class="meta">@' . e($u['username']) . ' · ' . $fr . ' ফলোয়ার</div></div></div></div>';
            if ($u['bio'] !== '') echo '<div class="card pad"><b>বায়ো</b><p>' . nl2br(e($u['bio'])) . '</p></div>';
            echo '<div class="card pad meta">প্রোফাইলের সব পোস্ট ও ফিচার দেখতে লগইন করুন।</div>';
        }
    } elseif ($page === 'page' && !empty($_GET['id'])) {
        $pg = getPage($db, (int)$_GET['id']);
        if (!$pg) echo '<div class="card pad">পেজ পাওয়া যায়নি।</div>';
        else {
            echo '<div class="cover" style="' . ($pg['cover_url'] ? 'background-image:url(' . e($pg['cover_url']) . ')' : '') . '"></div><div class="phead"><div class="pmain">' . pgav($pg, 'l') . '<div class="grow"><h1>' . e($pg['name']) . '</h1><div class="meta">' . e($pg['category']) . '</div></div></div></div>';
            if ($pg['description'] !== '') echo '<div class="card pad"><b>পরিচিতি</b><p>' . nl2br(e($pg['description'])) . '</p></div>';
            echo feedHtml($db, [], fetchPosts($db, 0, 'p.page_id=?', [(int)$pg['id']], 10, true), 'page', 'এই পেজে এখনো কোনো পোস্ট নেই।', true);
        }
    } elseif ($page === 'market' && !empty($_GET['item'])) {
        $q = $db->prepare("SELECT l.*,u.name,u.username,u.color,u.avatar_url FROM listings l JOIN users u ON u.id=l.seller_id WHERE l.id=? AND l.status='active'"); $q->execute([(int)$_GET['item']]); $it = $q->fetch();
        if (!$it) echo '<div class="card pad">পণ্যটি পাওয়া যায়নি।</div>';
        else {
            echo '<div class="card" style="padding:0;overflow:hidden"><img src="' . e($it['image_url']) . '" style="width:100%;max-height:420px;object-fit:cover;display:block"><div class="pad"><span class="pill">' . e($it['category']) . '</span><h2 style="margin:8px 0">' . e($it['title']) . '</h2><div class="price">৳' . number_format((float)$it['price'], 0) . '</div><p>' . nl2br(e($it['description'])) . '</p><div class="row">' . av($it, 's') . '<b>' . e($it['name']) . '</b></div></div></div>';
        }
    }
    echo '</main>' . appFooter() . '<script>' . JS . '</script></body></html>';
}

/* ============================================================
   ROUTING
   ============================================================ */
if (in_array($page, ['terms', 'privacy', 'contact', 'about'], true)) {
    staticPage($page, $notice, $meta);
    exit;
}

if (!$adminCount) {
    if ($page !== 'setup') go('?page=setup');
    layoutTop($db, null, $page, $notice, $meta);
    echo '<div class="auth"><div class="card" style="margin:auto"><h2>অ্যাডমিন অ্যাকাউন্ট তৈরি করুন</h2><p class="meta">পাসওয়ার্ড কমপক্ষে ১২ অক্ষরের হতে হবে।</p><form method="post">' . hid('setup') . '<label>নাম<input class="field" name="name" required></label><label>ইমেইল<input class="field" type="email" name="email" required></label><label>পাসওয়ার্ড<input class="field" type="password" name="password" minlength="12" required></label><button class="btn">তৈরি করুন</button></form></div></div>';
    echo '</body></html>';
    exit;
}
if ($page === 'setup') go('?page=landing');

if (!$me) {
    if (in_array($page, ['post', 'profile', 'page', 'market'], true) && (!empty($_GET['id']) || !empty($_GET['item']))) {
        publicView($db, $page, $notice, $meta);
        exit;
    }
    if (!in_array($page, ['login', 'register'], true)) {
        landingPage($db, $notice, $meta);
        exit;
    }
    $reg = $page === 'register';
    layoutTop($db, null, $page, $notice, $meta);
    echo '<div class="auth"><div class="lg"><img class="alogo" src="?logo=1" alt=""><h1>ORGO <span>LINK</span></h1><p>আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হন এবং নিজের কথা শেয়ার করুন।</p></div><div class="card"><form method="post">' . hid($reg ? 'register' : 'login');
    if ($reg) echo '<input class="field" name="name" placeholder="আপনার নাম" required><input class="field" name="username" placeholder="ইউজারনেম (a-z, 0-9, _)" minlength="3" maxlength="24" required><input class="field" type="email" name="email" placeholder="ইমেইল" required><input class="field" type="password" name="password" placeholder="পাসওয়ার্ড (৮+ অক্ষর)" minlength="8" required><button class="btn" style="width:100%;padding:12px">অ্যাকাউন্ট খুলুন</button>';
    else echo '<input class="field" name="identity" placeholder="ইউজারনেম বা ইমেইল" required><input class="field" type="password" name="password" placeholder="পাসওয়ার্ড" required><button class="btn" style="width:100%;padding:12px">লগইন</button>';
    echo '</form><hr style="border:0;border-top:1px solid var(--line);margin:18px 0"><p style="text-align:center">' . ($reg ? '<a href="?page=login" class="nm" style="color:var(--blue)">আগেই অ্যাকাউন্ট আছে? লগইন</a>' : '<a href="?page=register" class="btn" style="background:var(--green);padding:11px 20px">নতুন অ্যাকাউন্ট খুলুন</a>') . '</p></div></div>';
    echo '</body></html>';
    exit;
}
if (in_array($page, ['login', 'register'], true)) go('?page=home');

/* ============================================================
   LOGGED-IN APP
   ============================================================ */
$mid = $me['id'];
layoutTop($db, $me, $page, $notice, $meta);
$cls = in_array($page, ['profile', 'page', 'post'], true) ? 'one' : ($page === 'messages' ? 'wide' : (in_array($page, ['admin', 'settings', 'monetize', 'notifications', 'search'], true) ? 'mid' : ''));
echo '<main class="wrap ' . $cls . '">';
if ($cls === '') echo sideLeft($db, $me);
echo $cls === '' ? '<section>' : '';

/* ---------- HOME ---------- */
if ($page === 'home') {
    $f = ($_GET['feed'] ?? '') === 'following' ? 'following' : 'home'; [$w, $pr] = feedWhere($mid, $f);
    echo '<section class="homeintro"><span class="eyebrow">ORGO LINK · COMMUNITY</span><h1>আপনার কমিউনিটি</h1><p>নতুন পোস্ট, খবর ও পরিচিতদের আপডেট এক জায়গায়।</p></section>';
    echo '<form class="card srchbar" method="get" action=""><input type="hidden" name="page" value="search"><input type="hidden" name="scope" value="home"><input name="q" placeholder="হোম সার্চ: ইউজার বা পোস্ট খুঁজুন..."><button class="btn" type="submit">খুঁজুন</button></form>';
    echo '<div class="quickbar"><button type="button" class="qcard" data-open="#storyDlg"><span class="qi">✨</span>+ নতুন পোস্ট</button><a class="qcard" href="?page=news"><span class="qi">📰</span>নিউজ পেজ</a><a class="qcard" href="?page=market"><span class="qi">🛍️</span>মার্কেটপ্লেস</a><a class="qcard" href="?page=messages"><span class="qi">💬</span>মেসেঞ্জার</a></div>';
    echo composer($me) . '<div class="ctabs" style="padding:0 0 10px"><a class="' . ($f === 'home' ? 'on' : '') . '" href="?page=home">✨ সবার পোস্ট</a><a class="' . ($f === 'following' ? 'on' : '') . '" href="?page=home&feed=following">👥 ফলো করা</a></div>';
    echo feedHtml($db, $me, fetchPosts($db, $mid, $w, $pr, 40), $f, $f === 'following' ? 'কাউকে ফলো করলে তাদের পোস্ট এখানে দেখা যাবে।' : 'এখনো কোনো পোস্ট নেই। প্রথম পোস্টটি আপনিই করুন!');
    echo '<dialog id="storyDlg"><h2>+ নতুন পোস্ট</h2>' . composer($me, 0, 'নতুন পোস্ট লিখুন...') . '<div style="text-align:right;margin-top:8px">' . dlgClose() . '</div></dialog>';
}
/* ---------- SINGLE POST ---------- */
elseif ($page === 'post') {
    $pid = (int)($_GET['id'] ?? 0);
    $rows = $pid ? fetchPosts($db, $mid, 'p.id=?', [$pid], 1) : [];
    if (!$rows) echo '<div class="card pad">পোস্ট পাওয়া যায়নি।</div>';
    else {
        echo '<div class="card pad" style="display:flex;align-items:center;gap:10px"><a class="btn g" href="?page=home">← হোম</a><b>পোস্ট দেখুন</b></div>' . postCard($db, $rows[0], $me);
        $vAds = fetchActiveAds($db, 'video');
        if (!$vAds) $vAds = fetchActiveAds($db, 'feed');
        if ($vAds) echo renderAdCard($db, $vAds[0], (int)$rows[0]['user_id'], 'video');
    }
}
/* ---------- NEWS ---------- */
elseif ($page === 'news') {
    $nq = trim((string)($_GET['q'] ?? ''));
    echo '<form class="card srchbar" method="get"><input type="hidden" name="page" value="news"><input name="q" value="' . e($nq) . '" placeholder="নিউজ পেজ খুঁজুন (নাম বা ক্যাটাগরি)..."><button class="btn" type="submit">খুঁজুন</button></form>';
    echo '<div class="card"><div class="row"><h2 class="grow">📰 নিউজ — পেজসমূহ</h2>' . ($me['role'] === 'admin' ? '<button class="btn" data-open="#newpage">＋ পেজ তৈরি করুন</button>' : '') . '</div></div><div class="pg">';
    if ($nq !== '') {
        $st = $db->prepare('SELECT p.*,(SELECT COUNT(*) FROM page_follows f WHERE f.page_id=p.id) fc FROM pages p WHERE p.name LIKE ? OR p.category LIKE ? OR p.description LIKE ? ORDER BY fc DESC,p.id DESC');
        $st->execute(['%' . $nq . '%', '%' . $nq . '%', '%' . $nq . '%']);
        $pages = $st->fetchAll();
    } else {
        $pages = $db->query('SELECT p.*,(SELECT COUNT(*) FROM page_follows f WHERE f.page_id=p.id) fc FROM pages p ORDER BY fc DESC,p.id DESC')->fetchAll();
    }
    if (!$pages) echo '<div class="card pad">কোনো নিউজ পেজ পাওয়া যায়নি।</div>';
    foreach ($pages as $pg) {
        $on = cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE user_id=? AND page_id=?', [$mid, $pg['id']]) > 0;
        echo '<div class="pgc"><div class="cv" style="' . ($pg['cover_url'] ? 'background-image:url(' . e($pg['cover_url']) . ')' : '') . '"></div><div class="in">' . pgav($pg, 'm') . '<div><a class="nm" href="' . e(pageUrl((int)$pg['id'])) . '">' . e($pg['name']) . '</a></div><div class="meta">' . e($pg['category']) . ' · <b class="fcount" data-kind="page" data-id="' . (int)$pg['id'] . '">' . (int)$pg['fc'] . '</b> ফলোয়ার</div><div class="row">' . followBtn('page', (int)$pg['id'], $on) . '<a class="btn g" href="' . e(pageUrl((int)$pg['id'])) . '">দেখুন</a></div></div></div>';
    }
    echo '</div>';
    if ($me['role'] === 'admin') {
        echo '<dialog id="newpage"><h2>নতুন নিউজ পেজ</h2><form method="post" enctype="multipart/form-data">' . hid('create_page') . '<label>পেজের নাম<input class="field" name="name" required></label><label>ক্যাটাগরি<input class="field" name="category" placeholder="যেমন: সংবাদ, ব্যবসা, কমিউনিটি"></label><label>সংক্ষিপ্ত পরিচিতি<textarea class="field" name="description" rows="2"></textarea></label><label>ওয়েবসাইট<input class="field" name="website"></label><label>ঠিকানা<input class="field" name="address"></label><label>ফোন<input class="field" name="phone"></label>' . imgInputs(['logo' => 'প্রোফাইল ছবি', 'cover' => 'কভার ফটো']) . '<button class="btn">তৈরি করুন</button> ' . dlgClose() . '</form></dialog>';
    }
}
/* ---------- PAGE ---------- */
elseif ($page === 'page') {
    $pid = (int)($_GET['id'] ?? 0); $pg = getPage($db, $pid);
    if (!$pg) echo '<div class="card pad">পেজ পাওয়া যায়নি।</div>';
    else {
        $tab = ($_GET['tab'] ?? '') === 'about' ? 'about' : 'posts'; $can = canManage($me, $pg);
        $fc = cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE page_id=?', [$pid]); $on = cnt($db, 'SELECT COUNT(*) FROM page_follows WHERE user_id=? AND page_id=?', [$mid, $pid]) > 0;
        $pUrl = baseUrl() . pageUrl($pid);
        $pImg = isImageUrl((string)$pg['cover_url']) ? absUrl($pg['cover_url']) : (isImageUrl((string)$pg['logo_url']) ? absUrl($pg['logo_url']) : absUrl('?ogimg=1'));
        echo '<div class="cover" style="' . ($pg['cover_url'] ? 'background-image:url(' . e($pg['cover_url']) . ')' : '') . '">' . ($can ? '<button type="button" class="camc" data-open="#editpage">📷</button>' : '') . '</div><div class="phead"><div class="pmain">' . pgav($pg, 'l') . '<div class="grow"><h1>' . e($pg['name']) . '</h1><div class="meta">' . e($pg['category']) . ' · <b class="fcount" data-kind="page" data-id="' . $pid . '">' . $fc . '</b> ফলোয়ার</div></div><div class="pbtns">' . ($can ? '<button class="btn" data-open="#editpage">✏️ পেজ এডিট</button>' : followBtn('page', $pid, $on)) . '<button type="button" class="btn g" onclick="openShare(\'' . e($pUrl) . '\', \'' . e($pg['name']) . '\', \'' . e(mb_strimwidth((string)$pg['description'], 0, 100, '…')) . '\', \'' . e($pImg) . '\')">↗️ শেয়ার</button></div></div>';
        echo '<div class="ptabs"><a class="' . ($tab === 'posts' ? 'on' : '') . '" href="' . e(pageUrl($pid)) . '">পোস্ট</a><a class="' . ($tab === 'about' ? 'on' : '') . '" href="' . e(pageUrl($pid)) . '&tab=about">সম্পর্কে</a></div></div><div class="pcols">';
        if ($tab === 'about') {
            echo '<div class="card about"><h3>পেজ সম্পর্কে</h3>';
            foreach (['📝 পরিচিতি' => $pg['description'], '🏷️ ক্যাটাগরি' => $pg['category'], '📍 ঠিকানা' => $pg['address'], '📞 ফোন' => $pg['phone']] as $k => $v) if ($v !== '') echo '<p><b>' . $k . '</b><span>' . nl2br(e($v)) . '</span></p>';
            if ($pg['website'] !== '') echo '<p><b>🔗 ওয়েবসাইট</b><a href="' . e($pg['website']) . '" target="_blank" rel="noopener nofollow" style="color:var(--blue)">' . e($pg['website']) . '</a></p>';
            echo '<p><b>📅 তৈরি হয়েছে</b><span>' . e(date('d M Y', strtotime($pg['created_at'] . ' UTC'))) . '</span></p>' . ($can ? '<p class="meta">তথ্য যোগ/পরিবর্তন করতে "পেজ এডিট" চাপুন।</p>' : '') . '</div>';
        } else {
            if ($can) echo composer($me, $pid, 'পেজে নতুন পোস্ট লিখুন...');
            echo feedHtml($db, $me, fetchPosts($db, $mid, 'p.page_id=?', [$pid], 40), 'page', 'এই পেজে এখনো কোনো পোস্ট নেই।');
        }
        echo '</div>';
        if ($can) echo '<dialog id="editpage"><h2>পেজ এডিট</h2><form method="post" enctype="multipart/form-data">' . hid('page_edit') . '<input type="hidden" name="page_id" value="' . $pid . '"><label>নাম<input class="field" name="name" value="' . e($pg['name']) . '" required></label><label>ক্যাটাগরি<input class="field" name="category" value="' . e($pg['category']) . '"></label><label>পরিচিতি<textarea class="field" name="description" rows="3">' . e($pg['description']) . '</textarea></label><label>ওয়েবসাইট<input class="field" name="website" value="' . e($pg['website']) . '"></label><label>ঠিকানা<input class="field" name="address" value="' . e($pg['address']) . '"></label><label>ফোন<input class="field" name="phone" value="' . e($pg['phone']) . '"></label>' . imgInputs(['logo' => 'প্রোফাইল ছবি (নতুন দিলে বদলাবে)', 'cover' => 'কভার ফটো (নতুন দিলে বদলাবে)']) . '<button class="btn">সেভ</button> ' . dlgClose() . '</form></dialog>';
    }
}
/* ---------- PROFILE ---------- */
elseif ($page === 'profile') {
    $pid = (int)($_GET['id'] ?? $mid);
    $q = $db->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$pid]); $u = $q->fetch();
    if (!$u || ($pid !== $mid && isBlocked($db, $mid, $pid))) echo '<div class="card pad">এই প্রোফাইলটি পাওয়া যাচ্ছে না।' . ($u && cnt($db, 'SELECT COUNT(*) FROM blocks WHERE blocker_id=? AND blocked_id=?', [$mid, $pid]) ? '<form method="post">' . hid('unblock') . '<input type="hidden" name="user_id" value="' . $pid . '"><button class="btn">আনব্লক করুন</button></form>' : '') . '</div>';
    else {
        $tab = ($_GET['tab'] ?? '') === 'about' ? 'about' : 'posts'; $isMe = $pid === $mid;
        $fr = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [$pid]); $fg = cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=?', [$pid]); $on = cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$mid, $pid]) > 0;
        $profileLink = baseUrl() . '?u=' . rawurlencode((string)$u['username']);
        $pImg = isImageUrl((string)$u['avatar_url']) ? absUrl($u['avatar_url']) : (isImageUrl((string)$u['cover_url']) ? absUrl($u['cover_url']) : absUrl('?ogimg=1'));
        $covStyle = $u['cover_url'] !== '' ? 'background-image:url(' . e($u['cover_url']) . ')' : '';
        echo '<div class="cover" style="' . $covStyle . '">' . ($isMe ? '<button type="button" class="camc" data-open="#editp">📷</button>' : '') . '</div><div class="phead"><div class="pmain">';
        if ($isMe) {
            echo '<form method="post" enctype="multipart/form-data" style="position:relative;z-index:6">' . hid('profile_avatar') . '<div class="avwrap">' . av($u, 'l') . '<label class="avcam" title="প্রোফাইল ছবি বদলান">📷<input type="file" id="avatarInput" name="avatar" accept="image/jpeg,image/png,image/webp" hidden></label></div></form>';
        } else {
            echo '<div class="avwrap">' . av($u, 'l') . '</div>';
        }
        echo '<div class="grow"><h1>' . e($u['name']) . '</h1><div class="meta">@' . e($u['username']) . ' · <b class="fcount" data-kind="user" data-id="' . $pid . '">' . $fr . '</b> ফলোয়ার · ' . $fg . ' ফলোইং</div></div><div class="pbtns">' . ($isMe ? '<button type="button" class="btn" data-open="#editp">✏️ প্রোফাইল এডিট</button><a class="btn g" href="?page=settings">⚙️ সেটিংস</a><a class="btn g" href="?page=monetize">💰 মনিটাইজেশন</a>' : followBtn('user', $pid, $on) . '<a class="btn g" href="?page=messages&to=' . $pid . '">💬 মেসেজ</a><form method="post" onsubmit="return confirm(\'ব্লক করবেন?\')" style="display:inline">' . hid('block') . '<input type="hidden" name="user_id" value="' . $pid . '"><button class="btn g">🚫 ব্লক</button></form>') . '<button type="button" class="btn g" onclick="openShare(\'' . e($profileLink) . '\', \'' . e($u['name']) . ' | ' . e($u['location'] ?: 'ORGO LINK') . '\', \'' . e($fr) . ' followers · @' . e($u['username']) . '\', \'' . e($pImg) . '\')">↗️ শেয়ার</button></div></div>';
        echo '<div class="ptabs"><a class="' . ($tab === 'posts' ? 'on' : '') . '" href="' . e(userUrl((string)$u['username'], $pid)) . '">পোস্ট</a><a class="' . ($tab === 'about' ? 'on' : '') . '" href="' . e(userUrl((string)$u['username'], $pid)) . '&tab=about">About (সম্পর্কে)</a></div></div><div class="pcols">';
        if ($tab === 'about') {
            echo '<div class="card about"><h3>সম্পর্কে</h3>'; $any = false; $hide = !$isMe && ($u['about_vis'] === 'me' || ($u['about_vis'] === 'followers' && !$on)); if ($hide) $u['bio'] = $u['work'] = $u['education'] = $u['location'] = $u['hometown'] = $u['website'] = '';
            echo '<p><b>🔗 প্রোফাইল লিংক</b><a href="' . e($profileLink) . '" style="color:var(--blue)">' . e($profileLink) . '</a></p>';
            foreach (['📝 বায়ো' => $u['bio'], '💼 কর্মস্থল' => $u['work'], '🎓 শিক্ষা' => $u['education'], '🏠 বর্তমান শহর' => $u['location'], '📍 নিজ এলাকা' => $u['hometown']] as $k => $v) if ($v !== '') { $any = true; echo '<p><b>' . $k . '</b><span>' . nl2br(e($v)) . '</span></p>'; }
            if ($u['website'] !== '') { $any = true; echo '<p><b>🔗 ওয়েবসাইট</b><a href="' . e($u['website']) . '" target="_blank" rel="noopener nofollow" style="color:var(--blue)">' . e($u['website']) . '</a></p>'; }
            if (!$any) echo '<p class="meta">' . ($hide ? '🔒 এই তথ্য গোপন রাখা হয়েছে।' : 'এখনো কোনো তথ্য যুক্ত করা হয়নি।' . ($isMe ? ' "প্রোফাইল এডিট" থেকে যোগ করুন।' : '')) . '</p>';
            echo '</div>';
        } else {
            if ($isMe) echo composer($me);
            $canSee = $isMe || $u['post_vis'] === 'public' || ($u['post_vis'] === 'followers' && $on);
            echo $canSee ? feedHtml($db, $me, fetchPosts($db, $mid, 'p.page_id IS NULL AND p.user_id=?', [$pid], 40), 'profile', 'এখনো কোনো পোস্ট নেই।') : '<div class="card pad">🔒 এই ব্যবহারকারীর পোস্ট শুধুমাত্র ফলোয়ারদের জন্য সীমিত।</div>';
        }
        echo '</div>';
        if ($isMe) echo '<dialog id="editp"><h2>প্রোফাইল এডিট</h2><form method="post" enctype="multipart/form-data">' . hid('profile_save') . '<label>নাম<input class="field" name="name" value="' . e($u['name']) . '" required></label><label>বায়ো<textarea class="field" name="bio" rows="3">' . e($u['bio']) . '</textarea></label><label>কর্মস্থল<input class="field" name="work" value="' . e($u['work']) . '"></label><label>শিক্ষা<input class="field" name="education" value="' . e($u['education']) . '"></label><label>বর্তমান শহর<input class="field" name="location" value="' . e($u['location']) . '"></label><label>নিজ এলাকা<input class="field" name="hometown" value="' . e($u['hometown']) . '"></label><label>ওয়েবসাইট<input class="field" name="website" value="' . e($u['website']) . '"></label>' . imgInputs(['avatar' => 'প্রোফাইল ছবি', 'cover' => 'কভার ফটো']) . '<button class="btn">সেভ করুন</button> ' . dlgClose() . '</form></dialog>';
    }
}
/* ---------- MARKET ---------- */
elseif ($page === 'market') {
    $cats = marketCategories($db);
    $selCat = trim((string)($_GET['cat'] ?? ''));
    $mq = trim((string)($_GET['q'] ?? ''));
    echo '<div class="card"><div class="row"><h2 class="grow">🛍️ মার্কেটপ্লেস</h2><button class="btn" data-open="#sell">＋ পণ্য বিক্রি করুন</button></div>';
    echo '<form method="get" class="srchbar" style="margin-top:10px"><input type="hidden" name="page" value="market"><input name="q" value="' . e($mq) . '" placeholder="পণ্য খুঁজুন..."><select name="cat"><option value="">সব ক্যাটাগরি</option>';
    foreach ($cats as $c) echo '<option value="' . e($c) . '"' . ($selCat === $c ? ' selected' : '') . '>' . e($c) . '</option>';
    echo '</select><button class="btn" type="submit">ফিল্টার</button>' . ($mq !== '' || $selCat !== '' ? '<a class="btn g" href="?page=market">রিসেট</a>' : '') . '</form></div>';
    $sql = "SELECT l.*,u.name,u.username,u.color,u.avatar_url FROM listings l JOIN users u ON u.id=l.seller_id WHERE l.status='active'";
    $pr = [];
    if ($selCat !== '') { $sql .= " AND l.category=?"; $pr[] = $selCat; }
    if ($mq !== '') { $sql .= " AND (l.title LIKE ? OR l.description LIKE ?)"; $pr[] = '%' . $mq . '%'; $pr[] = '%' . $mq . '%'; }
    $sql .= " ORDER BY l.id DESC";
    $st = $db->prepare($sql); $st->execute($pr); $rows = $st->fetchAll();
    echo '<div class="mg">';
    if (!$rows) echo '<div class="card pad">এই ক্যাটাগরিতে বা অনুসন্ধানে কোনো পণ্য নেই।</div>';
    foreach ($rows as $l) {
        $mine = (int)$l['seller_id'] === $mid;
        $iUrl = baseUrl() . itemUrl((int)$l['id']);
        $iImg = isImageUrl((string)$l['image_url']) ? absUrl($l['image_url']) : absUrl('?ogimg=1');
        echo '<div class="mi"><a href="' . e(itemUrl((int)$l['id'])) . '"><img src="' . e(thumbUrl($l['image_url'])) . '" alt=""></a><div class="in"><span class="pill">' . e($l['category']) . '</span><div class="price">৳' . number_format((float)$l['price'], 0) . '</div><div><a class="nm" href="' . e(itemUrl((int)$l['id'])) . '">' . e($l['title']) . '</a></div><div class="meta">' . nl2br(e($l['description'])) . '</div><div class="row">' . av($l, 's') . '<a class="nm" href="' . e(userUrl((string)$l['username'], (int)$l['seller_id'])) . '">' . e($l['name']) . '</a></div>';
        if ($mine) echo '<form method="post">' . hid('listing_sold') . '<input type="hidden" name="id" value="' . (int)$l['id'] . '"><button class="btn g" style="width:100%">বিক্রি হয়ে গেছে চিহ্নিত করুন</button></form>';
        else echo '<details><summary class="btn">💰 দাম অফার করুন</summary><form data-ajax="market_offer"><input type="hidden" name="listing_id" value="' . (int)$l['id'] . '"><input class="field" type="number" name="price" min="1" step="1" placeholder="আপনার দাম (৳)" required><input class="field" name="note" maxlength="300" placeholder="মেসেজ / নোট"><button class="btn">অফার পাঠান</button></form></details>';
        echo '<button type="button" class="btn g" style="width:100%;margin-top:6px" onclick="openShare(\'' . e($iUrl) . '\', \'' . e($l['title'] . ' — ৳' . number_format((float)$l['price'], 0)) . '\', \'' . e(mb_strimwidth((string)$l['description'], 0, 110, '…')) . '\', \'' . e($iImg) . '\')">↗️ শেয়ার</button>';
        echo '</div></div>';
    }
    echo '</div><dialog id="sell"><h2>পণ্য বিক্রি করুন</h2><form method="post" enctype="multipart/form-data">' . hid('listing') . '<label>পণ্যের নাম<input class="field" name="title" required></label><label>ক্যাটাগরি<select class="field" name="category">';
    foreach ($cats as $c) echo '<option value="' . e($c) . '">' . e($c) . '</option>';
    echo '</select></label><label>দাম (৳)<input class="field" type="number" name="price" min="1" step="1" required></label><label>বিবরণ<textarea class="field" name="description" rows="3" required></textarea></label>' . imgInputs(['image' => 'পণ্যের ছবি']) . '<button class="btn">পোস্ট করুন</button> ' . dlgClose() . '</form></dialog>';
}
/* ---------- MESSAGES ---------- */
elseif ($page === 'messages') {
    $tab = ($_GET['tab'] ?? '') === 'req' ? 'req' : 'chats'; $cid = (int)($_GET['c'] ?? 0);
    $conv = $cid ? convOf($db, $cid, $mid) : null;
    if ($cid && !$conv) { $cid = 0; flash('চ্যাটটি পাওয়া যায়নি।'); }
    if ($conv) { $db->prepare("UPDATE messages SET read_at=datetime('now') WHERE conversation_id=? AND sender_id!=? AND read_at IS NULL")->execute([$cid, $mid]); $tab = 'chats'; }
    $reqs = $db->prepare("SELECT r.*,u.name,u.username,u.color,u.avatar_url FROM message_requests r JOIN users u ON u.id=r.sender_id WHERE r.recipient_id=? AND r.status='pending' ORDER BY r.id DESC"); $reqs->execute([$mid]); $reqs = $reqs->fetchAll();
    $to = (int)($_GET['to'] ?? 0); $toUser = null; $why = '';
    if ($to && $to !== $mid) { $q = $db->prepare("SELECT id,name,username,color,avatar_url FROM users WHERE id=? AND status='active'"); $q->execute([$to]); $toUser = $q->fetch() ?: null; if ($toUser) $why = msgReason($db, $mid, $to); }
    echo '<div class="msgr' . ($conv || $toUser ? ' hasc' : '') . '"><div class="clist"><h2>💬 মেসেঞ্জার</h2><div class="csr"><input id="usearch" placeholder="নতুন চ্যাট শুরু করতে নাম বা @ইউজারনেম খুঁজুন…" autocomplete="off"></div><div class="ctabs"><a class="' . ($tab === 'chats' ? 'on' : '') . '" href="?page=messages">চ্যাটসমূহ</a><a class="' . ($tab === 'req' ? 'on' : '') . '" href="?page=messages&tab=req">রিকোয়েস্ট (' . count($reqs) . ')</a></div><div id="uresults" class="lst" hidden></div>';
    if ($tab === 'req') {
        echo '<div class="lst">'; if (!$reqs) echo '<p class="meta pad">কোনো মেসেজ রিকোয়েস্ট নেই।</p>';
        foreach ($reqs as $r) echo '<div class="card pad"><div class="row">' . av($r) . '<div class="grow"><a class="nm" href="' . e(userUrl((string)$r['username'], (int)$r['sender_id'])) . '">' . e($r['name']) . '</a><div class="meta">' . e(ago($r['created_at'])) . '</div></div></div><p>' . nl2br(e($r['body'])) . '</p><form method="post" class="row">' . hid('request_accept') . '<input type="hidden" name="request_id" value="' . (int)$r['id'] . '"><button class="btn">গ্রহণ করুন</button><button class="btn g" name="action" value="request_reject">বাতিল</button></form></div>';
        echo '</div>';
    } else echo '<div id="convlist" class="lst" data-active="' . $cid . '">' . convList($db, $mid, $cid) . '</div>';
    echo '</div><div class="thread">';
    if ($conv) {
        $seenMax = peerSeenMax($db, $cid, $mid);
        $callSvg = '<svg viewBox="0 0 24 24"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.2c1.1.4 2.3.6 3.6.6a1 1 0 0 1 1 1V20a1 1 0 0 1-1 1C10.6 21 3 13.4 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.3.2 2.5.6 3.6a1 1 0 0 1-.2 1z"/></svg>';
        $vidSvg = '<svg viewBox="0 0 24 24"><path d="M17 10.5V7c0-.6-.4-1-1-1H4c-.6 0-1 .4-1 1v10c0 .6.4 1 1 1h12c.6 0 1-.4 1-1v-3.5l4 4v-11z"/></svg>';
        $sendSvg = '<svg viewBox="0 0 24 24"><path d="M3.4 20.4 22 12 3.4 3.6l.1 6.6L16 12 3.5 13.8z"/></svg>';
        echo '<div class="thead"><a class="back" href="?page=messages">←</a>' . av($conv) . '<a class="nm grow" href="' . e(userUrl((string)$conv['username'], (int)$conv['peer_id'])) . '">' . e($conv['name']) . '</a><button type="button" class="callBtn" data-call="audio" title="অডিও কল" aria-label="অডিও কল">' . $callSvg . '</button><button type="button" class="callBtn" data-call="video" title="ভিডিও কল" aria-label="ভিডিও কল">' . $vidSvg . '</button></div><div id="msgs" data-cid="' . $cid . '">';
        foreach (fetchMsgs($db, $cid, 0) as $m) echo msgHtml($m, $mid, $seenMax);
        echo '<div id="typingState" class="liveTyping" hidden><span>' . e($conv['name']) . ' লিখছেন</span><span class="typingDots"><i></i><i></i><i></i></span></div></div>';
        if (isBlocked($db, $mid, (int)$conv['peer_id'])) echo '<div class="mid-note">এই চ্যাটে মেসেজ পাঠানো যাবে না।</div>';
        else echo '<form class="composer" data-ajax="message_send" enctype="multipart/form-data"><input type="hidden" name="conversation_id" value="' . $cid . '"><label class="pick ico" title="ছবি / ভিডিও">🖼️<input type="file" name="image" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" hidden></label><input type="text" name="body" maxlength="2000" placeholder="মেসেজ লিখুন…" autocomplete="off"><button class="sendb" type="submit" title="পাঠান">' . $sendSvg . '</button></form>';
    } elseif ($toUser) {
        echo '<div class="thead"><a class="back" href="?page=messages">←</a>' . av($toUser) . '<a class="nm" href="' . e(userUrl((string)$toUser['username'], (int)$toUser['id'])) . '">' . e($toUser['name']) . '</a></div><div class="mid-note">';
        if ($why !== '') echo '<p>' . e($why) . '</p>';
        else echo '<p><b>' . e($toUser['name']) . '</b>-এর সাথে আপনার পারস্পরিক ফলো নেই। প্রথম মেসেজটি রিকোয়েস্ট হিসেবে যাবে।</p><form method="post" style="max-width:420px;margin:12px auto">' . hid('message_start') . '<input type="hidden" name="user_id" value="' . (int)$toUser['id'] . '"><textarea class="field" name="body" rows="3" maxlength="2000" placeholder="' . e($toUser['name']) . '-কে মেসেজ রিকোয়েস্ট পাঠান…" required></textarea><button class="btn">রিকোয়েস্ট পাঠান</button></form>';
        echo '</div>';
    } else echo '<div class="mid-note">বাম পাশ থেকে একটি চ্যাট খুলুন বা কাউকে সার্চ করে মেসেজ দিন।</div>';
    echo '</div></div>';
}
/* ---------- NOTIFICATIONS ---------- */
elseif ($page === 'notifications') {
    $q = $db->prepare('SELECT n.*,u.name actor_name,u.username actor_username,u.color actor_color,u.avatar_url actor_avatar FROM notifications n LEFT JOIN users u ON u.id=n.actor_id WHERE n.user_id=? ORDER BY n.id DESC LIMIT 60');
    $q->execute([$mid]); $notifs = $q->fetchAll();
    $icons = ['like' => '👍', 'comment' => '💬', 'reply' => '↩️', 'follow' => '➕', 'share' => '↗️', 'offer' => '💰', 'msg_req' => '✉️', 'page_post' => '📰', 'mon_invite' => '🎉', 'mon_approved' => '✅', 'mon_rejected' => '❌'];
    echo '<div class="card"><div class="row"><h2 class="grow">🔔 নোটিফিকেশন</h2><form method="post">' . hid('notif_read_all') . '<button class="btn g">সব পঠিত চিহ্নিত করুন</button></form></div></div>';
    echo '<div class="nlist">';
    if (!$notifs) echo '<div class="card pad meta">কোনো নোটিফিকেশন নেই।</div>';
    foreach ($notifs as $n) {
        $ic = $icons[$n['type']] ?? '🔔';
        echo '<form method="post" class="nitem' . ($n['is_read'] ? '' : ' unread') . '">' . hid('notif_read') . '<input type="hidden" name="id" value="' . (int)$n['id'] . '"><div class="nic">' . $ic . '</div><div class="grow"><b>' . e($n['message']) . '</b><div class="meta">' . e(ago($n['created_at'])) . '</div></div><button class="btn g" type="submit">দেখুন</button></form>';
    }
    echo '</div>';
}
/* ---------- MONETIZATION & AD EARNINGS ---------- */
elseif ($page === 'monetize') {
    $followers = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [$mid]);
    $minFol = (int)setting($db, 'mon_min_followers', '5000');
    $minViews = (int)setting($db, 'mon_min_video_views', '500000');
    $monDays = (int)setting($db, 'mon_days', '30');
    $views = videoViews30d($db, $mid, $monDays);
    $adShows = adImpressionsCount($db, $mid, $monDays);
    $perShows = max(1, (int)setting($db, 'ad_payout_shows', '1000'));
    $payoutAmt = (float)setting($db, 'ad_payout_amount', '50');
    $estEarnings = calcAdEarnings($adShows, $perShows, $payoutAmt);

    $q = $db->prepare('SELECT * FROM monetization_apps WHERE user_id=?'); $q->execute([$mid]); $app = $q->fetch();
    $invited = $app && !empty($app['invited_by']);
    $folPct = $minFol > 0 ? min(100, round(($followers / $minFol) * 100, 1)) : 100;
    $viewPct = $minViews > 0 ? min(100, round(($views / $minViews) * 100, 1)) : 100;
    $eligible = $invited || ($followers >= $minFol && $views >= $minViews);

    echo '<div class="card"><h2>💰 মনিটাইজেশন ও অ্যাড আর্নিং</h2><p class="meta">আপনার ফলোয়ার, গত ' . $monDays . ' দিনের ভিডিও ভিউ এবং পোস্টের অ্যাড ইমপ্রেশনের হিসাব নিচে দেখানো হলো।</p>';
    if ($app) {
        $badgeMap = ['pending' => ['অপেক্ষমান', 'gold'], 'approved' => ['অনুমোদিত (Active)', 'green'], 'rejected' => ['প্রত্যাখ্যাত', 'red'], 'invited' => ['ইনভাইট প্রাপ্ত', 'green']];
        $b = $badgeMap[$app['status']] ?? ['অপেক্ষমান', 'gold'];
        echo '<p style="margin-top:10px">বর্তমান স্ট্যাটাস: <span class="pill ' . $b[1] . '">' . $b[0] . '</span>' . ($invited ? ' <span class="pill">⭐ অ্যাডমিন ইনভাইট</span>' : '') . '</p>';
    }
    echo '</div>';

    echo '<div class="card"><h3>📊 যোগ্যতা ও আর্নিং ড্যাশবোর্ড</h3>';
    echo '<div style="margin:12px 0"><b>১. ফলোয়ার: ' . number_format($followers) . ' / ' . number_format($minFol) . '</b><div class="bar"><span style="width:' . $folPct . '%"></span></div><span class="meta">' . $folPct . '% সম্পন্ন</span></div>';
    echo '<div style="margin:12px 0"><b>২. গত ' . $monDays . ' দিনে ভিডিও ভিউ: ' . number_format($views) . ' / ' . number_format($minViews) . '</b><div class="bar"><span style="width:' . $viewPct . '%"></span></div><span class="meta">' . $viewPct . '% সম্পন্ন</span></div>';
    echo '<div class="card" style="background:#f0f9ff;border-color:#bae6fd;margin:14px 0 0">';
    echo '<b>📢 অ্যাড শো ও আনুমানিক আয় (গত ' . $monDays . ' দিন)</b>';
    echo '<p class="meta" style="margin:6px 0">আপনার কন্টেন্ট/ফিডে অ্যাড শো হয়েছে: <b>' . number_format($adShows) . ' বার</b> · রেট: <b>৳' . number_format($payoutAmt, 2) . '</b> প্রতি <b>' . number_format($perShows) . '</b> শো-তে</p>';
    echo '<div style="font-size:24px;font-weight:800;color:#087fbd">৳' . number_format($estEarnings, 2) . ' <span class="meta" style="font-weight:600">(আনুমানিক)</span></div>';
    echo '</div>';
    echo '</div>';

    if ($app && $app['status'] === 'approved') {
        echo '<div class="card"><h3>✅ মনিটাইজেশন সক্রিয়</h3><p class="meta">MFS: <b>' . e($app['mfs_company']) . '</b> — <b>' . e($app['mfs_number']) . '</b></p><p class="meta">মোট অ্যাড শো (গত ' . $monDays . ' দিন): <b>' . number_format($adShows) . '</b> · আনুমানিক আয়: <b>৳' . number_format($estEarnings, 2) . '</b></p></div>';
    } elseif ($eligible) {
        echo '<div class="card"><h3>📝 মনিটাইজেশনের জন্য আবেদন করুন</h3><form method="post" enctype="multipart/form-data">' . hid('mon_apply') . '<label>NID নম্বর<input class="field" name="nid_number" value="' . e($app['nid_number'] ?? '') . '" required></label><label>মোবাইল নম্বর<input class="field" name="mobile" value="' . e($app['mobile'] ?? '') . '" required></label><label>MFS কোম্পানি<select class="field" name="mfs_company"><option value="">নির্বাচন করুন</option>';
        foreach (['বিকাশ (bKash)', 'নগদ (Nagad)', 'রকেট (Rocket)'] as $co) echo '<option value="' . e($co) . '"' . (($app['mfs_company'] ?? '') === $co ? ' selected' : '') . '>' . e($co) . '</option>';
        echo '</select></label><label>MFS অ্যাকাউন্ট নাম্বার<input class="field" name="mfs_number" value="' . e($app['mfs_number'] ?? '') . '" required></label><label>NID কার্ডের ছবি<input class="field" type="file" name="nid_image" accept="image/jpeg,image/png,image/webp"' . (empty($app['nid_image']) ? ' required' : '') . '></label>' . (!empty($app['nid_image']) ? '<p class="meta">আগের NID ছবি সংরক্ষিত আছে। নতুন দিলে বদলাবে।</p>' : '') . '<button class="btn" type="submit">আবেদন জমা দিন</button></form></div>';
    } else {
        echo '<div class="card pad"><p class="meta">মনিটাইজেশনের আবেদন করতে <b>' . number_format($minFol) . ' ফলোয়ার</b> এবং গত <b>' . $monDays . ' দিনে ' . number_format($minViews) . ' ভিডিও ভিউ</b> প্রয়োজন (অথবা অ্যাডমিনের বিশেষ আমন্ত্রণ)।</p></div>';
    }
}
/* ---------- SEARCH ---------- */
elseif ($page === 'search') {
    $q = trim((string)($_GET['q'] ?? ''));
    $scope = ($_GET['scope'] ?? '') === 'home' ? 'home' : 'all';
    $type = in_array($_GET['type'] ?? 'all', ['all', 'users', 'posts'], true) ? (string)$_GET['type'] : 'all';
    echo '<div class="card"><h2>🔍 অনুসন্ধান' . ($scope === 'home' ? ' (হোম)' : '') . '</h2><form method="get" class="srchbar" style="margin-top:10px"><input type="hidden" name="page" value="search"><input type="hidden" name="scope" value="' . e($scope) . '"><input name="q" value="' . e($q) . '" placeholder="নাম, @ইউজারনেম বা পোস্ট খুঁজুন…" required><select name="type"><option value="all"' . ($type === 'all' ? ' selected' : '') . '>সব</option><option value="users"' . ($type === 'users' ? ' selected' : '') . '>ব্যবহারকারী</option><option value="posts"' . ($type === 'posts' ? ' selected' : '') . '>পোস্ট</option></select><button class="btn" type="submit">খুঁজুন</button></form></div>';
    if ($q !== '') {
        $like = '%' . $q . '%';
        if ($type !== 'posts') {
            $uq = $db->prepare("SELECT * FROM users WHERE status='active' AND (name LIKE ? OR username LIKE ?) AND id!=? AND (search_vis='everyone' OR (search_vis='followers' AND EXISTS(SELECT 1 FROM follows f WHERE f.follower_id=? AND f.followed_id=users.id))) AND NOT EXISTS(SELECT 1 FROM blocks b WHERE (b.blocker_id=? AND b.blocked_id=users.id) OR (b.blocker_id=users.id AND b.blocked_id=?)) ORDER BY name LIMIT 20");
            $uq->execute([$like, $like, $mid, $mid, $mid, $mid]); $us = $uq->fetchAll();
            echo '<div class="card"><h3>👤 ব্যবহারকারী (' . count($us) . ')</h3>';
            if (!$us) echo '<p class="meta">কোনো ব্যবহারকারী পাওয়া যায়নি।</p>';
            foreach ($us as $u) {
                $on = cnt($db, 'SELECT COUNT(*) FROM follows WHERE follower_id=? AND followed_id=?', [$mid, $u['id']]) > 0;
                echo '<div class="row">' . av($u) . '<div class="grow"><a class="nm" href="' . e(userUrl((string)$u['username'], (int)$u['id'])) . '">' . e($u['name']) . '</a><div class="meta">@' . e($u['username']) . '</div></div>' . followBtn('user', (int)$u['id'], $on) . '</div>';
            }
            echo '</div>';
        }
        if ($type !== 'users') {
            $ps = fetchPosts($db, $mid, 'p.body LIKE ?', [$like], 30);
            echo '<div class="card"><h3>📝 পোস্ট (' . count($ps) . ')</h3></div>' . feedHtml($db, $me, $ps, 'search', 'কোনো পোস্ট পাওয়া যায়নি।');
        }
    }
}
/* ---------- SETTINGS ---------- */
elseif ($page === 'settings') {
    $q = $db->prepare('SELECT * FROM users WHERE id=?'); $q->execute([$mid]); $u = $q->fetch();
    $bl = $db->prepare('SELECT u.id,u.name,u.username,u.color,u.avatar_url FROM blocks b JOIN users u ON u.id=b.blocked_id WHERE b.blocker_id=?'); $bl->execute([$mid]); $bl = $bl->fetchAll();
    $sel = fn(string $col, string $val): string => $u[$col] === $val ? ' selected' : '';
    echo '<div class="card set"><h2>⚙️ সেটিংস</h2><p class="meta">আপনার অ্যাকাউন্ট ও প্রাইভেসি নিয়ন্ত্রণ করুন।</p></div>';
    echo '<div class="card set"><h3>🔗 ইউজারনেম</h3><form method="post">' . hid('settings_username') . '<label>ইউজারনেম (৩–২৪ অক্ষর: a-z, 0-9, _)<input class="field" name="username" value="' . e($u['username']) . '" pattern="[a-z0-9_]{3,24}" required></label><button class="btn">ইউজারনেম সেভ করুন</button></form></div>';
    echo '<div class="card set"><h3>👤 অ্যাকাউন্ট তথ্য</h3><form method="post">' . hid('settings_account') . '<label>নাম<input class="field" name="name" value="' . e($u['name']) . '" required></label><label>ইমেইল<input class="field" type="email" name="email" value="' . e($u['email']) . '" required></label><label>নিশ্চিত করতে বর্তমান পাসওয়ার্ড<input class="field" type="password" name="password" required></label><button class="btn">তথ্য সেভ করুন</button></form></div>';
    echo '<div class="card set"><h3>🔒 প্রাইভেসি</h3><form method="post">' . hid('settings_privacy');
    foreach ([
        'post_vis' => ['কে আমার পোস্ট দেখতে পারবে', ['public' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'me' => 'শুধু আমি']],
        'comment_vis' => ['কে আমার পোস্টে কমেন্ট করতে পারবে', ['everyone' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'nobody' => 'কেউ না']],
        'msg_vis' => ['কে আমাকে মেসেজ রিকোয়েস্ট পাঠাতে পারবে', ['everyone' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'nobody' => 'কেউ না']],
        'about_vis' => ['কে আমার About তথ্য দেখতে পারবে', ['public' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'me' => 'শুধু আমি']],
        'friend_vis' => ['কে আমার ফলোয়ার তালিকা দেখতে পারবে', ['public' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'me' => 'শুধু আমি']],
        'search_vis' => ['সার্চে কে আমাকে খুঁজে পাবে', ['everyone' => 'সবাই', 'followers' => 'শুধু ফলোয়ার', 'nobody' => 'কেউ না']]
    ] as $k => [$lbl, $opts]) {
        echo '<label>' . $lbl . '<select class="field" name="' . $k . '">';
        foreach ($opts as $v => $t) echo '<option value="' . $v . '"' . $sel($k, $v) . '>' . $t . '</option>';
        echo '</select></label>';
    }
    echo '<button class="btn">প্রাইভেসি সেভ করুন</button></form></div>';
    echo '<div class="card set"><h3>🚫 ব্লক তালিকা</h3>';
    if (!$bl) echo '<p class="meta">আপনি কাউকে ব্লক করেননি।</p>';
    foreach ($bl as $b) echo '<div class="row">' . av($b, 's') . '<span class="grow">' . e($b['name']) . ' (@' . e($b['username']) . ')</span><form method="post">' . hid('unblock') . '<input type="hidden" name="user_id" value="' . (int)$b['id'] . '"><button class="btn g">আনব্লক</button></form></div>';
    echo '</div>';
    echo '<div class="card set"><h3>🔑 পাসওয়ার্ড পরিবর্তন</h3><form method="post">' . hid('settings_password') . '<label>বর্তমান পাসওয়ার্ড<input class="field" type="password" name="password" required></label><label>নতুন পাসওয়ার্ড (৮+ অক্ষর)<input class="field" type="password" name="new_password" minlength="8" required></label><label>নতুন পাসওয়ার্ড আবার লিখুন<input class="field" type="password" name="confirm_password" minlength="8" required></label><button class="btn">পাসওয়ার্ড বদলান</button></form></div>';
    if ($me['role'] !== 'admin') echo '<div class="card set"><h3 class="danger">⚠️ অ্যাকাউন্ট ডিলিট করুন</h3><p class="meta">আপনার অ্যাকাউন্ট, পোস্ট, কমেন্ট ও মেসেজ স্থায়ীভাবে মুছে যাবে। এটি আর ফেরানো যাবে না।</p><form method="post" onsubmit="return confirm(\'আপনি কি সত্যিই আপনার অ্যাকাউন্ট স্থায়ীভাবে ডিলিট করতে চান?\')">' . hid('delete_account') . '<label>নিশ্চিত করতে পাসওয়ার্ড লিখুন<input class="field" type="password" name="password" required></label><button class="btn danger">অ্যাকাউন্ট ডিলিট করুন</button></form></div>';
}
/* ---------- ADMIN ---------- */
elseif ($page === 'admin' && $me['role'] === 'admin') {
    $tab = $_GET['tab'] ?? 'overview';
    $tabs = ['overview' => '📊 ওভারভিউ', 'ads' => '📢 অ্যাডস', 'monetize' => '💰 মনিটাইজেশন', 'settings' => '⚙️ সাইট সেটিংস', 'reports' => '🚩 রিপোর্ট', 'users' => '👥 ইউজার', 'posts' => '📝 পোস্ট', 'pages' => '📰 পেজ'];
    echo '<div class="card"><h2>🛡️ অ্যাডমিন প্যানেল</h2></div><div class="anav">';
    foreach ($tabs as $k => $l) echo '<a class="' . ($tab === $k ? 'on' : '') . '" href="?page=admin&tab=' . $k . '">' . $l . '</a>';
    echo '</div>';

    if ($tab === 'overview') {
        $monDays = (int)setting($db, 'mon_days', '30');
        $totImps = adImpressionsCount($db, null, $monDays);
        $perShows = max(1, (int)setting($db, 'ad_payout_shows', '1000'));
        $payoutAmt = (float)setting($db, 'ad_payout_amount', '50');
        $totEst = calcAdEarnings($totImps, $perShows, $payoutAmt);
        echo '<div class="card"><p>সদস্য: <b>' . cnt($db, 'SELECT COUNT(*) FROM users', []) . '</b> · পোস্ট: <b>' . cnt($db, "SELECT COUNT(*) FROM posts WHERE status='visible'", []) . '</b> · পেজ: <b>' . cnt($db, 'SELECT COUNT(*) FROM pages', []) . '</b> · ওপেন রিপোর্ট: <b>' . cnt($db, "SELECT COUNT(*) FROM reports WHERE status='open'", []) . '</b> · অ্যাড শো (' . $monDays . 'd): <b>' . number_format($totImps) . '</b> (৳' . number_format($totEst, 2) . ')</p></div>';
    } elseif ($tab === 'ads') {
        $freq = (int)setting($db, 'ad_frequency', '4');
        $gAdsense = setting($db, 'adsense_global_code', '');
        $allAds = $db->query('SELECT a.*, (SELECT COUNT(*) FROM ad_impressions ai WHERE ai.ad_id=a.id) imp_cnt FROM ads a ORDER BY a.id DESC')->fetchAll();

        echo '<div class="card"><h3>⚙️ ইন-ফিড অ্যাড ফ্রিকোয়েন্সি ও গ্লোবাল AdSense</h3><form method="post">' . hid('admin_ad_config') . '<label>কতটি পোস্ট পর পর ১টি অ্যাড দেখাবে (১–২০)<input class="field" type="number" name="ad_frequency" min="1" max="20" value="' . $freq . '" required></label><label>গ্লোবাল Google AdSense / HTML অ্যাড কোড (ঐচ্ছিক)<textarea class="field" name="adsense_global_code" rows="3" placeholder="<script async src=...></script><ins class=\'adsbygoogle\' ...></ins>">' . e($gAdsense) . '</textarea></label><button class="btn" type="submit">সেটিংস সেভ করুন</button></form></div>';

        echo '<div class="card"><h3>➕ নতুন অ্যাড যুক্ত করুন (কাস্টম ইমেজ সাইজ বা AdSense)</h3><form method="post" enctype="multipart/form-data">' . hid('admin_ad_create') . '<label>অ্যাডের শিরোনাম<input class="field" name="title" placeholder="যেমন: স্পেশাল অফার / প্রমোশন"></label>';
        echo '<label>অ্যাডের ধরন<select class="field" name="ad_type"><option value="image">নিজের আপলোড করা ইমেজ (কাস্টম সাইজসহ)</option><option value="adsense">Google AdSense / কাস্টম কোড</option></select></label>';
        echo '<label>কোথায় দেখাবে<select class="field" name="placement"><option value="feed">হোম / নিউজ ফিড</option><option value="video">পোস্ট / ভিডিও পেজ</option><option value="all">সব জায়গায়</option></select></label>';
        echo '<label>স্ট্যান্ডার্ড সাইজ বা কাস্টম ডাইমেনশন<select class="field" name="size_preset"><option value="300x250">300 × 250 (Medium Rectangle)</option><option value="728x90">728 × 90 (Leaderboard)</option><option value="320x50">320 × 50 (Mobile Banner)</option><option value="300x600">300 × 600 (Half Page)</option><option value="custom">কাস্টম Width × Height</option></select></label>';
        echo '<div class="row" style="gap:12px"><label class="grow">কাস্টম Width (px)<input class="field" type="number" name="ad_width" min="80" max="1200" value="300"></label><label class="grow">কাস্টম Height (px)<input class="field" type="number" name="ad_height" min="40" max="900" value="250"></label></div>';
        echo '<label>অ্যাড ইমেজ আপলোড (JPG, PNG, WEBP)<input class="field" type="file" name="ad_image" accept="image/jpeg,image/png,image/webp"></label>';
        echo '<label>টার্গেট লিংক URL (ইমেজ অ্যাডে ক্লিক করলে যে লিংকে যাবে)<input class="field" name="target_url" placeholder="https://example.com"></label>';
        echo '<label>Google AdSense কোড (AdSense সিলেক্ট করলে)<textarea class="field" name="adsense_code" rows="3" placeholder="Google AdSense স্লট বা স্ক্রিপ্ট কোড পেস্ট করুন"></textarea></label>';
        echo '<button class="btn" type="submit">অ্যাড প্রকাশ করুন</button></form></div>';

        echo '<div class="card"><h3>📋 সক্রিয় ও সংরক্ষিত অ্যাডসমূহ (' . count($allAds) . ')</h3><table class="table"><thead><tr><th>অ্যাড</th><th>ধরন ও সাইজ</th><th>শো / ক্লিক</th><th>স্ট্যাটাস</th><th>অ্যাকশন</th></tr></thead><tbody>';
        foreach ($allAds as $ad) {
            echo '<tr><td><b>' . e($ad['title']) . '</b><div class="meta">' . e($ad['placement']) . '</div></td><td>' . e(strtoupper((string)$ad['ad_type'])) . '<div class="meta">' . (int)$ad['ad_width'] . '×' . (int)$ad['ad_height'] . '</div></td><td>' . (int)$ad['imp_cnt'] . ' শো<div class="meta">' . (int)$ad['clicks'] . ' ক্লিক</div></td><td><span class="pill ' . ($ad['active'] ? 'green' : 'red') . '">' . ($ad['active'] ? 'Active' : 'Paused') . '</span></td><td><form method="post" style="display:inline">' . hid('admin_ad_toggle') . '<input type="hidden" name="id" value="' . (int)$ad['id'] . '"><button class="btn g">' . ($ad['active'] ? 'বন্ধ করুন' : 'চালু করুন') . '</button></form> <form method="post" style="display:inline" onsubmit="return confirm(\'অ্যাড ডিলিট করবেন?\')">' . hid('admin_ad_delete') . '<input type="hidden" name="id" value="' . (int)$ad['id'] . '"><button class="btn danger">ডিলিট</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'monetize') {
        $minFol = (int)setting($db, 'mon_min_followers', '5000');
        $minViews = (int)setting($db, 'mon_min_video_views', '500000');
        $monDays = (int)setting($db, 'mon_days', '30');
        $perShows = (int)setting($db, 'ad_payout_shows', '1000');
        $payoutAmt = (float)setting($db, 'ad_payout_amount', '50');
        echo '<div class="card"><h3>⚙️ মনিটাইজেশন শর্ত ও অ্যাড শো আর্নিং রেট</h3><form method="post">' . hid('admin_mon_settings') . '<label>ন্যূনতম ফলোয়ার<input class="field" type="number" name="mon_min_followers" min="0" value="' . $minFol . '" required></label><label>ন্যূনতম ভিডিও ভিউ<input class="field" type="number" name="mon_min_video_views" min="0" value="' . $minViews . '" required></label><label>ভিউ ও অ্যাড শো গণনার সময়সীমা (দিন)<input class="field" type="number" name="mon_days" min="1" value="' . $monDays . '" required></label><div class="row" style="gap:12px"><label class="grow">কতটি অ্যাড শো হলে পে-আউট<input class="field" type="number" name="ad_payout_shows" min="1" value="' . $perShows . '" required></label><label class="grow">নির্ধারিত রেট (৳ টাকা)<input class="field" type="number" step="0.01" name="ad_payout_amount" min="0" value="' . $payoutAmt . '" required></label></div><button class="btn" type="submit">শর্ত ও রেট সেভ করুন</button></form></div>';

        echo '<div class="card"><h3>⭐ বিশেষ আমন্ত্রণ (Invite to Monetize)</h3><p class="meta">শর্ত পূরণ না হলেও যেকোনো ইউজারকে মনিটাইজেশনের জন্য ইনভাইট পাঠান।</p><form method="post" class="row">' . hid('admin_mon_invite') . '<input class="field" style="margin:0" name="target" placeholder="ইউজার ID, @ইউজারনেম বা ইমেইল" required><button class="btn" type="submit">ইনভাইট পাঠান</button></form></div>';

        $apps = $db->query('SELECT m.*,u.name,u.username,u.avatar_url,u.color FROM monetization_apps m JOIN users u ON u.id=m.user_id ORDER BY m.id DESC')->fetchAll();
        echo '<div class="card"><h3>📋 মনিটাইজেশন আবেদন ও আর্নিং তালিকা (' . count($apps) . ')</h3><table class="table"><thead><tr><th>ইউজার</th><th>NID & MFS</th><th>অ্যাড শো ও আয় (' . $monDays . 'd)</th><th>স্ট্যাটাস</th><th>অ্যাকশন</th></tr></thead><tbody>';
        foreach ($apps as $a) {
            $uidA = (int)$a['user_id'];
            $fCnt = cnt($db, 'SELECT COUNT(*) FROM follows WHERE followed_id=?', [$uidA]);
            $vCnt = videoViews30d($db, $uidA, $monDays);
            $sCnt = adImpressionsCount($db, $uidA, $monDays);
            $eAmt = calcAdEarnings($sCnt, max(1, $perShows), $payoutAmt);
            echo '<tr><td>' . av($a, 's') . ' <b>' . e($a['name']) . '</b><div class="meta">@' . e($a['username']) . ' · ' . $fCnt . ' ফলোয়ার · ' . $vCnt . ' ভিউ</div></td>';
            echo '<td><div>NID: <b>' . e($a['nid_number'] ?: '—') . '</b></div><div>মোবাইল: ' . e($a['mobile'] ?: '—') . '</div><div>' . e($a['mfs_company'] ?: '—') . ': <b>' . e($a['mfs_number'] ?: '—') . '</b></div>' . (!empty($a['nid_image']) ? '<a href="' . e($a['nid_image']) . '" target="_blank" style="color:var(--blue);font-size:12px">NID ছবি দেখুন</a>' : '') . '</td>';
            echo '<td><b>' . number_format($sCnt) . ' শো</b><div style="color:#087fbd;font-weight:800">৳' . number_format($eAmt, 2) . '</div></td>';
            echo '<td><span class="pill">' . e($a['status']) . '</span>' . (!empty($a['invited_by']) ? ' <span class="pill gold">Invited</span>' : '') . '</td>';
            echo '<td><form method="post" style="display:inline">' . hid('admin_mon_approve') . '<input type="hidden" name="id" value="' . (int)$a['id'] . '"><button class="btn">অনুমোদন</button></form> <form method="post" style="display:inline">' . hid('admin_mon_reject') . '<input type="hidden" name="id" value="' . (int)$a['id'] . '"><button class="btn danger">প্রত্যাখ্যান</button></form></td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'settings') {
        $activeUsers = setting($db, 'active_users', '10000');
        $apkUrl = setting($db, 'apk_url', '');
        $siteDesc = setting($db, 'site_desc', 'আপনার বন্ধু, পরিবার ও কমিউনিটির সাথে যুক্ত হন — দ্রুত, নিরাপদ ও সুন্দর।');
        $siteTitle = setting($db, 'site_title', 'ORGO LINK');
        echo '<div class="card"><h3>⚙️ সাইট সেটিংস</h3><form method="post">' . hid('admin_settings') . '<label>সাইটের নাম<input class="field" name="site_title" value="' . e($siteTitle) . '" required></label><label>সক্রিয় ব্যবহারকারী সংখ্যা (ল্যান্ডিং পেজ)<input class="field" type="number" name="active_users" value="' . e($activeUsers) . '" min="0" required></label><label>APK ডাউনলোড লিংক (খালি রাখলে ডাউনলোড বাটন লুকানো থাকবে)<input class="field" name="apk_url" value="' . e($apkUrl) . '" placeholder="https://example.com/app.apk"></label><label>সাইটের বর্ণনা<textarea class="field" name="site_desc" rows="3">' . e($siteDesc) . '</textarea></label><button class="btn" type="submit">সেটিংস সেভ করুন</button></form></div>';
    } elseif ($tab === 'reports') {
        echo '<table class="table card">'; foreach ($db->query("SELECT r.*,u.name FROM reports r JOIN users u ON u.id=r.reporter_id WHERE r.status='open' ORDER BY r.id DESC") as $r) echo '<tr><td>#' . (int)$r['id'] . ' · ' . e($r['name']) . ' · <b>' . e($r['reason']) . '</b> · পোস্ট #' . (int)$r['item_id'] . '</td><td><form method="post" style="display:inline">' . hid('admin_report') . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><button class="btn g">রিভিউড</button></form> <form method="post" style="display:inline">' . hid('admin_post') . '<input type="hidden" name="id" value="' . (int)$r['item_id'] . '"><button class="btn danger">পোস্ট লুকান</button></form></td></tr>';
        echo '</table>';
    } elseif ($tab === 'users') {
        echo '<table class="table card">'; foreach ($db->query('SELECT id,name,username,email,role,status FROM users ORDER BY id DESC') as $u) echo '<tr><td><b>' . e($u['name']) . '</b> (@' . e($u['username']) . ') · ' . e($u['email']) . ' · ' . e($u['status']) . '</td><td>' . ($u['role'] !== 'admin' ? '<form method="post">' . hid('admin_user') . '<input type="hidden" name="id" value="' . (int)$u['id'] . '"><button class="btn g">' . ($u['status'] === 'banned' ? 'আনব্যান' : 'ব্যান') . '</button></form>' : 'অ্যাডমিন') . '</td></tr>';
        echo '</table>';
    } elseif ($tab === 'posts') {
        echo '<table class="table card">'; foreach ($db->query("SELECT p.id,p.body,u.name FROM posts p JOIN users u ON u.id=p.user_id WHERE p.status='visible' ORDER BY p.id DESC LIMIT 50") as $p) echo '<tr><td><b>' . e($p['name']) . '</b>: ' . e(mb_strimwidth((string)$p['body'], 0, 120, '…')) . '</td><td><form method="post">' . hid('admin_post') . '<input type="hidden" name="id" value="' . (int)$p['id'] . '"><button class="btn danger">লুকান</button></form></td></tr>';
        echo '</table>';
    } else {
        echo '<table class="table card">'; foreach ($db->query('SELECT p.id,p.name,u.name owner,(SELECT COUNT(*) FROM page_follows f WHERE f.page_id=p.id) fc FROM pages p JOIN users u ON u.id=p.created_by ORDER BY p.id DESC') as $pg) echo '<tr><td><a class="nm" href="' . e(pageUrl((int)$pg['id'])) . '">' . e($pg['name']) . '</a> · মালিক ' . e($pg['owner']) . ' · ' . (int)$pg['fc'] . ' ফলোয়ার</td><td><form method="post" onsubmit="return confirm(\'পেজটি ডিলিট করবেন?\')">' . hid('admin_page_delete') . '<input type="hidden" name="id" value="' . (int)$pg['id'] . '"><button class="btn danger">ডিলিট</button></form></td></tr>';
        echo '</table>';
    }
}
echo $cls === '' ? '</section>' : '';
if ($cls === '') echo sideRight($db, $me);
echo '</main>' . shareDialog() . appFooter() . '<script>' . JS . '</script></body></html>';