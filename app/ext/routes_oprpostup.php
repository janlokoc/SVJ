<?php
// Velká oprava od A do Z (app/ext/oprpostup_lib.php) a nabídky přečtené pomocí AI (app/ext/oprnabidky_lib.php). Edice Standard podle adresy /admin/opravy.
// Kontrolní komise vše vidí (require_admin pustí jen GET), mění správci.

$oprLoad = function (int $id): array {
    require_admin();
    return opr_get($id) ?? not_found();
};
$oprQuoting = function (array $r): void {
    if (!opr_offers_editable($r)) {
        flash('Nabídky jdou měnit jen u opravy ve stavu Poptávka.', 'error');
        redirect('/admin/opravy/' . $r['id'] . '#vyber');
    }
};

// ---------- Postup ----------

$route('POST', '/admin/opravy/(\d+)/rozhoduje', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $who = isset(OPR_DECISIONS[post('decision')]) ? post('decision') : '';
    opr_steps_set($id, ['decision' => $who]);
    audit('Kdo rozhoduje o opravě', $r['title'] . ' · ' . OPR_DECISIONS[$who]);
    flash('Uloženo.');
    redirect('/admin/opravy/' . $id . '#postup');
});
$route('POST', '/admin/opravy/(\d+)/shromazdeni', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $eventId = (int) post('event_id');
    if ($e = opr_to_assembly($r, $eventId, post('motion'))) {
        flash($e, 'error');
        redirect('/admin/opravy/' . $id . '#postup');
    }
    audit('Oprava v programu shromáždění', $r['title']);
    flash('Bod je v programu shromáždění. Výsledek hlasování web převezme sám.');
    redirect('/admin/opravy/' . $id . '#postup');
});
$route('POST', '/admin/opravy/(\d+)/schvaleno', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $on = post('approved_on');
    if ($on !== '' && (!valid_date($on) || $on > date('Y-m-d'))) {
        flash('Zadejte den, kdy shromáždění opravu schválilo.', 'error');
    } else {
        opr_steps_set($id, ['approved_on' => $on]);
        audit('Schválení opravy shromážděním', $r['title'] . ' · ' . ($on !== '' ? $on : 'zrušeno'));
        flash('Uloženo.');
    }
    redirect('/admin/opravy/' . $id . '#postup');
});
// Postup pro obyvatele (oprdum_lib.php): výbor ho u každé opravy zapíná zvlášť, výchozí stav je vypnuto.
$route('POST', '/admin/opravy/(\d+)/ukazat', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $on = post('shown') === '1';
    opr_links_set($id, ['shown' => $on ? 1 : 0]);
    audit($on ? 'Oprava ukázaná obyvatelům' : 'Oprava skrytá obyvatelům', $r['title']);
    flash($on ? 'Obyvatelé teď vidí postup na stránce Opravy v domě.' : 'Obyvatelé už postup nevidí.');
    redirect('/admin/opravy/' . $id . '#sousede');
});
$route('GET', '/opravy', function () {
    require_login();
    if (!plan_has('opravy')) {
        not_found();
    }
    render('ext/opravy/dum', ['title' => 'Opravy v domě', 'list' => opr_public_list()]);
});
$route('POST', '/admin/opravy/(\d+)/objednano', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $on = post('ordered_on');
    if ($r['status'] !== 'poptavka' || !valid_date($on)) {
        flash($r['status'] !== 'poptavka' ? 'Oprava už je objednaná.' : 'Zadejte den objednání.', 'error');
    } else {
        q("UPDATE opr_repairs SET status = 'objednano', ordered_on = ?, updated_at = ? WHERE id = ?", [$on, date('Y-m-d H:i:s'), $id]);
        audit('Oprava objednána', $r['title']);
        flash('Oprava je objednaná. Nahrajte smlouvu do příloh a dejte vědět domu.');
    }
    redirect('/admin/opravy/' . $id . '#postup');
});

// ---------- Převzetí, vady a záruka ----------

$oprHandover = function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $s = opr_steps($id);
    $chosen = array_values(array_filter(opr_offers($id), fn($o) => $o['chosen']))[0] ?? null;
    $f = ['handover_on' => $s['handover_on'] ?: ($r['done_on'] ?: date('Y-m-d')), 'warranty_months' => $s['handover_on'] !== '' ? (string) (opr_months_between($s['handover_on'], $s['warranty_until']) ?: '') : (string) ((int) ($chosen['warranty_months'] ?? 0) ?: ''),
        'cost' => (float) $r['cost'] ? str_replace('.', ',', (string) round((float) $r['cost'], 2)) : '', 'defect' => [], 'due' => []];
    $errors = [];
    if ($GLOBALS['METHOD'] === 'POST') {
        $errors = opr_handover_save($r, $_POST);
        if (!$errors) {
            audit('Převzetí opravy', $r['title'] . ' · ' . post('handover_on'));
            flash('Převzetí je zapsané a oprava je hotová. Podepsaný protokol nahrajte do příloh.');
            redirect('/admin/opravy/' . $id . '#postup');
        }
        http_response_code(422);
        foreach (['handover_on', 'warranty_months', 'cost'] as $k) {
            $f[$k] = post($k);
        }
        foreach (['defect', 'due'] as $k) {
            $f[$k] = array_map(fn($v) => is_string($v) ? $v : '', (array) ($_POST[$k] ?? []));
        }
    }
    render('ext/opravy/prevzeti', ['title' => 'Převzetí opravy', 'r' => $r, 's' => $s, 'f' => $f, 'errors' => $errors, 'defects' => opr_defects($id)]);
};
$route('GET', '/admin/opravy/(\d+)/prevzeti', $oprHandover);
$route('POST', '/admin/opravy/(\d+)/prevzeti', $oprHandover);
$route('POST', '/admin/opravy/(\d+)/vada/(\d+)', function (int $id, int $defectId) use ($oprLoad) {
    $r = $oprLoad($id);
    $d = one('SELECT * FROM opr_defects WHERE id = ? AND repair_id = ?', [$defectId, $id]) ?? not_found();
    if (post('do') === 'smazat') {
        q('DELETE FROM opr_defects WHERE id = ?', [$defectId]);
        flash('Vada je smazaná.');
    } else {
        q('UPDATE opr_defects SET done_on = ? WHERE id = ?', [$d['done_on'] === '' ? date('Y-m-d') : '', $defectId]);
        flash($d['done_on'] === '' ? 'Vada je označená jako odstraněná.' : 'Vada je zase otevřená.');
    }
    audit('Vada u opravy', $r['title'] . ' · ' . mb_strimwidth((string) $d['text'], 0, 60, '…'));
    redirect('/admin/opravy/' . $id . '/prevzeti#vady');
});
$route('GET', '/admin/opravy/(\d+)/protokol', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    render('ext/opravy/protokol', ['title' => 'Předávací protokol – ' . $r['title'], 'r' => $r, 's' => opr_steps($id), 'defects' => opr_defects($id), 'choice' => opr_choice($id)]);
});

// ---------- Nabídky pomocí AI ----------

$oprRead = function (array $r, array $errors = []): never {
    $before = count(array_filter(opr_reads((int) $r['id']), fn($d) => $d['state'] === 'ceka'));
    [$n, $left, $err] = opr_read_waiting($r);
    $more = $left > 0 && $left < $before;   // stránka nabídek pokračuje ve čtení sama
    $errors = [...$errors, ...$err];
    if ($errors) {
        flash(implode(' ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? ' A další (' . (count($errors) - 5) . ').' : ''), 'error');
    }
    if ($n) {
        audit('Čtení nabídek k opravě (AI)', $r['title'] . ' · nabídek: ' . $n);
        $more || flash('Nabídky jsou přečtené. Porovnejte je s dokumenty a uložte.');
    }
    redirect('/admin/opravy/' . $r['id'] . ($more ? '/nabidky?cteni=1' : ($n || $left ? '/nabidky' : '#vyber')));
};
$route('POST', '/admin/opravy/(\d+)/nabidky/nahrat', function (int $id) use ($oprLoad, $oprQuoting, $oprRead) {
    $r = $oprLoad($id);
    $oprQuoting($r);
    if (!rzd_on()) {
        flash('Čtení dokumentů pomocí AI je na tomto webu vypnuté. Nabídku přidejte ručně.', 'error');
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    $errors = [];
    $n = 0;
    foreach (array_slice(uploaded_list('doc'), 0, OPR_READ_MAX) as $f) {
        $e = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) ? opr_read_add($id, (string) $f['name'], (string) file_get_contents($f['tmp_name'])) : 'Soubor „' . $f['name'] . '“ se nepodařilo nahrát, nejspíš je moc velký.';
        $e === null ? $n++ : $errors[] = $e;
    }
    if (!$n) {
        flash($errors ? implode(' ', $errors) : 'Vyberte aspoň jednu nabídku.', 'error');
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    $oprRead($r, $errors);
});
$route('GET', '/admin/opravy/(\d+)/nabidky', function (int $id) use ($oprLoad) {
    $r = $oprLoad($id);
    $docs = array_filter(opr_reads($id), fn($d) => $d['state'] !== 'hotovo');
    if (!$docs) {
        redirect('/admin/opravy/' . $id . '#vyber');
    }
    render('ext/opravy/nabidky_ai', ['title' => 'Přečtené nabídky', 'r' => $r, 'docs' => $docs, 'drafts' => opr_read_drafts($r), 'offers' => opr_offers($id)]);
});
$route('POST', '/admin/opravy/(\d+)/nabidky', function (int $id) use ($oprLoad, $oprQuoting, $oprRead) {
    $r = $oprLoad($id);
    $oprQuoting($r);
    $back = '/admin/opravy/' . $id . '/nabidky';
    switch (post('action')) {
        case 'read':
            $oprRead($r);
        case 'again':
        case 'remove':
            $d = opr_read($id, (int) post('doc')) ?? not_found();
            if ($d['state'] === 'hotovo') {
                not_found();
            }
            if (post('action') === 'again') {
                q("UPDATE opr_offer_docs SET state = 'ceka', data = '', note = '' WHERE id = ?", [$d['id']]);
                $oprRead($r);
            }
            opr_file_delete((int) $d['file_id']);
            q('DELETE FROM opr_offer_docs WHERE id = ?', [$d['id']]);
            flash('Nabídka „' . $d['original_name'] . '“ je smazaná.');
            redirect($back);
        case 'save':
            [$n, $errors] = opr_read_apply($r, is_array($_POST['o'] ?? null) ? $_POST['o'] : []);
            if ($errors) {
                flash(implode(' ', $errors), 'error');
            }
            if ($n) {
                audit('Nabídky k opravě z dokumentů', $r['title'] . ' · nabídek: ' . $n);
                flash('Uložené nabídky: ' . $n . '.');
            } elseif (!$errors) {
                flash('Nic jste nevybrali, seznam firem se nezměnil.', 'error');
            }
            redirect($errors || !$n ? $back : '/admin/opravy/' . $id . '#vyber');
        default:
            not_found();
    }
});
$route('POST', '/admin/opravy/(\d+)/srovnat', function (int $id) use ($oprLoad, $oprQuoting) {
    $r = $oprLoad($id);
    $oprQuoting($r);
    if (!rzd_on()) {
        flash('Čtení dokumentů pomocí AI je na tomto webu vypnuté.', 'error');
    } elseif ($e = opr_compare_run($r)) {
        flash($e, 'error');
    } else {
        audit('Srovnání nabídek k opravě (AI)', $r['title']);
        flash('Rozsah nabídek je srovnaný.');
    }
    redirect('/admin/opravy/' . $id . '#srovnani');
});
