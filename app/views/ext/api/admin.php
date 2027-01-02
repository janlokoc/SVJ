<?php /* API a napojení: $keys, $new (právě vytvořený klíč, jen jednou), $log, $fails, $grants (aplikace připojené přihlášením). */
$grants ??= [];
$hooks ??= [];
$hookLog ??= [];
$base = absolute_url('/api/v1');
$docs = function_exists('platform_url') ? platform_url('/api') : ''; ?>
<div class="wrap page">
  <header class="page-head"><h1>API a napojení</h1>
    <p class="lead">Dvě různé cesty k datům domu: <strong>MCP</strong> je pro AI asistenta, kterého používá výbor – připojí se přihlášením, bez klíče. <strong>API</strong> je pro dodavatele a jejich programy, které web průběžně plní daty – každý dostane vlastní klíč. Jednorázový převod ze starého webu je na stránce <a href="<?= url('/admin/prevod') ?>">Převod ze starého webu</a>.</p></header>
  <?php if ($new !== ''): ?>
  <div class="card api-new">
    <h2>Nový klíč</h2>
    <p><strong>Zkopírujte si ho teď</strong> a předejte dodavateli bezpečně (ne ve stejném e-mailu jako adresu). Na webu se ukládá jen jeho otisk, znovu ho neuvidíte.</p>
    <p><input type="text" class="join-url" value="<?= e($new) ?>" readonly data-select-all aria-label="Nový klíč API"></p>
  </div>
  <?php endif ?>
  <div class="two-col api-ways">
    <section class="card" id="mcp">
      <h2>MCP – pro AI asistenta</h2>
      <p>Pro Claude, ChatGPT a další asistenty, kteří umějí vlastní konektor (MCP server). Asistentovi dáte jen tuto adresu; pošle Vás sem na web, přihlásíte se jako správce webu a zaškrtnete, co smí. <strong>Žádný klíč se nekopíruje</strong> – přihlášení běží přes moderní standard OAuth 2.1, stejný princip jako „Přihlásit se účtem Google“.</p>
      <p><input type="text" class="join-url" value="<?= e(absolute_url('/mcp')) ?>" readonly data-select-all aria-label="Adresa MCP serveru domu"> <button class="btn btn-small" type="button" data-copy="<?= e(absolute_url('/mcp')) ?>">Zkopírovat adresu</button></p>
      <p class="hint">Čtení (závady, termíny, dokumenty, revize…) je předvybrané, zápis povolujete zvlášť. Adresa se nevkládá do chatu, ale do nastavení asistenta (vlastní konektor); zda to asistent umí, záleží i na jeho tarifu. Níže: <a href="#asistent">připojené aplikace</a> a <a href="#zadani">vzorová zadání</a>. <?= help_link('api-a-mcp', 'Návod: připojení AI asistenta') ?></p>
    </section>
    <section class="card" id="api">
      <h2>API – pro dodavatele a programy</h2>
      <p>Pro odečtovou firmu, účetní program nebo správcovskou firmu, kteří posílají a čtou data strojově (REST API). Každému <a href="#novy">vytvoříte vlastní klíč</a>, který smí jen to, co mu zaškrtnete, a jde kdykoli zrušit.</p>
      <p><input type="text" class="join-url" value="<?= e($base) ?>" readonly data-select-all aria-label="Adresa REST API domu"> <button class="btn btn-small" type="button" data-copy="<?= e($base) ?>">Zkopírovat adresu</button></p>
      <p class="hint">Klíč se posílá v hlavičce <code>Authorization: Bearer swk_…</code>.<?php if ($docs !== ''): ?> <a href="<?= e($docs) ?>" target="_blank" rel="noopener">Dokumentace pro dodavatele</a>.<?php endif ?> Níže: <a href="#klice">klíče</a> a <a href="#volani">poslední volání</a>. <?= help_link('api-a-mcp', 'Návod: klíč pro dodavatele') ?></p>
    </section>
  </div>
  <section class="card" id="asistent">
    <h2>Připojené aplikace (MCP)</h2>
    <p class="hint">AI asistenti připojení přihlášením správce. Společné pro všechny správce webu – kterýkoli může aplikaci odpojit.</p>
    <?php if (!array_filter($grants, fn($g) => $g['scopes'] !== 'me:read')): ?><p class="empty">Zatím žádná aplikace.</p><?php else: ?>
    <table class="table"><thead><tr><th>Aplikace</th><th>Oprávnění</th><th>Naposledy použita</th><th></th></tr></thead><tbody>
      <?php foreach (array_filter($grants, fn($g) => $g['scopes'] !== 'me:read') as $g): $gOff = $g['revoked_at'] !== '' || $g['refresh_expires'] < date('Y-m-d H:i:s'); ?><tr<?= $gOff ? ' class="muted"' : '' ?>>
        <td data-label="Aplikace"><strong><?= e($g['client_name']) ?></strong><br><small class="muted">povolil(a) <?= e($g['user_name'] ?? '–') ?>, <?= e(cz_datetime($g['created_at'])) ?><?= $g['revoked_at'] !== '' ? ' · odpojena ' . e(cz_datetime($g['revoked_at'])) : ($gOff ? ' · připojení vypršelo' : '') ?></small></td>
        <td data-label="Oprávnění"><small><?= e(str_replace(' ', ', ', $g['scopes'])) ?></small></td>
        <td data-label="Naposledy použita"><?= $g['last_used_at'] !== '' ? e(cz_datetime($g['last_used_at'])) : '–' ?></td>
        <td data-label=""><?php if (!$gOff): ?><form method="post" action="<?= url('/admin/api') ?>" data-confirm="Odpojit aplikaci „<?= e($g['client_name']) ?>“? K datům domu se už nedostane."><?= csrf_field() ?><input type="hidden" name="do" value="disconnect"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn btn-small btn-ghost nowrap" type="submit">Odpojit</button></form><?php endif ?></td>
      </tr><?php endforeach ?>
    </tbody></table><?php endif ?>
  </section>
  <section class="card" id="osobni">
    <h2>Osobní přístup obyvatel</h2>
    <?php $persOn = setting('api_personal') !== '0'; $persN = count(array_filter($grants, fn($g) => $g['scopes'] === 'me:read' && $g['revoked_at'] === '' && $g['refresh_expires'] >= date('Y-m-d H:i:s'))); ?>
    <p>Obyvatel si může připojit vlastního AI asistenta a ptát se ho na údaje o svém bytě (záloha a stav plateb, poslední odečty, vyúčtování). Asistent vidí jen jednotky toho, kdo ho připojil – stejně jako stránka Můj byt – a nic nemůže měnit. Adresu a postup najde obyvatel na stránce Můj byt.</p>
    <p><strong><?= $persOn ? 'Zapnuto' : 'Vypnuto' ?></strong><?= $persOn ? ' · připojených aplikací obyvatel: ' . $persN : '' ?></p>
    <form method="post" action="<?= url('/admin/api') ?>"<?= $persOn ? ' data-confirm="Vypnout osobní přístup? Aplikace, které si obyvatelé připojili, přestanou fungovat."' : '' ?>><?= csrf_field() ?><input type="hidden" name="do" value="personal"><input type="hidden" name="on" value="<?= $persOn ? '0' : '1' ?>">
      <button class="btn btn-small btn-ghost" type="submit"><?= $persOn ? 'Vypnout osobní přístup' : 'Zapnout osobní přístup' ?></button></form>
  </section>
  <section class="card" id="webhooky">
    <h2>Webhooky – web dá vědět sám</h2>
    <p>Když se v domě něco stane (nová aktualita, dokument, termín, závada, hlasování), web zavolá adresu Vašeho dodavatele nebo automatizace (například n8n, Make, vlastní program správce). Příjemce se tak nemusí opakovaně ptát přes API. Zpráva obsahuje jen druh události, název a odkaz – žádná jména ani kontakty obyvatel.</p>
    <?php if (!empty($newHook)): ?>
    <div class="callout"><strong>Tajemství pro ověření podpisu – zkopírujte si ho teď:</strong>
      <p><input type="text" class="join-url" value="<?= e($newHook) ?>" readonly data-select-all aria-label="Tajemství webhooku"></p>
      <p class="hint">Předejte ho příjemci bezpečně. Každá zpráva nese hlavičku <code>X-SpolecnyWeb-Signature</code>; podle tajemství příjemce pozná, že ji poslal tento web. Znovu ho už neuvidíte.</p></div>
    <?php endif ?>
    <?php if ($hooks): ?>
    <table class="table"><thead><tr><th>Webhook</th><th>Události</th><th>Stav</th><th></th></tr></thead><tbody>
      <?php foreach ($hooks as $h): $hOn = (int) $h['active'] === 1; $hOk = (int) $h['last_status'] >= 200 && (int) $h['last_status'] < 300; ?><tr<?= $hOn ? '' : ' class="muted"' ?>>
        <td data-label="Webhook"><strong><?= e($h['name']) ?></strong><br><small class="muted"><?= e((string) parse_url((string) $h['url'], PHP_URL_HOST)) ?></small></td>
        <td data-label="Události"><small><?= e(implode(', ', array_map(fn($ev) => HOOK_EVENTS[$ev] ?? $ev, array_filter(explode(' ', (string) $h['events']))))) ?></small></td>
        <td data-label="Stav"><?php if (!$hOn): ?><span class="status">vypnutý</span><?php elseif ($h['last_at'] === ''): ?><span class="status">zatím nic neodešlo</span><?php elseif ($hOk): ?><span class="status status-done">doručuje</span><?php else: ?><span class="status status-new">nedaří se doručit</span><?php endif ?>
          <?php if ($h['last_at'] !== ''): ?><br><small class="muted">naposledy <?= e(cz_datetime($h['last_at'])) ?><?= !$hOk && $h['last_error'] !== '' ? ' · ' . e($h['last_error']) : '' ?><?= (int) $h['waiting'] ? ' · čeká zpráv: ' . (int) $h['waiting'] : '' ?></small><?php endif ?></td>
        <td data-label=""><div class="actions">
          <?php if ($hOn): ?><form method="post" action="<?= url('/admin/api') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="hook_test"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn btn-small btn-ghost nowrap" type="submit">Poslat zkušební zprávu</button></form><?php endif ?>
          <form method="post" action="<?= url('/admin/api') ?>"><?= csrf_field() ?><input type="hidden" name="do" value="hook_toggle"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><input type="hidden" name="on" value="<?= $hOn ? '0' : '1' ?>"><button class="btn btn-small btn-ghost nowrap" type="submit"><?= $hOn ? 'Vypnout' : 'Zapnout' ?></button></form>
          <form method="post" action="<?= url('/admin/api') ?>" data-confirm="Smazat webhook „<?= e($h['name']) ?>“? Čekající zprávy se zahodí."><?= csrf_field() ?><input type="hidden" name="do" value="hook_delete"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn btn-small btn-ghost nowrap" type="submit">Smazat webhook</button></form>
        </div></td>
      </tr><?php endforeach ?>
    </tbody></table>
    <?php else: ?><p class="empty">Zatím žádný webhook.</p><?php endif ?>
    <details class="api-edit" id="novy-webhook" data-create="Přidat webhook"><summary class="btn btn-small btn-ghost">Přidat webhook</summary>
      <form method="post" action="<?= url('/admin/api') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="hook_create">
        <label>Název (pro Vás) <input type="text" name="name" maxlength="100" placeholder="např. Správcovská firma – helpdesk"></label>
        <label>Adresa příjemce <input type="url" name="url" maxlength="500" required placeholder="https://"></label>
        <p class="hint">Jen adresa začínající https:// na veřejném serveru. Adresu Vám dá dodavatel nebo ji najdete v nástroji pro automatizaci (krok „Webhook“).</p>
        <fieldset class="checks"><legend>O čem má web dát vědět</legend>
          <?php foreach (HOOK_EVENTS as $ev => $evLabel): ?><label class="check"><input type="checkbox" name="events[]" value="<?= e($ev) ?>"> <span><?= e($evLabel) ?> <small class="muted"><code><?= e($ev) ?></code></small></span></label><?php endforeach ?>
        </fieldset>
        <button class="btn" type="submit">Přidat webhook</button>
      </form>
    </details>
    <p class="hint">Zpráva odchází do několika vteřin po změně v administraci, jinak při nejbližším běhu plánovače (obvykle do půl hodiny). Nedoručenou zprávu web zkouší znovu 5× během zhruba 15 hodin; po <?= HOOK_DISABLE_AFTER ?> neúspěších v řadě webhook vypne a pošle správcům e-mail.<?php if ($docs !== ''): ?> Tvar zprávy a ověření podpisu: <a href="<?= e($docs) ?>#webhooky" target="_blank" rel="noopener">dokumentace pro dodavatele</a>.<?php endif ?></p>
    <?php if ($hookLog): ?>
    <details><summary>Poslední zprávy</summary>
      <table class="table"><thead><tr><th>Kdy</th><th>Webhook</th><th>Událost</th><th>Výsledek</th></tr></thead><tbody>
        <?php foreach ($hookLog as $m): ?><tr>
          <td data-label="Kdy"><?= e(cz_datetime($m['created_at'])) ?></td><td data-label="Webhook"><?= e($m['hook_name'] ?? '–') ?></td><td data-label="Událost"><code><?= e($m['event']) ?></code></td>
          <td data-label="Výsledek"><?= $m['status'] === 'done' ? 'doručeno (' . (int) $m['http'] . ')' : ($m['status'] === 'failed' ? 'nedoručeno: ' . e($m['error']) : 'čeká' . ((int) $m['attempts'] ? ', pokusů ' . (int) $m['attempts'] . ': ' . e($m['error']) : '')) ?></td>
        </tr><?php endforeach ?>
      </tbody></table>
    </details>
    <?php endif ?>
  </section>
  <section class="card" id="zadani">
    <h2>Vzorová zadání pro AI asistenta (MCP)</h2>
    <p class="hint">Převod obsahu ze starého webu je na samostatné stránce <a href="<?= url('/admin/prevod') ?>">Převod ze starého webu</a>.</p>
    <p>Každé zadání je ve dvou variantách. <strong>MCP</strong>: v asistentovi (Claude, ChatGPT, Copilot…) přidejte vlastní MCP server (konektor) s adresou <code><?= e(absolute_url('/mcp')) ?></code> a přihlaste se – viz <a href="#mcp">MCP – pro AI asistenta</a>; zadání pak asistent nabízí i sám (MCP prompts). <strong>API</strong>: když máte MCP zakázané – asistent, který umí spouštět kód s přístupem na internet (např. Claude Code), si napíše skript a volá <code><?= e(absolute_url('/api/v1')) ?></code>; klíč mu dejte do proměnné prostředí <code>SVJ_API_KEY</code>, ne do konverzace. Klíč musí mít oprávnění uvedená u zadání. Údaje v hranatých závorkách doplňte.</p>
    <?php foreach (api_prompts_committee() as $pi => [$pTitle, $pScopes, $pText]): $pRest = api_prompt_rest($pText); ?>
    <details class="api-prompt"<?= $pi === 0 ? ' open' : '' ?>><summary><strong><?= e($pTitle) ?></strong> <small class="muted">oprávnění: <?= e(implode(', ', $pScopes)) ?></small></summary>
      <p class="h-small">Přes MCP</p>
      <textarea readonly rows="7" aria-label="Zadání přes MCP: <?= e($pTitle) ?>"><?= e($pText) ?></textarea>
      <p class="actions"><button class="btn btn-small" type="button" data-copy="<?= e($pText) ?>">Zkopírovat zadání pro MCP</button></p>
      <p class="h-small">Přes API (bez MCP)</p>
      <textarea readonly rows="7" aria-label="Zadání přes API: <?= e($pTitle) ?>"><?= e($pRest) ?></textarea>
      <p class="actions"><button class="btn btn-small btn-ghost" type="button" data-copy="<?= e($pRest) ?>">Zkopírovat zadání pro API</button></p>
    </details>
    <?php endforeach ?>
  </section>
  <form method="post" action="<?= url('/admin/api') ?>" class="card form" id="novy" data-create="Vytvořit klíč (API)">
    <?= csrf_field() ?><input type="hidden" name="do" value="create">
    <h2>Vytvořit klíč (API)</h2>
    <label>Pro koho (název) <input type="text" name="name" maxlength="100" required placeholder="např. Techem – odečty, Účetní Nováková"></label>
    <fieldset class="checks"><legend>Co smí</legend>
      <?php foreach (API_SCOPES as $k => $label): ?><label class="check"><input type="checkbox" name="scopes[]" value="<?= e($k) ?>"> <span><code><?= e($k) ?></code> <small><?= e($label) ?></small></span></label><?php endforeach ?>
    </fieldset>
    <label>Jen z IP adres dodavatele (nepovinné) <input type="text" name="ips" placeholder="203.0.113.10, 198.51.100.0/24"></label>
    <label>Platnost <select name="ttl"><?php foreach (API_KEY_TTL as $th => $tl): ?><option value="<?= $th ?>"<?= $th === API_KEY_TTL_DEFAULT ? ' selected' : '' ?>><?= e(api_key_ttl_label($th)) ?></option><?php endforeach ?></select>
      <small>Předvolený je 1 rok – hodí se pro odečtovou firmu nebo účetní. Pro jednorázovou práci vyberte kratší platnost; klíč po vypršení sám přestane platit a v seznamu níže uvidíte, do kdy platí.</small></label>
    <div class="actions"><button class="btn" type="submit">Vytvořit klíč</button></div>
  </form>
  <section class="card" id="klice">
    <h2>Klíče (API)</h2>
    <p class="hint">Hodnotu klíče po vytvoření už nikdo neuvidí (ukládá se jen otisk). Seznam je společný pro všechny správce webu.</p>
    <?php if (!$keys): ?><p class="empty">Zatím žádný klíč.</p><?php else: ?>
    <table class="table"><thead><tr><th>Název</th><th>Platnost</th><th>Oprávnění</th><th>Naposledy použit</th><th></th></tr></thead><tbody>
      <?php foreach ($keys as $k): $kExp = api_key_expiry_info($k); ?><tr<?= $k['revoked_at'] !== '' ? ' class="muted"' : '' ?>>
        <td data-label="Název"><strong><?= e($k['name']) ?></strong> <small class="muted"><code><?= e($k['prefix']) ?>…</code></small><?= $k['ips'] !== '' ? '<br><small class="muted">jen z ' . e($k['ips']) . '</small>' : '' ?></td>
        <td data-label="Platnost"><?php if ($kExp['state'] === 'expired'): ?><span class="status status-new"><?= e($kExp['text']) ?></span><?php elseif ($kExp['state'] === 'soon'): ?><span class="status status-in_progress"><?= e($kExp['text']) ?></span><br><small class="muted"><?= e(cz_datetime($k['expires_at'])) ?> · prodloužíte v „Upravit oprávnění“</small><?php else: ?><?= e($kExp['text']) ?><?php endif ?></td>
        <td data-label="Oprávnění"><small><?= e(str_replace(' ', ', ', $k['scopes'])) ?></small>
          <?php if ($k['revoked_at'] === ''): $kScopes = explode(' ', (string) $k['scopes']); ?><details class="api-edit"><summary>Upravit oprávnění</summary>
            <form method="post" action="<?= url('/admin/api') ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="update"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
              <fieldset class="checks"><legend>Co smí</legend><?php foreach (API_SCOPES as $sk => $sl): ?><label class="check"><input type="checkbox" name="scopes[]" value="<?= e($sk) ?>"<?= in_array($sk, $kScopes, true) ? ' checked' : '' ?>> <span><code><?= e($sk) ?></code> <small><?= e($sl) ?></small></span></label><?php endforeach ?></fieldset>
              <label>Jen z IP adres (nepovinné) <input type="text" name="ips" value="<?= e($k['ips']) ?>"></label>
              <label>Platnost <select name="ttl"><option value="keep">ponechat (<?= $k['expires_at'] !== '' ? 'do ' . e(cz_datetime($k['expires_at'])) : 'bez omezení' ?>)</option><?php foreach (API_KEY_TTL as $th => $tl): ?><option value="<?= $th ?>"><?= $th ? 'prodloužit: ' . e($tl) . ' od teď' : e($tl) ?></option><?php endforeach ?></select></label>
              <button class="btn btn-small" type="submit">Uložit oprávnění</button></form></details><?php endif ?></td>
        <td data-label="Naposledy použit"><?= $k['last_used_at'] !== '' ? e(cz_datetime($k['last_used_at'])) : '–' ?></td>
        <td data-label=""><?php if ($k['revoked_at'] === ''): ?><form method="post" action="<?= url('/admin/api') ?>" data-confirm="Zrušit klíč „<?= e($k['name']) ?>“? Dodavatel přestane posílat data."><?= csrf_field() ?><input type="hidden" name="do" value="revoke"><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><button class="btn btn-small btn-ghost nowrap" type="submit">Zrušit klíč</button></form><?php else: ?><small>zrušen <?= e(cz_date($k['revoked_at'])) ?></small><?php endif ?></td>
      </tr><?php endforeach ?>
    </tbody></table><?php endif ?>
  </section>
  <section class="card" id="volani">
    <h2>Poslední volání (API i MCP)</h2>
    <?php if ($fails): ?><p class="callout">Neplatné pokusy za 7 dní: <strong><?= $fails ?></strong>. Po 10 za hodinu web adresu na hodinu zablokuje a pošle správcům webu e-mail.</p><?php endif ?>
    <?php if (!$log): ?><p class="empty">Zatím žádné.</p><?php else: ?>
    <table class="table"><thead><tr><th>Kdy</th><th>Klíč / aplikace</th><th>Adresa</th><th>Výsledek</th></tr></thead><tbody>
      <?php foreach ($log as $l): ?><tr><td data-label="Kdy"><?= e(cz_datetime($l['at'])) ?></td><td data-label="Klíč"><?= e($l['key_name'] ?? '–') ?> <small class="muted"><?= e($l['ip']) ?></small></td>
        <td data-label="Adresa"><code><?= e($l['method'] . ' ' . $l['path']) ?></code></td><td data-label="Výsledek"><?= $l['ok'] ? (int) $l['status'] : '<strong>' . (int) $l['status'] . '</strong>' ?> <?= e($l['note']) ?></td></tr><?php endforeach ?>
    </tbody></table><?php endif ?>
  </section>
</div>
