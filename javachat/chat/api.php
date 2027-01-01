<?php
// JavaChat – PHP verze (dotazování). Vyžaduje PHP 7.0+ a zápis do složky data/.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const MAX_TEXT = 500;
const TIMEOUT = 75;      // v sekundách; tak dlouho bez dotazu od prohlížeče = uživatel odpojen
const HALL = 'hala';

function out($a) { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit; }
function fail($text, $fatal = true) { out(array('error' => $text, 'fatal' => $fatal)); }

function clean($s) {
    if (!is_string($s)) return '';
    $s = preg_replace('/[\x{0000}-\x{001f}\x{007f}\x{2028}\x{2029}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', ' ', $s);
    if ($s === null) return '';
    return preg_match('/^.{0,' . MAX_TEXT . '}/u', $s, $m) ? $m[0] : '';
}
function valid_nick($n) { return (bool)preg_match('/^[\p{L}\p{N}_\-][\p{L}\p{N}_\- ]{0,18}[\p{L}\p{N}_\-]$/uD', $n); }
function low($s) { return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s); }

// každá místnost i každý uživatel (soukromé) má vlastní zásobník, navzájem se nevytlačují
const KEEP = 200;
require __DIR__ . '/db.php';

function event(&$st, $room, $type, $data, $to = null) {
    $q = $to !== null ? 'u:' . $to : 'r:' . $room;
    $st['events'][$q][] = array('id' => ++$st['event'], 't' => $type) + $data;
    if (count($st['events'][$q]) > KEEP) $st['events'][$q] = array_slice($st['events'][$q], -KEEP);
}
function sys(&$st, $uid, $text) { event($st, null, 'sys', array('text' => $text), $uid); }
function room_sys(&$st, $room, $text) { event($st, $room, 'sys', array('text' => $text)); }
function find_user($st, $nick) {
    foreach ($st['users'] as $id => $u) if (low($u['nick']) === low($nick)) return $id;
    return null;
}
function members($st, $room) {
    $r = array();
    foreach ($st['users'] as $id => $u) if ($u['room'] === $room) $r[$id] = $u;
    return $r;
}
function drop_room_if_empty(&$st, $room) {
    if ($room !== HALL && !members($st, $room)) unset($st['rooms'][$room], $st['events']['r:' . $room]);
}
function enter(&$st, $uid, $name) {
    $key = low($name);
    if (!isset($st['rooms'][$key])) $st['rooms'][$key] = array('name' => $name, 'topic' => '');
    room_sys($st, $key, $st['users'][$uid]['nick'] . ' přišel(a) do místnosti.');
    $st['users'][$uid]['room'] = $key;
    sys($st, $uid, 'Vstoupil(a) jsi do místnosti ' . $st['rooms'][$key]['name'] . '.');
    if ($st['rooms'][$key]['topic'] !== '') sys($st, $uid, 'Téma: ' . $st['rooms'][$key]['topic']);
}
function leave(&$st, $uid, $reason) {
    $u = $st['users'][$uid];
    $st['users'][$uid]['room'] = '';
    $st['users'][$uid]['line'] = 0;
    room_sys($st, $u['room'], $u['nick'] . ' ' . $reason);
    drop_room_if_empty($st, $u['room']);
}
function remove_user(&$st, $uid, $reason) {
    flush_stats($st, $uid, $st['users'][$uid]['seen']);
    leave($st, $uid, $reason);
    unset($st['users'][$uid], $st['events']['u:' . $uid]);
}
function drop_draft(&$st, $uid) { $st['users'][$uid]['line'] = 0; $st['users'][$uid]['text'] = ''; }

$HELP = array(
    'stats' => '/stats [nick] – statistiky registrovaného', 'top' => '/top – žebříček hodin',
    'profil' => '/profil [vek N | pohlavi M/F | omne text | skryt/ukaz vek/pohlavi/zebricek]',
    'export' => '/export – uloží konverzaci z obrazovky (vse = i soukromé, ucet = moje údaje); jen registrovaní',
    'heslo' => '/heslo <staré> <nové> – změna hesla (aspoň 8 znaků)', 'zrusitucet' => '/zrusitucet <heslo> – smaže účet',
    'resetheslo' => '/resetheslo <nick> <nové> – nové heslo uživateli (moderátor)',
    'help' => '/help [příkaz], /? – nápověda', 'info' => '/info – pravidla a limity chatu', 'nick' => '/nick <jméno> – změna přezdívky',
    'me' => '/me <akce> – akce ve 3. osobě', 'msg' => '/msg <nick> <text> – soukromá zpráva (nick s mezerou dej do uvozovek)',
    'join' => '/join <#místnost> – vstup do místnosti nebo její založení', 'part' => '/part – návrat do Haly',
    'topic' => '/topic [text] – zobrazí nebo nastaví téma', 'who' => '/who, /names – kdo je v místnosti',
    'whois' => '/whois <nick> – detail uživatele', 'away' => '/away [důvod] – nepřítomnost (bez důvodu zruší)',
    'clear' => '/clear – smaže tvoji obrazovku', 'live' => '/live on|off – živé psaní zapnout/vypnout',
    'op' => '/op <heslo> – stát se moderátorem', 'kick' => '/kick <nick> [důvod] – vyhodit (moderátor)',
    'mute' => '/mute <nick> [minuty] – umlčet (moderátor)', 'ban' => '/ban <nick> – zákaz vstupu (moderátor)',
);

function split_nick($arg) {
    if (preg_match('/^"([^"]+)"\s*(.*)$/u', $arg, $m) || preg_match('/^(\S+)\s*(.*)$/u', $arg, $m)) return array($m[1], $m[2]);
    return array('', '');
}

// ---------- účty a statistiky ----------
function jc_mods($cfg) { return array_map('low', isset($cfg['moderators']) ? (array)$cfg['moderators'] : array()); }

// přičte nahraný čas a zprávy na účet
function flush_stats(&$st, $uid, $until) {
    global $cfg;
    $u = $st['users'][$uid];
    if (empty($u['acc'])) return;
    $add = max(0, min($until - $u['counted'], TIMEOUT + 60));
    try {
        jc_q($cfg, 'UPDATE {javachat} SET seconds = seconds + ?, messages = messages + ?, last_seen = NOW() WHERE id = ?', array($add, $u['msgs'], $u['acc']));
        $st['users'][$uid]['counted'] = $until;
        $st['users'][$uid]['msgs'] = 0;
    } catch (Exception $e) { error_log('JavaChat: ' . $e->getMessage()); }
}

// věk/pohlaví, které smí vidět ostatní
function public_info($a) {
    return array('age' => $a['hide_age'] || $a['age'] === null ? null : (int)$a['age'], 'sex' => $a['hide_sex'] ? '' : $a['sex']);
}

function describe(&$st, $uid, $a, $own, $cfg) {
    $t = (isset($cfg['top']) ? $cfg['top'] : array()) + array('hide_minor_info' => true);
    $p = public_info($a);
    if (!$own && $t['hide_minor_info'] && jc_minor($a)) $p = array('age' => null, 'sex' => '');
    $parts = array($a['nick'] . ' (registrovaný)');
    if ($p['age'] !== null) $parts[] = $p['age'] . ' let';
    if ($p['sex'] !== '') $parts[] = $p['sex'];
    $parts[] = floor($a['seconds'] / 3600) . ' h ' . floor($a['seconds'] % 3600 / 60) . ' min online';
    $parts[] = $a['messages'] . ' zpráv';
    $parts[] = $a['logins'] . ' přihlášení';
    $parts[] = 'od ' . date('j. n. Y', strtotime($a['created']));
    sys($st, $uid, implode(', ', $parts));
    if ($a['about'] !== '') sys($st, $uid, 'O mně: ' . $a['about']);
    if ($own) sys($st, $uid, 'Skryto: věk ' . ($a['hide_age'] ? 'ano' : 'ne') . ', pohlaví ' . ($a['hide_sex'] ? 'ano' : 'ne') . ', žebříček ' . ($a['hide_top'] ? 'ano' : 'ne'));
}

function account_command(&$st, $uid, $cmd, $arg, $cfg) {
    global $HELP;
    if (!jc_db_enabled($cfg)) return sys($st, $uid, 'Registrace není na tomto chatu zapnutá.');
    $u = $st['users'][$uid];

    if ($cmd === 'stats' && $arg !== '') {
        $a = jc_account($cfg, low($arg));
        return $a ? describe($st, $uid, $a, $a['id'] == $u['acc'], $cfg) : sys($st, $uid, 'Takový registrovaný uživatel není.');
    }
    if ($cmd === 'resetheslo') {
        if ($u['role'] !== 'moderator') return sys($st, $uid, 'Na tento příkaz nemáš oprávnění.');
        list($nick, $new) = split_nick($arg);
        if (strlen($new) < 8 || strlen($new) > 72) return sys($st, $uid, $HELP['resetheslo']);
        if (in_array(low($nick), jc_mods($cfg)) && low($nick) !== low($u['nick'])) return sys($st, $uid, 'Moderátorovi heslo změnit nelze.');
        $n = jc_q($cfg, 'UPDATE {javachat} SET password_hash = ? WHERE nick_key = ?', array(password_hash($new, PASSWORD_DEFAULT), low($nick)))->rowCount();
        return sys($st, $uid, $n ? 'Heslo změněno.' : 'Takový registrovaný uživatel není.');
    }
    if (empty($u['acc'])) return sys($st, $uid, 'Jen pro registrované. Registrace je na přihlašovací obrazovce.');
    flush_stats($st, $uid, time());
    $id = $u['acc'];
    $a = jc_account_id($cfg, $id);
    if (!$a) return sys($st, $uid, 'Účet neexistuje.');

    if ($cmd === 'stats') return describe($st, $uid, $a, true, $cfg);

    if ($cmd === 'export') {
        if ($arg === 'ucet') {
            unset($a['password_hash'], $a['nick_key'], $a['id']);
            return event($st, null, 'export', array('what' => 'ucet', 'data' => $a), $uid);
        }
        return event($st, null, 'export', array('what' => 'chat', 'private' => $arg === 'vse', 'room' => $st['rooms'][$u['room']]['name']), $uid);
    }
    if ($cmd === 'profil') {
        if ($arg === '') return describe($st, $uid, $a, true, $cfg);
        $p = preg_split('/\s+/u', $arg, 2);
        $key = low($p[0]); $val = isset($p[1]) ? trim($p[1]) : '';
        $hide = array('vek' => 'hide_age', 'věk' => 'hide_age', 'pohlavi' => 'hide_sex', 'pohlaví' => 'hide_sex', 'zebricek' => 'hide_top', 'žebříček' => 'hide_top');
        if (($key === 'skryt' || $key === 'ukaz') && isset($hide[low($val)])) {
            $col = $hide[low($val)];          // název sloupce jen z pevného seznamu výše
            jc_q($cfg, "UPDATE {javachat} SET $col = ? WHERE id = ?", array($key === 'skryt' ? 1 : 0, $id));
        } elseif (($key === 'vek' || $key === 'věk') && (int)$val >= 1 && (int)$val <= 120) {
            jc_q($cfg, 'UPDATE {javachat} SET age = ? WHERE id = ?', array((int)$val, $id));
        } elseif (($key === 'pohlavi' || $key === 'pohlaví') && in_array(strtoupper($val), array('M', 'F'))) {
            jc_q($cfg, 'UPDATE {javachat} SET sex = ? WHERE id = ?', array(strtoupper($val), $id));
        } elseif ($key === 'omne') {
            preg_match('/^.{0,200}/us', $val, $m);
            jc_q($cfg, 'UPDATE {javachat} SET about = ? WHERE id = ?', array($m[0], $id));
        } else return sys($st, $uid, $HELP['profil']);
        $a = jc_account_id($cfg, $id);
        $p = public_info($a);
        if ((!isset($cfg['top']['hide_minor_info']) || $cfg['top']['hide_minor_info']) && jc_minor($a)) $p = array('age' => null, 'sex' => '');
        $st['users'][$uid]['age'] = $p['age'];
        $st['users'][$uid]['sex'] = $p['sex'];
        return sys($st, $uid, 'Profil uložen.');
    }
    // heslo a zrušení účtu vyžadují stávající heslo
    $p = preg_split('/\s+/u', $arg);
    if ($p[0] === '' || !password_verify($p[0], $a['password_hash'])) return sys($st, $uid, $HELP[$cmd]);
    if ($cmd === 'heslo') {
        if (count($p) !== 2 || strlen($p[1]) < 8 || strlen($p[1]) > 72) return sys($st, $uid, $HELP['heslo']);
        jc_q($cfg, 'UPDATE {javachat} SET password_hash = ? WHERE id = ?', array(password_hash($p[1], PASSWORD_DEFAULT), $id));
        return sys($st, $uid, 'Heslo změněno.');
    }
    jc_q($cfg, 'DELETE FROM {javachat} WHERE id = ?', array($id));
    $st['users'][$uid]['acc'] = null;
    return sys($st, $uid, 'Účet i statistiky byly smazány.');
}

function command(&$st, $uid, $line, $cfg) {
    global $HELP;
    if (!preg_match('/^\/(\S*)\s*(.*)$/u', $line, $m)) return;
    $cmd = strtolower($m[1]); $arg = trim($m[2]);
    if ($cmd === '?') $cmd = 'help';
    if ($cmd === 'names') $cmd = 'who';
    $u = $st['users'][$uid]; $room = $u['room']; $muted = time() < $u['muted'];
    if (in_array($cmd, array('kick', 'mute', 'ban')) && $u['role'] !== 'moderator') return sys($st, $uid, 'Na tento příkaz nemáš oprávnění.');
    if ($muted && in_array($cmd, array('nick', 'me', 'topic', 'join', 'msg'))) return sys($st, $uid, 'Jsi umlčen(a).');

    if (in_array($cmd, array('me', 'msg', 'nick', 'join', 'part', 'topic', 'away', 'live', 'whois', 'stats', 'profil', 'export', 'heslo', 'zrusitucet', 'resetheslo'))) {
        $sent = array_values(array_filter($u['sent'], function ($t) { return time() - $t < 5; }));
        if (count($sent) >= 6) return sys($st, $uid, 'Moc rychle, chvíli počkej.');
        $sent[] = time();
        $st['users'][$uid]['sent'] = $sent;
    }

    switch ($cmd) {
        case 'stats': case 'profil': case 'export': case 'heslo': case 'zrusitucet': case 'resetheslo':
            try { return account_command($st, $uid, $cmd, $arg, $cfg); }
            catch (Exception $e) { error_log('JavaChat: ' . $e->getMessage()); return sys($st, $uid, 'Databáze není dostupná.'); }
        case 'top': return event($st, null, 'link', array('url' => 'top.php', 'text' => 'Otevřít žebříček'), $uid);
        case 'info':
            $lines = array(
                'Ostatní vidí, co píšeš, už během psaní (vypneš /live off).',
                'Zpráva má nejvýš ' . MAX_TEXT . ' znaků, nejvýš 6 zpráv za 5 sekund.',
                'Najednou tu může být ' . $cfg['max_users'] . ' lidí, místností nejvýš 30.',
                'Historie se nearchivuje, po obnovení stránky ji neuvidíš.',
                'Posledních 200 zpráv každé místnosti i soukromé zprávy zůstávají dočasně na serveru.',
                'Prázdné místnosti (kromě Haly) se mažou.',
                'Po ' . TIMEOUT . ' sekundách bez spojení tě chat odhlásí.',
                'Moderátor tě může umlčet, vyhodit nebo zablokovat tvou IP adresu.',
                'Ukládá se přezdívka, věk a pohlaví (pokud je vyplníš) a IP adresa.',
                'Registrovaným se navíc ukládá heslo (jen otisk), profil a statistiky; účet zrušíš /zrusitucet.',
            );
            if (!empty($cfg['info_extra'])) $lines = array_merge($lines, (array)$cfg['info_extra']);
            foreach ($lines as $t) sys($st, $uid, $t);
            return;
        case 'help':
            $k = strtolower(ltrim($arg, '/'));
            foreach (isset($HELP[$k]) ? array($HELP[$k]) : $HELP as $t) sys($st, $uid, $t);
            return;
        case 'nick':
            if (!empty($u['acc'])) return sys($st, $uid, 'Registrovaná přezdívka se nemění.');
            if (jc_db_enabled($cfg)) {
                try { if (jc_account($cfg, low($arg))) return sys($st, $uid, 'Tato přezdívka je registrovaná.'); }
                catch (Exception $e) { return sys($st, $uid, 'Databáze není dostupná.'); }
            }
            if (!valid_nick($arg)) return sys($st, $uid, 'Přezdívka: 2–20 znaků, písmena, čísla, mezera, - a _.');
            $o = find_user($st, $arg);
            if ($o !== null && $o !== $uid) return sys($st, $uid, 'Tuto přezdívku už někdo používá.');
            room_sys($st, $room, $u['nick'] . ' je nyní ' . $arg . '.');
            $st['users'][$uid]['nick'] = $arg;
            return;
        case 'me':
            if ($arg === '') return sys($st, $uid, $HELP['me']);
            return event($st, $room, 'me', array('nick' => $u['nick'], 'text' => $arg));
        case 'msg':
            list($nick, $text) = split_nick($arg);
            if ($nick === '' || $text === '') return sys($st, $uid, $HELP['msg']);
            $to = find_user($st, $nick);
            if ($to === null) return sys($st, $uid, 'Takový uživatel tu není.');
            event($st, null, 'pm', array('from' => $u['nick'], 'text' => $text), $to);
            event($st, null, 'pm', array('toNick' => $st['users'][$to]['nick'], 'text' => $text), $uid);
            if ($st['users'][$to]['away'] !== null) sys($st, $uid, $st['users'][$to]['nick'] . ' je pryč: ' . $st['users'][$to]['away']);
            return;
        case 'join':
            $name = preg_replace('/^#/', '', $arg);
            if (!valid_nick($name)) return sys($st, $uid, $HELP['join']);
            if (low($name) === $room) return sys($st, $uid, 'V této místnosti už jsi.');
            if (!isset($st['rooms'][low($name)]) && count($st['rooms']) >= 30) return sys($st, $uid, 'Místností je už příliš mnoho.');
            leave($st, $uid, 'odešel(la) z místnosti.');
            return enter($st, $uid, $name);
        case 'part':
            if ($room === HALL) return sys($st, $uid, 'Z Haly se odchází zavřením okna.');
            leave($st, $uid, 'odešel(la) z místnosti.');
            return enter($st, $uid, 'Hala');
        case 'topic':
            $t = $st['rooms'][$room]['topic'];
            if ($arg === '') return sys($st, $uid, $t !== '' ? 'Téma: ' . $t : 'Téma není nastaveno.');
            if ($room === HALL && $u['role'] !== 'moderator') return sys($st, $uid, 'Téma Haly mění jen moderátor.');
            $st['rooms'][$room]['topic'] = $arg;
            return room_sys($st, $room, $u['nick'] . ' nastavil(a) téma: ' . $arg);
        case 'who':
            $n = array();
            foreach (members($st, $room) as $x) $n[] = $x['nick'];
            return sys($st, $uid, 'V místnosti: ' . implode(', ', $n));
        case 'whois':
            $o = find_user($st, $arg);
            $acc = null;
            if (jc_db_enabled($cfg)) { try { $acc = jc_account($cfg, low($arg)); } catch (Exception $e) {} }
            if ($acc && ($o === null || $st['users'][$o]['acc'] == $acc['id'])) describe($st, $uid, $acc, $acc['id'] == $u['acc'], $cfg);
            if ($o === null) return $acc ? null : sys($st, $uid, 'Takový uživatel tu není.');
            $x = $st['users'][$o];
            return sys($st, $uid, $x['nick'] . ': ' . $x['role'] . ', připojen(a) ' . (int)((time() - $x['since']) / 60) . ' min, '
                . ($x['away'] === null ? 'online' : 'pryč: ' . $x['away']));
        case 'away':
            $away = $arg !== '' ? $arg : ($u['away'] === null ? 'nepřítomen' : null);
            $st['users'][$uid]['away'] = $away;
            return sys($st, $uid, $away === null ? 'Jsi zpět.' : 'Jsi pryč: ' . $away);
        case 'live':
            if ($arg !== 'on' && $arg !== 'off') return sys($st, $uid, $HELP['live']);
            drop_draft($st, $uid);
            $st['users'][$uid]['live'] = $arg === 'on';
            return sys($st, $uid, $arg === 'on' ? 'Živé psaní zapnuto.' : 'Živé psaní vypnuto, ostatní uvidí jen „píše…“.');
        case 'op':
            $fails = isset($st['opfail'][$u['ip']]) ? $st['opfail'][$u['ip']] : array();
            $fails = array_values(array_filter($fails, function ($t) { return time() - $t < 900; }));   // 15 minut
            if ($cfg['admin_password'] === '' || count($fails) >= 5) return sys($st, $uid, 'Nelze, zkus to později.');
            if (!hash_equals((string)$cfg['admin_password'], $arg)) {
                $fails[] = time();
                $st['opfail'][$u['ip']] = $fails;
                return sys($st, $uid, 'Špatné heslo.');
            }
            $st['users'][$uid]['role'] = 'moderator';
            return sys($st, $uid, 'Jsi moderátor.');
        case 'kick': case 'ban': case 'mute':
            list($nick, $rest) = split_nick($arg);
            $o = find_user($st, $nick);
            if ($o === null) return sys($st, $uid, 'Takový uživatel tu není.');
            $x = $st['users'][$o];
            if ($x['role'] === 'moderator') return sys($st, $uid, 'Moderátora nelze.');
            if ($cmd === 'mute') {
                $min = min(max((int)$rest ?: 5, 1), 1440);
                $st['users'][$o]['muted'] = time() + $min * 60;
                drop_draft($st, $o);
                return room_sys($st, $x['room'], $x['nick'] . ' je umlčen(a) na ' . $min . ' min.');
            }
            if ($cmd === 'ban') $st['bans'][$x['ip']] = true;
            $st['gone'][$o] = ($cmd === 'ban' ? 'Dostal(a) jsi zákaz vstupu.' : 'Byl(a) jsi vyhozen(a).') . ($rest !== '' ? ' Důvod: ' . $rest : '');
            $st['gone'] = array_slice($st['gone'], -50, null, true);
            return remove_user($st, $o, $cmd === 'ban' ? 'dostal(a) zákaz vstupu.' : 'byl(a) vyhozen(a).');
        default:
            return sys($st, $uid, 'Neznámý příkaz. Napiš /help.');
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); fail('Jen POST.'); }
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    $o = parse_url($_SERVER['HTTP_ORIGIN']);
    $host = (isset($o['host']) ? $o['host'] : '') . (isset($o['port']) ? ':' . $o['port'] : '');
    if (strcasecmp($host, $_SERVER['HTTP_HOST']) !== 0) { http_response_code(403); fail('Cizí původ.'); }
}
$raw = file_get_contents('php://input', false, null, 0, 16384);
$in = json_decode($raw, true);
if (!is_array($in) || !isset($in['a']) || !is_string($in['a'])) fail('Chybný požadavek.');
$cfg = jc_prepare(require __DIR__ . '/config.php');

// stav je v jednom souboru pod zámkem; hlavička <?php exit brání jeho stažení
$file = __DIR__ . '/data/state.php';
$fh = @fopen($file, 'c+');
if (!$fh || !flock($fh, LOCK_EX)) fail('Nelze zapisovat do složky data/ (nastav práva).');
$old = stream_get_contents($fh);
$st = json_decode((string)substr($old, strpos($old . "\n", "\n") + 1), true);
if (!is_array($st)) $st = array('event' => 0, 'line' => 0, 'users' => array(), 'rooms' => array(), 'bans' => array(), 'gone' => array(), 'events' => array());
if (isset($st['events'][0])) $st['events'] = array();   // starý formát ze starší verze
if (!isset($st['rooms'][HALL])) $st['rooms'][HALL] = array('name' => 'Hala', 'topic' => '');
$now = time();

function save($fh, $st, $old) {
    $new = "<?php exit; ?>\n" . json_encode($st, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    if ($new !== $old) { rewind($fh); ftruncate($fh, 0); fwrite($fh, $new); fflush($fh); }
    flock($fh, LOCK_UN);
}

foreach ($st['users'] as $id => $u) if ($now - $u['seen'] > TIMEOUT) remove_user($st, $id, 'odešel(la).');

$ip = $_SERVER['REMOTE_ADDR'];
$token = isset($in['token']) && is_string($in['token']) ? $in['token'] : '';
$uid = $token !== '' ? 'u' . substr(hash('sha256', $token), 0, 16) : '';

if ($in['a'] === 'hello') {
    $err = null;
    $nick = isset($in['nick']) && is_string($in['nick']) ? trim($in['nick']) : '';
    if (isset($st['bans'][$ip])) $err = 'Máš zákaz vstupu.';
    elseif (!valid_nick($nick)) $err = 'Přezdívka: 2–20 znaků, písmena, čísla, mezera, - a _.';
    elseif (find_user($st, $nick) !== null) $err = 'Tuto přezdívku už někdo používá.';
    elseif (count($st['users']) >= $cfg['max_users']) $err = 'Chat je plný.';
    $perIp = isset($cfg['max_per_ip']) ? $cfg['max_per_ip'] : 5;
    $same = 0;
    foreach ($st['users'] as $x) if ($x['ip'] === $ip) $same++;
    if ($err === null && $same >= $perIp) $err = 'Z tvé adresy už je připojeno příliš mnoho lidí.';
    // registrace a ověření hesla
    $acc = null;
    $pass = isset($in['pass']) && is_string($in['pass']) ? $in['pass'] : '';
    $register = !empty($in['register']);
    if ($err === null && !jc_db_enabled($cfg) && ($pass !== '' || $register)) $err = 'Registrace tu není zapnutá, nech heslo prázdné.';
    if ($err === null && jc_db_enabled($cfg)) {
        try {
            $recent = function ($list, $sec) use ($now) { return array_values(array_filter($list, function ($t) use ($now, $sec) { return $now - $t < $sec; })); };
            $fails = $recent(isset($st['pwfail'][$ip]) ? $st['pwfail'][$ip] : array(), 900);
            $regs = $recent(isset($st['regs'][$ip]) ? $st['regs'][$ip] : array(), 3600);
            $acc = jc_account($cfg, low($nick));
            if ($acc) {
                if (count($fails) >= 5) $err = 'Příliš mnoho pokusů, zkus to za 15 minut.';
                elseif ($pass === '') $err = 'Přezdívka je registrovaná, zadej heslo.';
                elseif (!password_verify($pass, $acc['password_hash'])) { $fails[] = $now; $st['pwfail'][$ip] = $fails; $err = 'Špatné heslo.'; }
            } elseif ($register) {
                if (strlen($pass) < 8 || strlen($pass) > 72) $err = 'Heslo musí mít 8 až 72 znaků.';
                elseif (count($regs) >= 3) $err = 'Z tvé adresy bylo registrací příliš mnoho, zkus to později.';
                else {
                    $a = isset($in['age']) ? (int)$in['age'] : 0;
                    jc_q($cfg, 'INSERT INTO {javachat} (nick, nick_key, password_hash, age, sex, created, last_seen) VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
                        array($nick, low($nick), password_hash($pass, PASSWORD_DEFAULT), $a >= 1 && $a <= 120 ? $a : null,
                              isset($in['sex']) && in_array($in['sex'], array('M', 'F'), true) ? $in['sex'] : ''));
                    $regs[] = $now; $st['regs'][$ip] = $regs;
                    $acc = jc_account($cfg, low($nick));
                }
            } elseif ($pass !== '') $err = 'Tato přezdívka není registrovaná. Zaškrtni registraci, nebo nech heslo prázdné.';
            if ($err === null && $acc) jc_q($cfg, 'UPDATE {javachat} SET logins = logins + 1, last_seen = NOW() WHERE id = ?', array($acc['id']));
        } catch (Exception $e) { error_log('JavaChat: ' . $e->getMessage()); $err = 'Databáze není dostupná.'; }
    }
    if ($err !== null) { save($fh, $st, $old); fail($err); }
    $token = bin2hex(random_bytes(16));
    $uid = 'u' . substr(hash('sha256', $token), 0, 16);
    $age = isset($in['age']) ? (int)$in['age'] : 0;
    $since = $st['event'];
    $st['users'][$uid] = array('nick' => $nick, 'age' => $age >= 1 && $age <= 120 ? $age : null,
        'sex' => isset($in['sex']) && in_array($in['sex'], array('M', 'F'), true) ? $in['sex'] : '',
        'ip' => $ip, 'room' => '', 'role' => 'guest', 'live' => true, 'away' => null, 'line' => 0, 'text' => '',
        'muted' => 0, 'acc' => null, 'counted' => $now, 'msgs' => 0, 'since' => $now, 'seen' => $now, 'seq' => 0, 'sent' => array());
    if ($acc) {
        $st['users'][$uid]['acc'] = (int)$acc['id'];
        $st['users'][$uid]['nick'] = $acc['nick'];
        $p = public_info($acc);
        $minorHide = !isset($cfg['top']['hide_minor_info']) || $cfg['top']['hide_minor_info'];
        if ($minorHide && jc_minor($acc)) $p = array('age' => null, 'sex' => '');
        $st['users'][$uid]['age'] = $p['age'];
        $st['users'][$uid]['sex'] = $p['sex'];
        if (in_array(low($acc['nick']), jc_mods($cfg))) $st['users'][$uid]['role'] = 'moderator';
    }
    enter($st, $uid, 'Hala');
    sys($st, $uid, 'Napiš /help pro příkazy a /info pro pravidla.');
    save($fh, $st, $old);
    out(array('token' => $token, 'since' => $since));
}

if (!isset($st['users'][$uid])) {
    $why = isset($st['gone'][$uid]) ? $st['gone'][$uid] : null;
    save($fh, $st, $old);
    out($why !== null ? array('error' => $why, 'fatal' => true) : array('expired' => true));
}
if ($in['a'] === 'bye') { remove_user($st, $uid, 'odešel(la).'); save($fh, $st, $old); out(array('ok' => true)); }

if ($now - $st['users'][$uid]['seen'] >= 5) $st['users'][$uid]['seen'] = $now;
if (!empty($st['users'][$uid]['acc']) && $now - $st['users'][$uid]['counted'] >= 60) flush_stats($st, $uid, $now);

// odeslané řádky a příkazy; seq brání zdvojení po výpadku
foreach (array_slice(isset($in['msgs']) && is_array($in['msgs']) ? $in['msgs'] : array(), 0, 5) as $m) {
    if (!isset($st['users'][$uid])) break;
    if (!is_array($m) || !isset($m['seq']) || $m['seq'] <= $st['users'][$uid]['seq']) continue;
    $st['users'][$uid]['seq'] = (int)$m['seq'];
    $text = trim(clean(isset($m['text']) ? $m['text'] : ''));
    $u = $st['users'][$uid];
    if ($text === '') { drop_draft($st, $uid); continue; }
    if ($text[0] === '/') { drop_draft($st, $uid); command($st, $uid, $text, $cfg); continue; }
    if ($now < $u['muted']) { drop_draft($st, $uid); sys($st, $uid, 'Jsi umlčen(a).'); continue; }
    $sent = array_values(array_filter($u['sent'], function ($t) use ($now) { return $now - $t < 5; }));
    if (count($sent) >= 6) { sys($st, $uid, 'Moc rychle, chvíli počkej.'); continue; }
    $sent[] = $now;
    $st['users'][$uid]['sent'] = $sent;
    $line = $u['line'] ?: ++$st['line'];
    drop_draft($st, $uid);
    $st['users'][$uid]['msgs']++;
    event($st, $u['room'], 'commit', array('line' => $line, 'nick' => $u['nick'], 'text' => $text));
}

// rozepsaný řádek (pokud ho požadavek nese)
if (isset($st['users'][$uid]) && array_key_exists('draft', $in) && $now >= $st['users'][$uid]['muted']) {
    $u = $st['users'][$uid];
    $text = $u['live'] ? clean($in['draft']) : '';
    $typing = !$u['live'] && !empty($in['typing']);
    if (strpos(ltrim($text), '/') === 0 || ($text === '' && !$typing)) drop_draft($st, $uid);
    else {
        if (!$u['line']) $st['users'][$uid]['line'] = ++$st['line'];
        $st['users'][$uid]['text'] = $u['live'] ? $text : null;
    }
}

if (!isset($st['users'][$uid])) { save($fh, $st, $old); out(array('expired' => true)); }
$me = $st['users'][$uid];
$since = isset($in['since']) ? (int)$in['since'] : $st['event'];
$events = array();
foreach (array('r:' . $me['room'], 'u:' . $uid) as $q) {
    if (!isset($st['events'][$q])) continue;
    foreach ($st['events'][$q] as $e) if ($e['id'] > $since) $events[] = $e;
}
usort($events, function ($a, $b) { return $a['id'] - $b['id']; });
$users = array(); $drafts = array(); $rooms = array(); $counts = array();
foreach ($st['users'] as $u) {
    $counts[$u['room']] = (isset($counts[$u['room']]) ? $counts[$u['room']] : 0) + 1;
    if ($u['room'] !== $me['room']) continue;
    $users[] = array('nick' => $u['nick'], 'age' => $u['age'], 'sex' => $u['sex'], 'role' => $u['role'], 'away' => $u['away'] !== null);
    if ($u['line']) $drafts[] = array('line' => $u['line'], 'nick' => $u['nick'], 'text' => $u['text']);
}
usort($drafts, function ($a, $b) { return $a['line'] - $b['line']; });
foreach ($st['rooms'] as $k => $r) $rooms[] = array('name' => $r['name'], 'count' => isset($counts[$k]) ? $counts[$k] : 0);
$res = array('since' => $st['event'], 'events' => $events, 'drafts' => $drafts, 'users' => $users, 'rooms' => $rooms,
    'room' => $st['rooms'][$me['room']]['name'], 'you' => $me['nick'], 'live' => $me['live'], 'seq' => $me['seq']);
save($fh, $st, $old);
out($res);
