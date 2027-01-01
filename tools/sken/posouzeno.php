<?php
declare(strict_types=1);

/*
 * Nálezy skenu kódu, které člověk nebo Claude posoudil a nejsou zranitelností. Sken je dál nehlásí.
 * Patří sem JEN posouzené plané poplachy, nikdy skutečný neopravený nález: repozitář je veřejný.
 *
 * rule = konec názvu pravidla, path = soubor, code = začátek řádku s nálezem (bez mezer na kraji), why = proč to není chyba.
 * Zápis se souborem platí pro jeden výskyt; když se řádek změní nebo přibude další, sken ho ohlásí znovu.
 * Zápis bez souboru (path = '') platí všude.
 */
return [
    ['rule' => 'github-actions-mutable-action-tag', 'path' => '', 'code' => 'uses: actions/', 'why' => 'Akce přímo od GitHubu; cizí akce jsou připnuté na přesný commit.'],
    ['rule' => 'github-actions-mutable-action-tag', 'path' => '', 'code' => '- uses: actions/', 'why' => 'Akce přímo od GitHubu; cizí akce jsou připnuté na přesný commit.'],
    ['rule' => 'unsafe-add-mask-workflow-command', 'path' => '.github/workflows/denni-ulohy.yml', 'code' => 'echo "::add-mask::', 'why' => 'Část hodnoty ze secrets, kterou GitHub skrývá i sám.'],
    ['rule' => 'unsafe-add-mask-workflow-command', 'path' => '.github/workflows/denni-ulohy.yml', 'code' => 'echo "::add-mask::', 'why' => 'Totéž v druhém kroku (kopie záloh).'],
    ['rule' => 'unsafe-add-mask-workflow-command', 'path' => '.github/workflows/diagnostika.yml', 'code' => 'echo "::add-mask::', 'why' => 'Část hodnoty ze secrets, kterou GitHub skrývá i sám.'],
    ['rule' => 'unsafe-add-mask-workflow-command', 'path' => '.github/workflows/zaloha.yml', 'code' => 'echo "::add-mask::', 'why' => 'Část hodnoty ze secrets, kterou GitHub skrývá i sám.'],
    ['rule' => 'unsafe-add-mask-workflow-command', 'path' => '.github/workflows/sken.yml', 'code' => 'echo "::add-mask::', 'why' => 'Část hodnoty ze secrets, kterou GitHub skrývá i sám.'],
    ['rule' => 'detected-bcrypt-hash', 'path' => 'app/ext/kompas_lib.php', 'code' => "? '\$2y\$12\$", 'why' => 'Zástupný otisk pro stejně dlouhou odpověď u neexistujícího účtu, ničí heslo.'],
    ['rule' => 'detected-bcrypt-hash', 'path' => 'app/ext/kompas_lib.php', 'code' => ": '\$2y\$10\$", 'why' => 'Zástupný otisk, ničí heslo.'],
    ['rule' => 'detected-bcrypt-hash', 'path' => 'app/platform_console.php', 'code' => 'if (!password_verify(', 'why' => 'Zástupný otisk, ničí heslo.'],
    ['rule' => 'detected-bcrypt-hash', 'path' => 'app/platform_lib.php', 'code' => 'password_verify($password, ', 'why' => 'Zástupný otisk, ničí heslo.'],
    ['rule' => 'detected-bcrypt-hash', 'path' => 'app/routes_public.php', 'code' => "\$hash = \$u['password_hash'] ??", 'why' => 'Zástupný otisk, ničí heslo.'],
    ['rule' => 'echoed-request', 'path' => 'app/ext/routes_banka.php', 'code' => 'echo fio_order_xml(', 'why' => 'Příkaz k úhradě v XML ke stažení, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/ext/routes_moda.php', 'code' => 'echo print_source_css(', 'why' => 'Styl (text/css); cestu ověřuje print_source_url().'],
    ['rule' => 'echoed-request', 'path' => 'app/ext/routes_vydaje.php', 'code' => 'echo vyd_csv(', 'why' => 'Tabulka CSV ke stažení, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/partner_portal.php', 'code' => 'echo json_encode(ai_run_partner(', 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/platform_site.php', 'code' => "echo json_encode(['ok' => slug_problem(", 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/platform_site.php', 'code' => 'echo json_encode($preview', 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/routes_chat.php', 'code' => "echo json_encode(['messages' =>", 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/routes_more.php', 'code' => 'echo json_encode($result', 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'echoed-request', 'path' => 'app/routes_more.php', 'code' => 'echo json_encode(ai_run_resident(', 'why' => 'Odpověď JSON, ne stránka.'],
    ['rule' => 'tainted-filename', 'path' => 'app/ext/routes_zmocneni.php', 'code' => "if (!preg_match('/^[a-f0-9]{32}", 'why' => 'Název souboru z databáze, povolený jen tvar 32 znaků a přípona.'],
    ['rule' => 'tainted-filename', 'path' => 'app/ext/routes_zmocneni.php', 'code' => "header('Content-Length: '", 'why' => 'Název souboru ověřený o pár řádků výš.'],
    ['rule' => 'tainted-filename', 'path' => 'app/ext/routes_zmocneni.php', 'code' => 'readfile($path)', 'why' => 'Název souboru ověřený o pár řádků výš.'],
    ['rule' => 'tainted-filename', 'path' => 'app/routes_presence.php', 'code' => "if (!preg_match('/^[a-f0-9]{32}", 'why' => 'Název souboru z databáze, povolený jen tvar 32 znaků a přípona.'],
    ['rule' => 'tainted-filename', 'path' => 'app/routes_presence.php', 'code' => "header('Content-Length: '", 'why' => 'Název souboru ověřený o pár řádků výš.'],
    ['rule' => 'tainted-filename', 'path' => 'app/routes_presence.php', 'code' => 'readfile($path)', 'why' => 'Název souboru ověřený o pár řádků výš.'],
    ['rule' => 'tainted-filename', 'path' => 'index.php', 'code' => "if (str_starts_with(\$p, '/assets/')", 'why' => 'Jen vestavěný server pro vývoj; cesta s „..“ neprojde.'],
    ['rule' => 'tainted-sql-string', 'path' => 'app/routes_admin.php', 'code' => "\$picked = \$userIds ? all('SELECT kind", 'why' => 'Do dotazu jdou jen celá čísla (intval).'],
    ['rule' => 'gcm-no-tag-length', 'path' => 'tools/napoveda/overit.js', 'code' => "const d = crypto.createDecipheriv(", 'why' => 'Vývojářská zkouška upozornění, na webu neběží; značka má vždy 16 bajtů.'],
];
