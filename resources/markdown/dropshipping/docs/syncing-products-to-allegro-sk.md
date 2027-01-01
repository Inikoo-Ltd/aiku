---
title: Pridávanie a synchronizácia produktov do Allegro
summary: Pridajte naše produkty do svojho kanála Allegro, vytvorte z nich ponuky na Allegro alebo ich prepojte s ponukami, ktoré už máte, a pochopte správy, ktoré Allegro posiela späť.
date: 2026-09-25
source_date: 2026-09-25
tags: allegro, produkty, ponuky, nahrávanie, zhoda, cena, mena
category: products
series: allegro
order: 2
shops: dssk, dse
---

<aside class="tldr">
Otvorte svoj kanál Allegro, prejdite do <b>Moje produkty</b> a stlačte <b>Pridať produkty</b>. Vyberte produkty a stlačte <b>Pridať</b>. Potom stlačte <b>Nahrať všetko ako nové produkty</b>, aby sa vytvorili ako ponuky na Allegro, alebo <b>Spárovať všetko s predvoleným produktom</b>, aby sa prepojili s ponukami, ktoré už máte. Produkt s tromi zelenými zaškrtnutiami je na Allegro aktívny. Ak nahrávanie zlyhá, podržte myš nad červenou správou v jeho riadku a zistíte prečo.
</aside>

## Skôr než začnete

Váš kanál Allegro musí na svojom dashboarde zobrazovať tri zelené zaškrtnutia a váš účet Allegro potrebuje reklamačné podmienky (<b>Warunki reklamacji</b>). Pozrite návod na pripojenie vášho účtu Allegro.

## Pridanie produktov do Moje produkty

1. V menu otvorte svoj kanál Allegro a prejdite do <b>Moje produkty</b>.
2. Ak je zoznam prázdny, stlačte <b>Pridať produkt</b> v strede stránky. Inak stlačte <b>Pridať produkty</b> vpravo hore. Otvorí sa okno s naším katalógom.
3. Hľadajte podľa názvu alebo kódu produktu, alebo prechádzajte podľa <b>Oddelenie</b>, <b>Pododdelenie</b> alebo <b>Rodina</b>.
4. Zaškrtnite produkty, ktoré chcete. Tlačidlo vpravo hore ukazuje, koľko ste vybrali, napríklad <b>Pridať 5</b>. Stlačte ho.

<!-- screenshot: the Add products window with some products ticked and the Add button -->

Produkty sú teraz v <b>Moje produkty</b>, ale ešte nie na Allegro. Žltá správa hlási <b>Ešte nesynchronizované produkty: ...</b>.

## Vytvorenie ponúk na Allegro

- Ak chcete vytvoriť všetky, stlačte <b>Nahrať všetko ako nové produkty</b> v žltej správe. Okno zobrazí <b>Nahrávanie portfólií...</b> a počíta produkty. Keď hlási <b>Nahrávanie dokončené!</b>, stránka sa sama načíta znova. Ak sa tak nestane, obnovte stránku.
- Ak chcete vytvoriť len niektoré, zaškrtnite ich v zozname a stlačte <b>Vytvoriť nové (N)</b>, kde N je počet zaškrtnutých.
- Ak chcete vytvoriť jeden, stlačte <b>Vytvoriť nový produkt</b> v jeho riadku.

<!-- screenshot: My Products with the yellow "products not synced yet" message and the Upload all as new product button -->

Pri každom produkte:

- Vyhľadáme produkt v katalógu Allegro podľa čiarového kódu a nájdeme jeho kategóriu. Ak Allegro čiarový kód nepozná, navrhne kategóriu podľa názvu pododdelenia produktu.
- Navrhneme produkt do katalógu Allegro, alebo použijeme produkt z katalógu, ktorý Allegro už má.
- Vytvoríme ponuku <b>Buy Now</b> a hneď ju zverejníme ako aktívnu.
- Použijeme cenník dopravy <b>AW-EU-</b> a politiku vrátenia, ktoré sme vytvorili pri pripojení.

Čo ponuka obsahuje:

- Názov skrátený na 75 znakov. Allegro dlhšie názvy neakceptuje.
- Váš popis. Allegro akceptuje iba čistý text, tučný text a odseky, preto ostatné formátovanie odstránime. Zalomenia riadkov sa zmenia na medzery.
- Text sa posiela v angličtine. Allegro ho prekladá pre kupujúcich v jazykoch svojich trhov.
- Vašu cenu prepočítanú na menu vášho trhu Allegro: PLN pre Poľsko, CZK pre Českú republiku, EUR pre Slovensko a HUF pre Maďarsko. Používame aktuálny výmenný kurz z meny vášho dropshippingového účtu. Ceny v HUF sa zaokrúhľujú nahor na najbližších 5 HUF, pretože Allegro Maďarsko akceptuje len tie.
- Naše zásoby, obmedzené hodnotou <b>Maximálne množstvo na inzerciu</b>, ak ste ju nastavili v <b>Spravovať predajný kanál</b>, <b>Správa zásob</b>.
- Čas expedície 24 hodín.

## Prepojenie ponúk, ktoré už na Allegro máte

Ak je produkt na Allegro už ako vaša vlastná ponuka, prepojte ho namiesto vytvárania druhej ponuky. Prepojenie vašu ponuku na Allegro nemení.

- <b>Spárovať všetko s predvoleným produktom</b> v žltej správe prepojí každý produkt, ktorého externé ID (<b>sygnatura</b>) na Allegro je rovnaké ako náš kód produktu. Produkty bez zhody sa ponechajú. Prepájanie beží na pozadí, preto po chvíli obnovte stránku.
- Ak chcete prepojiť len niektoré produkty, zaškrtnite ich a stlačte <b>Spárovať (N)</b>.
- Pri jednom produkte stlačte v jeho riadku <b>Priraďte ho k existujúcemu produktu vo vašom obchode</b>, vyberte ponuku a stlačte <b>Prepojiť ... s vybranou položkou na vašej platforme</b>.

Ak chcete spárovať, najprv vložte náš kód produktu do poľa externého ID vašej ponuky na Allegro.

## Skontrolujte, či je produkt aktívny

Každý riadok má v <b>Stav</b> tri malé zaškrtnutia: <b>Má platné ID produktu platformy</b>, <b>Existujúce na platforme</b> a <b>Stav platformy</b>. Tri zelené zaškrtnutia znamenajú, že ponuka je na Allegro a je prepojená. Zelený kruh vedľa nich znamená, že posledné nahratie bolo v poriadku.

Ak si chcete pozrieť svoje ponuky v Allegro, prihláste sa do <b>Moje Allegro</b> a otvorte zoznam svojich ponúk.

## Zmena alebo odstránenie produktov

- Názov, popis ani cenu ponuky Allegro nemôžete upravovať z <b>Moje produkty</b> a ponuku po jej vytvorení nikdy nemeníme. Zmeňte ich v Allegro.
- <b>Zrušiť prepojenie (N)</b> ukončí prepojenie zaškrtnutých produktov s ich ponukami. Ponuky na Allegro zostanú.
- <b>Odpojiť a odstrániť (N)</b> alebo kôš v riadku odstráni produkt z <b>Moje produkty</b>. Na Allegro nič nemažeme: ponuka tam zostane. Ak ju už nechcete predávať, ukončite ju v Allegro.

## Keď sa niečo pokazí

Podržte myš nad červenou správou v riadku a prečítajte si, čo Allegro odpovedalo. Najčastejšie správy:

<b>You do not have any Complaints Terms.</b>
Vytvorte reklamačné podmienky (<b>Warunki reklamacji</b>) v predajných nastaveniach Allegro. Potom nahrajte znova.

<b>The user with an inactive or unverified account cannot create new product proposals.</b>
Allegro ešte nedokončilo overenie vášho účtu. Dokončite overenie v Allegro a potom nahrajte znova.

<b>No shipping price list set.</b>
Vo vašom účte Allegro chýba cenník dopravy <b>AW-EU-</b>. Pripojte ten istý účet Allegro znova cez <b>Vytvoriť kanály</b>: cenník vytvoríme znova. Ak správa zostane, napíšte nám do chatu na našom webe.

<b>You cannot create a product without providing correct values for all the required parameters: [...]</b> alebo <b>Missing mandatory parameters: ...</b>
Kategória, ktorú Allegro vybralo, potrebuje údaje, ktoré k tomuto produktu nemáme, napríklad dĺžku alebo čiarový kód (EAN). Vyberte iný produkt, alebo vytvorte ponuku sami v Allegro a prepojte ju cez <b>Spárovať</b>.

<b>Allegro has no matching category for "..."</b>
Allegro nenašlo pre produkt kategóriu. Vytvorte ponuku sami v Allegro a prepojte ju cez <b>Spárovať</b>, alebo vyberte iný produkt.

<b>Unable to get the ... exchange rate.</b>
V tej chvíli sme nedokázali prepočítať cenu na menu vášho Allegro. Skúste nahrávanie znova neskôr.

<b>Chýba tlačidlo „Nahrať všetko ako nové produkty“</b>
Tlačidlo aj <b>Pridať produkty</b> sa na krátky čas skryjú, keď váš účet Allegro neodpovedal. Po chvíli obnovte stránku. Ak chýbajú naďalej, skontrolujte, či dashboard kanála stále zobrazuje tri zelené zaškrtnutia. Ak nie, stlačte <b>Znovu pripojiť</b>.
