<?php
declare(strict_types=1);

// AI blok G: výbor zkontroluje a opraví, co AI pomocník ví o domě (app/ext/aictx_lib.php), hlavně pravidla hlasování ze stanov.

$aictxPage = function () {
    require_admin();
    if (!ai_available()) {
        render('error', ['title' => 'Pravidla pro AI', 'message' => 'AI pomocník na tomto webu není zapnutý.']);
        return;
    }
    $error = '';
    $draft = null;
    if ($GLOBALS['METHOD'] === 'POST') {
        $action = post('action');
        if ($action === 'save') {
            aictx_rules_save((string) ($_POST['rules'] ?? ''));
            flash(trim((string) ($_POST['rules'] ?? '')) === '' ? 'Pravidla se zase načítají automaticky ze stanov.' : 'Pravidla hlasování jsou uložená. AI pomocník je od teď použije.');
            redirect('/admin/ai-pravidla');
        }
        if ($action === 'reset') {
            aictx_rules_save('');
            flash('Pravidla jsou znovu načtená ze stanov v Dokumentech.');
            redirect('/admin/ai-pravidla');
        }
        if ($action === 'ai') {
            @set_time_limit(120);
            $r = aictx_rules_summarize((string) ($_POST['rules'] ?? ''));
            if (isset($r['text'])) {
                $draft = $r['text'];
            } else {
                $error = $r['error'];
                $draft = (string) ($_POST['rules'] ?? '');
                http_response_code(422);
            }
        }
    }
    $rules = aictx_rules();
    render('ext/aictx/rules', ['title' => 'Pravidla pro AI', 'rules' => $rules, 'draft' => $draft, 'error' => $error, 'house' => aictx_house(),
        'houseOn' => setting_on('ai_house_context', true), 'doc' => $rules['doc'] ? one('SELECT id, title FROM documents WHERE id = ?', [(int) $rules['doc']]) : null]);
};
$route('GET', '/admin/ai-pravidla', $aictxPage);
$route('POST', '/admin/ai-pravidla', $aictxPage);
