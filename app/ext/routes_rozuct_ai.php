<?php
// Vyúčtování z dokumentů: nahrání, čtení pomocí AI a potvrzení návrhu. Logika: app/ext/rozuct_ai_lib.php.

$rzdLoad = function (int $id, bool $write): array {
    require_admin();
    $s = modf_settlement($id) ?? not_found();
    $c = rzu_get($id) ?? not_found();
    if ($write && $s['published_at'] !== '') {
        flash('Vyúčtování už je zveřejněné, výpočet v něm nejde měnit.', 'error');
        redirect('/admin/vyuctovani/' . $id . '/vypocet');
    }
    return [$s, $c, array_column(all_units(), null, 'id')];
};
/** Přečte jeden čekající dokument a pošle výbor na návrh; dokud něco čeká a čtení postupuje, stránka návrhu pokračuje sama (?cteni=1). */
$rzdRead = function (array $s, array $c, array $units, array $errors = []): never {
    $base = '/admin/vyuctovani/' . $s['id'] . '/vypocet';
    $before = count(array_filter(rzd_docs((int) $s['id']), fn($d) => $d['state'] === 'ceka'));
    [$n, $left, $err] = rzd_read_waiting($s, $c, $units);
    $more = $left > 0 && $left < $before;
    $errors = [...$errors, ...$err];
    if ($errors) {
        flash(implode(' ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? ' A další (' . (count($errors) - 5) . ').' : ''), 'error');
    }
    if ($n) {
        audit('Čtení podkladů k vyúčtování (AI)', $s['title'] . ' · dokumentů: ' . $n);
        $more || flash('Dokumenty jsou přečtené. Zkontrolujte návrh a vložte, co sedí.');
    }
    redirect($more ? $base . '/navrh?cteni=1' : ($n || $left || $before > 1 ? $base . '/navrh' : $base . '#doklady'));
};

$route('POST', '/admin/vyuctovani/(\d+)/vypocet/doklady', function (int $id) use ($rzdLoad, $rzdRead) {
    [$s, $c, $units] = $rzdLoad($id, true);
    $f = $_FILES['doc'] ?? null;
    $errors = [];
    $n = 0;
    foreach (is_array($f['name'] ?? null) ? array_slice($f['name'], 0, 20, true) : [] as $i => $name) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $e = $f['error'][$i] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'][$i]) ? rzd_add($id, (string) $name, (string) file_get_contents($f['tmp_name'][$i])) : 'Soubor „' . $name . '“ se nepodařilo nahrát, nejspíš je moc velký.';
        $e === null ? $n++ : $errors[] = $e;
    }
    if (!$n) {
        flash($errors ? implode(' ', $errors) : 'Vyberte aspoň jeden dokument.', 'error');
        redirect('/admin/vyuctovani/' . $id . '/vypocet#doklady');
    }
    if (!rzd_on()) {
        flash('Dokumenty jsou uložené. Čtení pomocí AI je na tomto webu vypnuté.', 'error');
        redirect('/admin/vyuctovani/' . $id . '/vypocet#doklady');
    }
    $rzdRead($s, $c, $units, $errors);
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/navrh', function (int $id) use ($rzdLoad) {
    [$s, $c, $units] = $rzdLoad($id, false);
    $docs = rzd_docs($id);
    if (!$docs) {
        redirect('/admin/vyuctovani/' . $id . '/vypocet#doklady');
    }
    render('ext/rozuct/navrh', ['title' => 'Podklady z dokumentů', 's' => $s, 'c' => $c, 'units' => $units, 'docs' => array_column($docs, null, 'id'), 'm' => rzd_merge($s, $c, $units, $docs)]);
});
$route('POST', '/admin/vyuctovani/(\d+)/vypocet/navrh', function (int $id) use ($rzdLoad, $rzdRead) {
    [$s, $c, $units] = $rzdLoad($id, true);
    $back = '/admin/vyuctovani/' . $id . '/vypocet';
    switch (post('action')) {
        case 'read':
            $rzdRead($s, $c, $units);
        case 'remove':
        case 'again':
            $d = rzd_doc($id, (int) post('doc')) ?? not_found();
            if (post('action') === 'again') {
                q("UPDATE rzu_docs SET state = 'ceka', data = '', note = '' WHERE id = ?", [$d['id']]);
                $rzdRead($s, $c, $units);
            }
            rzd_remove($d);
            flash('Dokument „' . $d['original_name'] . '“ je smazaný. Čísla, která jste z něj už vložili, zůstala.');
            redirect($back . (rzd_docs($id) ? '/navrh' : '#doklady'));
        case 'apply':
            $docs = rzd_docs($id);
            $m = rzd_merge($s, $c, $units, $docs);
            $costs = array_map('intval', array_filter((array) ($_POST['cost'] ?? []), 'is_scalar'));
            [$c, $ns, $nv] = rzd_apply($c, $m, $costs, array_values(array_filter((array) ($_POST['col'] ?? []), 'is_string')));
            rzd_remember($docs, $costs);
            if (!$ns && !$nv) {
                flash('Nic jste nevybrali, výpočet se nezměnil.', 'error');
                redirect($back . '/navrh');
            }
            rzu_update($id, $c);
            audit('Vložení podkladů z dokumentů', $s['title'] . ' · služeb: ' . $ns . ', údajů jednotek: ' . $nv);
            flash('Vloženo: náklady služeb ' . $ns . ', údaje jednotek ' . $nv . '. Co ještě chybí, ukáže kontrola dole.');
            redirect($back . '#vysledek');
        default:
            not_found();
    }
});
$route('GET', '/admin/vyuctovani/(\d+)/vypocet/doklad/(\d+)', function (int $id, int $doc) use ($rzdLoad, $modfSendFile) {
    $rzdLoad($id, false);
    $d = rzd_doc($id, $doc) ?? not_found();
    $modfSendFile((string) $d['filename'], (string) $d['original_name']);
});
