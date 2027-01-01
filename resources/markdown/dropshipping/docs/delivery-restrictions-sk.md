---
title: Krajiny, do ktorých nedoručujeme
summary: Čo znamená správa "We cannot deliver to" v košíku alebo pri objednávke a ako opraviť pokladne Shopify, ktoré odmietajú odoslať naše produkty do niektorej krajiny.
date: 2026-10-28
source_date: 2026-10-28
tags: doručenie, krajiny, preprava, shopify, profil dopravy, zakázaná adresa
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Každá z našich webových stránok má zoznam krajín, do ktorých nedoručuje. Ak je dodacia adresa objednávky v niektorej z nich, zobrazí sa <b>Nedoručujeme do krajiny ...</b>, nemôžete zaplatiť a objednávka nejde do skladu. Objednávka zo Shopify do takejto krajiny sa v Shopify zamietne a zostane vo vašom obchode. Adresu zmeňte, kým je objednávka ešte košík, alebo sa nás opýtajte v chate na našej webovej stránke. Iný problém je pokladňa Shopify, ktorá odmieta odoslať naše produkty do nejakej krajiny: ide o nastavenie dopravy vo vašom obchode Shopify.
</aside>

## "We cannot deliver to ..." v košíku alebo pri objednávke

Ak je dodacia adresa v krajine, do ktorej webová stránka nedoručuje, uvidíte červenú správu:

<b>Nedoručujeme do krajiny (krajina). Aktualizujte adresu alebo kontaktujte podporu.</b>

Čo sa potom stane:

- V košíku sú tlačidlá <b>Pokračovať k pokladni</b> a <b>Objednať</b> skryté.
- **Shopify**: žiadosť o vybavenie v Shopify zamietneme so správou <b>Do krajiny (krajina) nedoručujeme.</b> Objednávka zostane vo vašom obchode Shopify, takže vy rozhodnete, čo kupujúcemu poviete. Tu sa zobrazí ako <b>Zrušené</b> objednávka s rovnakým dôvodom.
- **Iné obchody** (WooCommerce, eBay, Wix, TikTok Shop a ostatné): objednávka sa nezaplatí a zostane <b>Predložené</b> s poznámkou <b>Pozastavená: Do krajiny (krajina) nedoručujeme.</b> v jej poznámkach. Neodošle sa do skladu a pošleme vám email, že je pozastavená.
- Na stránke objednávky sú žlté pole s výzvou na dobitie a tlačidlo <b>Zaplatiť ... zo zostatku</b> skryté, pretože objednávku nemožno odoslať. Objednávka sa stále zobrazuje ako <b>Nezaplatené</b>.

Čo robiť:

- **Košík (kanál Manual/API)**: ak bola adresa nesprávna, kliknite na <b>Upraviť</b> vedľa dodacej adresy a zmeňte ju.
- **Objednávka zo Shopify**: ak bola adresa nesprávna, opravte ju v Shopify a znova požiadajte o vybavenie. Nová žiadosť nahradí tu zrušenú objednávku.
- **Objednávka z iného obchodu**: adresu v objednávke zmeniť nemôžete. Informujte svojho kupujúceho a zrušte objednávku vo svojom obchode, alebo sa nás opýtajte v chate na našej webovej stránke s referenciou objednávky.

Niektoré krajiny sú blokované iba pre časť územia, podľa PSČ. Zobrazí sa tá istá správa.

Zoznam je pre každú webovú stránku iný. Táto webová stránka nedoručuje do týchto krajín:

{blocked_delivery_countries}

## "Your current billing address is marked as forbidden"

Táto správa sa týka vašej vlastnej fakturačnej adresy, nie adresy vášho kupujúceho. Aktualizujte adresu vo svojom účte alebo sa opýtajte v chate na našej webovej stránke.

## Shopify: "unable to deliver" v pokladni vášho obchodu

Stáva sa to vo vašom obchode Shopify, ešte než objednávka dorazí k nám. Shopify zablokuje pokladňu, keď nemá sadzbu dopravy z lokality produktu do krajiny kupujúceho. Produkty, ktoré ste vytvorili sami, môžu stále fungovať, pretože používajú inú lokalitu.

Naše produkty sú v Shopify uložené v našej lokalite na vybavovanie objednávok. Jej názov je <b>aiku-</b> a za ním kód webovej stránky, potom kód vášho kanála v zátvorkách, napríklad <b>aiku-awd (my-store)</b>. Pozrite si [Lokalita AW na vybavovanie objednávok v Shopify](/docs/shopify-fulfilment-location). Skontrolujte tieto nastavenia v administrácii Shopify:

1. **Lokality** (Nastavenia → Lokality): naša lokalita musí byť aktívna. Odstráňte staré alebo duplicitné dropshippingové lokality, ktoré už nepoužívate.
2. **Profil dopravy** (Nastavenia → Doprava a doručenie): otvorte profil, ktorý obsahuje naše produkty, a skontrolujte, či je v ňom naša lokalita.
3. **Zóny a sadzby**: v tomto profile musí byť krajina kupujúceho v nejakej zóne dopravy a zóna potrebuje aspoň jednu sadzbu (platenú alebo bezplatnú).
4. **Produkt**: otvorte produkt, ktorý zlyháva, a skontrolujte, aký profil dopravy používa. V prípade potreby ho presuňte do profilu z kroku 2.

<!-- screenshot: Shopify shipping profile with the aiku- location and a zone that contains the buyer's country -->

Ak sú všetky štyri správne a pokladňa stále zlyháva, obráťte sa na podporu Shopify. Zóny dopravy a sadzby sa nastavujú vo vašom obchode, takže ich za vás zmeniť nemôžeme.

Aj keď Shopify pokladňu povolí, objednávku môžeme odoslať, iba ak krajina nie je v našom zozname vyššie.

## Keď sa niečo pokazí

**Moja objednávka je už niekoľko dní Predložená a nie je tlačidlo na platbu.** Otvorte objednávku. Ak vidíte <b>Nedoručujeme do krajiny ...</b>, krajina je blokovaná. Opýtajte sa nás v chate na našej webovej stránke s referenciou objednávky.

**Kupujúci omylom zadal nesprávnu krajinu.** V Shopify opravte adresu a znova požiadajte o vybavenie. V iných obchodoch sa nás opýtajte v chate na našej webovej stránke s referenciou objednávky a správnou adresou.
