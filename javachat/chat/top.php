<?php
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
$cfg = jc_prepare($cfg);
$t = (isset($cfg['top']) ? $cfg['top'] : array()) + array('enabled' => true, 'limit' => 200, 'show_age' => true, 'show_sex' => true, 'show_hours' => true, 'hide_minor_info' => true);
$rows = array(); $msg = '';
if (!$t['enabled'] || !jc_db_enabled($cfg)) $msg = 'Žebříček není zapnutý.';
else try {
    $rows = jc_q($cfg, 'SELECT nick, age, sex, hide_age, hide_sex, seconds FROM {javachat} WHERE hide_top = 0 AND seconds > 0 ORDER BY seconds DESC, id LIMIT ' . (int)$t['limit'])->fetchAll();
    if (!$rows) $msg = 'Zatím nikdo nemá nahraný čas.';
} catch (Exception $e) { $msg = 'Databáze není dostupná.'; }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>JavaChat – žebříček</title>
<style>
  body { background: #000; color: #888; font: 15px Georgia, serif; margin: 8px; }
  a { color: #4fd6c8; }
  table { border-collapse: collapse; }
  td { padding: 2px 8px; text-align: right; white-space: nowrap; }
  td.n { color: #ffc34d; text-align: left; }
  tr.gap td { padding-top: 22px; }
</style>
</head>
<body>
<p><a href="./">← zpět do chatu</a></p>
<?php if ($msg !== ''): ?><p><?= h($msg) ?></p><?php else: ?>
<table>
<?php foreach ($rows as $i => $r): $hideMinor = $t['hide_minor_info'] && jc_minor($r); ?>
<tr<?= $i && $i % 10 === 0 ? ' class="gap"' : '' ?>>
  <td><?= $i + 1 ?>.</td>
  <td class="n"><?= h($r['nick']) ?></td>
<?php if ($t['show_age']): ?>  <td><?= !$hideMinor && !$r['hide_age'] && $r['age'] !== null ? h($r['age']) . ' let' : '' ?></td>
<?php endif; if ($t['show_sex']): ?>  <td><?= !$hideMinor && !$r['hide_sex'] ? h($r['sex']) : '' ?></td>
<?php endif; if ($t['show_hours']): ?>  <td><?= (int)floor($r['seconds'] / 3600) ?> hodin</td>
<?php endif; ?></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
</body>
</html>
