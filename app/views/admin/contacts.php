<div class="wrap page">
  <header class="page-head row"><h1>Kontakty</h1><span class="actions"><a class="btn" href="<?= url('/admin/kontakty/novy') ?>">+ Nový kontakt</a> <a class="btn btn-ghost" href="<?= url('/admin/kontakty/tisk') ?>">Vytisknout</a></span></header>
  <?php /* Výbor a kontrolní komise z účtů s funkcí (12/2026): výbor tu jen zapíná zveřejnění telefonu a e-mailu. */
    $people = $people ?? [];
    $reviews = array_filter($people, fn($p) => trim((string) ($p['review'] ?? '')) !== '');
    $looseBoard = array_filter($contacts, fn($c) => $c['grp'] === 'vybor'); ?>
  <?php $isObor = function_exists('obor') && obor() !== ''; if (!$isObor): /* spolek zapisuje vedení mezi kontakty, funkce v účtech nemá */ ?>
  <section class="card" id="vybor">
    <h2>Výbor a kontrolní komise</h2>
    <p class="hint">Seznam se sestavuje z uživatelů s funkcí. Člena přidáte nebo odeberete v <a href="<?= url('/admin/uzivatele') ?>">Uživatelích</a> volbou „Kdo to je“; funkce se bere z jeho účtu. Tady jen určíte, zda je na stránce Kontakty vidět jeho telefon a e-mail – bez zaškrtnutí se nezveřejní.</p>
    <?php foreach ($reviews as $p): ?>
      <div class="card card-soft contact-review">
        <p><strong>K ověření – <?= e($p['name']) ?>:</strong> <?= nl2br(e(trim((string) $p['review']))) ?></p>
        <div class="actions"><a class="btn btn-small" href="<?= url('/admin/uzivatele/' . (int) $p['id']) ?>">Upravit funkci v účtu</a>
          <form method="post" action="<?= url('/admin/kontakty/overeno/' . (int) $p['id']) ?>"><?= csrf_field() ?><button class="btn btn-small btn-ghost" type="submit">Funkce v účtu je správně</button></form></div>
      </div>
    <?php endforeach ?>
    <?php if (!$people): ?>
      <p>Zatím nikdo nemá funkci ve výboru ani v kontrolní komisi. Otevřete v <a href="<?= url('/admin/uzivatele') ?>">Uživatelích</a> účet člena a zvolte „Člen výboru“, „Předseda výboru“ nebo „Člen kontrolní komise“.</p>
    <?php else: ?>
    <form method="post" action="<?= url('/admin/kontakty/vybor') ?>" class="form">
      <?= csrf_field() ?>
      <table class="table board-table">
        <thead><tr><th>Jméno a funkce</th><th>Telefon na webu</th><th>E-mail na webu</th><th>Poznámka</th></tr></thead>
        <tbody>
        <?php foreach ($people as $p): $i = (int) $p['id']; ?>
          <tr>
            <td data-label="Jméno a funkce"><a href="<?= url('/admin/uzivatele/' . $i) ?>"><strong><?= e($p['name']) ?></strong></a><br><small><?= e(POSITIONS[$p['position']] ?? '') ?></small></td>
            <td data-label="Telefon na webu"><label class="check"><input type="checkbox" name="b[<?= $i ?>][show_phone]" value="1"<?= !empty($p['show_phone']) ? ' checked' : '' ?>> zveřejnit</label>
              <input type="tel" name="b[<?= $i ?>][phone]" value="<?= e((string) ($p['pub_phone'] ?? '')) ?>" placeholder="<?= e($p['phone'] !== '' ? $p['phone'] . ' (z účtu)' : 'v účtu není') ?>" aria-label="Jiný telefon pro Kontakty"></td>
            <td data-label="E-mail na webu"><label class="check"><input type="checkbox" name="b[<?= $i ?>][show_email]" value="1"<?= !empty($p['show_email']) ? ' checked' : '' ?>> zveřejnit</label>
              <input type="email" name="b[<?= $i ?>][email]" value="<?= e((string) ($p['pub_email'] ?? '')) ?>" placeholder="<?= e($p['email'] . ' (z účtu)') ?>" aria-label="Jiný e-mail pro Kontakty"></td>
            <td data-label="Poznámka"><input type="text" name="b[<?= $i ?>][note]" value="<?= e((string) ($p['note'] ?? '')) ?>" maxlength="255" placeholder="Např. vchod B"></td>
          </tr>
        <?php endforeach ?>
        </tbody>
      </table>
      <p class="hint">Prázdné pole = telefon nebo e-mail z účtu (šedý text). Jiný údaj vyplňte jen tehdy, když má být na webu jiný, např. společná adresa výboru.</p>
      <div class="actions"><button class="btn" type="submit">Uložit kontakty výboru</button></div>
    </form>
    <?php endif ?>
  </section>
  <h2>Ostatní kontakty</h2>
  <?php endif ?>
  <?php if (!$contacts): ?><?= empty_state(['icon' => 'phone', 'title' => $isObor ? 'Tady budou kontakty na vedení' : 'Tady budou další důležité kontakty', 'text' => $isObor ? 'Zapište ' . OBORY[obor()]['head'] . ' nebo jiného člena vedení. Členové je najdou na stránce Kontakty.' : 'Správce domu, účetní a havarijní služby. Obyvatelé je najdou na stránce Kontakty.',
    'rows' => $isObor ? ['Předseda', 'Jednatel', 'Pokladník'] : ['Správce', 'Účetní', 'Havárie'], 'href' => '/admin/kontakty/novy', 'label' => 'Přidat první kontakt', 'wait' => 'Kontakty přidává výbor.']) ?><?php else: ?>
  <?php if ($looseBoard && !$isObor): ?><p class="hint">Kontakty označené „ruční kontakt výboru“ se nepodařilo spárovat s žádným účtem s funkcí (jiné jméno i e-mail). Na stránce Kontakty jsou dál ve výboru. Má-li člověk účet, nastavte mu v Uživatelích funkci a upravte zde jméno nebo e-mail podle účtu – kontakt se pak převede sám. Pokud účet mít nebude, můžete kontakt ponechat.</p><?php endif ?>
  <table class="table">
    <thead><tr><th>Jméno</th><th>Skupina</th><th>Funkce</th><th>Telefon</th><th>E-mail</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($contacts as $c): ?>
      <tr>
        <td data-label="Jméno"><a href="<?= url('/admin/kontakty/' . $c['id']) ?>"><strong><?= e($c['name']) ?></strong></a><?= $c['grp'] === 'vybor' ? ' <span class="tag tag-pin">ruční kontakt výboru – bez účtu</span>' : '' ?></td>
        <td data-label="Skupina"><?= CONTACT_GROUPS[$c['grp']] ?></td><td data-label="Funkce"><?= e($c['role']) ?></td>
        <td data-label="Telefon"><?= e($c['phone']) ?></td><td data-label="E-mail"><?= e($c['email']) ?></td>
        <td class="t-actions"><a href="<?= url('/admin/kontakty/' . $c['id']) ?>">Upravit</a><?= row_delete('/admin/kontakty/' . $c['id'] . '/smazat', 'Opravdu smazat kontakt „' . $c['name'] . '“?', $c['name'], 'Smazat kontakt') ?></td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <?php endif ?>

  <section class="card" id="havarie">
    <h2>Pravidla havarijního servisu</h2>
    <form method="post" action="<?= url('/admin/kontakty/havarie') ?>" class="form">
      <?= csrf_field() ?>
      <label>Text pod havarijními čísly na stránce Kontakty <textarea name="emergency_note" rows="5"><?= e(setting('emergency_note')) ?></textarea></label>
      <?php $aiTarget = 'textarea[name=emergency_note]'; $aiTasks = ['polish', 'shorten']; $aiContext = ''; $aiFields = []; $aiOutput = null; require __DIR__ . '/_ai.php'; ?>
      <p class="hint">Například kdo smí havarijní servis objednat a kdo platí neschválený výjezd. Samotná havarijní čísla přidáte jako nový kontakt ve skupině Havarijní servis.</p>
      <div class="actions"><button class="btn" type="submit">Uložit pravidla</button></div>
    </form>
  </section>
</div>
