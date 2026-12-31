<?php
declare(strict_types=1);

// Web společenství na platformě: první přihlášení po registraci a stránka Předplatné s výzvou k platbě.

$route('GET', '/vitejte/([a-f0-9]{64})', function (string $token) {
    // Odkaz platí jen jednou; spotřebuje ho jen správný token (špatný pokus platný odkaz nezruší).
    $v = setting_consume('signup_login', fn($v) => hash_equals(explode('|', $v . '|')[0], hash('sha256', $token)));
    [$hash, $expires] = explode('|', ($v ?? '') . '|');
    $admin = one("SELECT * FROM users WHERE role = 'admin' AND active = 1 ORDER BY id LIMIT 1");
    if ($v === null || time() > (int) $expires || !$admin) {
        flash('Odkaz pro první přihlášení už neplatí. Přihlaste se prosím e-mailem a heslem z registrace.', 'info');
        redirect('/prihlaseni');
    }
    login_user($admin);
    q("UPDATE users SET last_login_at = datetime('now','localtime') WHERE id = ?", [$admin['id']]);
    audit('login', $admin['email'] . ' (první přihlášení po registraci)');
    if (letter_unclaimed()) {   // web z dopisu: nejdřív ho ukázat; po převzetí někým jiným toto přihlášení skončí
        $_SESSION['letter'] = 1;
        redirect('/');
    }
    redirect('/admin/start');
});

// Potvrzení e-mailu zakladatele (odkaz z registrace): teprve potom je web veřejně vidět.
$route('GET', '/overit-email/([a-f0-9]{64})', function (string $token) {
    $v = setting_consume('verify_pending', fn($v) => hash_equals(explode('|', $v . '|')[0], hash('sha256', $token)));
    if ($v === null) {
        flash(setting('verify_pending') === '' ? 'E-mail už je potvrzený, web je veřejný.' : 'Odkaz pro potvrzení e-mailu neplatí. V administraci si pošlete nový.', setting('verify_pending') === '' ? 'ok' : 'error');
        redirect(user() ? '/admin' : '/prihlaseni');
    }
    setting('__reset');
    audit('signup_verified', explode('|', $v . '|')[1]);
    if (function_exists('platform_log')) {
        platform_log('Registrace: e-mail potvrzen', TENANT . ' · ' . explode('|', $v . '|')[1]);
    }
    flash(start_verified_message());
    redirect(user() ? '/admin' : '/');
});
$route('POST', '/overit-email/znovu', function () {
    $u = require_admin();
    $pending = explode('|', setting('verify_pending') . '|');
    if (letter_unclaimed() || $pending[0] === '' || !empty($_SESSION['prep'])) {   // při přípravě za výbor odkaz posílá konzole (Hotovo – poslat odkaz)
        redirect('/admin');
    }
    if (founder_pending($u)) {   // ještě nemá heslo: samotné potvrzení e-mailu by ho nechalo bez přístupu
        q("DELETE FROM login_attempts WHERE email = '#founder' AND at < ?", [time() - 3600]);
        if ((int) val("SELECT COUNT(*) FROM login_attempts WHERE email = '#founder'") >= 5) {   // adresu jde měnit, ať web neposílá e-maily cizím lidem dokola
            flash('Odkaz jsme už poslali několikrát. Zkuste to prosím za hodinu.', 'error');
            redirect('/admin/start');
        }
        q("INSERT INTO login_attempts (ip, at, email) VALUES (?,?,'#founder')", [client_ip(), time()]);
        if (post('email') !== '' && strcasecmp(trim(post('email')), (string) $u['email']) !== 0) {
            if (($err = founder_email_change($u, post('email'))) !== '') {
                flash($err, 'error');
                redirect('/admin/start');
            }
            $u = one('SELECT * FROM users WHERE id = ?', [$u['id']]);
        }
        $ok = founder_mail($u);
        flash($ok ? 'Odkaz pro nastavení hesla jsme poslali na ' . $u['email'] . '.' : 'E-mail se nepodařilo odeslat.', $ok ? 'ok' : 'error');
        redirect('/admin/start');
    }
    $email = filter_var($pending[1], FILTER_VALIDATE_EMAIL) ? $pending[1] : $u['email'];
    $token = signup_verify_token(TENANT, $email);
    setting('__reset');
    $ok = send_mail($email, 'Potvrďte e-mail – web ' . site('name'), "Dobrý den,\n\npotvrďte prosím e-mail zakladatele webu " . site('name') . " na této adrese – teprve potom bude web veřejně vidět:\n" . absolute_url('/overit-email/' . $token) . "\n");
    flash($ok ? 'Odkaz pro potvrzení jsme poslali znovu na ' . $email . '.' : 'E-mail se nepodařilo odeslat.', $ok ? 'ok' : 'error');
    redirect('/admin');
});

// Vstup podpory provozovatele: jednorázový odkaz z konzole platformy, platí 2 minuty.
$route('GET', '/podpora-vstup/([a-f0-9]{64})', function (string $token) {
    $d = (array) json_decode((string) setting_consume('support_login', fn($v) => hash_equals((string) (json_decode($v, true)['hash'] ?? ''), hash('sha256', $token))), true);
    $u = isset($d['uid']) ? one('SELECT * FROM users WHERE id = ? AND active = 1', [(int) $d['uid']]) : null;
    if (!$u || !hash_equals((string) ($d['hash'] ?? ''), hash('sha256', $token)) || time() > (int) ($d['expires'] ?? 0)) {
        flash('Odkaz pro vstup podpory už neplatí. Vytvořte v konzoli platformy nový.', 'error');
        redirect('/');
    }
    login_user($u);
    $_SESSION['support'] = (string) $d['by'];
    audit('support_login', (string) $d['by'] . ' jako ' . $u['email'] . ' · důvod: ' . (string) ($d['reason'] ?? ''));
    redirect($u['role'] === 'admin' ? '/admin' : '/');
});

// Vstup provozovatele do webu, který připravuje za výbor (app/ext/priprava_lib.php): i se zápisem, ale jen dokud výboru neodešel odkaz.
$route('GET', '/priprava-vstup/([a-f0-9]{64})', function (string $token) {
    $d = (array) json_decode((string) setting_consume('prep_login', fn($v) => hash_equals((string) (json_decode($v, true)['hash'] ?? ''), hash('sha256', $token))), true);
    $u = isset($d['uid']) ? one("SELECT * FROM users WHERE id = ? AND active = 1 AND role = 'admin'", [(int) $d['uid']]) : null;
    if (!$u || !function_exists('prep_open') || !prep_open(TENANT) || !hash_equals((string) ($d['hash'] ?? ''), hash('sha256', $token)) || time() > (int) ($d['expires'] ?? 0)) {
        flash('Odkaz pro přípravu webu už neplatí. Otevřete web znovu z konzole (Příprava webů).', 'error');
        redirect('/');
    }
    login_user($u);
    $_SESSION['prep'] = (string) $d['by'];
    audit('prep_login', (string) $d['by'] . ' (příprava webu za výbor)');
    redirect('/admin');
});

// Vstup pracovníka správcovské firmy (partnera): jednorázový odkaz z partnerského portálu, platí 2 minuty.
$route('GET', '/spravce-vstup/([a-f0-9]{64})', function (string $token) {
    $d = (array) json_decode((string) setting_consume('partner_login', fn($v) => hash_equals((string) (json_decode($v, true)['hash'] ?? ''), hash('sha256', $token))), true);
    $t = tenant_row(TENANT);
    $u = isset($d['uid']) && in_array((int) $d['uid'], partner_tenant_user_ids(), true) ? one("SELECT * FROM users WHERE id = ? AND active = 1 AND role = 'admin'", [(int) $d['uid']]) : null;
    if (!$u || !$t || $t['partner_status'] !== 'active' || !hash_equals((string) ($d['hash'] ?? ''), hash('sha256', $token)) || time() > (int) ($d['expires'] ?? 0)) {
        flash('Odkaz pro vstup správce už neplatí. Otevřete dům znovu z partnerského portálu.', 'error');
        redirect('/');
    }
    login_user($u);
    $_SESSION['partner'] = (string) ($d['by'] ?? $u['name']);
    $_SESSION['partner_pu'] = (int) ($d['pu'] ?? 0);   // účet pracovníka platí jen v takto otevřené relaci (partner_session_ok)
    q("UPDATE users SET last_login_at = datetime('now','localtime') WHERE id = ?", [$u['id']]);
    audit('partner_login', (string) ($d['by'] ?? $u['name']));
    // Stejná stránka jako v předchozím domě (přepínač domů), pokud ji tento web má; jinak Přehled.
    redirect(partner_landing((string) ($d['next'] ?? ''), (array) ($GLOBALS['routes'] ?? [])));
});
// Po vstupu z ukázky partnerského portálu (/demo-vstup běží dřív, než jsou adresy webu známé): stránka z přepínače domů, nebo Přehled.
$route('GET', '/admin/prejit', function () {
    require_admin();
    redirect(partner_landing(is_string($_GET['k'] ?? null) ? $_GET['k'] : '', (array) ($GLOBALS['routes'] ?? [])));
});
// Faktura od správce domu (správcovská firma fakturuje společenství za web).
$route('GET', '/admin/predplatne/spravce/(\d+)', function (int $id) {
    require_admin();
    $inv = pq("SELECT * FROM partner_svj_invoices WHERE id = ? AND tenant = ? AND status <> 'cancelled'", [$id, TENANT])->fetch() ?: not_found();
    render('partner/svj_invoice', ['title' => 'Faktura ' . $inv['number'], 'd' => partner_svj_view($inv), 'backUrl' => url('/admin/predplatne')]);
});
// Správce domu (správcovská firma): výbor schvaluje přístup, vidí, kdo dům spravuje, a může přístup odebrat.
$route('GET', '/admin/spravce-domu', function () {
    require_admin();
    $t = tenant_row(TENANT);
    if (!$t) {
        not_found();
    }
    render('admin/partner', ['title' => 'Správce domu (firma)', 't' => $t, 'partner' => partner_row((int) $t['partner_id'])]);
});
$route('POST', '/admin/spravce-domu', function () {
    $u = require_admin();
    $t = tenant_row(TENANT);
    if (!$t || !(int) $t['partner_id'] || !empty($_SESSION['partner'])) {
        redirect('/admin/spravce-domu');   // o přístupu rozhoduje výbor, ne sám správce
    }
    $p = partner_row((int) $t['partner_id']);
    if (post('action') === 'approve' && $t['partner_status'] === 'pending') {
        partner_approve($t, isset($_POST['billing']), $u['email']);
        audit('partner_approved', ($p['name'] ?? '') . (isset($_POST['billing']) ? ' · předplatné hradí správce' : ''));
        flash('Přístup správce ' . ($p['name'] ?? '') . ' je schválený.');
    } elseif (in_array(post('action'), ['reject', 'revoke'], true)) {
        partner_revoke($t, $u['email']);
        audit('partner_revoked', $p['name'] ?? '');
        flash(post('action') === 'reject' ? 'Žádost je odmítnutá.' : 'Přístup správce je ukončený. Jeho účty ve webu jsou vypnuté.', 'info');
    }
    redirect('/admin/spravce-domu');
});

$route('GET', '/admin/predplatne', function () {
    require_admin();
    $t = tenant_row(TENANT);
    $state = billing_state($t);
    $payment = $state['mode'] === 'free' ? null : billing_open($t);
    $iban = cz_iban(pset('account'));
    render('admin/billing', ['title' => 'Předplatné', 't' => $t, 'state' => $state, 'payment' => $payment, 'iban' => $iban, 'migration' => ($mig = migration_row(TENANT)), 'migrationPayment' => ($mp = migration_payment($mig)),
        'refLink' => referral_link($t), 'ref' => referral_overview($t),
        'storagePayment' => ($sp = storage_payment($t)), 'storageQr' => $sp && $iban ? qr_svg(spayd($iban, pay_total($sp), $sp['vs'], 'Uloziste ' . $t['slug'], pset('recipient'), true), 'QR platba za úložiště') : '',
        'migrationQr' => $mp && $iban && in_array($mp['status'], ['pending', 'claimed'], true) ? qr_svg(spayd($iban, pay_total($mp), $mp['vs'], 'Prevod webu ' . $t['slug'], pset('recipient'), true), 'QR platba za převod obsahu') : '', 'edition' => $state['edition'],
        'usage' => array_map(fn($k) => ['used' => plan_used($k), 'limit' => plan_limit($k)], array_combine(array_keys(PLAN_LIMITS), array_keys(PLAN_LIMITS))), 'deleteOn' => tenant_delete_date($t), 'domainPayment' => domain_payment($t), 'certInfo' => cert_info($t['custom_domain'] !== '' ? $t['custom_domain'] : $t['domain_request']), 'aiPayment' => ai_payment($t),
        'creditsPayment' => ($cp = ai_credits_payment($t)), 'creditsQr' => $cp && $iban ? qr_svg(spayd($iban, pay_total($cp), $cp['vs'], 'AI kredity ' . $t['slug'], pset('recipient'), true), 'QR platba za AI kredity') : '',
        'aiQr' => ($ap = ai_payment($t)) && $iban ? qr_svg(spayd($iban, pay_total($ap), $ap['vs'], 'AI Plus ' . $t['slug'], pset('recipient'), true), 'QR platba za AI Plus') : '',
        'domainQr' => ($dp = domain_payment($t)) && $iban ? qr_svg(spayd($iban, pay_total($dp), $dp['vs'], 'Domena ' . $dp['item'], pset('recipient'), true), 'QR platba za doménu') : '',
        'qr' => $payment && $iban ? qr_svg(spayd($iban, pay_total($payment), $payment['vs'], 'Web SVJ ' . $t['slug'], pset('recipient'), true), 'QR platba') : '',

        'history' => pq("SELECT * FROM payments WHERE tenant = ? AND status IN ('paid', 'storno') ORDER BY id DESC", [TENANT])->fetchAll()]);
});
$route('GET', '/admin/predplatne/(doklad|opravny-doklad)/(\d+)', function (string $kind, int $id) {
    require_admin();
    $p = pq('SELECT * FROM payments WHERE id = ? AND tenant = ?', [$id, TENANT])->fetch();
    $d = $p ? ($kind === 'opravny-doklad' ? credit_view($p) : invoice_view($p)) : null;
    if (!$d) {
        not_found();
    }
    render('billing_doc', ['title' => $d['credit'] ? 'Opravný doklad ' . $p['storno_no'] : ($d['paid'] ? 'Faktura ' . $p['invoice_no'] : 'Zálohová faktura ' . $p['vs']), 'd' => $d, 'backUrl' => url('/admin/predplatne')]);
});
$route('POST', '/admin/predplatne/domena', function () {
    require_admin();
    $t = tenant_row(TENANT);
    $action = post('action');
    if ($action === 'cancel' && $t['domain_status'] === 'requested') {
        $p = domain_payment($t);
        if ($p && $p['status'] === 'claimed') {
            flash('Platbu jste už nahlásili jako odeslanou. Zrušení domluvte s provozovatelem.', 'error');
            redirect('/admin/predplatne#domena');
        }
        pq("UPDATE payments SET status = 'cancelled', note = 'žádost zrušena správcem webu' WHERE tenant = ? AND kind = 'domain' AND status = 'pending'", [TENANT]);
        pq("UPDATE tenants SET domain_request = '', domain_status = '' WHERE slug = ?", [TENANT]);
        audit('Vlastní doména: žádost zrušena', $t['domain_request']);
        flash('Žádost o vlastní doménu je zrušena.', 'info');
        redirect('/admin/predplatne#domena');
    }
    if ($action === 'claim' && ($p = domain_payment($t)) && $p['status'] === 'pending') {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('Vlastní doména: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, doménu zprovozníme.');
        redirect('/admin/predplatne#domena');
    }
    if ($action === 'request' && $t['domain_status'] === '') {
        // Vlastní domény se nově nenabízejí (každý web běží na adrese platformy s certifikátem).
        flash('Vlastní doménu nenabízíme – web běží na adrese ' . tenant_address(TENANT) . ' se zabezpečeným spojením.', 'info');
        redirect('/admin/predplatne');
        if (plan_edition() === 'free') {
            flash('Vlastní doménu lze objednat od edice Standard.', 'error');
            redirect('/admin/predplatne#edice');
        }
        $domain = domain_clean(post('domain'));
        if ($domain === '' || str_ends_with($domain, '.' . platform_domain()) || $domain === platform_domain()) {
            flash('Zadejte doménu ve tvaru svj-zahradni.cz (bez https:// a bez www).', 'error');
            redirect('/admin/predplatne#domena');
        }
        if (pq('SELECT 1 FROM tenants WHERE slug <> ? AND (custom_domain = ? OR domain_request = ?)', [TENANT, $domain, $domain])->fetchColumn()) {
            flash('Tuto doménu už používá jiné společenství.', 'error');
            redirect('/admin/predplatne#domena');
        }
        $own = post('own') === '1';
        $registered = domain_registered($domain);
        if (!$own && $registered === true) {
            flash('Doména ' . $domain . ' je už registrovaná. Pokud patří Vám, zvolte „Doménu už máme“; jinak zkuste jiný název.', 'error');
            redirect('/admin/predplatne#domena');
        }
        pq("UPDATE tenants SET domain_request = ?, domain_status = 'requested' WHERE slug = ?", [$domain, TENANT]);
        $p = domain_payment_create(tenant_row(TENANT), $domain);   // doména je doplněk za příplatek ve Standardu i Premium
        audit('Vlastní doména: žádost', $domain . ($own ? ' (doménu už vlastníme)' : ' (zajistit registraci)'));
        pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', client_ip(), 'Žádost o vlastní doménu', TENANT . ' · ' . $domain . ($own ? ' · doménu vlastní' : ' · zajistit registraci')]);
        if (pset('contact_email') !== '') {
            platform_mail(pset('contact_email'), 'Žádost o vlastní doménu: ' . $domain, 'Web ' . $t['name'] . ' (' . TENANT . ') žádá o doménu ' . $domain . ($own ? ', kterou už vlastní.' : ' a o její registraci.')
                . "\nVariabilní symbol platby: " . $p['vs'] . "\nVyřídit: " . platform_url('/sprava/svj/' . TENANT));
        }
        flash('Žádost o doménu ' . $domain . ' je odeslaná.' . ($registered === false && !$own ? ' Podle rychlé kontroly vypadá volná; registraci potvrdíme po zaplacení.' : ''));
        redirect('/admin/predplatne#domena');
    }
    redirect('/admin/predplatne#domena');
});
$route('POST', '/admin/predplatne/certifikat', function () {
    require_admin();
    $t = tenant_row(TENANT);
    if (post('action') === 'remove') {
        $domain = $t['custom_domain'] !== '' ? $t['custom_domain'] : $t['domain_request'];
        cert_remove($domain);
        audit('Vlastní doména: certifikát odebrán', $domain);
        flash('Nahraný certifikát byl odebrán.', 'info');
        redirect('/admin/predplatne#domena');
    }
    [$ok, $message, $domain] = cert_upload($t) + [2 => ''];
    if ($ok) {
        audit('Vlastní doména: nahrán certifikát', $domain);
        pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', client_ip(), 'Nahrání certifikátu společenstvím', TENANT . ' · ' . $domain]);
    }
    flash($message, $ok ? 'ok' : 'error');
    redirect('/admin/predplatne#domena');
});
$route('GET', '/admin/predplatne/funkce/([a-z0-9-]+)', function (string $key) {
    require_admin();
    if (!isset(PLANNED_FEATURES[$key])) {
        not_found();
    }
    feature_view($key, !empty($GLOBALS['DEMO']) ? '' : TENANT);   // prokliky z ukázkového webu se počítají jako návštěvníci, ne jako společenství
    render('admin/feature', ['title' => PLANNED_FEATURES[$key][0], 'key' => $key,
        'notified' => (bool) pq('SELECT 1 FROM feature_interest WHERE feature = ? AND tenant = ?', [$key, TENANT])->fetchColumn()]);
});
$route('POST', '/admin/predplatne/zajem', function () {
    $u = require_admin();
    $feature = post('feature');
    if (!isset(PLANNED_FEATURES[$feature])) {
        redirect('/admin/predplatne#pripravujeme');
    }
    interest_add($feature, TENANT, $u['email']);
    redirect('/admin/predplatne/funkce/' . $feature);
});
$route('POST', '/admin/predplatne/ai', function () {
    require_admin();
    $t = tenant_row(TENANT);
    $action = post('action');
    $p = ai_payment($t);
    if ($action === 'claim' && $p && $p['status'] === 'pending') {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('AI Plus: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, AI Plus zapneme.');
    } elseif ($action === 'cancel' && $p && $p['status'] === 'pending') {
        pq("UPDATE payments SET status = 'cancelled', note = 'objednávka zrušena správcem webu' WHERE id = ?", [$p['id']]);
        flash('Objednávka AI Plus je zrušena.', 'info');
    }
    redirect('/admin/predplatne#ai');
});
$route('POST', '/admin/predplatne/uloziste', function () {
    require_admin();
    $t = tenant_row(TENANT);
    if (!$t || empty($t['billing'])) {
        redirect('/admin/predplatne');
    }
    $p = storage_payment($t);
    $action = post('action');
    if ($action === 'claim' && $p && $p['status'] === 'pending') {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('Úložiště navíc: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, úložiště zvětšíme.');
    } elseif ($action === 'cancel' && $p && $p['status'] === 'pending') {
        pq("UPDATE payments SET status = 'cancelled', note = 'objednávka zrušena správcem webu' WHERE id = ?", [$p['id']]);
        flash('Objednávka úložiště je zrušena.', 'info');
    } elseif ($action === 'order') {
        if ($p && $p['status'] === 'claimed') {
            flash('Jednu platbu za úložiště jste už nahlásili. Počkejte prosím na její potvrzení.', 'error');
        } else {
            $p = storage_order($t, (int) post('packs'));
            audit('Úložiště navíc: objednávka', $p['item'] . ' MB · ' . $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
            flash('Úložiště navíc je objednané. Zvětšíme ho po připsání platby – údaje jsou níže.');
        }
    }
    redirect('/admin/predplatne#uloziste');
});
$route('POST', '/admin/predplatne/ai-kredity', function () {
    require_admin();
    $t = tenant_row(TENANT);
    if (!$t || empty($t['billing'])) {
        redirect('/admin/predplatne');
    }
    $p = ai_credits_payment($t);
    $action = post('action');
    if ($action === 'claim' && $p && $p['status'] === 'pending') {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('AI kredity: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, kredity připíšeme.');
    } elseif ($action === 'cancel' && $p && $p['status'] === 'pending') {
        pq("UPDATE payments SET status = 'cancelled', note = 'objednávka zrušena správcem webu' WHERE id = ?", [$p['id']]);
        flash('Objednávka AI kreditů je zrušena.', 'info');
    } elseif ($action === 'order') {
        redirect('/admin/kredit#dobit');   // od 2027 se AI platí z kreditu služeb
    }
    redirect('/admin/predplatne#ai-kredity');
});
$route('POST', '/admin/predplatne/prevod', function () {
    $u = require_admin();
    $t = tenant_row(TENANT);
    $m = migration_row(TENANT);
    $p = migration_payment($m);
    $action = post('action');
    if ($action === 'claim' && $p && $p['status'] === 'pending') {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('Převod obsahu: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, pustíme se do převodu.');
        redirect('/admin/predplatne#prevod');
    }
    if ($action === 'cancel' && $m && $m['status'] === 'ordered' && $p && $p['status'] === 'pending') {
        pq("UPDATE payments SET status = 'cancelled', note = 'objednávka zrušena správcem webu' WHERE id = ?", [$p['id']]);
        pq("UPDATE migrations SET status = 'cancelled' WHERE id = ?", [$m['id']]);
        audit('Převod obsahu: objednávka zrušena', $m['url']);
        flash('Objednávka převodu je zrušena.', 'info');
        redirect('/admin/predplatne#prevod');
    }
    if ($action !== 'order' || ($m && $m['status'] !== 'done')) {
        redirect('/admin/predplatne#prevod');
    }
    if (!migration_allowed($t)) {
        flash('Převod za Vás děláme v zaplacených edicích Standard a Premium. V edici Zdarma si obsah převedete sami s AI asistentem v části Převod ze starého webu.', 'error');
        redirect('/admin/prevod');
    }
    $url = trim(post('url'));
    if ($url !== '' && !preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    $scope = array_values(array_intersect(array_keys(MIGRATION_SCOPE), (array) ($_POST['scope'] ?? [])));
    $in = ['url' => mb_substr($url, 0, 300), 'scope' => implode(',', $scope), 'access' => isset(MIGRATION_ACCESS[post('access')]) ? post('access') : '', 'note' => mb_substr(trim(post('note')), 0, 2000),
        'contact_name' => mb_substr(trim(post('contact_name')), 0, 120), 'contact_email' => trim(post('contact_email')), 'contact_phone' => mb_substr(trim(post('contact_phone')), 0, 40),
        'export_url' => mb_substr(trim(post('export_url')), 0, 500)];
    $errors = [];
    $hasExport = ($_FILES['export']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($in['export_url'] !== '' && !preg_match('~^https://~i', $in['export_url'])) {
        $errors[] = 'Odkaz ke stažení exportu musí začínat https://.';
    }
    $host = (string) parse_url($in['url'], PHP_URL_HOST);
    if ($in['url'] === '' && ($hasExport || $in['export_url'] !== '')) {
        $in['url'] = 'export';   // bez starého webu – jen export (např. z portálu správce)
    } elseif (!filter_var($in['url'], FILTER_VALIDATE_URL) || !str_contains($host, '.')) {
        $errors[] = 'Zadejte adresu starého webu (například https://svj-zahradni.webnode.cz), nebo přiložte export.';
    }
    if (!$errors && $hasExport) {
        $ex = migration_export_store($_FILES['export'], TENANT);
        is_string($ex) ? $errors[] = $ex : [$in['export_file'], $in['export_name']] = $ex;
    }
    if (!$scope) {
        $errors[] = 'Zaškrtněte, co chcete převést.';
    }
    if ($in['access'] === '') {
        $errors[] = 'Vyberte, jak se k obsahu dostaneme.';
    }
    if ($in['contact_name'] === '' || !filter_var($in['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Vyplňte kontaktní osobu a její e-mail.';
    }
    if (!isset($_POST['rights'])) {
        $errors[] = 'Potvrďte prosím, že společenství má k obsahu práva a s převodem souhlasí.';
    }
    if ($errors) {
        $_SESSION['migration_form'] = $in + ['scope_list' => $scope];
        flash(implode(' ', $errors), 'error');
        redirect('/admin/predplatne#prevod');
    }
    unset($_SESSION['migration_form']);
    $m = migration_order($t, $in);
    $p = migration_payment($m);
    audit('Převod obsahu: objednávka', $in['url'] . ' · ' . $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
    pq('INSERT INTO platform_log (at, admin, ip, action, detail) VALUES (?,?,?,?,?)', [date('Y-m-d H:i:s'), '', client_ip(), 'Objednávka převodu obsahu', TENANT . ' · ' . $in['url']]);
    if (pset('contact_email') !== '') {
        platform_mail(pset('contact_email'), 'Objednávka převodu obsahu: ' . $t['name'], 'Web ' . $t['name'] . ' (' . TENANT . ') objednal převod obsahu z ' . $in['url'] . ".\nRozsah: " . implode(', ', $scope)
            . "\nPřístup: " . MIGRATION_ACCESS[$in['access']] . "\nKontakt: " . $in['contact_name'] . ', ' . $in['contact_email'] . ($in['contact_phone'] !== '' ? ', ' . $in['contact_phone'] : '')
            . ($in['note'] !== '' ? "\nPoznámka: " . $in['note'] : '') . (($in['export_name'] ?? '') !== '' ? "\nPřiložený export: " . $in['export_name'] . ' (stáhnete v konzoli u společenství)' : '')
            . ($in['export_url'] !== '' ? "\nOdkaz na export: " . $in['export_url'] : '') . "\nVariabilní symbol platby: " . $p['vs'] . ', částka ' . pay_money($p)
            . "\nZálohová faktura: " . platform_url('/sprava/platby/' . $p['id'] . '/doklad') . "\nVyřídit: " . platform_url('/sprava/svj/' . TENANT));
    }
    if ((int) $p['amount'] === 0) {
        // Převod je zdarma (od 12/2026 pro všechny): žádná výzva k platbě.
        flash('Žádost o převod jsme přijali. Převod je zdarma – pustíme se do něj hned a ozveme se na uvedený e-mail.');
        redirect('/admin/predplatne#prevod');
    }
    // Potvrzení objednateli: co zaplatit a kde je zálohová faktura (s QR platbou).
    $iban = (string) cz_iban(pset('account'));
    foreach (array_unique(array_filter([$in['contact_email'], $t['owner_email']], fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))) as $to) {
        platform_mail($to, 'Objednávka převodu obsahu – ' . $t['name'], "Dobrý den,\n\nděkujeme za objednávku převodu obsahu z " . ($in['url'] === 'export' ? 'přiloženého exportu' : 'webu ' . $in['url']) . ".\n\n"
            . 'K úhradě: ' . pay_money($p) . ($iban !== '' ? "\nÚčet: " . pset('account') : '') . "\nVariabilní symbol: " . $p['vs']
            . "\n\nZálohovou fakturu s QR kódem pro platbu najdete po přihlášení do administrace webu:\n" . tenant_url($t, '/admin/predplatne/doklad/' . $p['id'])
            . "\n\nNa převodu začneme pracovat po připsání platby; obvykle je hotový do 5 pracovních dnů.\n\nDěkujeme.");
    }
    flash('Převod je objednán. Pustíme se do něj po připsání platby – údaje jsou níže.');
    redirect('/admin/predplatne#prevod');
});
$route('POST', '/admin/predplatne/zkouska-edice', function () {
    require_admin();
    $t = tenant_row(TENANT);
    $edition = post('edition');
    if ($why = edition_trial_start($t, $edition)) {
        flash($why, 'info');
        redirect('/admin/predplatne#edice');
    }
    audit('Předplatné: zkouška edice', EDITIONS[$edition] . ' na ' . PLAN_TRIAL_DAYS . ' dní');
    flash('Edice ' . EDITIONS[$edition] . ' je zapnutá na zkoušku do ' . cz_date(date('Y-m-d', strtotime('+' . PLAN_TRIAL_DAYS . ' day'))) . '. Nic neplatíte; potom se web sám vrátí do své edice a vše, co zapíšete, zůstane uložené.');
    redirect('/admin/predplatne#edice');
});
$route('POST', '/admin/predplatne/edice', function () {
    $u = require_admin();
    $t = tenant_row(TENANT);
    if (empty($t['billing']) || (!empty($t['partner_billing']) && $t['partner_status'] === 'active')) {
        redirect('/admin/predplatne');
    }
    $open = billing_open($t);
    if (post('action') === 'cancel') {
        if ($open && $open['status'] === 'pending') {
            pq("UPDATE payments SET status = 'cancelled', note = 'objednávka zrušena správcem webu' WHERE id = ?", [$open['id']]);
            audit('Předplatné: objednávka zrušena', EDITIONS[$open['item']] ?? '');
            flash('Objednávka je zrušena.', 'info');
        }
        redirect('/admin/predplatne');
    }
    $edition = post('edition');
    if (!in_array($edition, ['standard', 'premium'], true)) {
        redirect('/admin/predplatne');
    }
    if ($open && $open['status'] === 'claimed') {
        flash('Jednu platbu jste už nahlásili jako odeslanou. Počkejte prosím na její potvrzení.', 'error');
        redirect('/admin/predplatne#platba');
    }
    if ($problem = billing_order_problem($t, $edition)) {
        flash($problem, 'info');
        redirect('/admin/predplatne#edice');
    }
    $credit = billing_credit($t, $edition);
    $p = billing_order($t, $edition);
    $again = $open && $open['item'] === $edition && (int) $open['amount'] === (int) $p['amount'];   // táž objednávka podruhé: další e-mail neposílat
    audit('Předplatné: objednávka edice', EDITIONS[$edition] . ' na rok · ' . $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
    if (!$again) {
        billing_order_mails($t, $p, $u['email']);
    }
    flash('Edice ' . EDITIONS[$edition] . ' je objednaná. Údaje k platbě jsou níže, poslali jsme je i e-mailem na ' . ($t['owner_email'] !== '' ? $t['owner_email'] : $u['email']) . '.' . ($credit ? ' Od ceny jsme odečetli ' . money_czk($credit) . ' za nevyčerpanou část edice ' . EDITIONS[tenant_edition($t)] . '.' : ''));
    redirect('/admin/predplatne#platba');
});
$route('POST', '/admin/predplatne/zkusit', function () {
    require_admin();
    $feature = post('feature');
    if (!isset(PLAN_FEATURES[$feature])) {
        redirect('/admin/predplatne#funkce');
    }
    if (plan_trial_start($feature)) {
        $ends = plan_trials()[$feature]['ends'];
        audit('Zkouška funkce', PLAN_FEATURES[$feature][1] . ' do ' . $ends);
        flash('Funkce „' . PLAN_FEATURES[$feature][1] . '“ je zapnutá na zkoušku do ' . cz_date($ends) . '.');
        $back = post('back');
        redirect(preg_match('~^/admin/[a-z0-9/-]*$~', $back) ? $back : '/admin/predplatne#funkce');
    }
    flash(plan_state($feature) === 'expired' ? 'Tuto funkci jste už jednou zkoušeli. Dál ji můžete používat s edicí ' . EDITIONS[PLAN_FEATURES[$feature][0]] . '.' : 'Funkce je už zapnutá.', 'info');
    redirect('/admin/predplatne#funkce');
});
// Automatické prodlužování: vypnutí zruší i připravenou (ještě nenahlášenou) platbu na další období.
$route('POST', '/admin/predplatne/prodluzovani', function () {
    require_admin();
    $t = tenant_row(TENANT);
    if (!$t || empty($t['billing'])) {
        redirect('/admin/predplatne');
    }
    $on = post('action') === 'on';
    pq("UPDATE tenants SET auto_renew = ?, reminded = '' WHERE slug = ?", [$on ? 1 : 0, TENANT]);
    if (!$on) {
        pq("UPDATE payments SET status = 'cancelled', note = 'automatické prodlužování vypnuto správcem webu' WHERE tenant = ? AND kind = 'service' AND status = 'pending'", [TENANT]);
    }
    audit('Předplatné: automatické prodlužování ' . ($on ? 'zapnuto' : 'vypnuto'));
    flash($on ? 'Automatické prodlužování je zapnuté.' : 'Automatické prodlužování je vypnuté. Edice doběhne do konce zaplaceného období a potom web přejde na edici Zdarma.', $on ? 'ok' : 'info');
    redirect('/admin/predplatne');
});
// Zrušení celého webu na žádost správce: smaže se po týdnu, do té doby lze žádost vzít zpět. V ukázkovém webu to nejde.
$route('POST', '/admin/predplatne/zrusit-web', function () {
    $u = require_admin();
    $t = tenant_row(TENANT);
    $isObor = function_exists('obor') && obor() !== '';   // jiný obor než SVJ má zrušení webu i data v Nastavení
    $backTo = $isObor ? '/admin/nastaveni#zrusit' : '/admin/predplatne#zrusit';
    if (!$t || !empty($t['demo']) || !empty($GLOBALS['DEMO'])) {
        flash('Ukázkový web zrušit nelze.', 'error');
        redirect('/admin/predplatne');
    }
    if (post('action') === 'cancel') {
        if ($t['delete_at'] !== '') {
            tenant_delete_cancel($t, $u['email']);
            audit('Zrušení webu: žádost vzata zpět');
            flash('Žádost o smazání webu je zrušena. Web běží dál beze změny.');
        }
        redirect($isObor || shop_shown() ? $backTo : '/admin');
    }
    $errors = [];
    if (!password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
        $errors[] = 'Heslo není správně.';
    }
    if (mb_strtolower(trim(post('confirm'))) !== TENANT) {
        $errors[] = 'Pro potvrzení opište adresu webu: ' . TENANT . '.';
    }
    if (!isset($_POST['understand'])) {
        $errors[] = 'Potvrďte, že rozumíte tomu, že se smažou všechna data.';
    }
    if ($errors) {
        flash(implode(' ', $errors), 'error');
        redirect($backTo);
    }
    $on = tenant_delete_request($t, $u['name'] . ' <' . $u['email'] . '>');
    audit('Zrušení webu: žádost o smazání', 'smazat ' . $on);
    $text = "Dobrý den,\n\n" . $u['name'] . " požádal(a) o zrušení webu " . $t['name'] . " (" . tenant_address(TENANT) . ").\nWeb včetně všech účtů, dokumentů a dalších dat bude nenávratně smazán "
        . cz_date($on) . ".\n\nDo té doby web běží normálně a kterýkoli správce může žádost vzít zpět: " . tenant_url($t, $isObor ? '/admin/nastaveni' : '/admin/predplatne') . "\nZálohu dat si stáhnete zde: " . tenant_url($t, $isObor ? '/admin/nastaveni' : '/admin/zaloha');
    $to = array_unique(array_filter(array_merge(array_column(all("SELECT email FROM users WHERE role = 'admin' AND active = 1"), 'email'), [$t['owner_email']])));
    foreach ($to as $email) {
        platform_mail($email, 'Web bude smazán ' . cz_date($on) . ' – ' . $t['name'], $text);
    }
    if (pset('contact_email') !== '') {
        platform_mail(pset('contact_email'), 'Žádost o smazání webu: ' . $t['name'], 'Správce ' . $u['name'] . ' <' . $u['email'] . '> požádal o smazání webu ' . TENANT . '. Smaže se ' . cz_date($on) . ', pokud žádost nevezme zpět.');
    }
    flash('Web bude smazán ' . cz_date($on) . '. Do té doby můžete žádost vzít zpět. Všem správcům jsme poslali e-mail.', 'info');
    redirect($backTo);
});
$route('POST', '/admin/predplatne/zaplaceno', function () {
    require_admin();
    $p = pq("SELECT * FROM payments WHERE tenant = ? AND kind = 'service' AND status = 'pending' ORDER BY id DESC LIMIT 1", [TENANT])->fetch();
    if ($p) {
        payment_claim($p, plan_tenant()['name'] ?? TENANT);
        audit('Předplatné: nahlášena odeslaná platba', $p['amount'] . ' Kč, variabilní symbol ' . $p['vs']);
        flash('Děkujeme. Jakmile platbu uvidíme na účtu, edici potvrdíme a pošleme Vám e-mail s odkazem na fakturu.');
    }
    redirect('/admin/predplatne');
});
