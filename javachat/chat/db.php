<?php
// Účty a statistiky v MySQL. Všechny dotazy s daty od uživatele jsou parametrizované.
// Není-li databáze vyplněná v chat/config.php, vezmou se DB_* konstanty z config.php webu (OpenCart).
function jc_prepare($cfg) {
    if (!empty($cfg['db']['name'])) return $cfg;
    $file = isset($cfg['db_file']) ? $cfg['db_file'] : __DIR__ . '/../config.php';
    if ($file === '' || !is_file($file)) return $cfg;
    ob_start();                        // cizí soubor nesmí nic vypsat do odpovědi chatu
    include_once $file;
    ob_end_clean();
    if (defined('DB_DATABASE') && defined('DB_HOSTNAME') && defined('DB_USERNAME') && defined('DB_PASSWORD')) {
        $cfg['db'] = array('host' => DB_HOSTNAME, 'name' => DB_DATABASE, 'user' => DB_USERNAME, 'pass' => DB_PASSWORD,
                           'prefix' => defined('DB_PREFIX') ? DB_PREFIX : 'oc_');
    }
    return $cfg;
}
function jc_db_enabled($cfg) { return !empty($cfg['db']['name']); }

// název tabulky: prefix e-shopu (DB_PREFIX), jinak oc_, a za ním javachat
function jc_sql($cfg, $sql) {
    $p = isset($cfg['db']['prefix']) ? $cfg['db']['prefix'] : 'oc_';
    return str_replace('{javachat}', preg_replace('/[^A-Za-z0-9_]/', '', $p) . 'javachat', $sql);
}
function jc_db($cfg) {
    static $pdo = null;
    if ($pdo) return $pdo;
    $d = $cfg['db'];
    $pdo = new PDO('mysql:host=' . $d['host'] . ';dbname=' . $d['name'] . ';charset=utf8mb4', $d['user'], $d['pass'],
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false));
    $mark = __DIR__ . '/data/db_ready';
    if (!is_file($mark)) {
        $pdo->exec(jc_sql($cfg, "CREATE TABLE IF NOT EXISTS {javachat} (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            nick VARCHAR(20) NOT NULL,
            nick_key VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            age TINYINT UNSIGNED NULL,
            sex CHAR(1) NOT NULL DEFAULT '',
            about VARCHAR(200) NOT NULL DEFAULT '',
            hide_age TINYINT NOT NULL DEFAULT 0,
            hide_sex TINYINT NOT NULL DEFAULT 0,
            hide_top TINYINT NOT NULL DEFAULT 0,
            seconds INT UNSIGNED NOT NULL DEFAULT 0,
            messages INT UNSIGNED NOT NULL DEFAULT 0,
            logins INT UNSIGNED NOT NULL DEFAULT 0,
            created DATETIME NOT NULL,
            last_seen DATETIME NOT NULL
        ) DEFAULT CHARSET=utf8mb4"));
        @touch($mark);
    }
    return $pdo;
}
function jc_q($cfg, $sql, $args = array()) {
    $s = jc_db($cfg)->prepare(jc_sql($cfg, $sql));
    $s->execute($args);
    return $s;
}
function jc_account($cfg, $key) { return jc_q($cfg, 'SELECT * FROM {javachat} WHERE nick_key = ?', array($key))->fetch() ?: null; }
function jc_account_id($cfg, $id) { return jc_q($cfg, 'SELECT * FROM {javachat} WHERE id = ?', array($id))->fetch() ?: null; }
function jc_minor($a) { return $a['age'] !== null && $a['age'] < 18; }
