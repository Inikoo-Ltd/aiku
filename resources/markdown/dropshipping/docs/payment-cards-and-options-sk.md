---
title: Platobné karty a možnosti platby
summary: Ako platíte objednávky, aké spôsoby platby ponúka pokladňa a ako uložiť kartu, aby sa objednávky z vašich pripojených obchodov platili automaticky.
date: 2026-09-25
source_date: 2026-09-25
tags: platba, karta, uložené karty, pokladňa, paypal, apple pay, google pay, automatická platba
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Najprv sa vždy použije váš zostatok. To, čo zostatok nepokryje, zaplatíte v pokladni v časti <b>Online platby</b>: kartou, cez Apple Pay, Google Pay, PayPal a inými spôsobmi, podľa vašej krajiny a zariadenia. Objednávky, ktoré prichádzajú z vašich pripojených obchodov, sa platia bez vášho zásahu: najprv zo zostatku, potom z karty, ktorú ste uložili v <b>Uložené karty</b>. Uložte kartu alebo majte zostatok dobitý, aby tieto objednávky neostali nezaplatené.
</aside>

## Dva spôsoby, ako sa objednávky platia

- <b>Objednávky, ktoré vytvoríte sami</b> (manuálne objednávky): platíte v pokladni priamo vy.
- <b>Objednávky z vašich pripojených obchodov</b> (Shopify, WooCommerce, eBay, TikTok a ďalšie, alebo cez API): pri pokladni nikto nie je, preto peniaze strhneme my. Použijeme najprv váš zostatok, potom vaše uložené karty. Pozrite [Dobitie zostatku a platba zostatkom](/docs/topping-up-and-paying-with-balance).

## Platba v pokladni

1. Na <b>Dashboard</b> v časti <b>Rýchle odkazy (skratky)</b> stlačte <b>Vytvoriť manuálnu objednávku</b>.
2. V časti <b>Vyberte klienta</b> vyberte osobu, ktorej posielate, alebo stlačte <b>Vytvoriť nového klienta tu</b>. Stlačte <b>Vytvoriť objednávku</b>.
3. Pridajte produkty do košíka, skontrolujte adresu a stlačte <b>Pokračovať k pokladni</b>. Ak váš zostatok pokrýva celú objednávku, košík namiesto toho zobrazí <b>Objednať</b>: stlačte ho a objednávka sa zaplatí zo zostatku.
4. Pokladňa zobrazí vaše <b>Číslo objednávky</b> a súhrn. Ak máte na zostatku peniaze, použijú sa ako prvé: uvidíte, koľko sa zaplatí zo zostatku, a <b>Zvyšok sumy prosím uhraďte preferovaným spôsobom uvedeným nižšie:</b>.
5. V časti <b>Online platby</b> vyberte, ako zaplatíte zvyšok, a postupujte podľa krokov. Vaša banka vás môže požiadať o potvrdenie platby vo svojej aplikácii alebo kódom.
6. Po zaplatení sa zobrazí <b>Platba vykonaná. Čakám na potvrdenie...</b>. Keď sa platba potvrdí, objednávka sa odošle do nášho skladu.

Ak váš zostatok pokrýva celú objednávku, platobný formulár sa nezobrazí: uvidíte len <b>Objednať</b>.

<!-- screenshot: the checkout page with the order summary and the Online payments form showing card, Apple Pay and PayPal -->

## Aké spôsoby platby môžete použiť

Formulár <b>Online platby</b> zobrazuje spôsoby, ktoré fungujú pre vašu krajinu, menu a zariadenie. Zákazníci používajú:

- Debetné a kreditné karty
- Apple Pay (na zariadeniach Apple) a Google Pay
- PayPal
- Klarna
- V niektorých európskych krajinách: iDEAL, Przelewy24 a Bancontact

Ak nevidíte spôsob, ktorý očakávate, nie je dostupný pre vašu krajinu, menu alebo zariadenie. Bankový prevod a dobierka sa v pokladni dropshippingu neponúkajú.

## Uloženie karty na automatické platby

Uložené karty sa používajú na platbu objednávok z vašich pripojených obchodov, keď váš zostatok nestačí.

Položka <b>Uložené karty</b> sa v ľavom menu zobrazí, keď pripojíte obchod, vytvoríte token API alebo uložíte kartu. Malá bodka pri nej znamená, že zatiaľ nemáte uloženú žiadnu kartu.

Uloženie karty:

1. V ľavom menu stlačte <b>Uložené karty</b>. Stránka sa volá <b>Dashboard kreditných kariet</b>.
2. Hore stlačte <b>Uložiť kreditnú kartu</b> (alebo <b>Pridať kreditnú kartu</b> nad zoznamom kariet).
3. Zadajte údaje karty. Vaša banka vás požiada o potvrdenie. Je to potrebné, aby sme mohli kartu neskôr strhnúť bez vášho zásahu.
4. Karta sa zobrazí v zozname, ktorý ukazuje jej <b>Typ karty</b>, stav <b>Platnosť vypršala</b>, <b>Posledné 4 číslice</b> a <b>Dátum pridania</b>.

Uložiť sa tu dajú len karty. Apple Pay, Google Pay a PayPal sa na automatické platby uložiť nedajú.

<!-- screenshot: the Credit Card Dashboard with one saved card marked as default and the Set as default and Unlink buttons -->

## Viac ako jedna karta

- Predvolená karta má zelené zaškrtnutie. Stlačte <b>Nastaviť ako predvolené</b> pri inej karte, aby sa použila ako prvá.
- Keď potrebujeme zaplatiť objednávku, skúsime najprv predvolenú kartu, potom vaše ďalšie karty, jednu po druhej, kým niektorá nefunguje.
- Ak chcete kartu odstrániť, stlačte <b>Zrušiť prepojenie</b> a potvrďte.

Kontrolujte dátum platnosti svojich kariet. Keď karta expiruje, uložte novú a starú odpojte.

## Keď sa niečo pokazí

- <b>Niečo sa pokazilo</b> / <b>Nepodarilo sa komunikovať s platobnou službou.</b>: platba sa nezačala. Obnovte stránku pokladne a skúste to znova alebo zvoľte iný spôsob.
- <b>Platba sa stále spracúva</b> / <b>Vaša objednávka bude automaticky zadaná po potvrdení platby.</b>: vaša banka ešte nepotvrdila. Neplaťte znova. Skontrolujte objednávku o niekoľko minút.
- <b>Objednávka je už predložená</b> / <b>Táto objednávka už bola predložená a nedá sa znova zaplatiť.</b>: objednávka je už zaplatená. Presmerujeme vás na stránku objednávky.
- <b>Online platby sú dočasne nedostupné</b>: platobná služba neodpovedá. Skúste to neskôr alebo si dobite zostatok a zaplaťte ním.
- <b>Chýba súbor vložky</b>: vložka vo vašej objednávke nemá súbor. Vráťte sa do košíka a pred pokladňou súbor nahrajte.
- <b>Nedoručujeme do krajiny …</b> alebo <b>Vaša aktuálna fakturačná adresa (…) nie je povolená</b>: pre túto adresu nemôžeme prijať platbu. Zmeňte adresu alebo nám napíšte do chatu na našom webe.
- Objednávka z vášho obchodu zobrazuje <b>Nezaplatené</b> a dostali ste e-mail, že je pozastavená: váš zostatok nestačil a žiadna uložená karta nefungovala. Dobite si zostatok a stlačte pri objednávke <b>Zaplatiť … zo zostatku</b>. Pozrite [Dobitie zostatku a platba zostatkom](/docs/topping-up-and-paying-with-balance).
- Vaša karta bola pri automatickej platbe zamietnutá: vaša banka strhnutie odmietla. Skontrolujte ju v <b>Uložené karty</b> — môže byť odmietnutá alebo expirovaná — potom si dobite zostatok a zaplaťte ním, alebo uložte inú kartu a nastavte ju ako predvolenú.
