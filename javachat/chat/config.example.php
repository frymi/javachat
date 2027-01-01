<?php
return array(
    'admin_password' => '',   // sem dej heslo moderátora, jinak je /op vypnuté
    'max_users'      => 20,   // ochrana hostingu
    'max_per_ip'     => 5,    // kolik lidí z jedné IP adresy

    // MySQL pro registrace a statistiky. S prázdným 'name' se údaje načtou z DB_* konstant
    // v config.php o složku výš (e-shop). Bezpečnější je sem vyplnit samostatnou databázi.
    'db' => array('host' => 'localhost', 'name' => '', 'user' => '', 'pass' => ''),
    // Leží-li config.php s DB_* jinde: 'db_file' => '/cesta/config.php',   ('' = nenačítat nic)

    'moderators' => array(),   // registrované přezdívky s právy moderátora, např. array('Robert')

    // veřejný žebříček top.php
    'top' => array(
        'enabled'         => true,
        'limit'           => 200,
        'show_age'        => true,
        'show_sex'        => true,
        'show_hours'      => true,
        'hide_minor_info' => true,   // u lidí pod 18 let neukazovat věk a pohlaví
    ),

    // vlastní řádky na konec /info, např. array('Provozovatel: ...', 'Kontakt: ...')
    'info_extra' => array(),
);
