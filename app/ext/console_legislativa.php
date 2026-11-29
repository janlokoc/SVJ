<?php
declare(strict_types=1);

// Konzole provozovatele: Legislativní novinky (blok J, app/ext/legislativa_lib.php) – novinky pro domy, hlídání zdrojů a kandidáti.

if ($PATH === '/legislativa') {
    law_ready();
    if ($METHOD === 'POST') {
        $a = post('action');
        $id = (int) post('id');
        if ($a === 'watch') {
            $on = !empty($_POST['law_watch_on']);
            $srcRaw = mb_substr(str_replace("\r\n", "\n", (string) ($_POST['law_sources'] ?? '')), 0, 5000);
            $sources = law_parse_sources($srcRaw);
            $kw = law_parse_keywords(mb_substr((string) ($_POST['law_keywords'] ?? ''), 0, 5000));
            if ($on && (!$sources || !$kw)) {
                flash('Pro zapnutí hlídání zadejte aspoň jeden zdroj (adresa https://…) a jedno klíčové slovo.', 'error');
                redirect('/legislativa#hlidani');
            }
            pset_save('law_watch_on', $on ? '1' : '0');
            pset_save('law_sources', implode("\n", array_map(fn($s) => $s['label'] . ' | ' . $s['url'], $sources)));
            pset_save('law_keywords', implode("\n", $kw));
            platform_log('Legislativa: hlídání zdrojů', ($on ? 'zapnuto' : 'vypnuto') . ', zdrojů ' . count($sources) . ', klíčových slov ' . count($kw));
            flash('Uloženo.' . ($on ? ' Zdroje se projdou jednou denně při běhu plánovače.' : ''));
            redirect('/legislativa#hlidani');
        }
        if ($a === 'scan') {
            $r = law_scan();
            platform_log('Legislativa: kontrola zdrojů', 'nových ' . $r['new']);
            flash('Zdroje prošly: nových kandidátů ' . $r['new'] . ', položek ' . $r['checked'] . '.' . ($r['errors'] ? ' Nepodařilo se: ' . implode('; ', array_map(fn($k, $v) => $k . ' (' . $v . ')', array_keys($r['errors']), $r['errors'])) . '.' : ''), $r['errors'] ? 'error' : 'ok');
            redirect('/legislativa#kandidati');
        }
        if (($a === 'prepare' || $a === 'dismiss') && ($c = law_candidate($id)) && $c['status'] === 'new') {
            if ($a === 'dismiss') {
                pq("UPDATE law_candidates SET status = 'dismissed' WHERE id = ?", [$id]);
                flash('Kandidát je zahozený.');
                redirect('/legislativa#kandidati');
            }
            $nid = law_from_candidate($c);
            $msg = 'Koncept je připravený z kandidáta – text přepište srozumitelně pro výbory a zkontrolujte, pro koho platí. Domy ho uvidí až po zveřejnění.';
            if (!empty($_POST['ai'])) {
                $err = law_ai_draft($nid, $c);
                $msg = $err === null ? 'Koncept je předvyplněný návrhem AI. Ověřte ho podle zdroje – AI se může mýlit. Domy ho uvidí až po zveřejnění.' : 'Koncept je připravený, návrh AI se nepovedl: ' . $err;
            }
            platform_log('Legislativa: koncept z kandidáta', mb_substr((string) $c['title'], 0, 120) . (!empty($_POST['ai']) ? ' (AI)' : ''));
            flash($msg, 'info');
            redirect('/legislativa/' . $nid);
        }
        redirect('/legislativa');
    }
    law_ready();
    $notices = pq("SELECT * FROM law_notices ORDER BY status = 'draft' DESC, COALESCE(NULLIF(published_at, ''), created_at) DESC, id DESC")->fetchAll();
    render('ext/legislativa/console', ['title' => 'Legislativní novinky', 'notices' => $notices,
        'stats' => law_console_stats(array_values(array_filter($notices, fn($n) => $n['status'] === 'published'))),
        'candidates' => law_candidates('new'), 'watchOn' => law_watch_on(), 'sources' => law_sources(), 'keywords' => law_keywords(),
        'lastRun' => pset('law_last_run'), 'lastResult' => pset('law_last_result'), 'aiOk' => law_ai_available()]);
    exit;
}

if ($PATH === '/legislativa/nova' || preg_match('~^/legislativa/(\d+)$~', $PATH, $lawM)) {
    law_ready();
    $id = (int) ($lawM[1] ?? 0);
    $n = $id ? (law_notice($id) ?? null) : null;
    if ($id && !$n) {
        render('platform/message', ['title' => 'Novinka nenalezena', 'message' => 'Tato novinka neexistuje.']);
        exit;
    }
    $errors = [];
    $form = $n ?? ['title' => '', 'body' => '', 'effective' => '', 'steps' => '', 'source_label' => '', 'source_url' => '', 'audience' => 'all', 'severity' => 'info', 'due' => '', 'status' => 'draft'];
    if ($METHOD === 'POST') {
        $a = post('action');
        if ($a === 'delete' && $n && $n['status'] === 'draft') {
            pq('DELETE FROM law_notices WHERE id = ?', [$id]);
            platform_log('Legislativa: koncept smazán', mb_substr((string) $n['title'], 0, 120));
            flash('Koncept je smazaný.');
            redirect('/legislativa');
        }
        if ($a === 'unpublish' && $n && $n['status'] === 'published') {
            law_publish($id, false);
            platform_log('Legislativa: zveřejnění zrušeno', mb_substr((string) $n['title'], 0, 120));
            flash('Novinka je zpět v konceptech – domy ji už nevidí.');
            redirect('/legislativa/' . $id);
        }
        if ($a === 'save' || $a === 'publish') {
            [$d, $errors] = law_input($_POST);
            if ($d['source_url'] !== '') {
                $d['source_url'] = law_clean_url($d['source_url']);
            }
            if (!$errors) {
                $id = law_save($d, $id);
                if ($a === 'publish' && ($n['status'] ?? 'draft') === 'draft') {
                    $err = law_publish($id, true);
                    platform_log('Legislativa: zveřejněno', mb_substr($d['title'], 0, 120) . ' · ' . law_audience_label($d['audience']));
                    flash($err ?? 'Novinka je zveřejněná – domy, kterých se týká, ji vidí v administraci.', $err ? 'error' : 'ok');
                } else {
                    platform_log('Legislativa: uloženo', mb_substr($d['title'], 0, 120));
                    flash(($n['status'] ?? '') === 'published' ? 'Uloženo – domy vidí opravené znění.' : 'Koncept je uložený. Domy ho uvidí až po zveřejnění.');
                }
                redirect('/legislativa/' . $id);
            }
            $form = $d + ['status' => $n['status'] ?? 'draft'];
        }
    }
    render('ext/legislativa/console_edit', ['title' => $n ? 'Novinka: ' . $n['title'] : 'Nová legislativní novinka', 'n' => $n, 'f' => $form, 'errors' => $errors,
        'stats' => $n && $n['status'] === 'published' ? (law_console_stats([$n])[$id] ?? null) : null,
        'candidate' => $n && (int) $n['candidate_id'] ? law_candidate((int) $n['candidate_id']) : null]);
    exit;
}
