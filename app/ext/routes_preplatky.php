<?php
// Hlídač přeplatků (app/ext/preplatky_lib.php). Edice Premium podle adresy /admin/preplatky.
// Kontrolní komise vše vidí (require_admin pustí jen GET), nahrává a vyřizuje správce.

$hlpRead = function (array $errors = []): never {
    $before = count(hlp_docs('ceka'));
    [$n, $left, $err] = hlp_read_waiting();
    $more = $left > 0 && $left < $before;   // stránka dokladů pokračuje sama (?cteni=1)
    $errors = [...$errors, ...$err];
    if ($errors) {
        flash(implode(' ', array_slice($errors, 0, 5)) . (count($errors) > 5 ? ' A další (' . (count($errors) - 5) . ').' : ''), 'error');
    }
    if ($n) {
        audit('Čtení dokladů (AI), hlídač přeplatků', 'dokladů: ' . $n);
        $more || flash('Doklady jsou přečtené. Zkontrolujte je a uložte.');
    }
    redirect('/admin/preplatky' . ($more ? '/doklady?cteni=1' : (hlp_docs() ? '/doklady' : '')));
};

$route('GET', '/admin/preplatky', function () {
    require_admin();
    $rows = hlp_rows();
    $states = hlp_states();
    $all = hlp_findings($rows);
    render('ext/preplatky/page', ['title' => 'Hlídač přeplatků', 'rows' => $rows, 'open' => array_values(array_filter($all, fn($f) => !isset($states[$f['key']]))), 'closed' => $states,
        'lifts' => hlp_lifts($rows), 'todo' => count(hlp_docs('ceka')) + count(hlp_docs('navrh')) + count(hlp_docs('chyba')), 'docs' => count(hlp_docs()), 'saved' => hlp_saved()]);
});
$route('POST', '/admin/preplatky/nahrat', function () use ($hlpRead) {
    require_admin();
    if (!rzd_on()) {
        flash('Čtení dokumentů pomocí AI je na tomto webu vypnuté. Fakturu zapište ručně ve Fakturách a výdajích, hlídač ji najde.', 'error');
        redirect('/admin/preplatky');
    }
    $errors = [];
    $n = 0;
    foreach (array_slice(uploaded_list('doc'), 0, 20) as $f) {
        $e = $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) ? hlp_doc_add((string) $f['name'], (string) file_get_contents($f['tmp_name'])) : 'Soubor „' . $f['name'] . '“ se nepodařilo nahrát, nejspíš je moc velký.';
        $e === null ? $n++ : $errors[] = $e;
    }
    if (!$n) {
        flash($errors ? implode(' ', $errors) : 'Vyberte aspoň jednu fakturu nebo smlouvu.', 'error');
        redirect('/admin/preplatky');
    }
    $hlpRead($errors);
});
$route('GET', '/admin/preplatky/doklady', function () {
    require_admin();
    render('ext/preplatky/doklady', ['title' => 'Nahrané doklady', 'docs' => hlp_docs()]);
});
$route('POST', '/admin/preplatky/doklady', function () use ($hlpRead) {
    require_admin();
    $do = post('action');
    if ($do === 'read') {
        $hlpRead();
    }
    if ($do === 'save') {
        [$n, $errors] = hlp_confirm(is_array($_POST['d'] ?? null) ? $_POST['d'] : []);
        if ($errors) {
            flash(implode(' ', array_slice($errors, 0, 5)), 'error');
        }
        if ($n) {
            audit('Doklady v hlídači přeplatků', 'potvrzeno: ' . $n);
            flash('Uložené doklady: ' . $n . '.');
        }
        redirect('/admin/preplatky' . ($errors ? '/doklady' : ''));
    }
    $d = hlp_doc(post('doc')) ?? not_found();
    if ($do === 'again') {
        q("UPDATE hlp_docs SET state = 'ceka', note = '' WHERE id = ?", [$d['id']]);
        $hlpRead();
    }
    if ($do !== 'remove') {
        not_found();
    }
    hlp_doc_delete($d);
    audit('Smazání dokladu, hlídač přeplatků', (string) $d['original_name']);
    flash('Doklad „' . $d['original_name'] . '“ je smazaný.');
    redirect('/admin/preplatky/doklady');
});
// Druhá možnost bez kreditu: doklady opíše vlastní AI asistent výboru. Klíč smí jen poslat opis a platí 24 hodin.
$route('GET', '/admin/preplatky/asistent', function () {
    require_admin();
    $new = $_SESSION['hlp_key'] ?? '';
    unset($_SESSION['hlp_key']);
    render('ext/preplatky/asistent', ['title' => 'Vlastní AI asistent', 'new' => $new, 'key' => api_task_key(API_COSTS_KEY), 'prompt' => array_column(api_prompts(), 2, 3)['faktury-pro-hlidac-preplatku']]);
});
$route('POST', '/admin/preplatky/asistent', function () {
    $me = require_admin();
    if ($old = api_task_key(API_COSTS_KEY)) {
        api_key_revoke((int) $old['id']);
    }
    if (post('do') === 'key') {
        [, $_SESSION['hlp_key']] = api_key_create(API_COSTS_KEY, API_ONE_TASK_KEYS[API_COSTS_KEY], '', (int) $me['id']);
    } else {
        flash('Asistent je odpojený.');
    }
    redirect('/admin/preplatky/asistent');
});
$route('GET', '/admin/preplatky/soubor/([a-f0-9]{16})', function (string $id) {
    require_admin();
    $d = hlp_doc($id) ?? not_found();
    opr_ready();
    opr_send_file((string) $d['filename'], (string) $d['original_name']);
});
$route('GET', '/admin/preplatky/dopis/([a-z]+:[a-f0-9]{16})', function (string $key) {
    require_admin();
    $f = hlp_find($key) ?? not_found();
    $sup = null;
    foreach (all('SELECT name, email FROM suppliers') as $s) {
        $sup = hlp_firm((string) $s['name']) === hlp_firm($f['supplier']) ? $s : $sup;
    }
    render('ext/preplatky/dopis', ['title' => 'Dopis dodavateli', 'f' => $f, 'text' => hlp_letter($f), 'email' => (string) ($sup['email'] ?? '')]);
});
$route('POST', '/admin/preplatky/vyridit', function () {
    require_admin();
    $f = hlp_find(post('key')) ?? not_found();
    $state = isset(HLP_STATES[post('state')]) ? post('state') : not_found();
    $raw = trim(post('saved'));
    $saved = $raw === '' ? 0.0 : modf_number($raw);
    if ($state === 'vyreseno' && ($saved === null || $saved < 0 || $saved > 1e8)) {
        flash('Ušetřenou částku zadejte jako číslo v korunách.', 'error');
        redirect('/admin/preplatky');
    }
    hlp_close($f, $state, $state === 'vyreseno' ? (float) $saved : 0);
    audit('Hlídač přeplatků: ' . HLP_STATES[$state], $f['supplier'] . ' · ' . $f['title']);
    flash($state === 'vyreseno' ? 'Uloženo mezi vyřešené.' : 'Uloženo. Web se ozve, až přijde doklad s jinou cenou.');
    redirect('/admin/preplatky');
});
$route('POST', '/admin/preplatky/vratit', function () {
    require_admin();
    hlp_ready();
    q('DELETE FROM hlp_states WHERE fkey = ?', [post('key')]);
    flash('Nález je zpátky mezi otevřenými, pokud pro něj doklady pořád jsou.');
    redirect('/admin/preplatky');
});
