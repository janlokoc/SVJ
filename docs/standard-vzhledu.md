# Standard vzhledu

Rozhodnutí provozovatele z 2. 1. 2027. Krátká závazná verze je v `CLAUDE.md`; tady je, jak ji použít.

## Platí

### 1. Prázdná stránka
Seznam, ve kterém ještě nic není, vykreslí `empty_state()` (`app/prazdno_lib.php`):
- nadpis „Tady bude…“ a nejvýš dvě věty, co z toho člověk má,
- dva až tři řádky s označením „Příklad“: jen čárky a stav slovem, nikdy jména ani částky, které by šlo splést s údaji domu,
- jediný první krok. Další cesty jen sbalené pod „Další možnosti“ (`more`),
- pryč jde hledání, filtr, hlavička tabulky, nulové součty i úvodní odstavec; po prvním záznamu se vrátí běžná stránka.

Kdo přidávat nesmí (obyvatel, kontrolní komise, účetní mimo své stránky), tlačítko nemá; rozhoduje `empty_can_add()`.
Na telefonu se přidává jen pod +, proto tam tlačítko nahradí věta (`plus` => true). Vede-li první krok na průvodce nebo jinou
stránku, tlačítko zůstane i na telefonu (`plus` => false).

Krátká věta (`<p class="empty">`) zůstává jen pro filtr nebo hledání bez výsledku, část uvnitř stránky a záznamy provozu.
Je-li první krok formulář přímo na stránce, stačí formulář.

### 2. Písmo, mezery, rohy
| | Hodnoty |
|---|---|
| Písmo | 0,9 rem (popisky), 1,0625 rem (text), 1,5 rem (hlavní údaj) |
| Mezery | 8, 16 a 24 px |
| Rohy | `--radius` |

Nadpis stránky (h1) má vlastní velikost. Ve stylech je dnes mnohem víc hodnot; test nepustí další a počet se má jen snižovat.
Po sjednocení snížit strop v `StandardVzhleduTest`.

### 3. Barva
Barvu webu nese jen první krok a to, na čem na obrazovce záleží. Chyba, dluh a termín po lhůtě zůstávají barevně odlišné
a vždy mají i slovo, nikdy jen barvu.

### 4. Hlavní údaj první
Co člověk na stránce hledá (částka, termín, stav), je nahoře a největší. Vysvětlení až pod tím.

### 5. Tlačítko = sloveso a věc
„Uložit smlouvu“, „Smazat termín“. Hlídá `TlacitkaTest`; popisky na stránkách obyvatel mají překlad.

## Výjimky
- **Čitelnost pro starší:** nejmenší písmo z předlohy (12 px) nepoužíváme, nové nejde pod 14 px.
- **Čekání:** všude animace loga (rozhodnutí 30. 12. 2026), ne obrys stránky.

## Zatím návrh, provozovatel nepotvrdil
Neplatí jako pravidlo, dokud je provozovatel neschválí; potom přesunout nahoru.
- Formulář neblokuje odeslání mlčky a řekne, co chybí.
- Plocha pro prst nejméně 44 px (nové prázdné stránky ji už mají).
- Okraj pole má proti pozadí kontrast aspoň 3 : 1, vždy přes proměnnou `--field-line`.
- Číslice stejné šířky, kontrola pole až po jeho opuštění, menší mezery uvnitř skupiny než mezi skupinami.
