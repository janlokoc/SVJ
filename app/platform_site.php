<?php
declare(strict_types=1);

// Veřejná část hlavní domény: úvodní stránka služby, ceník a samoobslužná registrace nového společenství.

$GLOBALS['LAYOUT'] = 'platform/site_layout';
if ((int) pq('SELECT COUNT(*) FROM super_admins')->fetchColumn() === 0) {
    redirect('/sprava');   // platforma ještě nemá hlavního správce
}
// Společný návrat z Bank iD: vlastník pokračuje na web svého domu (app/ext/bankid_lib.php).
if ($METHOD === 'GET' && $PATH === '/bankid/navrat') {
    header('Referrer-Policy: no-referrer');
    header('Cache-Control: no-store');
    header('Location: ' . (bankid_relay_url($_GET) ?? platform_url('/')), true, 302);
    exit;
}
// Návštěvnost bez cookies, IP adres a skriptu: počítá server při vykreslení (visit_page v site_layout.php, app/ext/navstevnost_lib.php).
$open = pset('signup_open') === '1';
$signup = $_SESSION['signup'] ?? [];
// Registrace ve dvou krocích (12/2026): krok Vzhled vypadl – web začne s barvou Les (v edici Zdarma
// jiné stejně nemá) a výbor si vzhled změní v Nastavení → Vzhled webu. Každý krok navíc část zájemců ztratí.
$steps = ['/registrace' => 'Společenství', '/registrace/spravce' => 'Účet správce'];
if ($PATH === '/registrace/vzhled') {
    redirect('/registrace/spravce');   // staré odkazy a záložky
}

// Registrační odkaz správcovské firmy (?partner=KÓD): web po založení spravuje firma, když s tím výbor souhlasí.
if ($METHOD === 'GET' && isset($_GET['partner']) && ($sp = partner_by_code((string) $_GET['partner']))) {
    $_SESSION['spartner'] = ['id' => (int) $sp['id'], 'name' => $sp['name']];
}
if ($METHOD === 'GET') {
    signup_app_note($PATH, $_GET);   // registrace z aplikace do telefonu: bez ceníku a edic
}
// Odkaz s doporučením (?ref=KÓD) si zapamatujeme do konce registrace.
if ($METHOD === 'GET' && isset($_GET['ref']) && ($refOwner = referral_owner((string) $_GET['ref']))) {
    if (($_SESSION['ref']['code'] ?? '') !== $refOwner['ref_code'] && !preg_match('~bot|crawl|spider|preview~i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        pq('UPDATE tenants SET ref_clicks = ref_clicks + 1 WHERE slug = ?', [$refOwner['slug']]);   // jednou za návštěvu
    }
    $_SESSION['ref'] = ['code' => $refOwner['ref_code'], 'name' => $refOwner['name']];
}
// Odkaz doporučitele (?od=KÓD, Obchod v konzoli): sleva na první roční platbu, zapamatuje se do konce registrace.
if ($METHOD === 'GET' && isset($_GET['od']) && ($promo = promoter_by_code((string) $_GET['od']))) {
    promoter_click($promo);
}
if ($PATH === '/' && $METHOD === 'GET') {
    demo_update_content();   // ukázka ze staršího obsahu (např. bez zpráv nebo anket) se založí znovu
    // Ukázkový web se založí sám při prvním zobrazení úvodní stránky (jde vypnout v Nastavení služby).
    if (!demo_tenant() && pset('demo_auto') === '1' && !tenant_row('demo')) {
        try {
            demo_create();
            pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', '', 'Založení ukázkového webu', 'demo · automaticky']);
        } catch (Throwable $e) {
            error_log('SVJ web, ukázkový web: ' . $e->getMessage());
        }
    }
    render('platform/landing', ['title' => '', 'open' => $open, 'demo' => demo_tenant()]);
    exit;
}
// Fotka provozovatele do sekce „Kdo za tím stojí“ na úvodní stránce (nahrává se v konzoli → Obchod).
if ($METHOD === 'GET' && $PATH === '/kdo-za-tim-stoji/foto') {
    $f = about_photo_file();
    if ($f === '') {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . (['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][pathinfo($f, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('Cache-Control: public, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}
// Ikona pro vyhledávače (Google ve výsledcích bere favicon na stálé adrese, PNG/ICO o straně násobku 48 px).
if ($METHOD === 'GET' && $PATH === '/favicon.ico') {
    favicon_send();
}
// Weby domů jako složky hlavní domény (spolecnyweb.cz/dum): metadata OAuth podle RFC 8414 a RFC 9728 se hledají
// v kořeni domény s cestou webu na konci (/.well-known/oauth-authorization-server/dum). Web domu je nabízí i u sebe.
if (preg_match('~^/\.well-known/oauth-(authorization-server|protected-resource)/([a-z0-9][a-z0-9-]{1,38})(/mcp)?$~', $PATH, $wk) && function_exists('oauth_metadata')) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        api_preflight();
    }
    $wkTenant = platform_paths() ? tenant_row($wk[2]) : null;
    if ($METHOD === 'GET' && $wkTenant && $wkTenant['active'] && $wkTenant['custom_domain'] === '') {
        $wkBase = rtrim(tenant_url($wkTenant, '/'), '/');
        api_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        echo json_encode($wk[1] === 'authorization-server' ? oauth_metadata($wkBase) : oauth_resource_metadata($wkBase), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
if ($METHOD === 'GET' && $PATH === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo platform_robots_txt();
    exit;
}
if ($METHOD === 'GET' && $PATH === '/llms.txt' && !is_staging()) {
    header('Content-Type: text/plain; charset=utf-8');
    echo platform_llms_txt();
    exit;
}
if ($METHOD === 'GET' && $PATH === '/' . indexnow_key() . '.txt') {   // ověření klíče IndexNow
    header('Content-Type: text/plain; charset=utf-8');
    echo indexnow_key();
    exit;
}
if ($METHOD === 'GET' && $PATH === '/sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    echo platform_sitemap_xml();
    exit;
}
if ($METHOD === 'GET' && $PATH === '/video' && promo_video_ready()) {
    render('platform/video', ['title' => 'Jak probíhá shromáždění – video', 'open' => pset('signup_open') === '1', 'demo' => demo_tenant()]);
    exit;
}
// Obyvatel, který není ve výboru (12/2026): připravená zpráva výboru s odkazem na ukázku (s názvem domu, je-li známé IČO).
// Krok 1 registrace: „Moje SVJ v rejstříku není“ a „Teď ne“ jen rozbalí část stránky – prohlížeč je ohlásí sem (CSRF hlídá index.php).
if ($PATH === '/registrace/krok1' && $METHOD === 'POST') {
    signup_step1_beacon(post('e'), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    http_response_code(204);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/registrace/pro-vybor') {
    if (($_GET['z'] ?? '') === 'k1' && !preg_match(VISIT_BOTS, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        signup_stat('k1:pro-vybor');   // odkaz „Pošlete mu odkaz na ukázku“ z kroku 1 registrace
    }
    $ico = (string) preg_replace('/\D/', '', (string) ($_GET['ico'] ?? ($_SESSION['signup']['ico'] ?? '')));
    $ico = ares_ico($ico) ?? '';
    $house = '';
    if ($ico !== '' && ares_rate_ok() && ($a = ares_by_ico($ico)) && $a['ok'] && $a['subject']['svj']) {
        $house = $a['subject']['site_name'];
    } else {
        $ico = '';
    }
    $demoT = demo_tenant();
    $demoUrl = $demoT ? rtrim(tenant_url($demoT, '/vstup'), '/') . ($ico !== '' ? '?dum=' . $ico : '') : platform_url('/');
    $subject = 'Web pro ' . ($house !== '' ? $house : 'náš dům');
    $text = "Dobrý den,\n\nposílám tip na službu, se kterou by náš dům mohl mít vlastní web: oznámení, dokumenty, hlášení závad, hlasování"
        . " a hlídání revizí a dalších povinností výboru na jednom místě. Základ je zdarma bez časového omezení.\n\n"
        . 'Ukázku' . ($house !== '' ? ' s názvem našeho domu' : '') . " si můžete prohlédnout bez registrace:\n" . $demoUrl
        . "\n\nWeb zakládá výbor zde: " . platform_url('/registrace' . ($ico !== '' ? '?ico=' . $ico : '')) . "\n\nDěkuji.";
    signup_stat('vybor:zprava');
    render('platform/for_committee', ['title' => 'Nejste ve výboru?', 'ico' => $ico, 'house' => $house, 'demoUrl' => $demoUrl,
        'subject' => $subject, 'text' => $text]);
    exit;
}
// Žádost správcovské firmy o partnerský účet (12/2026): uloží se a provozovatel ji schválí v konzoli → Partneři.
if ($PATH === '/pro-spravce/ucet') {
    $in = ['company' => '', 'ico' => '', 'contact' => '', 'email' => '', 'phone' => '', 'houses' => 0, 'note' => ''];
    $errors = [];
    if ($METHOD === 'POST') {
        foreach ($in as $k => $_) {
            $in[$k] = $k === 'houses' ? (int) post($k) : trim(post($k));
        }
        if (post('website') !== '') {   // past na roboty: tváříme se, že je hotovo
            $_SESSION['partner_req_done'] = $in['email'];
            redirect('/pro-spravce/ucet');
        }
        $errors = partner_request_add($in);
        if (!$errors) {
            signup_stat('partner:zadost');
            $_SESSION['partner_req_done'] = $in['email'];
            redirect('/pro-spravce/ucet');
        }
        http_response_code(422);
    }
    $done = $METHOD === 'GET' ? ($_SESSION['partner_req_done'] ?? '') : '';
    unset($_SESSION['partner_req_done']);
    render('platform/partner_request', ['title' => 'Žádost o partnerský účet', 'in' => $in, 'errors' => $errors, 'done' => $done, 'demo' => demo_tenant()]);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/pro-spravce') {
    render('platform/for_managers', ['title' => 'Pro správcovské firmy', 'demo' => demo_tenant()]);
    exit;
}
if ($METHOD === 'GET' && ($PATH === '/funkce' || $PATH === '/cenik')) {
    render($PATH === '/funkce' ? 'platform/features' : 'platform/pricing', ['title' => $PATH === '/funkce' ? 'Aplikace pro SVJ: co všechno umí' : 'Ceník webu a aplikace pro SVJ', 'open' => pset('signup_open') === '1', 'demo' => demo_tenant()]);
    exit;
}
// Dotaz webového serveru (např. Caddy, „on-demand TLS“): smí pro tuto doménu vystavit certifikát? Ano jen pro zprovozněné domény společenství.
if ($PATH === '/domena-povolena') {
    $d = domain_clean((string) ($_GET['domain'] ?? ''));
    $ok = $d !== '' && pq("SELECT 1 FROM tenants WHERE active = 1 AND custom_domain <> '' AND custom_domain = ?", [$d])->fetchColumn();
    http_response_code($ok ? 200 : 404);
    header('Content-Type: text/plain; charset=utf-8');
    echo $ok ? 'ok' : 'neznama domena';
    exit;
}
if ($METHOD === 'GET' && preg_match('~^/pripravujeme/([a-z0-9-]+)$~', $PATH, $fm) && isset(PLANNED_FEATURES[$fm[1]])) {
    feature_view($fm[1]);
    $notified = ($_SESSION['feature_notified'] ?? []);
    render('platform/feature', ['title' => PLANNED_FEATURES[$fm[1]][0], 'key' => $fm[1], 'notified' => in_array($fm[1], $notified, true)]);
    exit;
}
if ($PATH === '/pripravujeme/ocr') {
    redirect('/funkce');   // hledání ve skenech už je hotové, odkazy z vyhledávačů a e-mailů nekončí chybou
}
if ($PATH === '/zajem' && $METHOD === 'POST') {
    $feature = post('feature');
    if (!isset(PLANNED_FEATURES[$feature])) {
        redirect('/#pripravujeme');
    }
    if (post('website') === '' && filter_var(post('email'), FILTER_VALIDATE_EMAIL)) {
        interest_add($feature, '', post('email'));
        $_SESSION['feature_notified'][] = $feature;
    }
    redirect('/pripravujeme/' . $feature);
}
if ($PATH === '/napojeni' && $METHOD === 'POST') {
    $err = post('website') !== '' ? null : integration_request_add(post('program'), post('other'), post('what'), trim(post('email')));
    flash($err ?? 'Děkujeme, požadavek na napojení jsme zapsali. Podle počtu zájemců určujeme, na čem pracovat dřív.', $err ? 'error' : 'ok');
    $back = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
    redirect((in_array($back, ['/pro-spravce', '/funkce'], true) ? $back : '/pro-spravce') . '#napojeni');
}
if ($METHOD === 'GET' && $PATH === '/ochrana-udaju') {
    render('platform/text', ['title' => 'Ochrana osobních údajů', 'body' => dpaz_platform_privacy(PLATFORM_PRIVACY), 'valid' => PLATFORM_PRIVACY_FROM, 'also' => ['/zpracovani-udaju', 'Smlouva o zpracování osobních údajů (pro weby společenství)']]);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/zpracovatele') {
    render('platform/text', ['title' => 'Kdo pro nás zpracovává údaje', 'body' => zpracovatele_text(), 'also' => ['/zpracovani-udaju', 'Smlouva o zpracování osobních údajů']]);
    exit;
}
if ($METHOD === 'GET' && $PATH === '/smazani-udaju') {
    render('platform/text', ['title' => 'Jak smazat své údaje', 'body' => PLATFORM_DELETION, 'also' => ['/ochrana-udaju', 'Ochrana osobních údajů']]);
    exit;
}
if ($METHOD === 'GET' && ($PATH === '/podminky' || $PATH === '/zpracovani-udaju')) {
    $terms = $PATH === '/podminky';
    render('platform/text', ['title' => $terms ? 'Obchodní podmínky' : 'Smlouva o zpracování osobních údajů', 'body' => $terms ? pset('terms') : dpaz_contract(apns_privacy_dpa(pset('dpa'))),
        'valid' => $terms ? '' : dpaz_version(), 'also' => $terms ? ['/zpracovani-udaju', 'Smlouva o zpracování osobních údajů'] : ['/zpracovatele', 'Seznam zpracovatelů']]);
    exit;
}
// Formulářový token pro okno hlášení na stránkách bez relace (csrf_field_deferred): relace vznikne až tady, když návštěvník
// okno otevře. Odpověď se neukládá a cizí web ji nepřečte (bez CORS; cookie relace je SameSite=Lax).
if ($METHOD === 'GET' && $PATH === '/hlaseni/token') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode(['token' => csrf_token()]);
    exit;
}
if ($PATH === '/hlaseni') {
    $errors = $METHOD === 'POST' ? report_submit(report_who()) : [];
    if ($METHOD === 'POST') {
        report_ajax_reply($errors, 'Děkujeme, hlášení jsme přijali. Odpovíme Vám e-mailem.');
    }
    if ($METHOD === 'POST' && !$errors) {
        flash('Děkujeme, hlášení jsme přijali. Odpovíme Vám e-mailem.');
        redirect(report_back(post('z', '/')));
    }
    if ($errors) {
        http_response_code(422);
    }
    render('reports/page', ['title' => 'Chyba nebo nápad k webu', 'errors' => $errors, 'mine' => [], 'back' => report_back((string) ($_GET['z'] ?? post('z', '/')))]);
    exit;
}
if ($PATH === '/registrace/adresa' && $METHOD === 'GET') {
    $slug = slug_input((string) ($_GET['adresa'] ?? ''));
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok' => slug_problem($slug) === null, 'message' => signup_slug_problem($slug) ?? 'Adresa ' . tenant_address($slug) . ' je volná.'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($PATH === '/registrace/ares' && $METHOD === 'GET') {
    // Veřejné, proto s omezením: nejvýš 30 dotazů za hodinu z jedné adresy (ares_rate_ok).
    // ?z=k1 = hledání z kroku 1 registrace: počítá se jen součet a výsledek (signup_step1_ares), dotaz se neukládá (návrh #57).
    $fromStep1 = ($_GET['z'] ?? '') === 'k1' && !preg_match(VISIT_BOTS, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!ares_rate_ok()) {
        $res = ['ok' => false, 'reason' => 'limit', 'error' => 'Hledali jste v ARES už mnohokrát. Údaje prosím vyplňte ručně, nebo to zkuste za hodinu.'];
    } else {
        $aresQ = mb_substr((string) ($_GET['q'] ?? ''), 0, 120);
        $res = !empty($_GET['firma']) ? ares_lookup($aresQ, true) : ares_lookup_signup($aresQ, is_string($_GET['druh'] ?? null) ? $_GET['druh'] : '');
    }
    if ($fromStep1) {
        signup_step1_ares($res);
    }
    ares_lookup_json('', false, $res);
    exit;
}
// Náhled webu domu na úvodní stránce (12/2026): název, sídlo a výbor z ARES podle IČO. Nic se nezakládá ani neukládá;
// veřejné, proto se stejným omezením jako hledání v ARES. Počítá se jen počet náhledů (signup_stat), bez IČO.
if ($PATH === '/registrace/nahled' && $METHOD === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    if (!ares_rate_ok()) {
        echo json_encode(['ok' => false, 'error' => 'Hledali jste v ARES už mnohokrát. Zkuste to prosím za hodinu.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $preview = landing_preview(mb_substr((string) ($_GET['ico'] ?? ''), 0, 20));
    if (($_GET['z'] ?? '') === 'k1') {   // náhled v kroku 1 registrace: vlastní počítadlo a pokračování poznáme podle z=k1
        signup_step1_preview($preview, isset($_GET['primo']), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (!empty($preview['go'])) {
            $preview['go'] .= '&z=k1';
        }
    } elseif (!empty($preview['ok'])) {
        signup_stat('nahled');
    }
    echo json_encode($preview, JSON_UNESCAPED_UNICODE);
    exit;
}
// Registrace: „Ozveme se“ (kontakt do Obchodu) a anonymní „Co Vás zastavilo?“ (app/ext/odchody_lib.php). CSRF hlídá index.php.
if ($PATH === '/registrace/kontakt' && $METHOD === 'POST') {
    if (post('website') !== '') {
        flash('Děkujeme, ozveme se.');   // skryté pole vyplnil robot: nic neukládat
        redirect('/registrace');
    }
    $err = signup_lead_save(post('lead_name'), post('lead_contact'), post('lead_house'), post('lead_note'));
    if ($err !== '') {
        flash($err, 'error');
        $_SESSION['lead_form'] = ['name' => mb_substr(post('lead_name'), 0, 80), 'contact' => mb_substr(post('lead_contact'), 0, 120), 'house' => mb_substr(post('lead_house'), 0, 120), 'note' => mb_substr(post('lead_note'), 0, 500)];
        redirect('/registrace#ozveme-se');
    }
    unset($_SESSION['lead_form']);
    flash('Děkujeme, ozveme se Vám obvykle do jednoho pracovního dne.');
    redirect('/registrace');
}
if ($PATH === '/registrace/proc' && $METHOD === 'POST') {
    if (post('website') === '' && empty($_SESSION['stop_told'])) {
        if (signup_feedback_save(post('proc'), post('proc_text'))) {
            $_SESSION['stop_told'] = 1;   // jeden názor za návštěvu
        }
    }
    if (post('proc') === 'vybor') {   // „Musím se domluvit s výborem“: rovnou připravená zpráva pro výbor
        redirect('/registrace/pro-vybor');
    }
    flash('Děkujeme, pomůže nám to web zlepšit.');
    redirect('/registrace');
}
// „Poslat znovu“ na stránce Web je založen: jen relace, která web založila; CSRF hlídá index.php, počet pokusů signup_done_resend().
if ($PATH === '/registrace/hotovo/znovu' && $METHOD === 'POST') {
    [$msg, $type] = signup_done_resend();
    flash($msg, $type);
    redirect('/registrace/hotovo');
}
// Po žádosti „Připravte nám web“: co se stane a kdy (údaje jen z této relace).
if ($PATH === '/registrace/pripravujeme') {
    $done = $_SESSION['prep_done'] ?? null;
    if (!$done) {
        redirect('/registrace');
    }
    render('platform/signup_prep', ['title' => 'Připravujeme Váš web', 'done' => $done]);
    exit;
}
if ($PATH === '/registrace/hotovo') {
    // Obnovení stránky nebo návrat tlačítkem Zpět: stejné údaje s odkazem na přihlášení; bez údajů na stránku Přihlášení (dřív 404).
    $done = signup_done_page();
    if (!$done) {
        redirect('/prihlaseni');
    }
    if ($done['auto']) {
        $GLOBALS['HEAD_EXTRA'] = '<meta http-equiv="refresh" content="4;url=' . e($done['go']) . '">';   // čas přečíst si výzvu k potvrzení e-mailu
    }
    render('platform/signup_done', ['title' => 'Web je založen', 'done' => $done]);
    exit;
}
// Přihlášení: účty jsou na webech domů. Stránka to vysvětlí a na e-mail pošle seznam webů, kde má účet (login_sites_request).
// Formulář nahoře přihlásí e-mailem a heslem (site_login_check) a předá přihlášení na web domu; pod ním zůstává vysvětlení.
if ($PATH === '/prihlaseni' && $METHOD === 'POST' && isset($_POST['password'])) {
    $r = site_login_check(post('email'), (string) $_POST['password']);
    if (isset($r['sites']) && count($r['sites']) === 1) {
        unset($_SESSION['site_pick']);
        redirect_external(site_login_handoff($r['sites'][0]['t'], $r['sites'][0]['uid']), 'Pokračovat na web domu');
    }
    if (isset($r['sites'])) {
        // Heslo sedí ve více domech: výběr (jen weby, kde heslo sedí, platí 5 minut v této relaci).
        session_regenerate_id(true);
        $_SESSION['site_pick'] = ['at' => time(), 'sites' => array_map(fn($x) => [(string) $x['t']['slug'], $x['uid']], $r['sites'])];
        redirect('/prihlaseni/vyber');
    }
    http_response_code(422);
    render('platform/login_sites', ['title' => 'Přihlášení', 'errors' => [], 'loginError' => $r['error'], 'email' => post('email'), 'open' => $open]);
    exit;
}
if ($PATH === '/prihlaseni/vyber') {
    $pick = $_SESSION['site_pick'] ?? null;
    if (!is_array($pick) || time() - (int) $pick['at'] > SITE_LOGIN_PICK_TTL) {
        unset($_SESSION['site_pick']);
        redirect('/prihlaseni');
    }
    if ($METHOD === 'POST') {
        foreach ($pick['sites'] as [$slug, $uid]) {
            if ($slug === post('web') && ($t = tenant_row($slug))) {
                unset($_SESSION['site_pick']);
                redirect_external(site_login_handoff($t, (int) $uid), 'Pokračovat na web domu');
            }
        }
        redirect('/prihlaseni/vyber');
    }
    $sites = array_values(array_filter(array_map(fn($x) => tenant_row($x[0]), $pick['sites'])));
    render('platform/login_pick', ['title' => 'Vyberte web domu', 'sites' => $sites]);
    exit;
}
if ($PATH === '/prihlaseni') {
    $errors = [];
    if ($METHOD === 'POST') {
        $err = post('website') !== '' ? null : login_sites_request(post('email'));   // pole skryté před lidmi vyplní jen robot
        if ($err === null) {
            flash(LOGIN_SITES_DONE);
            redirect('/prihlaseni');
        }
        $errors[] = $err;
        http_response_code(422);
    }
    render('platform/login_sites', ['title' => 'Přihlášení', 'errors' => $errors, 'email' => $METHOD === 'POST' ? post('email') : '', 'open' => $open]);
    exit;
}
if (isset($steps[$PATH])) {
    if (!$open) {
        render('platform/message', ['title' => 'Registrace je pozastavena', 'message' => 'Nová společenství teď zakládáme jen po domluvě.' . (pset('contact_email') !== '' ? ' Napište nám na ' . pset('contact_email') . '.' : '')]);
        exit;
    }
    // Od 12/2026 (rozhodnutí provozovatele) vzniká každý web v edici Zdarma; placené edice a jejich funkce si výbor vyzkouší
    // až v administraci (Předplatné, „vyzkoušet“ u funkce). Starý odkaz ?edice=… se jen ignoruje.
    unset($_SESSION['signup_edition']);
    // Úzká nabídka (12/2026): ?nabidka=spotreba ze stránky o měsíční informaci. Počítá se proklik a dokončená žádost,
    // aby bylo vidět, kolik lidí nabídka přivede až k založení webu. Web vznikne v edici Zdarma jako každý jiný.
    if (isset($_GET['nabidka']) && isset(SIGNUP_OFFERS[$_GET['nabidka']]) && ($_SESSION['signup_offer'] ?? '') !== $_GET['nabidka']) {
        $_SESSION['signup_offer'] = (string) $_GET['nabidka'];
        signup_stat('nabidka:' . $_GET['nabidka'] . ':klik');
    }
    $signupEdition = (string) ($_SESSION['signup_edition'] ?? '');
    $signupOffer = (string) ($_SESSION['signup_offer'] ?? '');
    $errors = [];
    $step = array_search($PATH, array_keys($steps), true) + 1;
    // Z náhledu na úvodní stránce (?ico=…): dům už je vybraný, registrace pokračuje rovnou účtem správce.
    if ($METHOD === 'GET' && $step === 1 && isset($_GET['ico']) && is_string($_GET['ico']) && ares_ico((string) preg_replace('/\s+/', '', $_GET['ico'])) !== null && ares_rate_ok()
        && ($fromPreview = landing_preview_signup(mb_substr($_GET['ico'], 0, 20)))) {
        $_SESSION['signup'] = $fromPreview;
        signup_stat(($_GET['z'] ?? '') === 'k1' ? 'k1:vyber' : 'nahled:registrace');
        redirect('/registrace/spravce');
    }
    // Na další krok se nejde dostat bez dokončení předchozího.
    if ($step === 2 && empty($signup['slug'])) {
        redirect('/registrace');
    }
    if ($METHOD === 'POST' && $step === 1) {
        // Krok 1 je jen o domě (ARES); adresu webu navrhne krok 2, kde ji jde ještě změnit.
        $name = mb_substr(post('name'), 0, 120);
        $signupObor = isset(OBORY[post('obor')]) ? post('obor') : '';
        if (mb_strlen($name) < 3) {
            $errors[] = $signupObor === '' ? 'Vyplňte název společenství.' : 'Vyplňte název.';
            signup_stat('chyba:nazev');
        }
        $ico = preg_replace('/\s+/', '', post('ico'));
        if ($ico !== '' && ares_ico($ico) === null) {
            $errors[] = 'IČO není platné – zkontrolujte ho, nebo pole nechte prázdné.';
            signup_stat('chyba:ico');
        } elseif ($ico !== '' && ($dup = tenant_with_ico((string) ares_ico($ico)))) {
            // Bezpečnost 11/2026: jedno SVJ = jeden web; brání i podvodnému webu s cizím IČO.
            $errors[] = 'Pro toto IČO už web společenství existuje (' . tenant_address($dup) . '). Pokud jde o Vaše ' . ($signupObor === '' ? 'SVJ' : 'společenství nebo spolek') . ', požádejte výbor o přístup' . (pset('contact_email') !== '' ? ', nebo nám napište na ' . pset('contact_email') : '') . '.';
            signup_stat('chyba:ico-existuje');
            platform_log('Registrace: IČO už má web', $ico . ' · ' . $dup . ' · ' . client_ip());
        }
        // IČO vyplněné ručně: druh podle rejstříku má přednost před volbou v seznamu (spolek a zahrádkáře rejstřík nerozliší, tam platí volba).
        $aresObor = '';
        if (!$errors && $ico !== '' && ares_rate_ok() && ($a = ares_by_ico($ico)) && $a['ok'] && ($a['subject']['svj'] || $a['subject']['obor'] !== '')) {
            $aresObor = $a['subject']['obor'];
            $signupObor = $aresObor !== '' && in_array($signupObor, obor_choices($aresObor), true) ? $signupObor : $aresObor;
        }
        // Celý úřední název z ARES platí, jen pokud název nezměnil člověk ručně na úplně jiný.
        $full = mb_substr(post('full'), 0, 200);
        $keepSlug = ($signup['name'] ?? '') === $name && !empty($signup['slug']) && slug_problem($signup['slug']) === null;
        $signup = ['name' => $name, 'slug' => $keepSlug ? $signup['slug'] : ($name !== '' ? prep_free_slug($name) : ''), 'address' => mb_substr(post('address'), 0, 200), 'ico' => $ico !== '' ? (string) ares_ico($ico) : '',
            'full' => $full !== '' && $ico !== '' ? $full : '', 'look' => $signup['look'] ?? 'les', 'obor' => $signupObor, 'obor_ares' => $aresObor];
        if (!$errors) {
            $_SESSION['signup'] = $signup;
            redirect('/registrace/spravce');
        }
    } elseif ($METHOD === 'POST' && $step === 2) {
        $pass = (string) ($_POST['password'] ?? '');
        $email = post('email');
        $person = mb_substr(post('person'), 0, 120);
        // Od 12/2026 je hlavní cestou „Založit web hned“ (i odeslání Enterem); „Raději ho připravte za mě“ (mode=priprava) jen s IČO.
        $kind = isset(OBORY[$signup['obor'] ?? '']) ? (string) $signup['obor'] : '';
        if ($kind !== '' && in_array(post('obor'), obor_choices($kind), true)) {   // spolek × zahrádkáři: rozhodne zakladatel
            $kind = $_SESSION['signup']['obor'] = $signup['obor'] = post('obor');
        }
        $prep = post('mode') === 'priprava' && ($signup['ico'] ?? '') !== '';
        $prep = $prep && $kind === '';   // příprava umí jen SVJ (katastr)
        $phone = mb_substr(post('phone'), 0, 30);
        // Převod starého webu za Vás je od 12/2026 jen v zaplacených edicích (migration_allowed); registrace vzniká ve Zdarma.
        $oldWeb = '';
        $slugIn = slug_input(post('slug')) !== '' ? slug_input(post('slug')) : $signup['slug'];
        if (post('website') !== '') {
            $errors[] = 'Registraci se nepodařilo dokončit.';   // pole skryté před lidmi vyplnil robot
            signup_stat('chyba:robot');
        } elseif ($limit = signup_limit_problem()) {
            // Nejvýš tři weby z jedné adresy a celkový denní strop (app/ext/registrace_limit_lib.php).
            $errors[] = $limit[1];
            signup_stat($limit[0]);
        }
        if (mb_strlen($person) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Vyplňte jméno a platný e-mail.';
            signup_stat('chyba:jmeno-email');
        }
        if ($prep && ($signup['ico'] ?? '') === '') {
            $errors[] = 'Abychom web mohli připravit (výbor z rejstříku, jednotky z katastru), potřebujeme IČO společenství. Doplňte ho v prvním kroku, nebo založte web hned sami.';
            signup_stat('chyba:ico');
        }
        if (!$prep && ($problem = password_problem($pass, $email, $person))) {
            $errors[] = $problem;
            signup_stat('chyba:heslo');
        }
        if ($slugIn !== $signup['slug'] && ($problem = signup_slug_problem($slugIn))) {
            $errors[] = $problem;
            signup_stat('chyba:adresa-webu');
        } else {
            $signup['slug'] = $slugIn;
            $_SESSION['signup']['slug'] = $slugIn;
        }
        if (!isset($_POST['agree'])) {
            $errors[] = 'Pro založení webu je potřeba souhlasit s podmínkami služby.';
            signup_stat('chyba:podminky');
        }
        if (!$errors && ($problem = slug_problem($signup['slug']))) {
            $errors[] = $problem . ' Zvolte prosím jinou adresu webu.';
            signup_stat('chyba:adresa-webu');
        }
        if (!$errors && $prep) {
            $slug = prep_request($signup + ['officers' => signup_officers()], ['person' => $person, 'email' => $email, 'phone' => $phone, 'old_web' => $oldWeb], $signupEdition);
            signup_extras($slug, $signup['name'], $email);
            unset($_SESSION['signup_edition']);
            if ($signupOffer !== '') {
                signup_stat('nabidka:' . $signupOffer . ':web');
                unset($_SESSION['signup_offer']);
            }
            signup_record();
            platform_log('Registrace: připravíme web za Vás', $slug . ' · ' . $signup['name'] . ' · ' . $email . ($signupOffer !== '' ? ' · nabídka ' . $signupOffer : ''));
            $pr = pq('SELECT due_on FROM site_preps WHERE slug = ?', [$slug])->fetch();
            $t = tenant_row($slug);
            platform_mail($email, 'Připravujeme web ' . $signup['name'], "Dobrý den,\n\nděkujeme, web společenství " . $signup['name'] . ' pro Vás připravíme na adrese ' . rtrim(tenant_url($t), '/') . ".\n\n"
                . 'Nejpozději ' . cz_date($pr['due_on']) . ' Vám pošleme odkaz, kterým si nastavíte heslo a web převezmete. Připravíme výbor podle veřejného rejstříku, jednotky s vlastníky a podíly z katastru, '
                . ($oldWeb !== '' ? 'dokumenty z Vašeho dosavadního webu (' . $oldWeb . '), ' : '') . "havarijní čísla a úvodní aktualitu.\n\n"
                . 'Do té doby web návštěvníci neuvidí.' . (pset('contact_email') !== '' ? ' Kdybyste chtěli cokoli doplnit, odpovězte na tento e-mail nebo napište na ' . pset('contact_email') . '.' : ''));
            if (pset('contact_email') !== '') {
                platform_mail(pset('contact_email'), 'Připravit web: ' . $signup['name'], 'Nová žádost o přípravu webu ' . $signup['name'] . ' (' . $email . ").\nTermín pro výbor: " . cz_date($pr['due_on'])
                    . ($oldWeb !== '' ? "\nDosavadní web: " . $oldWeb : '') . "\n\nKontrolní seznam: " . platform_url('/sprava/priprava'));
            }
            unset($_SESSION['signup']);
            $_SESSION['prep_done'] = ['name' => $signup['name'], 'site' => rtrim(tenant_url($t), '/'), 'email' => $email, 'due' => $pr['due_on'], 'old_web' => $oldWeb];
            redirect('/registrace/pripravujeme');
        }
        if (!$errors) {
            $slug = $signup['slug'];
            $title = trim(preg_replace('/^(SVJ|Společenství vlastníků( jednotek)?)\s+/iu', '', $signup['name'])) ?: $signup['name'];
            tenant_create(['slug' => $slug, 'name' => $signup['name'], 'title' => $title, 'full' => $signup['full'] ?? '', 'address' => $signup['address'], 'look' => isset(LOOKS[$signup['look'] ?? '']) ? $signup['look'] : 'les',
                'billing' => 1, 'terms_at' => date('Y-m-d H:i:s'), 'trial_ends' => '', 'owner_name' => $person, 'owner_email' => $email, 'note' => 'registrace z webu']
                + ($kind !== '' ? ['obor' => $kind, 'entrances' => '', 'tagline' => mb_strtoupper(mb_substr(OBORY[$kind]['one'], 0, 1)) . mb_substr(OBORY[$kind]['one'], 1)] : []));
            if ($kind !== '') {   // slevy z předplatného a správcovské firmy jsou jen pro SVJ
                unset($_SESSION['promo'], $_SESSION['ref'], $_SESSION['spartner']);
            }
            signup_extras($slug, $signup['name'], $email);
            // Zvolená edice (Standard nebo Premium) běží rovnou na zkoušku.
            if ($signupEdition !== '' && $kind === '') {
                edition_trial_start(tenant_row($slug), $signupEdition);
                unset($_SESSION['signup_edition']);
            }
            $pdo = tenant_pdo($slug);
            // Zakládající, který je zapsaný ve výboru, dostane i funkci (porovnává se jméno bez titulů).
            $norm = 'ares_name_key';
            $position = '';
            foreach ($kind === '' ? signup_officers() : [] as $o) {   // funkce na webu jsou jen pro SVJ
                if ($norm($o['name']) === $norm($person)) {
                    $position = $o['position'];
                }
            }
            $pdo->prepare("INSERT INTO users (name, email, role, kind, position, password_hash) VALUES (?,?,'admin','owner',?,?)")->execute([$person, $email, $position, password_hash($pass, PASSWORD_DEFAULT)]);
            tenant_set($slug, 'webmaster_email', $email);
            tenant_set($slug, 'ico', $signup['ico'] ?? '');
            if (pset('mail_from') !== '') {
                tenant_set($slug, 'mail_from', pset('mail_from'));   // e-maily webu fungují hned; výbor si odesílatele může změnit
            }
            // Jednorázový odkaz, kterým se nový správce rovnou přihlásí na svém webu (platí 10 minut).
            $token = bin2hex(random_bytes(32));
            tenant_set($slug, 'signup_login', hash('sha256', $token) . '|' . (time() + 600));
            $vtoken = signup_verify_token($slug, $email);
            signup_record();
            if ($signupOffer !== '') {
                signup_stat('nabidka:' . $signupOffer . ':web');
                unset($_SESSION['signup_offer']);
            }
            platform_log($kind === '' ? 'Registrace společenství' : 'Registrace: ' . OBORY[$kind]['one'], $slug . ' · ' . $signup['name'] . ' · ' . $email . ($signupOffer !== '' ? ' · nabídka ' . $signupOffer : ''));
            $t = tenant_row($slug);
            platform_mail($email, 'Potvrďte e-mail – web ' . $signup['name'], "Dobrý den,\n\nweb " . ($kind === '' ? 'společenství ' : '') . $signup['name'] . " je založen na adrese " . rtrim(tenant_url($t), '/') . ".\n\n"
                . "Potvrďte prosím svůj e-mail na této adrese – dokud ho nepotvrdíte, web vidíte jen Vy, návštěvníci uvidí jen „Web se připravuje“:\n" . tenant_url($t, '/overit-email/' . $vtoken) . "\n\n"
                . "Přihlásíte se e-mailem $email a heslem, které jste si zvolili při registraci.\n\n" . ($kind !== '' ? 'Web je zdarma a nic se samo neobjedná. Začněte seznamem členů, provede Vás stránka Přehled.' : ($signupEdition !== ''
                    ? 'Web má edici ' . EDITIONS[$signupEdition] . ' na ' . PLAN_TRIAL_DAYS . ' dní na zkoušku zdarma (do ' . cz_date(date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day'))) . '). Potom se sám vrátí do edice Zdarma, pokud edici v administraci v části Předplatné neobjednáte – nic se neplatí ani neprodlužuje automaticky.'
                    : 'Web běží v edici Zdarma bez časového omezení. Vyšší edici si můžete na ' . PLAN_TRIAL_DAYS . ' dní vyzkoušet v administraci v části Předplatné.')));
            unset($_SESSION['signup']);
            // Na web společenství (jiná adresa) se z formuláře nedá přesměrovat přímo – pravidla stránky to prohlížeči zakazují. Přechod obstará mezistránka.
            $_SESSION['signup_done'] = ['name' => $signup['name'], 'site' => rtrim(tenant_url($t), '/'), 'go' => tenant_url($t, '/vitejte/' . $token), 'email' => $email, 'slug' => $slug,
                'edition' => $signupEdition, 'trial_ends' => (string) (tenant_row($slug)['trial_ends'] ?? '')];
            redirect('/registrace/hotovo');
        }
        $signup += ['person' => $person, 'email' => $email, 'phone' => $phone, 'old_web' => post('old_web'), 'mode' => $prep ? 'priprava' : 'sam'];
    }
    if ($errors) {
        http_response_code(422);
    }
    // Text z formuláře dole na úvodní stránce (?dum=…), nebo hledání bez skriptu (?ico=ulice): krok 1 ho převezme a rovnou hledá.
    $find = $METHOD === 'GET' && $step === 1 ? $_GET['dum'] ?? $_GET['ico'] ?? '' : '';
    $find = is_string($find) ? mb_substr(trim($find), 0, 120) : '';
    $druh = is_string($_GET['druh'] ?? null) && isset(OBORY[$_GET['druh']]) ? $_GET['druh'] : (string) ($signup['obor'] ?? '');
    // Poslední krok: členové výboru z veřejného rejstříku (jen jméno a funkce), načtené jednou za registraci.
    $officers = $step === 2 ? signup_officers() : [];
    render('platform/signup', ['title' => $step === 1 && $druh === '' ? 'Založit web SVJ zdarma' : 'Založení webu', 'edition' => $signupEdition, 'officers' => $officers, 'errors' => $errors, 'find' => $find, 'druh' => $druh, 'step' => $step, 'steps' => $steps, 's' => $signup + ['name' => '', 'slug' => '', 'address' => '', 'look' => '', 'style' => 'klasik', 'person' => '', 'email' => '', 'phone' => '', 'old_web' => '', 'mode' => 'sam']]);
    exit;
}
// Rozšíření veřejného webu služby: app/ext/site_*.php (stránka, kterou modul obslouží, skončí exit).
foreach (glob(__DIR__ . '/ext/site_*.php') ?: [] as $extSite) {
    require $extSite;
}
http_response_code(404);
render('platform/message', ['title' => 'Stránka nenalezena', 'message' => 'Tato stránka neexistuje.', 'links' => true]);
