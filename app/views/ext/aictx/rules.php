<?php /** Pravidla pro AI (AI blok G). @var array $rules @var ?string $draft @var string $error @var string $house @var bool $houseOn @var ?array $doc */
$value = $draft ?? $rules['text']; ?>
<div class="wrap page narrow aictx-rules">
  <header class="page-head"><h1>Pravidla pro AI</h1>
    <p class="lead">Co AI pomocník výboru ví o domě, když píše oznámení, pozvánku nebo návrhy usnesení. Údaje se k zadání přidají samy; jména se posílají jen do podpisu pozvánky.</p></header>
  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif ?>
  <?php if (!$houseOn): ?><p class="callout">Údaje o domě má AI pomocník teď vypnuté (nastavení ai_house_context). Pravidla si tu můžete připravit, použijí se po zapnutí.</p><?php endif ?>

  <section class="card form">
    <h2>Pravidla hlasování ze stanov</h2>
    <?php if ($rules['manual']): ?>
      <p class="hint">Znění zkontroloval výbor (<?= e($rules['at']) ?>). AI ho použije přesně takto.</p>
      <?php if ($rules['stale']): ?><p class="callout">Stanovy v Dokumentech se od kontroly změnily. Zkontrolujte, zda pravidla stále platí, nebo je načtěte znovu.</p><?php endif ?>
    <?php elseif ($rules['text'] !== ''): ?>
      <p class="hint">Výtah vět o usnášeníschopnosti a většinách<?= $doc ? ' z dokumentu <a href="' . e(url('/soubor/' . $doc['id'])) . '">' . e($doc['title']) . '</a>' : '' ?>, sestavený bez AI. <strong>Zatím neověřený</strong> – zkontrolujte ho, případně opravte, a uložte.</p>
    <?php else: ?>
      <p class="callout">Ve stanovách jsme pravidla hlasování nenašli. Nahrajte stanovy do <a href="<?= url('/dokumenty') ?>">Dokumentů</a> jako PDF s textem, nebo pravidla napište sem, např. „- Shromáždění je usnášeníschopné za přítomnosti vlastníků s většinou hlasů (Čl. 12)“.</p>
    <?php endif ?>
    <?php if ($draft !== null && $error === ''): ?><p class="callout">Návrh od AI – zatím není uložený. Přečtěte ho, porovnejte se stanovami a uložte.</p><?php endif ?>
    <form method="post" action="<?= url('/admin/ai-pravidla') ?>">
      <?= csrf_field() ?>
      <label>Pravidla (každé na samostatném řádku, nejlépe s článkem stanov)
        <textarea name="rules" rows="12" maxlength="3000"><?= e($value) ?></textarea></label>
      <p class="actions">
        <button class="btn" name="action" value="save">Uložit pravidla</button>
        <button class="btn btn-ghost" name="action" value="ai">Zestručnit pomocí AI</button>
        <button class="btn btn-ghost" name="action" value="reset" formnovalidate>Načíst znovu ze stanov</button>
      </p>
      <p class="hint">Zestručnění pošle text z pole službě Claude (Anthropic) a počítá se jako jedno použití AI. Smazáním textu a uložením se pravidla zase načítají automaticky.</p>
    </form>
  </section>

  <?php /* Surový text pro AI (se značkami <dum>) výbor k práci nepotřebuje – je schovaný pod „Pro pokročilé“ (12/2026). */ ?>
  <details class="card aictx-advanced">
    <summary><strong>Pro pokročilé:</strong> přesný text, který AI pomocník o domě dostane</summary>
    <p class="hint">Sestaví se sám z názvu a adresy domu, počtu jednotek, funkcí z účtů v části <a href="<?= url('/admin/uzivatele') ?>">Uživatelé</a> (bez jmen), kontaktu na správu z <a href="<?= url('/admin/kontakty') ?>">Kontaktů</a> (skupina Správa a účetnictví) a z pravidel výše. Měnit ho nemusíte.</p>
    <pre class="aictx-preview"><?= e($house) ?></pre>
  </details>
</div>
