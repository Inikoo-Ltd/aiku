---
title: Kdo co vyrábí
summary: Naučte aiku, kteří řemeslníci obvykle vyrábějí kterou kategorii nebo artefakt, aby se seznam To produce sám roztřídil na hromádky jednotlivých lidí. Doporučení, nikdy zámek.
date: 2026-09-08
source_date: 2026-12-09
tags: production, crafts, hr
category: production
series: Ordering from partners
order: 5
---

<aside class="tldr">
Pro vedoucího továrny nebo plánovače. Dvě malé věci k nastavení dělají seznam <a href="/docs/fulfilling-partner-orders-cs">To produce</a> užitečným: rozdělte artefakty do <b>kategorií</b> (na obrazovce nazvaných departments) a připojte <b>řemeslníky</b>, kteří obvykle danou kategorii nebo artefakt vyrábějí. Poté se pohled <i>By artisan</i> (Podle řemeslníka) postará o hromádku každého člověka sám. Nic z tohoto nebrání tomu, aby zakázka šla k někomu jinému; jen říká, kdo to obvykle dělá.
</aside>

## Kategorie a rodiny

Artefakt je jedna věc, kterou továrna vyrábí. Kategorie, na obrazovce **department**, je polička plná takových věcí: koupelové bomby, mýdlo, éterické oleje, řada jedné značky. Každý artefakt patří nejvýše do jedné department. Uvnitř department jsou **families** (rodiny) jemnější třídění, stejné jako produktové rodiny v katalogu: levandulové koupelové bomby, citrusové. Rodiny jsou volitelné a jen pomáhají věci najít; podle rodiny se nic neplánuje.

- **Factory → Crafts → Artefacts** (Továrna → Řemesla → Artefakty) má tři záložky: **Departments**, **Families** a **All artefacts** (Vše artefakty). Otevřete department nebo family a uvidíte její artefakty, tlačítkem **new** (nový) na kterékoli z nich vytvoříte novou.
- Pro přesun artefaktů je zaškrtněte na kterémkoli seznamu artefaktů a použijte **Move to department** (Přesunout do department) nebo **Move to family** (Přesunout do family).
- Smazání family nechá její artefakty na místě, bez family.
- Celý katalog artefaktů, nebo surovin, lze nahrát najednou tlačítkem **upload** (nahrát) na seznamu.

Departments ovlivňují dvě věci: pohled *By category* (Podle kategorie) na seznamu To produce a záložní volbu pro řemeslníky, vysvětlenou dál.

## Řemeslníci

Na každé stránce department a každé stránce artefaktu je pod nadpisem řádek: **Usually made by** (Obvykle vyrábí). Family ho nemá.

- Vyberte jméno z **Add artisan…** (Přidat řemeslníka…) a připojte danou osobu. Nabízejí se jen aktivní zaměstnanci vaší organizace.
- Připojte tolik lidí, kolik chcete. První je zvýrazněný; to je výchozí vlastník.
- Kliknutím na malý křížek u čipu ho odpojíte. Na pořadí záleží: první připojená osoba zůstává první, dokud není odstraněna.

aiku to čte takto. U řádku v To produce se nejdřív podívá na artefakt. Pokud má artefakt řemeslníky, řádek patří prvnímu z nich. Pokud ne, podívá se na department artefaktu a vezme prvního řemeslníka tam. Pokud nemá nikoho ani jedno z toho, řádek spadá pod *Unassigned* (Nepřiřazeno) a na nástěnce Board otázka *Kdo to vyrobí?* přijde bez navrženého jména.

Nejlevnější způsob, jak nastavit továrnu, je proto: připojit řemeslníky k departments a jednotlivých artefaktů se dotknout jen u výjimek. Jeden člověk vyrábí veškeré mýdlo kromě jednoho druhu, který potřebuje jiné ruce.

## Sdílení jedné zakázky mezi řemeslníky

Velký řádek lze rozdělit. V zakázce klikněte vedle množství řádku na **Split / Assign multiple artisans** (Rozdělit / Přiřadit více řemeslníků). U každého řádku vyberte řemeslníka a počet kusů, které vyrobí; **Add artisan** (Přidat řemeslníka) přidá další řádek. Řádky se musí přesně sečíst na celkové množství řádku, v tom případě box zezelená. Poté **Save assignments** (Uložit přiřazení).

- Každý řádek se stane dílčí zakázkou, pojmenovanou podle zakázky s písmenem: JOaroma-0101-A, -B, -C. Všechny nesou stejný kód šarže, takže se zásoby naskladní jako jedna šarže.
- Na dílně vidí každý řemeslník jako svou jen vlastní část. Čas, kusy i odměna se jako vždy připíšou tomu, kdo zaznamená relaci.
- Řádek ukazuje celkový postup všech svých částí a tabulku dílčích zakázek s cílem každého řemeslníka, hotovými kusy, stavem, časem a odměnou.
- Stejným tlačítkem lze znovu otevřít okno a přesunout kusy nebo změnit jména. Část, kterou už někdo začal, nelze odstranit ani nastavit pod množství, které je již vyrobeno. První řádek vždy zůstává.
- Jakmile bylo cokoli z řádku přijato do zásob, už ho nelze rozdělit.

### Sdílení jen jednoho kroku

Když potřebuje víc rukou jen jeden krok, například výroba 1 128 napařovačů nebo balení, rozdělte jen tento krok, ne celou zakázku. Ve stejném okně **Split / Assign multiple artisans** (Rozdělit / Přiřadit více řemeslníků) vyberte krok v poli **What to split** (Co rozdělit). Zadejte každému řemeslníkovi jeho množství, nebo stiskněte **Split evenly** (Rozdělit rovnoměrně). Řádky se musí sečíst na celkové množství kroku. Poté **Save assignments** (Uložit přiřazení).

- Ostatní kroky, směsi i naskladnění zůstávají jako jedna zakázka: žádné další zakázky navíc.
- Na dílně vidí každý řemeslník jen svou část a všichni mohou pracovat současně. Jejich relace, cíle, pásma a odměna se zaznamenávají jako vždy.
- Krok je hotový, když je hotová každá část. Další kroky mohou začít s tím, co je zatím hotové, jako vždy.
- Když řemeslník vyrobí víc, než je jeho část, přebytek se odečte z toho, co ještě mají vyrobit ostatní. Když klepne na **My part is finished** (Moje část je hotová) a něco zbývá, zbytek připadne tomu, komu zbývá nejvíc.
- Na zakázce krok ukazuje postup každého řemeslníka. **Change split** (Změnit rozdělení) přesouvá kusy mezi nimi, přidá další osobu nebo **Back to one artisan** (Zpět k jednomu řemeslníkovi) vrátí krok jedné osobě. Část nelze nastavit pod množství, které už ten řemeslník vyrobil.
- Kroky vážené v kg, směsi sdílené mezi řádky a kroky spojené do jedné šarže se takto rozdělit nelze. Zakázku s rozděleným krokem nelze rozdělit na dílčí zakázky, dokud se krok nevrátí jednomu řemeslníkovi.

## Kroky, které si své zakázky na objednávku přiřazují samy

Některou práci na objednávku dělá jeden člověk, například plnění olejů na objednávku. U takových kroků můžete plánovač úplně vynechat. Otevřete krok v **Factory → Operations → Tasks** (Továrna → Provoz → Úkoly), klikněte na **edit** a v poli **Assign to order jobs automatically** (Automaticky přiřazovat zakázkám na objednávku) vyberte jméno nebo pracovní oblast.

- Když objednávka dá na To produce produkt s tímto krokem, aiku vytvoří zakázku hned: jednu zakázku na objednávku, se všemi řádky té objednávky pro daný krok.
- Jméno dostane každou zakázku. Pracovní oblast dá každou zakázku nejméně vytíženému řemeslníkovi oblasti, který je dnes přihlášený nebo byl na tabletu za poslední týden. Pokud nikdo nevyhovuje, řádek čeká na To produce jako obvykle.
- Na tabletu přicházejí zakázky od nejstarší objednávky a každý řádek ukazuje svou objednávku, takže řemeslník dokončí vždy jednu objednávku a ta může jít do skladu.
- Pokud zákazník objednávku změní nebo zruší dřív, než někdo zakázku začne, zakázka se vrátí a vytvoří se znovu z nové objednávky. Jakmile ji někdo začal, zůstává, jak je.
- Produkty vyráběné v šaržích o více než jednom kusu zůstávají na To produce pro plánovače, aby se malé objednávky mohly o šarži podělit.
- Řádky doplnění zásob a řádky od partners se takto nikdy nepřiřazují.
- Vymažte pole a vrátíte se k ručnímu přiřazování. Řádky, které už jsou na zakázce, si svou zakázku ponechají.

## Co to není

- **Není to pojistka.** Výrobní příkazy a pracovní session to nekontrolují. Kdokoli může vyrobit cokoli, a plánovač může při přetažení karty do *Assigned* vybrat jakékoli jméno.
- **Není to záznam dovedností.** Říká to, kdo to obvykle dělá, což je slušný náznak, kdo je v tom dobrý, ale nikdo za to není hodnocen.
- **Není to historie.** Kdo skutečně co vyrobil, je pod **Factory → Artisans → Performance** (Továrna → Řemeslníci → Výkon), sestavené z uzavřených pracovních session.
- **Není to seznam řemeslníků.** Kdo se vůbec počítá jako řemeslník, ukazuje pruh *Open job orders per artisan* na To produce, kde křížek skryje toho, kdo nic nevyrábí.

<aside class="wayfinder"><strong>Kam kliknout v aiku</strong>
<ul>
<li><b>Departments a families:</b> vaše organizace → <b>Factory</b> (Továrna) → <b>Crafts</b> (Řemesla) → <b>Artefacts</b> (Artefakty) → záložka <b>Departments</b> nebo <b>Families</b>.</li>
<li><b>Přesunout artefakty:</b> zaškrtnout artefakty na kterémkoli seznamu artefaktů → <b>Move to department</b> nebo <b>Move to family</b>.</li>
<li><b>Připojit řemeslníka:</b> otevřít department nebo artefakt → <b>Usually made by</b> (Obvykle vyrábí) → <b>Add artisan…</b> (Přidat řemeslníka…). Odpojit křížkem na čipu.</li>
<li><b>Vidět efekt:</b> <b>Factory</b> (Továrna) → <b>To produce</b> (K výrobě) → <b>By artisan</b> (Podle řemeslníka).</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Jaká oprávnění potřebujete</strong>
<ul>
<li>Připojování a odpojování řemeslníků: pozice <b>Production floor supervisor</b> (vedoucí výroby) pro danou továrnu, nebo supervizor organizace. Pozice se nastavují na kartě zaměstnance v sekci Human Resources. Jména vidí každý, kdo vidí stránku.</li>
<li>Vytváření departments a families, přesun artefaktů, nahrávání: supervizor organizace. Žádná pozice v továrně to zatím nepokrývá.</li>
</ul>
</aside>
