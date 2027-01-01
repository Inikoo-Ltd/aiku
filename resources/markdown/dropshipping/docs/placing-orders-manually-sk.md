---
title: Ručné zadávanie objednávok
summary: Vytvorte objednávku pre klienta v kanáli Manual/API, pridajte produkty, vyberte možnosti doručenia, zaplaťte v pokladni a sledujte objednávku až do odoslania.
date: 2026-09-25
source_date: 2026-09-25
tags: manuálny, objednávky, košík, pokladňa, platba, zostatok, vyzdvihnutie, odoslanie
category: orders
series: manual
order: 4
shops: awd, dssk, dse
videos: https://v.awreels.com/v/efe14100c3a8837fd1b0b1ad777795b9.mp4
---

<aside class="tldr">
Otvorte klienta vo svojom kanáli Manual/API a stlačte <b>Vytvoriť objednávku</b>. Otvorí sa košík: pridajte produkty cez <b>Pridať produkty</b>, vyberte možnosti doručenia a stlačte <b>Pokračovať k pokladni</b>. Najprv použijeme zostatok vášho účtu a zvyšok zaplatíte kartou. Keď je objednávka zaplatená, ide do skladu a sledujete ju v <b>Objednávky</b>.
</aside>

## Skôr než začnete

- Potrebujete kanál Manual/API. Pozrite [Kanál Manual/API](/docs/manual-and-api-channel).
- Osoba, ktorej zasielate, musí byť klientom tohto kanála. Pozrite [Správa klientov](/docs/managing-clients).

## Vytvorenie objednávky

1. Otvorte svoj kanál Manual/API a potom <b>Klienti</b>.
2. Kliknite na meno klienta. Otvorí sa stránka klienta.
3. Stlačte <b>Vytvoriť objednávku</b>.

Otvorí sa košík novej objednávky. Hore zobrazuje klienta, jeho kontaktné údaje a adresu doručenia. Skôr než budete pokračovať, skontrolujte meno a adresu.

## Pridanie produktov

- <b>Pridať produkty</b> otvorí okno <b>Pridať produkty do objednávky</b>. Hľadajte podľa názvu alebo kódu produktu, zadajte množstvo a produkty pridajte. Môžete vybrať ľubovoľný produkt, ktorý predávame, nielen tie z <b>Moje produkty</b>.
- <b>Nahrať produkty</b> pridá veľa produktov z tabuľky. V okne si stiahnite šablónu (.xlsx), vyplňte stĺpce <b>code</b> a <b>quantity</b> a nahrajte ju.

Produkty sa zobrazia v zozname. Množstvá tam môžete zmeniť alebo riadok odstrániť. Odhadovaná hmotnosť balíka sa zobrazuje vedľa adresy.

<!-- screenshot: a basket with the client and address at the top, products in the list, the delivery options and the Continue to Checkout button -->

## Výber možností doručenia

- <b>Na vyzdvihnutie</b>: zapnite, ak objednávku vyzdvihnete v našom sklade vy alebo kuriér, ktorého si objednáte, namiesto toho, aby sme ju poslali my. Je spoplatnená. Keď je vypnutá, objednávku pošleme na zobrazenú adresu. Ak ju chcete pre túto objednávku zmeniť, stlačte <b>Upraviť</b> pod adresou.
- Rýchlejšie odoslanie: v AW Dropship UK sa možnosť volá <b>Same Day Dispatch</b>, v AW Dropship Europe <b>Premium Dispatch</b> a v AW Dropship España <b>Envío Premium</b>. Je spoplatnená. Podmienky si prečítajte pri ikone informácií vedľa nej.
- <b>Extra protective packing for fragile items</b> (len AW Dropship UK): extra balenie pre rozbitné produkty. Je spoplatnené.
- <b>Pokyny pre doručenie</b>: poznámka pre kuriéra. <b>Táto správa sa vytlačí na prepravnom štítku</b>, preto ju píšte pre kuriéra, nie pre nás.
- <b>Ďalšie pokyny</b>: poznámka pre náš tím.

Poplatky a celková suma objednávky sa po prepnutí možnosti aktualizujú.

Toto sú dodatočné poplatky na tomto webe:

{order_charges}

## Platba

Ak zostatok vášho účtu pokrýva celú objednávku, košík namiesto <b>Pokračovať k pokladni</b> zobrazí <b>Objednať</b>. Stlačte ho a objednávka sa zaplatí zo zostatku. Poznámka hlási <b>Toto je vaše konečné potvrdenie. Môžete zaplatiť celú sumu z vášho aktuálneho zostatku.</b>

Inak:

1. Stlačte <b>Pokračovať k pokladni</b>.
2. Pokladňa zobrazí číslo objednávky. Ak máte nejaký zostatok, povie vám, koľko sa zaplatí zo zostatku, a vyzve vás zaplatiť zvyšok.
3. V časti <b>Online platby</b> zadajte údaje karty a potvrďte. Vaša banka vás môže požiadať o schválenie platby vo svojej aplikácii alebo kódom.
4. Keď je platba hotová, stránka zobrazí <b>Platba vykonaná. Čakám na potvrdenie...</b> a potom otvorí objednávku.

Ak chcete objednávku pred zaplatením zmeniť, stlačte na stránke pokladne <b>Späť do košíka</b>.

## Nedokončené objednávky: Košíky

Objednávka, ktorú ste vytvorili, ale nezaplatili, zostáva v <b>Košíky</b> pod vaším kanálom. Číslo vedľa <b>Košíky</b> v menu ukazuje, koľko ich máte. Otvorte košík a dokončite ho alebo stlačte <b>Odstrániť</b> v jeho riadku (popis <b>Odstrániť košík</b>) a odstráňte ho. Košík sa do skladu neodošle, kým nie je zaplatený.

## Sledovanie vašich objednávok

Otvorte <b>Objednávky</b> pod svojím kanálom. Zoznam zobrazuje <b>Stav</b>, <b>Referencia</b>, klienta, <b>Dátum</b>, položky a celkovú sumu. Kliknutím na objednávku uvidíte jej produkty, dodacie listy, zásielky so sledovacími odkazmi a faktúry.

Ikona stavu vám povie, kde sa objednávka nachádza. Po prejdení myšou nad ňou uvidíte názov:

- <b>Predložené</b>: objednávku sme prijali.
- <b>V sklade</b>, <b>Vychystávanie</b>, <b>Vychystané</b>, <b>Balenie</b>, <b>Zabalené</b>: náš tím ju pripravuje.
- <b>Čaká</b>: je v sklade pozastavená.
- <b>Finalizované</b>: pripravená na odoslanie.
- <b>Odoslané</b>: odoslaná. Sledovací odkaz je pri objednávke.
- <b>Zrušené</b>: objednávka bola zrušená.

Ikony hore pri objednávke zobrazujú možnosti, ktoré ste zvolili: hviezdička pre <b>Prémiová expedícia</b>, škatuľa pre <b>Extra balenie</b>.

Ak niektoré položky nemôžeme poslať, objednávka zobrazí <b>Niektoré položky sa neodosielajú</b>. Peniaze za tieto položky sa vrátia automaticky.

Stránka objednávky uvádza jej faktúry s tlačidlom na stiahnutie. Všetky vaše faktúry sú aj v menu pod <b>Faktúry</b>.

## Keď sa niečo pokazí

- <b>Na stránke klienta nevidím Vytvoriť objednávku.</b> Tlačidlo je len pri klientoch kanála Manual/API. V pripojených kanáloch objednávky prichádzajú z vášho obchodu.
- <b>Košík hlási "Nedoručujeme do krajiny …".</b> Do tejto krajiny nedodávame. Zmeňte adresu doručenia, alebo zapnite <b>Na vyzdvihnutie</b>, ak dopravu zabezpečujete sami.
- <b>Košík hlási, že vaša fakturačná adresa je označená ako zakázaná.</b> Aktualizujte fakturačnú adresu vo svojom účte alebo nám napíšte do chatu na našom webe.
- <b>Tlačidlo Pokračovať k pokladni je sivé a žiada nahratie súboru.</b> Vybrali ste si tlačenú vložku, ktorá potrebuje vašu grafiku. Pred pokladňou pre ňu nahrajte súbor alebo vložku odstráňte.
- <b>Platba kartou zlyhala.</b> Pokladňa hlási <b>Niečo sa pokazilo</b>. Skontrolujte údaje karty a či banka platbu schválila, potom to skúste znova. Môžete si tiež dobiť zostatok a zaplatiť ním.
- <b>Pokladňa hlási "Platba sa stále spracúva".</b> Neplaťte znova. Objednávka sa odošle automaticky po potvrdení platby.
- <b>Pokladňa hlási "Objednávka je už predložená".</b> Objednávka je už zaplatená. Otvorte ju v <b>Objednávky</b>.
- <b>Moja objednávka je Nezaplatené.</b> Platba objednávku nepokryla. Pridajte peniaze na zostatok cez <b>Dobitie</b>, otvorte objednávku a stlačte <b>Zaplatiť … zo zostatku</b>. Tlačidlo sa zobrazí, keď váš zostatok pokrýva splatnú sumu. Objednávka potom ide do skladu.
- <b>Potrebujem zmeniť alebo zrušiť už zaplatenú objednávku.</b> Tlačidlo zrušenia neexistuje. Čo najskôr nám napíšte do chatu na našom webe. Objednávku môžeme zrušiť alebo zmeniť len pred odoslaním. Keď je zabalená, môže byť už neskoro.
