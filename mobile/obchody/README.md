# Podklady pro Google Play a App Store

Texty, údaje o datech a seznam snímků pro aplikaci **Společný WEB** (`cz.spolecnyweb.app`). V obchodech
se jmenuje „Společný WEB: web pro SVJ“, aby šla najít i podle slova SVJ; pod ikonou v telefonu zůstává „Společný WEB“. Postup krok za krokem pro
provozovatele je v konzoli → Co je potřeba zařídit (úkoly „Aplikace v Google Play“ a „Aplikace v App Store“).
Sestavení a podpis popisují `mobile/android/README.md` a `mobile/ios/README.md`.

Složka `mobile/` se na hosting nenahrává. Hesla, podpisové klíče ani soubory `.p8` sem nepatří: repozitář je veřejný.

## Co kam opsat

| Soubor | Kam | Limit |
|---|---|---|
| `google-play/cs-CZ/title.txt` | Google: App name | 30 znaků |
| `google-play/cs-CZ/short_description.txt` | Google: Short description | 80 znaků |
| `google-play/cs-CZ/full_description.txt` | Google: Full description | 4 000 znaků |
| `google-play/cs-CZ/release_notes.txt` | Google: Release notes | 500 znaků |
| `app-store/cs/name.txt` | Apple: Name | 2–30 znaků |
| `app-store/cs/subtitle.txt` | Apple: Subtitle | 30 znaků |
| `app-store/cs/keywords.txt` | Apple: Keywords | 100 bajtů (písmeno s diakritikou má 2), slova delší než 2 znaky |
| `app-store/cs/promotional_text.txt` | Apple: Promotional Text | 170 znaků |
| `app-store/cs/description.txt` | Apple: Description | 4 000 znaků |
| `app-store/cs/release_notes.txt` | Apple: What's New, až od druhé verze | 4 000 znaků |
| `app-store/review_notes.txt` | Apple: App Review → Notes, Google: Sign-in details → Any other instructions | 4 000 bajtů |

Limity hlídá `tests/Unit/AplikaceObchodyTest.php`. Texty neuvádějí ceny a neslibují funkce, které má jen část domů.

## Ostatní pole

| Pole | Hodnota |
|---|---|
| Výchozí jazyk | čeština |
| Kategorie | Google: House & Home (Dům a domácnost). Apple: hlavní Lifestyle, vedlejší Productivity. Doporučení, nabídku kategorií ověřte při vyplňování |
| Cena | zdarma, bez nákupů v aplikaci |
| Země | Česko (doporučení: služba je jen pro česká společenství) |
| Zásady ochrany údajů | https://spolecnyweb.cz/ochrana-udaju |
| Smazání účtu | https://spolecnyweb.cz/smazani-udaju |
| Web podpory | https://spolecnyweb.cz/hlaseni. Apple chce, aby stránka vedla ke skutečnému kontaktu |
| Reklamy | ne |
| Cílová skupina (Google) | 18 a více let. Aplikace není určená dětem |
| Přístup pro kontrolu | ukázka https://demo.spolecnyweb.cz, bez účtu a hesla, viz `app-store/review_notes.txt` |

## Věkové hodnocení

Výsledné číslo vydá až dotazník v obchodě. Odpovědi podle toho, co web umí:

| Otázka | Odpověď |
|---|---|
| Násilí, sex, vulgarity, drogy, hazard, strach, zdravotní rady, soutěže | ne |
| Obsah vytvářený uživateli | ano: diskuze, závady, inzeráty, jen mezi lidmi z jednoho domu |
| Zprávy mezi uživateli | ano |
| Sociální síť | ne: uzavřený okruh jednoho domu |
| Sdílení polohy | ne |
| Neomezený přístup na web | ne: aplikace otevírá jen weby služby, ostatní odkazy předá prohlížeči. **Neověřeno**, zkontrolujte proti hotovým aplikacím |
| Reklama | ne |
| Rodičovská kontrola, ověření věku | ne |
| Digitální nákupy (Google) | ne: v aplikaci se nenakupuje |

U Applu tomu podle tabulky hodnocení odpovídá 4+.

## Snímky a grafika

Fotit jen ukázkový dům (demo.spolecnyweb.cz). Žádná skutečná jména, adresy ani zkratky domů. Snímky připravují běhy
v GitHub Actions obou aplikací.

| Obchod | Co | Rozměr | Počet |
|---|---|---|---|
| Google | ikona | 512 × 512, PNG 32 bit, do 1 MB | 1 |
| Google | hlavní obrázek (feature graphic) | 1024 × 500, JPEG nebo PNG bez průhlednosti | 1 |
| Google | telefon | 9:16 na výšku, strana 320–3 840 px, doporučeno 1080 × 1920, PNG nebo JPEG do 8 MB | 2–8, připravit 5 |
| Google | tablet 7" a 10" | 9:16 nebo 16:9, strana 1 080–7 680 px | nepovinné, jinak aspoň 4 |
| Apple | iPhone 6,9" | 1320 × 2868 (nebo 1290 × 2796, 1260 × 2736), bez průhlednosti | 1–10, připravit 5 |
| Apple | iPhone 6,5" | 1284 × 2778 nebo 1242 × 2688 | jen když chybí 6,9" |
| Apple | iPad 13" | 2064 × 2752 nebo 2048 × 2732 | 1–10, povinné: aplikace je i pro iPad |

Co na nich má být:
1. Výběr domu (adresa, QR kód a „Můj dům web nemá“).
2. Úvodní stránka ukázkového domu s aktualitami.
3. Nahlášení závady s fotografií.
4. Hlasování nebo shromáždění.
5. Údaje k jednotce nebo dokumenty.

U Applu nesmí být na snímcích ani v názvu ceny. Aplikaci pro iPhone foťte přímo, ne z Androidu.

## Co rozhodnout před odesláním ke schválení

Tato místa mohou vést k zamítnutí. Opravit je znamená změnu webu nebo aplikace, texty je nevyřeší.

1. **Nákup edic a kreditu v aplikaci pro Android.** Vyřešeno: web v aplikaci předplatné, kredit ani ceník neukazuje, stejně jako
   na iPhonu. Google chce za digitální služby placené v aplikaci vlastní platební systém a nedovoluje vést na jinou platbu.
   Na skutečném telefonu neověřeno.
2. **Přihlášení Googlem na iPhonu.** Pravidlo 4.8 chce vedle přihlášení přes cizí službu i rovnocennou možnost, která
   dovolí skrýt e-mail. Aplikace proto Google nenabízí, dokud není nastavené Přihlášení přes Apple; pak se ukážou obě tlačítka.
   Přihlášení přes Apple je připravené, bez účtu u Applu ale nevyzkoušené. Kdo při něm e-mail skryje, musí si účet Apple nejdřív
   propojit v prohlížeči v části Můj účet, jinak ho web nepozná.
3. **Obsah od uživatelů.** Oba obchody chtějí v aplikaci nahlášení nevhodného obsahu, zablokování člověka a Google i přijetí
   pravidel předem. Vyřešeno: příspěvek v diskuzi i soukromé zprávy jde nahlásit výboru, člověka zablokovat, pravidla slušného psaní
   potvrdí každý před prvním příspěvkem a hrubá slova web odmítne. Člena výboru zablokovat nejde, jen nahlásit.
4. **Smazání účtu.** Příspěvky v diskuzi zůstanou beze jména. Apple chce smazat i obsah uživatele, pokud ho neukládá uchovat zákon.
5. **Obal webu.** Pravidlo 4.2 odmítá aplikace, které jen přebalují web. Co aplikace přidává, popisuje `app-store/review_notes.txt`;
   před odesláním zkontrolujte, že to odpovídá hotové aplikaci.
6. **Zásady ochrany údajů.** Vyřešeno: stránka `/ochrana-udaju` má část o aplikaci. Znění může potvrdit právník.
7. **Kontrola v ukázce.** Ukázka je jen pro čtení, takže v ní nejde zapnout upozornění ani smazat účet. Když si schvalovatel
   řekne o účet, založte samostatný zkušební dům s vymyšlenými údaji a heslo vložte jen do formuláře obchodu.
8. **Odkaz na založení webu.** Tlačítko „Můj dům web nemá“ otevře registraci v prohlížeči. Google zakazuje vést k jiné platbě i přes
   založení účtu a Apple nedovoluje výzvy k nákupu mimo aplikaci. Registrace otevřená z aplikace (`/registrace?aplikace=1`) proto nemá
   ceník ani zmínky o placených edicích. Edici si ale výbor může později objednat v administraci webu, takže zamítnutí vyloučit nejde;
   pak stačí tlačítko z aplikace odebrat.

## Požadavky obchodů (ověřeno v oficiální dokumentaci 26. 12. 2026)

| Požadavek | Zdroj |
|---|---|
| Google: registrace 25 USD jednorázově, ověření totožnosti | https://support.google.com/googleplay/android-developer/answer/6112435 |
| Google: účet organizace potřebuje číslo D-U-N-S (zdarma, až 30 dnů) a co je z účtu veřejné | https://support.google.com/googleplay/android-developer/answer/13628312 |
| Google: osobní účet založený po 13. 11. 2023 musí mít uzavřený test s aspoň 12 testery po dobu 14 dnů v kuse | https://support.google.com/googleplay/android-developer/answer/14151465 |
| Google: limity textů | https://support.google.com/googleplay/android-developer/answer/9859152 |
| Google: poznámky k vydání 500 znaků, nahrává se AAB | https://support.google.com/googleplay/android-developer/answer/9859348 |
| Google: snímky a grafika | https://support.google.com/googleplay/android-developer/answer/9866151 |
| Google: podpis aplikace, otisk SHA-256 se bere z klíče Googlu, ne z nahrávacího | https://support.google.com/googleplay/android-developer/answer/9842756 |
| Google: nové aplikace cílí na Android 16 (API 36) od 31. 8. 2026 | https://support.google.com/googleplay/android-developer/answer/11926878 |
| Google: přístup pro kontrolu musí fungovat trvale a být popsaný anglicky | https://support.google.com/googleplay/android-developer/answer/15748846 |
| Google: obsah od uživatelů | https://support.google.com/googleplay/android-developer/answer/9876937 |
| Google: platby | https://support.google.com/googleplay/android-developer/answer/10281818 |
| Apple: 99 USD ročně, firma potřebuje D-U-N-S, e-mail na své doméně a web | https://developer.apple.com/support/enrollment/ |
| Apple: limity názvu a podtitulu | https://developer.apple.com/help/app-store-connect/reference/app-information/app-information |
| Apple: limity ostatních textů | https://developer.apple.com/help/app-store-connect/reference/app-information/platform-version-information |
| Apple: snímky | https://developer.apple.com/help/app-store-connect/reference/app-information/screenshot-specifications |
| Apple: věkové hodnocení | https://developer.apple.com/help/app-store-connect/reference/app-information/age-ratings-values-and-definitions |
| Apple: pravidla 1.2, 3.1, 4.2, 4.8 a 5.1.1(v) | https://developer.apple.com/app-store/review/guidelines/ |
| Apple: sestavení v Xcode 26 a novějším | https://developer.apple.com/news/upcoming-requirements/ |
| Apple: údaje obchodníka (DSA) pro zveřejnění v EU | https://developer.apple.com/help/app-store-connect/manage-compliance-information/manage-european-union-digital-services-act-trader-requirements/ |

Neověřeno: vlastní obrazovky Google Play Console a App Store Connect (bez účtu je nejde projít), kategorie a znění dotazníků.
