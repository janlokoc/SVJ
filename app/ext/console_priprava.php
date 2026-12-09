<?php
declare(strict_types=1);

// Konzole provozovatele: Příprava webů za výbor (app/ext/priprava_lib.php). CSRF a přihlášení hlídá platform_console.php.

if ($PATH === '/priprava' && $METHOD === 'GET') {
    prep_schema();
    $enter = $_SESSION['prep_enter'] ?? null;
    unset($_SESSION['prep_enter']);
    render('ext/priprava/console', ['title' => 'Příprava webů', 'items' => prep_pending(), 'enter' => $enter,
        'sent' => pq("SELECT p.*, t.name FROM site_preps p JOIN tenants t ON t.slug = p.slug WHERE p.sent_at <> '' ORDER BY p.sent_at DESC LIMIT 10")->fetchAll()]);
    exit;
}
if ($METHOD === 'POST' && preg_match('~^/priprava/([a-z0-9][a-z0-9-]{1,38})/(vstup|stahnout|odeslat)$~', $PATH, $pm) && prep_open($pm[1])) {
    [, $slug, $do] = $pm;
    if ($do === 'vstup') {
        // Prohlížeč nedovolí formuláři přesměrovat na jinou adresu, proto odkaz ukážeme jako tlačítko (platí 2 minuty).
        $link = prep_entry_link($slug, (string) $super['email']);
        $_SESSION['prep_enter'] = $link ? ['slug' => $slug, 'link' => $link] : null;
        if (!$link) {
            flash('Web nemá aktivního správce, vstup nejde vytvořit.', 'error');
        }
    } elseif ($do === 'stahnout') {
        @set_time_limit(150);
        pq("UPDATE site_preps SET crawl_status = 'ceka' WHERE slug = ? AND crawl_status = 'chyba' AND old_web <> ''", [$slug]);
        $r = prep_crawl($slug, 90);
        flash(match ($r) {
            'hotovo' => 'Stahování ze starého webu je dokončené.',
            'pokracuje' => 'Část dokumentů je stažená; pokračujte tlačítkem znovu (nebo to v noci dokončí plánovač).',
            'chyba' => 'Starý web se nepodařilo načíst (adresa neodpovídá, nebo je za přihlášením).',
            default => 'Není co stahovat.',
        }, $r === 'chyba' ? 'error' : 'ok');
    } else {
        flash(prep_send($slug, (string) $super['email']) ? 'Odkaz na první přihlášení odešel výboru.' : 'Odkaz se nepodařilo odeslat (web nemá správce s tímto e-mailem).', 'ok');
    }
    redirect('/priprava#p-' . $slug);
}
