# Údaje o datech pro obchody

Podklad pro formuláře **Data safety** (Google Play Console → App content) a **App Privacy** (App Store Connect → App Privacy).
Vyplněno podle kódu webu a zásad ochrany údajů (`PRIVACY_DEFAULT` v `app/extra_lib.php`, `PLATFORM_PRIVACY` a `PLATFORM_DPA`
v `app/platform_lib.php`) ke dni 26. 12. 2026. Aplikace ukazuje web domu, proto se přiznává vše, co web ukládá: Google
i Apple berou údaje odeslané přes web, který aplikace ovládá, jako údaje aplikace.

Před odesláním formuláře projděte řádky označené **OVĚŘIT**. Když se změní, co web ukládá, opravte nejdřív tento soubor.

## Google Play: Data safety

| Otázka | Odpověď | Proč |
|---|---|---|
| Sbírá nebo sdílí aplikace požadované typy údajů? | Ano, sbírá | viz tabulka níže |
| Sdílí údaje se třetími stranami? | Ne – **OVĚŘIT** | hosting, odesílání e-mailů, SMS brána, Anthropic (AI) a doručovatelé upozornění jednají jako zpracovatelé, které Google za sdílení nepovažuje. Dotazy do veřejných rejstříků (insolvence, exekuce, katastr) spouští výbor; zda jsou sdílením, potvrďte s právníkem |
| Jsou všechny údaje při přenosu šifrované? | Ano | web i weby domů běží na HTTPS |
| Umožňuje aplikace založit účet? | Ano, e-mailem a heslem | účet zakládá výbor nebo pozvánka; přihlásit se jde i odkazem z e-mailu, passkey a Googlem |
| Adresa pro smazání účtu | https://spolecnyweb.cz/smazani-udaju | veřejná stránka s postupem a kontaktem |
| Může uživatel požádat o smazání jen části údajů? | Ano – **OVĚŘIT** | žádostí výboru; vlastní tlačítko na to web nemá |
| Nezávislá bezpečnostní kontrola | Ne | žádná neproběhla |

„Povinné“ znamená, že bez údaje aplikaci s účtem nejde používat. Účely: **F** = fungování aplikace, **Ú** = správa účtu,
**B** = bezpečnost a prevence zneužití, **K** = sdělení od provozovatele. Žádný typ se nepoužívá k reklamě ani k profilování.

| Typ (Google) | Sbírá se | Povinné | Účel | Odkud to víme |
|---|---|---|---|---|
| Personal info: Name | ano | ano | F, Ú | `users.name` |
| Personal info: Email address | ano | ano | F, Ú, B, K | `users.email`, záznam rozeslaných e-mailů |
| Personal info: User IDs | ano | ano | Ú, B | číslo účtu; při přihlášení Googlem jeho identifikátor (`user_sso`) |
| Personal info: Address | ano | ano | F | jednotka v domě; doručovací adresa v Žádostech je nepovinná |
| Personal info: Phone number | ano | ne | F | `users.phone` |
| Personal info: Other info | ano | ano | F | vztah k domu (vlastník, nájemník), počet osob v bytě. Datum narození jen při ověření hlasu přes Bank iD, které je zatím vypnuté |
| Financial info: User payment info | ano | ne | F | číslo účtu pro přeplatek (Žádosti). Platební karty web nepřijímá |
| Financial info: Other financial info | ano | ne | F | předpis plateb, úhrady a vyúčtování jednotky |
| Financial info: Purchase history | **OVĚŘIT** | ne | F | objednávky edice a kreditu ukládá web u domu, ne u osoby. Záleží na rozhodnutí o nákupech v `README.md` |
| Messages: Other in-app messages | ano | ne | F | zprávy sousedům a výboru |
| Photos and videos: Photos | ano | ne | F | fotky u závad, inzerátů a v galerii |
| Files and docs | ano | ne | F | přílohy žádostí a dokumenty |
| App activity: App interactions | ano | ne | F, B | čas posledního přihlášení, záznam důležitých úkonů, otevření rozeslaného e-mailu. Návštěvnost webů domů se ukládá jen jako denní součty bez vazby na osobu |
| App activity: Other user-generated content | ano | ne | F | diskuze, závady, hlasy, ankety, odečty, rezervace |
| App info and performance: Diagnostics | ano | ne | F | hlášení chyby webu: adresa stránky, prohlížeč, velikost okna, IP adresa. Pád samotné aplikace se nikam neposílá – **OVĚŘIT** proti `mobile/android` |
| Device or other IDs | ano | ne | F | adresa zařízení pro upozornění, jen když si je uživatel zapne |

**Nesbírá se:** poloha, kontakty z telefonu, kalendář, zvukové nahrávky, SMS a hovory, zdravotní údaje, historie prohlížení,
seznam nainstalovaných aplikací, reklamní identifikátor. Obraz ze čtečky QR se zpracuje v telefonu – **OVĚŘIT**: v aplikaci
pro Android ji zajišťují Služby Google Play (ML Kit) a co samy sbírají, uvádí Google v dokumentaci ML Kit.

IP adresa: web ji ukládá do provozních záznamů kvůli bezpečnosti. Formulář pro ni nemá vlastní položku a polohu z ní web neurčuje.

## App Store: App Privacy

- Sledování (Tracking): **Ne**. Web nemá reklamu, analytiku třetích stran ani údaje od obchodníků s daty.
- Údaje propojené s uživatelem (Linked to You): **vše níže**, protože patří k účtu.
- Účel u všech položek: **App Functionality** (patří pod něj i přihlášení, bezpečnost a podpora).

| Kategorie Applu | Typ | Poznámka |
|---|---|---|
| Contact Info | Name, Email Address, Phone Number, Physical Address | adresa = jednotka v domě, případně doručovací adresa |
| Financial Info | Payment Info | číslo účtu pro přeplatek. Platební karty ne |
| Financial Info | Other Financial Info | předpis plateb, úhrady a vyúčtování jednotky |
| User Content | Emails or Text Messages | zprávy uvnitř webu |
| User Content | Photos or Videos | jen fotky |
| User Content | Customer Support | hlášení chyby nebo nápadu k webu |
| User Content | Other User Content | diskuze, závady, hlasy, odečty, žádosti, soubory |
| Identifiers | User ID | číslo účtu, identifikátor Googlu |
| Identifiers | Device ID | označení zařízení pro upozornění (APNs), jen když je uživatel zapne – **OVĚŘIT**: Apple u tokenu pro upozornění výslovný pokyn nemá, přiznání je opatrnější volba |
| Usage Data | Product Interaction | poslední přihlášení, záznam úkonů, otevření rozeslaného e-mailu |
| Diagnostics | Other Diagnostic Data | chyba webu s prohlížečem a IP adresou |

**Neuvádí se:** Location, Contacts, Health & Fitness, Browsing History, Search History, Purchases (v aplikaci pro iPhone se
nenakupuje), Sensitive Info, Advertising Data, Crash Data – poslední **OVĚŘIT** proti `mobile/ios`.

Totéž musí být v souboru `mobile/ios/Aplikace/PrivacyInfo.xcprivacy` – **OVĚŘIT**. Při jeho vzniku v něm byly jen jméno, e-mail,
telefon, fotky, ostatní obsah a označení zařízení; zbytek tabulky je potřeba doplnit.

## Co je potřeba mít v souladu

- Upozornění do prohlížeče a do aplikace pro Android jsou zašifrovaná tak, že je doručovatel nepřečte. U upozornění
  přes Apple (APNs) to neplatí: Apple text technicky přečíst může. Zásady ochrany údajů to musí říkat stejně.
- Zásady na `/ochrana-udaju` dnes aplikaci ani údaje z webů domů nepopisují. Google i Apple chtějí zásady, které odpovídají
  formulářům. Před odesláním doplňte do `PLATFORM_PRIVACY` část níže (nejdřív ji ověřte proti hotovým aplikacím):

> **Mobilní aplikace Společný WEB.** Aplikace otevírá web Vašeho domu. Údaje v něm (účet, jednotka, zprávy, závady a fotografie,
> hlasy, odečty, platby) spravuje Vaše společenství a popisují je zásady na webu domu. Aplikace si v telefonu pamatuje jen názvy a adresy
> domů, které v ní otevřete. Obraz ze čtečky QR kódu zpracuje telefon a nikam se neposílá. Když zapnete upozornění, web si uloží označení Vašeho zařízení
> a upozornění doručí Google nebo Apple. Aplikace neobsahuje reklamy ani sledování. Účet si smažete podle návodu na stránce
> Jak smazat své údaje.

## Zdroje (ověřeno 26. 12. 2026)

- Google, Data safety: https://support.google.com/googleplay/android-developer/answer/10787469
- Google, smazání účtu: https://support.google.com/googleplay/android-developer/answer/13327111
- Apple, App Privacy: https://developer.apple.com/app-store/app-privacy-details/
- Apple, smazání účtu: https://developer.apple.com/support/offering-account-deletion-in-your-app/
