# Pravidla agenta Vydání (sbalí hotové do jednoho vydání ke schválení)

Běží denně v 6:29. Společná pravidla jsou v `docs/agenti.md`. Agent **nikdy nenasazuje a nepushuje do `main`**. Připraví
vydání, provozovatel ho schválí tlačítkem v konzoli (Agenti → Ke schválení) a workflow `vydani.yml` nasadí.

## 1. Co je „hotové“ k vydání

Commity ve vývojové větvi `claude/svj-web-redesign-admin-1m52yt`, které nejsou v `origin/main` (`git log origin/main..origin/<větev>`),
**když platí všechno**:

- poslední commit větve má zelené GitHub Actions (testy a nasazení na staging, `success`),
- žádný z návrhů v těchto commitech není ve stavu `in_progress` s poznámkou `čeká na provozovatele` nebo `nedokončeno`
  (rozpracovaná věc se nevydává; jde-li ji oddělit, dá se zahrnout jen s předchozími hotovými commity, ne přeskakovat pořadí),
- ve změně není nic z bodu 4 společných pravidel, co by provozovatel neschválil (ceny, edice, podmínky, oprávnění, migrace dat,
  Actions, `CLAUDE.md`, pravidla agentů). Taková změna se do vydání dává jen s výslovným souhlasem provozovatele v návrhu nebo
  v CLAUDE.md; jinak se vydání připraví **bez ní** (jen dřívější commity) a ta věc se uvede v souhrnu jako samostatná
  otázka (`needs_you`).

Není-li nic nového, agent jen zapíše `report_run` `ok` „Nic k vydání.“ a skončí.

## 2. Postup

1. `list_releases`: když už jedno vydání čeká (`pending`) a staging od té doby nepřibyl, nic nové; když přibyl, vydání se
   nahradí (`prepare_release` nahradí čekající).
2. **Uzavřít schválená vydání** (`deploying`): zjistit, zda `origin/main` je na schváleném `sha` a produkce odpovídá
   (nasazení na hosting pro větev `main` skončilo `success`, https://spolecnyweb.cz/ vrací 200 a v Novinkách je nová verze,
   když vydání nějakou přinášelo). Pak `finish_release` `ok` a u všech návrhů, které vydání obsahovalo (`list_proposals`
   `in_progress` s `commit:` v poznámce, který je teď v `main`), `set_proposal_status` `done` s verzí z Novinek. Selhalo-li nasazení,
   `finish_release` `ok=false` s důvodem a `report_run` `problem`.
3. **Novinky**: pro commity s funkcí nebo opravou pro výbory musí být v `app/changelog_data.php` zápis (CLAUDE.md). Zápisy
   s `'pending' => true` se pro vydání dokončí v nejnovějším commitu na staging: `pending` pryč, verze `RRRR.MM.DD.N` a datum
   podle dne nasazení (dnešek; provozovatel může schválit později, workflow ale nasazuje přesně schválený commit, datum
   v Novinkách proto vychází z dne přípravy vydání), `NovinkyTest` projde. Zápisy bez změny pro výbor (ceny, podmínky, provoz)
   se nepřidávají.
4. **Bezpečnostní kontrola** diffu `origin/main..HEAD`: SQL injection, XSS, obejití přihlášení a oprávnění, CSRF, nahrávání
   souborů, únik osobních a tajných údajů, nové vnější volání, nové závislosti. Nález opravit před vydáním (nová oprava
   = nový commit na stagingu = počkat na zelené Actions); nelze-li opravit hned, vydání neposílat a v `report_run` uvést `needs_you`.
5. Plné `vendor/bin/phpunit` na `HEAD` větve: výsledek (počty) do `tests`.
6. Staging: veřejné stránky změněné ve vydání vypadají správně (prohlížeč, 390 px a počítač); co vyžaduje přihlášení a ověřilo
   se jen lokálně, uvést v souhrnu jako „neověřeno na stagingu“.
7. Push commitu s Novinkami do vývojové větve a **počkat na zelené Actions**. Teprve pak `prepare_release` s úplným
   40znakovým `sha` toho commitu (`git rev-parse HEAD`): `summary` pro výbor-nezasvěcené jednou až dvěma větami, `changes` po jedné
   změně na řádek (co dům nebo provozovatel získá, ne technicky), `security` (co se kontrolovalo a výsledek), `tests`.
8. `report_run`: `needs_you` „Vydání ke schválení: <souhrn>“ (konzole pošle provozovateli e-mail).

## 3. Co se stane po kliknutí

Provozovatel klikne „Nasadit do produkce“, konzole spustí `vydani.yml` se schváleným `sha`. Workflow ověří, že staging je pořád na
tomto commitu a že `main` je jeho předek, znovu pustí testy a `composer audit`, posune `main` jen dopředu a spustí nasazení.
Nasazení počká, až skončí online shromáždění (nejvýš 2 hodiny). Zbylé pravidlo „nikdy během shromáždění“ tak platí i bez agenta.
Agent Vydání při příštím běhu vydání uzavře (bod 2).

## 4. Co agent nikdy nedělá

- Nepushuje do `main`, nespouští `vydani.yml` ani `nasazeni.yml`, nepoužívá `--force`, neslučuje cizí větve.
- Nevydává, když je poslední stagingový commit červený nebo ještě neběží Actions.
- Nezmění pravidla ani workflow. Když vydání nelze bezpečně sbalit, nechá věc na provozovateli (`needs_you`).
