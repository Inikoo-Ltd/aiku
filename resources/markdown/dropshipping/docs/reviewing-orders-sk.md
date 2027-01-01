---
title: Kontrola vašich objednávok
summary: Nájdite objednávky každého predajného kanála, prečítajte si ich stav, pozrite si, čo bolo odoslané a čo ste zaplatili, a zistite, prečo je objednávka nezaplatená, zrušená alebo tu vôbec nie je.
date: 2026-09-25
source_date: 2026-09-25
tags: objednávky, stav objednávky, nezaplatené, zrušené, zoznam objednávok
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Objednávky sa vedú podľa predajného kanála. V ľavom menu otvorte svoj kanál a kliknite na <b>Objednávky</b>. Každá objednávka zobrazuje svoj stav a červenú značku <b>Nezaplatené</b>, keď sme zatiaľ nemohli stiahnuť peniaze. Nezaplatená objednávka čaká a do skladu sa neodošle, kým nie je zaplatená. Kliknutím na referenciu objednávky uvidíte produkty, adresu doručenia, sledovacie číslo a faktúru.
</aside>

## Kde sú vaše objednávky

Každý kanál, ktorý ste pripojili (Shopify, eBay, TikTok, WooCommerce a ďalšie, a váš manuálny kanál), má vlastný zoznam objednávok.

1. V ľavom menu nájdite svoj kanál v časti <b>Kanály</b>.
2. Pod ním kliknite na <b>Objednávky</b>.

Zoznam má tieto stĺpce: <b>Stav</b>, <b>Referencia</b>, <b>Klient</b>, <b>Dátum</b>, <b>Položky</b> a <b>Celkom</b>. Najnovšie objednávky sú hore. Pomocou vyhľadávacieho poľa nájdete objednávku podľa referencie.

<b>Referencia</b> je naše číslo objednávky. Nie je to číslo objednávky vo vašom obchode ani sledovacie číslo. Sledovacie číslo nájdete podľa návodu [Ako nájsť sledovacie číslo objednávky](/docs/tracking-numbers).

V kanáli Manual/API nie sú objednávky, ktoré ešte pripravujete, v tomto zozname. Sú v <b>Košíky</b> pod tým istým kanálom, kým ich nezadáte.

Ak si chcete zoznam stiahnuť, použite tlačidlo exportu v hornej časti stránky a vyberte <b>Excel</b> alebo <b>CSV</b>.

<!-- screenshot: the Orders list of one channel, with the Status column, a reference with the red Unpaid label, and the export button -->

## Čo znamená každý stav

- <b>Predložené</b>: objednávku máme. Ak nie je zaplatená, zostane tu, kým sa nezaplatí.
- <b>V sklade</b>: objednávka je zaplatená a čaká na vychystanie.
- <b>Vychystávanie</b>: sklad vychystáva produkty.
- <b>Čaká</b>: vychystávanie je pozastavené, napríklad kým sklad kontroluje produkt.
- <b>Vychystané</b>, <b>Balenie</b>, <b>Zabalené</b>: balík sa pripravuje.
- <b>Finalizované</b>: objednávka je zafakturovaná a pripravená na odoslanie.
- <b>Odoslané</b>: balík opustil náš sklad. Sledovacie číslo je pri objednávke.
- <b>Zrušené</b>: objednávka sa neodošle.

Vedľa referencie môžete vidieť aj malé ikony pre <b>Prémiová expedícia</b>, <b>Extra balenie</b> a <b>Poistenie</b>, ak ste ich pre danú objednávku zvolili.

## Nezaplatené objednávky

Červená značka <b>Nezaplatené</b> znamená, že sme zatiaľ nemohli stiahnuť celú sumu. Objednávka zostane <b>Predložené</b> a do skladu sa neodošle.

Keď objednávka príde z vášho obchodu, platíme ju takto:

1. Najprv z vášho zostatku.
2. Ak zostatok nestačí, z vašich uložených kariet, počnúc predvolenou kartou.

Ak nefunguje ani jedno, objednávka čaká a pošleme vám e-mail, že je pozastavená. Najčastejšie sa to stane preto, že pre kanál nie je uložená žiadna karta. Aby sa to už nestalo, uložte kartu: pozrite [Platba za vaše objednávky](/docs/topping-up-and-paying-with-balance).

Zaplatenie čakajúcej objednávky:

1. Dobite si zostatok aspoň o splatnú sumu. Pozrite [Platba za vaše objednávky](/docs/topping-up-and-paying-with-balance).
2. Otvorte objednávku znova. Žltý box hlási <b>Objednávka ... ešte nie je zaplatená</b> a zobrazuje <b>Váš zostatok</b>.
3. Kliknite na tlačidlo <b>Zaplatiť ... zo zostatku</b>. Zobrazuje splatnú sumu.

Objednávka potom ide do skladu. Tlačidlo sa zobrazí len vtedy, keď váš zostatok pokrýva celú splatnú sumu, kým je objednávka <b>Predložené</b> alebo <b>Vychystávanie</b>.

<b>Poznámka</b>: vašu kartu sami znova neskúšame. Čakajúca objednávka zostane čakať, kým ju nezaplatíte.

## Vnútri objednávky

Kliknutím na referenciu objednávky ju otvoríte. Uvidíte:

- Hore časovú os s krokmi, ktorými objednávka prešla, a značku <b>Zaplatené</b> alebo <b>Nezaplatené</b>.
- Vášho klienta: meno, e-mail, telefón a adresu doručenia.
- <b>Hmotnosť</b>: odhadovaná hmotnosť všetkých produktov.
- <b>Dodacie listy</b>: balíky, ich stav a v časti <b>Zásielky</b> kuriéra a sledovacie číslo. Ikona PDF (<b>Stiahnuť zoznam na vychystanie</b>) stiahne zoznam produktov v balíku.
- <b>Faktúry</b>: naša faktúra k objednávke, na otvorenie alebo stiahnutie vo formáte PDF. Pozrite [Vaše faktúry](/docs/invoices).
- Súhrn ceny: <b>Položky</b>, poplatky, <b>Netto</b>, daň a <b>Celkom</b>.

Toto sú dodatočné poplatky na tomto webe:

{order_charges}

- Záložka <b>Transakcie</b>: každý produkt s jeho <b>Množstvo</b>. Keď sa odoslalo menej, než sa objednalo, odoslané množstvo je zobrazené červenou nad objednaným množstvom, ktoré je preškrtnuté.
- <b>Poznámky od zamestnancov</b>, <b>Pokyny pre doručenie</b> a <b>Ďalšie pokyny</b>. Pokyny pre doručenie sa tlačia na prepravný štítok.

<!-- screenshot: an order page showing the timeline, the Delivery Notes box with a tracking number and the Invoices box -->

## Keď sa neodoslalo všetko

Niekedy nemôžeme odoslať všetky produkty, napríklad keď jeden počas vychystávania dôjde. Stránka objednávky potom zobrazí <b>Odoslané | Modified</b> a v zozname sa vedľa stavu zobrazí žltá výstražná ikona. Záložka <b>Transakcie</b> ukazuje, ktoré produkty sa neodoslali. Peniaze za produkty, ktoré sme neodoslali, sa po zafakturovaní objednávky vrátia na váš zostatok automaticky.

## Zrušené objednávky

Zrušená objednávka zobrazuje hore svoj stav <b>Zrušené</b> a červený box <b>Objednávka zrušená</b>, ak bol zaznamenaný dôvod. Peniaze, ktoré ste za ňu už zaplatili, sa vrátia na váš zostatok.

Pri objednávke zo Shopify je hore aj tlačidlo synchronizácie (popis <b>Synchronizovať stav objednávky</b>). Kliknutím mu oznámite Shopify, že objednávka bola zrušená. Ak sa zobrazí <b>Stav objednávky na Shopify je aktuálny</b>, Shopify to už vie.

Tlačidlo zrušenia neexistuje. Ak chcete objednávku zrušiť, napíšte nám do chatu na našom webe s referenciou objednávky. Môžeme ju zrušiť len pred odoslaním. Keď je objednávka zabalená, môže byť už neskoro.

## Zanechanie recenzie

Na niektorých našich weboch sa istý čas po odoslaní objednávky v hornej časti objednávky zobrazí tlačidlo <b>Recenzia</b>. Použite ho na ohodnotenie objednávky a produktov.

## Keď sa niečo pokazí

**Objednávka z môjho obchodu nie je v zozname.** Skontrolujte tieto veci v tomto poradí:

- Prenášajú sa len produkty, ktoré sú v <b>Moje produkty</b> daného kanála. Ak žiadny z produktov v objednávke nie je v <b>Moje produkty</b>, objednávka sa v <b>Objednávky</b> nezobrazí, pretože nemáme čo odoslať.
- Skontrolujte, či sa pozeráte na správny kanál. Každý kanál má vlastný zoznam.
- Kanál musí byť stále pripojený. Ak stránka kanála hlási, že nie je pripojený, najprv ho znova pripojte.
- **Shopify**: prenášajú sa len objednávky, ktoré Shopify odošle do našej lokality plnenia, a prichádzajú ako žiadosť o plnenie. Ak produkt z objednávky nie je v <b>Moje produkty</b>, táto časť žiadosti sa v Shopify zamietne a zvyšok sa prenesie. Keď sa zamietne celá žiadosť (žiadny z produktov nie je v <b>Moje produkty</b> alebo objednávka nemá adresu doručenia), objednávka sa v <b>Objednávky</b> zobrazí ako <b>Zrušené</b> s dôvodom v časti <b>Poznámky od zamestnancov</b>. Opravte objednávku v Shopify a požiadajte o plnenie znova. Objednávka, ktorú plní váš vlastný obchod, ktorá je už splnená alebo ktorej žiadosť bola v Shopify zrušená, sa neprenesie. Toto je obvyklý dôvod, prečo testovacia objednávka nepríde: skontrolujte v Shopify, či sú jej produkty uskladnené v našej lokalite.

**Moja žiadosť o plnenie zo Shopify bola prijatá, ale nevidím objednávku na zaplatenie.** Pozrite sa do <b>Objednávky</b> kanála Shopify na jej stav a červenú značku <b>Nezaplatené</b>. Ak tam nie je, napíšte nám do chatu na našom webe s číslom objednávky zo Shopify.

**Objednávka je už dlho Predložené.** Takmer vždy je nezaplatená. Postupujte podľa krokov v časti "Nezaplatené objednávky" vyššie.

**Objednávka hlási "Nedoručujeme do krajiny ...".** Z tohto webu do tejto krajiny nedodávame. Pozrite [Krajiny, do ktorých nemôžeme dodať](/docs/delivery-restrictions).

**Produkt dorazil rozbitý alebo môj kupujúci chce niečo vrátiť.** Napíšte nám do chatu na našom webe s referenciou objednávky a fotografiami. Váš kupujúci nesmie nič posielať späť, kým sa na tom v chate s nami nedohodneme. Refundácie idú na váš zostatok.
