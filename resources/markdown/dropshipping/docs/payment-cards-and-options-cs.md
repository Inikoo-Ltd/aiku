---
title: Platební karty a možnosti platby
summary: Jak platíte objednávky, které platební metody pokladna nabízí a jak uložit kartu, aby se objednávky z vašich připojených obchodů platily automaticky.
date: 2026-09-25
source_date: 2026-09-25
tags: platba, karta, uložené karty, pokladna, paypal, apple pay, google pay, automatická platba
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Nejdříve se vždy použije váš zůstatek. To, co zůstatek nepokryje, zaplatíte v pokladně v části <b>Online platby</b>: kartou, přes Apple Pay, Google Pay, PayPal a další metody, podle vaší země a zařízení. Objednávky přicházející z vašich připojených obchodů se platí bez vás: nejprve z vašeho zůstatku, poté z karty uložené v <b>Uložené karty</b>. Uložte kartu nebo udržujte zůstatek dobitý, aby tyto objednávky nezůstaly nezaplacené.
</aside>

## Dva způsoby, jak se objednávky platí

- <b>Objednávky, které vytvoříte sami</b> (ruční objednávky): platíte v pokladně sami, přímo při zadávání.
- <b>Objednávky z vašich připojených obchodů</b> (Shopify, WooCommerce, eBay, TikTok a další, nebo přes API): v pokladně nikdo není, proto si peníze strháváme sami. Nejprve použijeme váš zůstatek, poté vaše uložené karty. Viz [Dobití zůstatku a platba zůstatkem](/docs/topping-up-and-paying-with-balance).

## Platba v pokladně

1. Na <b>Dashboard</b> stiskněte v části <b>Rychlé odkazy (Zkratky)</b> <b>Vytvořit manuální objednávku</b>.
2. V části <b>Vyberte koncového zákazníka</b> zvolte osobu, které objednávku posíláte, nebo stiskněte <b>Vytvořte zde nového koncového zákazníka</b>. Stiskněte <b>Vytvořit objednávku</b>.
3. Přidejte produkty do košíku, zkontrolujte adresu a stiskněte <b>Pokračovat k pokladně</b>. Pokud váš zůstatek pokrývá celou objednávku, košík místo toho zobrazí <b>Odeslat objednávku</b>: stiskněte je a objednávka se zaplatí z vašeho zůstatku.
4. Pokladna zobrazí vaše <b>Číslo objednávky</b> a souhrn. Pokud máte na zůstatku peníze, použijí se jako první: uvidíte, kolik se zaplatí zůstatkem, a <b>Zbytek prosím uhraďte níže uvedeným preferovaným způsobem:</b>.
5. V části <b>Online platby</b> zvolte, jak zaplatit zbytek, a postupujte podle kroků. Vaše banka může požadovat potvrzení platby ve své aplikaci nebo kódem.
6. Po zaplacení se zobrazí <b>Platba provedena. Čekáme na potvrzení...</b>. Jakmile je platba potvrzena, objednávka se odešle do našeho skladu.

Pokud váš zůstatek pokrývá celou objednávku, platební formulář se nezobrazí: uvidíte jen <b>Odeslat objednávku</b>.

<!-- screenshot: the checkout page with the order summary and the Online payments form showing card, Apple Pay and PayPal -->

## Které platební metody můžete použít

Formulář <b>Online platby</b> zobrazuje metody, které fungují pro vaši zemi, měnu a zařízení. Zákazníci používají:

- Debetní a kreditní karty
- Apple Pay (na zařízeních Apple) a Google Pay
- PayPal
- Klarna
- V některých evropských zemích: iDEAL, Przelewy24 a Bancontact

Pokud nevidíte metodu, kterou očekáváte, pro vaši zemi, měnu nebo zařízení není dostupná. Bankovní převod a dobírka se v pokladně dropshippingu nenabízejí.

## Uložení karty pro automatické platby

Uložené karty se používají k placení objednávek z vašich připojených obchodů, když váš zůstatek nestačí.

Položka <b>Uložené karty</b> se v levé nabídce objeví, jakmile připojíte obchod, vytvoříte token API nebo uložíte kartu. Malá tečka u ní znamená, že zatím nemáte uloženou žádnou kartu.

Uložení karty:

1. V levé nabídce stiskněte <b>Uložené karty</b>. Stránka se jmenuje <b>Dashboard kreditní karty</b>.
2. Nahoře stiskněte <b>Uložit kreditní kartu</b> (nebo <b>Přidat kreditní kartu</b> nad seznamem karet).
3. Zadejte údaje o kartě. Vaše banka vás požádá o potvrzení. To je potřeba, abychom mohli kartu později strhnout bez vás.
4. Karta se objeví v seznamu, který ukazuje její <b>Typ karty</b>, stav <b>Platnost vypršela</b>, <b>Poslední 4 číslice</b> a <b>Datum přidání</b>.

Zde lze uložit pouze karty. Apple Pay, Google Pay a PayPal nelze pro automatické platby uložit.

<!-- screenshot: the Credit Card Dashboard with one saved card marked as default and the Set as default and Unlink buttons -->

## Více než jedna karta

- Výchozí karta má zelené zaškrtnutí. Stiskněte <b>Nastavit jako výchozí</b> u jiné karty, aby se použila jako první.
- Když potřebujeme zaplatit objednávku, zkusíme nejprve výchozí kartu, poté vaše další karty, jednu po druhé, dokud některá neprojde.
- Chcete-li kartu odebrat, stiskněte <b>Odpojit</b> a potvrďte.

Kontrolujte datum platnosti svých karet. Když karta vyprší, uložte novou a starou odpojte.

## Když se něco pokazí

- <b>Něco se pokazilo</b> / <b>Komunikace s platební službou se nezdařila.</b>: platba se nespustila. Obnovte stránku pokladny a zkuste to znovu, nebo zvolte jinou metodu.
- <b>Platba se stále zpracovává</b> / <b>Vaše objednávka bude automaticky odeslána po potvrzení platby.</b>: vaše banka zatím nepotvrdila. Neplaťte znovu. Za několik minut zkontrolujte objednávku.
- <b>Objednávka již byla odeslána</b> / <b>Tato objednávka již byla odeslána a nelze ji znovu zaplatit.</b>: objednávka je už zaplacena. Budete přesměrováni na stránku objednávky.
- <b>Online platby jsou dočasně nedostupné</b>: platební služba neodpovídá. Zkuste to později, nebo dobijte zůstatek a zaplaťte jím.
- <b>Chybí vložený soubor</b>: vložka ve vaší objednávce nemá soubor. Vraťte se do košíku a před pokladnou soubor nahrajte.
- <b>Nemůžeme doručit do země …</b> nebo <b>Vaše aktuální fakturační adresa (…) není povolena</b>: pro tuto adresu nemůžeme přijmout platbu. Změňte adresu, nebo nám napište do chatu na našem webu.
- Objednávka z vašeho obchodu ukazuje <b>Nezaplaceno</b> a dostali jste e-mail, že je pozastavena: váš zůstatek nestačil a žádná uložená karta nefungovala. Dobijte zůstatek a u objednávky stiskněte <b>Platba … se zůstatkem</b>. Viz [Dobití zůstatku a platba zůstatkem](/docs/topping-up-and-paying-with-balance).
- Vaše karta byla při automatické platbě zamítnuta: vaše banka strhnutí odmítla. Zkontrolujte ji v <b>Uložené karty</b> — může být odmítnutá nebo prošlá — poté dobijte zůstatek a zaplaťte jím, nebo uložte jinou kartu a nastavte ji jako výchozí.
