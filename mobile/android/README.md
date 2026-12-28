# Aplikace Společný WEB pro Android

Jedna aplikace pro všechny domy (`cz.spolecnyweb.app`). Při prvním spuštění si obyvatel vybere dům, potom se web domu otevírá
na celou obrazovku přes Trusted Web Activity – stránky, přihlášení i upozornění jsou stejné jako v prohlížeči.

## Co aplikace umí

- **Výběr domu:** adresa nebo zkratka, QR kód z plakátu nebo z webu domu, nebo „Neznám adresu“ (přihlášení e-mailem na webu služby a lišta „Uložit dům“). „Můj dům web nemá“ otevře založení webu v prohlížeči (`/registrace?aplikace=1`, stránky bez ceníku a edic).
  Dům vždy potvrdí služba (`POST /aplikace/najit`). Posílá se jen zkratka nebo úvodní adresa, nikdy celý odkaz s přihlašovacím kódem.
- **Víc domů:** dlouhý stisk ikony → Změnit dům otevře seznam uložených domů, přepíná se klepnutím. Upozornění povoluje člověk na webu
  každého domu zvlášť a přepnutí je nemění. Konzole provozovatele do aplikace nepatří, její odkazy se otevřou v prohlížeči.
- **Odkazy z e-mailů** na `spolecnyweb.cz` a `*.spolecnyweb.cz` se otevírají v aplikaci. Weby na vlastní doméně se z e-mailu
  otevřou v prohlížeči; v aplikaci fungují po výběru domu.
- **Upozornění** webu zobrazuje aplikace pod svým jménem.
- Bez prohlížeče s podporou Trusted Web Activity se web otevře v Custom Tabs nebo v běžném prohlížeči.

## Sestavení

Potřeba je Java 21 a Android SDK (`ANDROID_HOME`).

```
./gradlew assembleDebug bundleRelease test lint
```

- `produkce` míří na spolecnyweb.cz, `staging` na staging.spolecnyweb.cz (balíček `cz.spolecnyweb.app.staging`, jdou mít v telefonu obě).
- GitHub Actions → Aplikace pro Android: artefakty `apk-k-vyzkouseni`, `aab-pro-google-play`, `snimky-z-emulatoru`.
- Test celé cesty v emulátoru: `./emulator-test.sh`.

## Vyzkoušení v telefonu

1. Stáhněte artefakt `apk-k-vyzkouseni`, rozbalte ho a soubor `app-produkce-debug.apk` otevřete v telefonu.
2. Telefon se zeptá na povolení instalace z neznámého zdroje.
3. Zkušební APK je podepsané klíčem, který se při každém běhu vytváří znovu. Před instalací novějšího proto starší odinstalujte.
4. Zkušební verze ukazuje nahoře lištu s adresou a odkazy z e-mailů neotevírá sama. Celou obrazovku povolí až otisk podpisu na webu (níže).

## Podpis a zveřejnění

Klíč nikdy nepatří do repozitáře ani do chatu.

1. Na svém počítači vytvořte nahrávací klíč a uložte si ho i s heslem na dvě bezpečná místa:
   `keytool -genkeypair -v -keystore obchod.jks -alias nahravani -keyalg RSA -keysize 4096 -validity 10000`
2. V GitHubu → Settings → Secrets and variables → Actions založte:

   | Název | Hodnota |
   |---|---|
   | `ANDROID_KEYSTORE_BASE64` | výstup `base64 -w0 obchod.jks` |
   | `ANDROID_KEYSTORE_PASSWORD` | heslo k souboru |
   | `ANDROID_KEY_ALIAS` | `nahravani` |
   | `ANDROID_KEY_PASSWORD` | heslo ke klíči |

3. Další běh ve větvi stagingu nebo `main` vytvoří podepsaný `aab-pro-google-play`. U pull requestů se klíč nepoužije.
4. Balíček nahrajte do Google Play a nechte zapnuté podepisování aplikací Googlem.
5. V konzoli Google Play zkopírujte otisk SHA-256 **podpisového klíče aplikace** (ne nahrávacího) a v konzoli služby ho vložte
   do Nastavení služby → Web a vyhledávače → Aplikace pro Android spolu s balíčkem `cz.spolecnyweb.app`.
6. Před každým dalším nahráním zvyšte `versionCode` v `app/build.gradle.kts`.

## Předplatné v aplikaci

Google Play omezuje nákup digitálních služeb mimo vlastní platební systém, proto web v aplikaci neukazuje předplatné, kredit ani ceník
(stejně jako na iPhonu). Aplikace otevírá web v Chromu, který má pro ni i pro běžné prohlížení stejnou hlavičku a cookies. Každou adresu
proto otevře s `?aplikace=android` (`LinkRouter.inApp()`), web si to zapamatuje v cookie a skript `assets/app.js` ji v běžném okně Chromu
zase zruší. Serverovou část popisuje `app/ext/app_shell_lib.php`.

## Pro formulář o datech v Google Play

Aplikace sama ukládá jen názvy a adresy uložených domů v telefonu a službě posílá zkratku nebo adresu domu. Nemá reklamu ani měření.
Čtečka QR je ze Služeb Google Play (ML Kit); co sbírá ona, popisuje Google v dokumentaci ML Kit.
