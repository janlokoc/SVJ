<?php /* Stav plateb z účetnictví (12/2026 přesunuto z Plateb na jednotku): vložení řádků (POST /admin/platby, action=import),
   odkazy na POHODU, tabulku dokladů a import souboru s přiřazením sloupců níže na stránce. Jen s funkcí Platby na jednotku. */
$firstUnit = one('SELECT * FROM units ORDER BY entrance, number + 0, number LIMIT 1');
$example = $firstUnit ? unit_name($firstUnit) : '12A/1'; ?>
<section class="card" id="z-uctu">
  <h2>Stav plateb z účetnictví</h2>
  <p>Zvolte, v jaké podobě údaje máte. Po nahrání je uvidíte v <a href="<?= url('/admin/platby') ?>">Platbách na jednotku</a>.</p>
  <ul class="plain acct-ways">
    <li><a href="#nahrat">Řádky z tabulky</a> – jednotka, měsíční záloha, stav účtu a variabilní symbol (vložíte níže).</li>
    <li><a href="#pohoda">Export z POHODY</a> – předpisy záloh po položkách a přijaté platby.</li>
    <li><a href="#tabulka">Tabulka dokladů z jiného programu</a> – pohledávky a platby, kniha pohledávek.</li>
    <li><a href="#import">Soubor s vlastními sloupci</a> (CSV nebo XLSX) – sloupce přiřadíte sami.</li>
  </ul>
  <form method="post" action="<?= url('/admin/platby') ?>" class="form" id="nahrat">
    <?= csrf_field() ?><input type="hidden" name="action" value="import">
    <h3>Řádky z tabulky</h3>
    <label>Řádky ve tvaru: <?= e(ACCOUNTS_IMPORT_FORMAT) ?>
      <textarea name="text" rows="6" required placeholder="<?= e($example . ' ; 4 250 ; -1 200 ; 4801') ?>&#10;… záporný stav = nedoplatek, kladný = přeplatek"></textarea></label>
    <p class="hint">Zkopírujte sloupce z Excelu nebo exportu účetního programu (oddělené středníkem nebo tabulátorem). Jednotka se pozná podle označení (<?= e($example) ?>). Nahrané jednotky se přepíší, ostatní zůstanou.</p>
    <label>Stav platí ke dni <input type="date" name="as_of" value="<?= date('Y-m-d') ?>" required></label>
    <div class="actions"><button class="btn" type="submit">Nahrát řádky</button>
      <a href="<?= asset(ACCOUNTS_SAMPLE) ?>" download>Stáhnout vzorový soubor (CSV)</a></div>
    <details class="acc-more"><summary>Co přesně má v řádcích být</summary>
      <ul>
        <li><strong>Jednotka</strong> – označení stejné jako na webu, např. <?= e($example) ?>. Řádek s jednotkou, kterou web nezná, se přeskočí a po nahrání Vám vypíšeme, který to byl.</li>
        <li><strong>Měsíční záloha</strong> a <strong>stav účtu</strong> – částky v Kč (<code>4 250</code>, <code>4250,50</code>). Záporný stav je nedoplatek, kladný přeplatek, nula vyrovnáno.</li>
        <li><strong>Variabilní symbol</strong> – podle něj se k jednotce přiřazují platby z banky a doklady z POHODY. <strong>Poznámka</strong> je nepovinná.</li>
        <li>Stačí první tři sloupce. Řádek se záhlavím na začátku nevadí. Dobré řádky se uloží i tehdy, když jsou v jiných chyby – ty pak stačí opravit a vložit znovu.</li>
      </ul>
      <p class="hint">Vzorový soubor otevřete v Excelu, přepište smyšlené údaje svými, označte řádky a zkopírujte je sem. Umí Váš program export do CSV nebo XLSX s jinými sloupci? Nahrajte ho níže v části <a href="#import">Import z účetnictví</a>, kde sloupce přiřadíte sami.</p>
    </details>
  </form>
</section>
