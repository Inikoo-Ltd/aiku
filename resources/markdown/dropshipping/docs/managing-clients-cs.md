---
title: Správa koncových zákazníků
summary: Přidejte kupující, kterým zasíláte zboží, jako koncové zákazníky kanálu Manual/API, jednotlivě nebo z tabulky, a později je upravujte nebo deaktivujte.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, koncoví zákazníci, zákazníci, dodací adresa, import
category: orders
series: manual
order: 3
shops: awd, dssk, dse
videos: https://v.awreels.com/v/700042737fbd9873bef6608bee6b8079.mp4
---

<aside class="tldr">
Koncový zákazník je osoba, které prodáváte: zásilku posíláme na jeho adresu. V kanálu Manual/API otevřete <b>Koncoví zákazníci</b> a stisknutím <b>Vytvořit koncového zákazníka</b> jednoho přidáte, nebo pomocí <b>Nahrajte soubor</b> přidáte mnoho najednou z tabulky. Každá objednávka v kanálu Manual/API se vytváří ze stránky koncového zákazníka.
</aside>

## Kde se koncoví zákazníci nacházejí

Koncoví zákazníci patří k jednomu kanálu. V menu otevřete svůj kanál Manual/API a poté <b>Koncoví zákazníci</b>, nebo stiskněte <b>Zobrazit vše</b> v boxu <b>Koncoví zákazníci</b> na stránce kanálu.

Seznam zobrazuje <b>Název</b>, <b>E-mail</b>, <b>telefon</b>, <b>umístění</b> a <b>od</b> (kdy jste je přidali). Má dvě karty:

- <b>Aktivní</b>: vaši současní koncoví zákazníci.
- <b>Neaktivní</b>: koncoví zákazníci, které jste vypnuli.

Stránku <b>Koncoví zákazníci</b> mají jen kanály Manual/API. U připojených kanálů přicházejí údaje o kupujícím s každou objednávkou z vašeho obchodu.

## Přidání koncového zákazníka

1. Na stránce <b>Koncoví zákazníci</b> stiskněte <b>Vytvořit koncového zákazníka</b>.
2. Otevře se formulář <b>Nový koncový zákazník</b>. Vyplňte:
   - <b>Společnost</b>: pokud je váš kupující firma.
   - <b>Jméno kontaktu</b>: jméno na přepravním štítku.
   - <b>E-mail</b>
   - <b>telefon</b>: alespoň 6 znaků, pokud ho vyplníte.
   - <b>Adresa</b>: dodací adresa. Země je zpočátku země našeho obchodu. Pokud váš kupující žije jinde, změňte ji.
3. Stiskněte <b>Uložit</b>.

<!-- screenshot: formulář New client s poli Company, Contact name, Email, phone a Address -->

Otevře se stránka koncového zákazníka. Odtud můžete stisknout <b>Vytvořit objednávku</b>. Viz [Ruční zadávání objednávek](/docs/placing-orders-manually).

Adresa musí být úplná pro zvolenou zemi. Formulář vám sdělí, co chybí, například <b>Adresa je povinná</b>, <b>Město je povinné</b>, <b>Poštovní směrovací číslo je povinné</b> nebo <b>Provincie je povinná</b>. Některé země nemají PSČ nebo město a formulář je pak nevyžaduje.

## Přidání mnoha koncových zákazníků z tabulky

1. Na stránce <b>Koncoví zákazníci</b> stiskněte <b>Nahrajte soubor</b>.
2. V okně <b>Importujte své koncové zákazníky</b> stáhněte šablonu.
3. Vyplňte jednoho koncového zákazníka na řádek v těchto sloupcích: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Každý sloupec kromě address_line_2 musí být vyplněn a email musí být platná e-mailová adresa.
4. Do country_code zadejte dvoupísmenný kód země, například GB, ES, DE nebo FR.
5. Nahrajte soubor.

## Změna koncového zákazníka

Otevřete koncového zákazníka a stiskněte <b>Upravit</b>. Na stránce <b>Upravit koncového zákazníka</b> můžete změnit <b>Společnost</b>, <b>Jméno kontaktu</b>, <b>E-mail</b>, <b>telefon</b> a <b>Dodací adresa</b>.

Nová adresa se použije pro nové objednávky. U objednávky, která je stále v košíku, můžete dodací adresu změnit také na stránce košíku pomocí <b>Upravit</b> pod adresou.

## Deaktivace koncového zákazníka

Na stránce <b>Upravit koncového zákazníka</b> vypněte <b>stav</b>. Koncový zákazník se přesune na kartu <b>Neaktivní</b>. Jeho dřívější objednávky zůstanou zachovány. Chcete-li ho znovu používat, <b>stav</b> opět zapněte.

## Koncoví zákazníci přes API

Váš vlastní systém může koncové zákazníky přes API vypisovat, vytvářet, měnit a deaktivovat a vytvářet pro ně objednávky. Viz [Kanál Manual/API](/docs/manual-and-api-channel).

## Když se něco pokazí

- <b>Nemohu najít Vytvořit koncového zákazníka.</b> Tlačítko je jen u kanálů Manual/API, a to jen dokud je kanál otevřený. Ostatní kanály stránku <b>Koncoví zákazníci</b> nemají.
- <b>Formulář hlásí, že je povinné město, PSČ nebo provincie.</b> Adresa není pro danou zemi úplná. Vyplňte pole, které formulář uvádí. Zkontrolujte, zda je země správná.
- <b>Formulář hlásí, že e-mail není platný.</b> Zkontrolujte mezery a chybějící @ nebo tečku. E-mail můžete také nechat prázdný.
- <b>Můj koncový zákazník není v seznamu.</b> Podívejte se na kartu <b>Neaktivní</b>. Zkontrolujte také, zda jste ve správném kanálu: koncoví zákazníci jednoho kanálu se v jiném nezobrazují.
- <b>Nahrání mé tabulky selhalo u některých řádků.</b> Zkontrolujte, zda je vyplněn každý povinný sloupec (prázdný smí být jen address_line_2), zda je e-mail platný, zda je country_code dvoupísmenný kód a zda adresa obsahuje pole, která daná země vyžaduje.
