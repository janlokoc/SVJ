<?php
declare(strict_types=1);

// Autopilot výboru (app/ext/autopilot_lib.php): „Co je potřeba“, akce na klepnutí, roční kalendář a měsíční shrnutí.
// Přehled vidí i edice Zdarma; adresy pod /admin/autopilot/… patří funkci 'autopilot' (edice Standard, PLAN_FEATURES).
// Kontrolní komise jen čte (require_admin odmítne každé odeslání formuláře).

$route('GET', '/admin/autopilot', function () {
    require_admin();
    $items = ap_items();
    $on = ap_on();
    if ($items && ai_demo() && ap_brief_on() && !ap_brief()) {
        ap_brief_make();   // ukázka: doporučení bez AI, aby bylo vidět, jak vypadá
    }
    render('ext/autopilot/index', ['title' => 'Co je potřeba', 'items' => $items, 'brief' => ap_brief(), 'briefOn' => ap_brief_on(), 'briefSet' => setting_on('ap_ai_brief', true), 'counts' => ap_counts($items), 'on' => $on, 'ro' => is_audit(),
        'calendarYear' => $on && ap_calendar_pending() ? ap_calendar_year() : 0, 'summary' => $on ? ap_summary_pending() : null,
        'weekly' => setting_on('ap_weekly', true), 'ticketDays' => ap_ticket_days(), 'jmhz' => setting('ap_jmhz', '0') === '1',
        // Průvodce nastavením je tu jako sekce Nastavení webu, dokud není hotový; co web hlídá sám, je tu taky (12/2026, dříve na přehledu).
        'onb' => function_exists('onboarding_summary') && start_launched() ? onboarding_summary() : null,
        'watch' => function_exists('kokpit_watch') ? kokpit_watch() : []]);
});

// Měsíční doporučení od AI: připravit teď (když ho ještě nepřipravil denní běh), nebo znovu.
$route('POST', '/admin/autopilot/doporuceni', function () {
    require_admin();
    $r = ap_brief_make(null, post('do') === 'again');
    if (isset($r['text'])) {
        audit('Autopilot: doporučení od AI', date('Y-m'));
        flash('Doporučení na tento měsíc je připravené.');
    } else {
        flash($r['error'] ?? (($r['skip'] ?? '') === 'empty' ? 'Není co doporučit – přehled je prázdný.' : 'Doporučení na tento měsíc už je připravené.'), isset($r['error']) ? 'error' : 'ok');
    }
    redirect('/admin/autopilot#ap-brief');
});

// Edice Zdarma: tato adresa ukáže nabídku zkoušky (PLAN_FEATURES), s funkcí vede zpět na přehled.
$route('GET', '/admin/autopilot/akce', function () {
    require_admin();
    redirect('/admin/autopilot');
});

$route('POST', '/admin/autopilot/stav', function () {
    $me = require_admin();
    $key = post('key');
    $do = post('do');
    if (ap_set_state($key, $do, post('sig'), (string) $me['name'])) {
        flash($do === 'snooze' ? 'Položka je odložená o týden.' : 'Položka je vyřízená. Znovu se objeví, jen když se u ní něco změní.');
    }
    redirect('/admin/autopilot');
});

$route('POST', '/admin/autopilot/nastaveni', function () {
    require_admin();
    ap_setting_save('ap_weekly', isset($_POST['weekly']) ? '1' : '0');
    if (isset($_POST['brief_shown'])) {
        ap_setting_save('ap_ai_brief', isset($_POST['brief']) ? '1' : '0');
    }
    ap_setting_save('ap_jmhz', isset($_POST['jmhz']) ? '1' : '0');
    ap_setting_save('ap_ticket_days', (string) max(1, min(90, (int) post('ticket_days', (string) AP_TICKET_DAYS))));
    audit('Autopilot: nastavení', (isset($_POST['weekly']) ? 'týdenní e-mail zapnutý' : 'týdenní e-mail vypnutý') . ' · závady starší ' . ap_ticket_days() . ' dní');
    flash('Nastavení autopilota je uložené.');
    redirect('/admin/autopilot#nastaveni');
});

// E-mail dodavateli: návrh ze šablony (bez AI), AI jen po klepnutí, odešle až výbor.
$apEmail = function () {
    $me = require_admin();
    $key = (string) ($_GET['k'] ?? $_POST['key'] ?? '');
    $item = ap_find($key) ?? not_found();
    $mail = ap_supplier_mail($item, $me) ?? not_found();
    $errors = [];
    $note = '';
    if ($GLOBALS['METHOD'] === 'POST') {
        $mail = array_merge($mail, ['to' => post('to'), 'subject' => post('subject'), 'body' => str_replace("\r\n", "\n", (string) ($_POST['body'] ?? ''))]);
        if (post('do') === 'ai') {
            $r = ap_ai_text('supplier', $mail['body'], $mail['context']);
            if (isset($r['error'])) {
                $errors[] = $r['error'];
            } else {
                $mail['body'] = $r['text'];
                $note = $r['note'] ?? 'Text upravila AI. Před odesláním ho prosím přečtěte.';
            }
        } elseif (post('do') === 'send') {
            if ($err = ap_send_supplier_mail($mail['to'], $mail['subject'], $mail['body'], $me)) {
                $errors[] = $err;
            } else {
                flash('E-mail odešel na ' . $mail['to'] . '. Odpověď dodavatele přijde Vám (' . $me['email'] . ').');
                redirect('/admin/autopilot');
            }
        }
    }
    render('ext/autopilot/email', ['title' => 'E-mail dodavateli', 'item' => $item, 'mail' => $mail, 'errors' => $errors, 'note' => $note,
        'aiOk' => function_exists('ai_available') && ai_available()]);
};
$route('GET', '/admin/autopilot/email', $apEmail);
$route('POST', '/admin/autopilot/email', $apEmail);

$apCalendar = function () {
    require_admin();
    $year = ap_calendar_year();
    if ($GLOBALS['METHOD'] === 'POST') {
        if (post('do') === 'skip') {
            ap_setting_save('ap_cal_' . $year, '0');
            flash('Roční kalendář jsme pro rok ' . $year . ' nezaložili. Nabídnete si ho znovu na této stránce.', 'info');
            redirect('/admin/autopilot');
        }
        $keys = array_values(array_filter((array) ($_POST['keys'] ?? []), fn($k) => is_string($k) && isset(AP_CALENDAR[$k])));
        $n = ap_calendar_create($year, $keys);
        audit('Autopilot: roční kalendář', $year . ' · úkolů ' . $n);
        flash($n ? 'Založili jsme ' . $n . ' ' . ($n === 1 ? 'úkol' : ($n < 5 ? 'úkoly' : 'úkolů')) . ' na rok ' . $year . '. Najdete je v Úkolech a usneseních.' : 'Nic nového jsme nezaložili.');
        redirect('/admin/autopilot');
    }
    render('ext/autopilot/calendar', ['title' => 'Roční kalendář výboru', 'year' => $year, 'rows' => ap_calendar_items($year), 'today' => date('Y-m-d')]);
};
$route('GET', '/admin/autopilot/rok', function () {
    require_admin();
    $thisYear = (int) date('Y');
    $year = (int) ($_GET['rok'] ?? $thisYear);
    if ($year < 2020 || $year > $thisYear + 5) {
        $year = $thisYear;
    }
    render('ext/autopilot/rok', ['title' => 'Rok výboru ' . $year, 't' => rok_timeline($year), 'thisYear' => $thisYear]);
});
$route('GET', '/admin/autopilot/kalendar', $apCalendar);
$route('POST', '/admin/autopilot/kalendar', $apCalendar);

$apSummary = function () {
    $me = require_admin();
    $month = ap_summary_month();
    $s = ap_summary($month);
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST' && $s) {
        $do = post('do');
        if ((int) $s['post_id'] === 0 && in_array($do, ['save', 'ai', 'publish'], true)) {
            ap_summary_save($month, post('title'), (string) ($_POST['body'] ?? ''));
        }
        if ($do === 'ai') {
            if ($err = ap_summary_polish($month)) {
                $errors[] = $err;
            } else {
                flash('Text uhladila AI. Před zveřejněním ho prosím přečtěte.');
                redirect('/admin/autopilot/shrnuti');
            }
        } elseif ($do === 'publish') {
            if ($id = ap_summary_publish($month, $me)) {
                flash('Shrnutí je zveřejněné jako aktualita pro přihlášené obyvatele.');
                redirect('/admin/aktuality');
            }
            $errors[] = 'Vyplňte nadpis i text.';
        } elseif ($do === 'skip') {
            ap_summary_skip($month);
            flash('Shrnutí za tento měsíc nezveřejníme.', 'info');
            redirect('/admin/autopilot');
        } elseif ($do === 'save') {
            flash('Návrh je uložený.');
            redirect('/admin/autopilot/shrnuti');
        }
        $s = ap_summary($month);
    }
    render('ext/autopilot/summary', ['title' => 'Shrnutí měsíce pro vlastníky', 'month' => $month, 's' => $s, 'errors' => $errors,
        'aiOk' => function_exists('ai_available') && ai_available(), 'demo' => function_exists('ai_demo') && ai_demo()]);
};
$route('GET', '/admin/autopilot/shrnuti', $apSummary);
$route('POST', '/admin/autopilot/shrnuti', $apSummary);
