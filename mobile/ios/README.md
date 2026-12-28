# Společný WEB pro iPhone a iPad

Jedna aplikace pro všechny domy. Člověk si vybere web svého domu (adresou, QR kódem z plakátu nebo ze stránky Aplikace do telefonu na webu domu, nebo přihlášením e-mailem na webu služby)
a aplikace ho otevře. K webu přidává upozornění na displej, číslo na ikoně, náhled a sdílení souborů, tisk a přihlášení přes Google a Apple (Apple se nabídne, až bude nastavený na webu).

- Bundle ID `cz.spolecnyweb.app`, iOS a iPadOS 17 a novější (web používá prvky, které starší Safari neumí).
- App Store přijímá od 28. 4. 2026 jen sestavení z Xcode 26 s SDK iOS 26 nebo novějším
  ([požadavky Applu](https://developer.apple.com/news/upcoming-requirements/), ověřeno 26. 12. 2026). GitHub Actions to hlídá.
- Projekt pro Xcode (`.xcodeproj`) se do repozitáře neukládá, vytvoří ho XcodeGen z `project.yml`.

## Sestavení bez účtu Apple

Na Macu s Xcode 26:

```sh
brew install xcodegen
cd mobile/ios
xcodegen generate
open SpolecnyWeb.xcodeproj      # vybrat simulátor a Spustit
```

Totéž dělá GitHub Actions (**Aplikace pro iPhone**) při každé změně v `mobile/ios`: testy, snímky obrazovek z iPhonu a iPadu
(artefakt `ios-snimky`) a nepodepsané sestavení pro zařízení.

Zkouška proti stagingu: v `project.yml` změnit `SVJ_SLUZBA_HOST` na `staging.spolecnyweb.cz` (změnu neukládat do repozitáře).

## Po založení účtu Apple

Účet Apple Developer Program stojí 99 USD ročně. Kroky 1 až 6 se dělají jednou.

1. **Identifikátor aplikace.** [developer.apple.com](https://developer.apple.com/account) → Certificates, Identifiers & Profiles → Identifiers → **+** → App IDs → App.
   Bundle ID (Explicit) `cz.spolecnyweb.app`, zapnout **Associated Domains** a **Push Notifications**.
2. **Team ID.** Deset znaků v části Membership details. Zapište ho na web do nastavení `ios_app_id` ve tvaru `TEAMID.cz.spolecnyweb.app`:
   web pak zveřejní soubor `/.well-known/apple-app-site-association` a odkazy na weby domů se budou otevírat v aplikaci.
3. **Klíč pro upozornění.** Keys → **+** → Apple Push Notifications service (APNs). Soubor `.p8` jde stáhnout jen jednou; patří jen
   do nastavení serveru (`storage/config.php`), nikdy do repozitáře. Pro TestFlight a App Store musí mít ostré prostředí (Production).
4. **Záznam v App Store Connect.** [appstoreconnect.apple.com](https://appstoreconnect.apple.com) → Apps → **+** → New App: iOS, název „Společný WEB: web pro SVJ“, čeština, Bundle ID z kroku 1.
5. **Klíč pro nahrávání z GitHubu.** App Store Connect → Users and Access → Integrations → App Store Connect API → **+**, role **Admin**
   (automatické podepisování potřebuje založit certifikát). Potom na GitHubu Settings → Secrets and variables → Actions založit:

   | Secret | Co v něm je |
   |---|---|
   | `APPLE_TEAM_ID` | Team ID z kroku 2 |
   | `ASC_KEY_ID` | Key ID klíče z kroku 5 |
   | `ASC_ISSUER_ID` | Issuer ID ze stejné stránky |
   | `ASC_KEY_P8` | celý obsah staženého souboru `.p8` z kroku 5 (ne klíč pro upozornění z kroku 3) |

6. **Registrace jednoho iPhonu.** Certificates, Identifiers & Profiles → Devices → **+**, zadat UDID (iPhone připojený k Macu, Finder, klepnout na údaje pod názvem;
   nebo Xcode → Window → Devices and Simulators). Bez zaregistrovaného zařízení Apple nevytvoří vývojový profil a automatické podepisování skončí chybou.

`aps-environment` je v `SpolecnyWeb.entitlements` záměrně `development`: při vývozu pro App Store ho Xcode přepíše na `production`.
Po prvním sestavení to zkontrolujte (`codesign -d --entitlements - SpolecnyWeb.app`).

Odkazy z e-mailů otevře aplikace jen u webů na `spolecnyweb.cz` a `*.spolecnyweb.cz` (rozhoduje soubor na hlavní doméně). Vlastní domény domů
zástupný znak nepokryje: jejich odkazy se otevřou v prohlížeči, v aplikaci dům funguje normálně.

### Nahrání do TestFlightu

**Z GitHubu:** Actions → Aplikace pro iPhone → Run workflow → zaškrtnout **Podepsat a nahrát do TestFlightu**. Číslo sestavení se doplní samo.
Tato cesta zatím není ověřená, bez účtu ji nejde vyzkoušet.

**Z Macu:** `xcodegen generate`, v Xcode u cíle SpolecnyWeb → Signing & Capabilities vybrat svůj Team, Product → Archive → Distribute App → App Store Connect.

Po zpracování (minuty až desítky minut) je sestavení v App Store Connect → TestFlight. Interní testeři ho dostanou hned, externí po krátké kontrole Applem.
Na skutečném iPhonu pak projděte, co simulátor neumí:

- čtení QR kódu z plakátu i ze stránky Aplikace do telefonu a vyfocení závady v hlášení,
- zapnutí upozornění, zkušební upozornění z webu (Můj účet) a klepnutí na ně, číslo na ikoně,
- odkaz z e-mailu, který má otevřít aplikaci,
- přihlášení přes Google (přes Apple nevyzkoušené, čeká na účet u Applu),
- tisk.

### App Store

1. Podklady (texty, snímky, údaje o soukromí) jsou v `mobile/obchody/`. Údaje o soukromí musí souhlasit s `Aplikace/PrivacyInfo.xcprivacy`.
2. Do poznámky pro kontrolu (App Review Information) napište adresu ukázky `demo.spolecnyweb.cz` a jak se do ní vstupuje. Aplikace nic neprodává.
3. Vybrat sestavení z TestFlightu → Add for Review. Apple může obal webu odmítnout (pravidlo 4.2); v odpovědi uveďte vlastní funkce
   aplikace: výběr domu a čtečka QR, upozornění, náhled a sdílení souborů, tisk.

Nová verze: zvýšit `MARKETING_VERSION` v `project.yml`. Přípona User-Agentu `SpolecnyWebApp/1.0 (ios)` se nemění, web podle ní aplikaci pozná.

## Jak aplikace pracuje

- **Důvěryhodné weby** jsou jen služba, `*.spolecnyweb.cz` a uložený dům, vždy přes https. Ostatní adresy se otevírají v okně Safari.
- **Změna domu:** Nastavení na webu domu → Změnit dům (na iPadu odkaz v patičce), podržení dvěma prsty, nebo podržení ikony aplikace. Otevře se seznam
  uložených domů, přepíná se klepnutím. Přihlášení v ostatních domech zůstává. Konzole provozovatele do aplikace nepatří, otevírá se v prohlížeči.
- **Upozornění:** ptá se až po přihlášení a jen tam, kde je web nabízí. Token telefonu se posílá na `{dům}/push/aplikace`,
  při odhlášení a vypnutí se odebere přes `/push/aplikace/odhlasit`. Chodí ze všech uložených domů (název domu je v každém) a klepnutí otevře ten správný.
  Dům odebraný ze seznamu se odhlásí přes `/push/aplikace/odebrat`, kde místo přihlášení stačí token.
  Číslo na ikoně je vždy jen z domu, který se ozval naposledy; součet za všechny domy aplikace nezná.
- **Přihlášení** trvá stejně dlouho jako na webu (nejvýš 12 hodin, rozhoduje server), jen přežije ukončení aplikace na pozadí.
- **V aplikaci zatím nejde:** přihlášení otiskem prstu nebo obličejem (passkey), propojení účtu s Googlem nebo Applem v části Můj účet, potvrzení hlasu přes Bank iD, napojení banky a čtení uložených stránek bez signálu.
  Místo toho je přihlášení heslem, odkazem z e-mailu, přes Google nebo Apple a obrazovka Zkusit znovu.
