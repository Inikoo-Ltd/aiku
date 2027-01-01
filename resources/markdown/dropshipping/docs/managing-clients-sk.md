---
title: Správa klientov
summary: Pridávajte kupujúcich, ktorým posielate tovar, ako klientov kanála Manual/API, jednotlivo alebo z tabuľky, a neskôr ich upravujte alebo deaktivujte.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, klienti, zákazníci, dodacia adresa, import
category: orders
series: manual
order: 3
shops: awd, dssk, dse
videos: https://v.awreels.com/v/700042737fbd9873bef6608bee6b8079.mp4
---

<aside class="tldr">
Klient je osoba, ktorej predávate: balík posielame na adresu klienta. V kanáli Manual/API otvorte <b>Klienti</b> a stlačením <b>Vytvoriť koncového zákazníka</b> pridajte jedného alebo <b>Nahrať súbor</b> pridajte viacerých z tabuľky. Každá objednávka v kanáli Manual/API sa vytvára zo stránky klienta.
</aside>

## Kde sa klienti nachádzajú

Klienti patria k jednému kanálu. V menu otvorte svoj kanál Manual/API a potom <b>Klienti</b> alebo stlačte <b>Zobraziť všetko</b> v poli <b>Klienti</b> na stránke kanála.

Zoznam zobrazuje <b>Názov</b>, <b>Email</b>, <b>telefón</b>, <b>lokácia</b> a <b>od</b> (kedy ste ich pridali). Má dve karty:

- <b>Aktívne</b>: vaši súčasní klienti.
- <b>Neaktívne</b>: klienti, ktorých ste vypli.

Stránku <b>Klienti</b> majú iba kanály Manual/API. V pripojených kanáloch prichádzajú údaje o kupujúcom s každou objednávkou z vášho obchodu.

## Pridanie klienta

1. Na stránke <b>Klienti</b> stlačte <b>Vytvoriť koncového zákazníka</b>.
2. Otvorí sa formulár <b>Nový klient</b>. Vyplňte:
   - <b>Spoločnosť</b>: ak je váš kupujúci firma.
   - <b>Meno kontaktu</b>: meno na prepravný štítok.
   - <b>Email</b>
   - <b>telefón</b>: aspoň 6 znakov, ak ho vyplníte.
   - <b>Adresa</b>: dodacia adresa. Krajina sa na začiatku nastaví na krajinu nášho obchodu. Zmeňte ju, ak váš kupujúci býva inde.
3. Stlačte <b>Uložiť</b>.

<!-- screenshot: the New client form with Company, Contact name, Email, phone and Address -->

Otvorí sa stránka klienta. Odtiaľto môžete stlačiť <b>Vytvoriť objednávku</b>. Pozrite si [Ručné zadávanie objednávok](/docs/placing-orders-manually).

Adresa musí byť úplná pre krajinu, ktorú vyberiete. Formulár vám povie, čo chýba, napríklad <b>Adresa je povinná</b>, <b>Mesto je povinné</b>, <b>PSČ je povinné</b> alebo <b>Provincia je povinná</b>. Niektoré krajiny nemajú PSČ alebo mesto a formulár ich potom nepýta.

## Pridanie viacerých klientov z tabuľky

1. Na stránke <b>Klienti</b> stlačte <b>Nahrať súbor</b>.
2. V okne <b>Importujte svojich klientov</b> stiahnite šablónu.
3. Vyplňte jedného klienta na riadok s týmito stĺpcami: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Každý stĺpec okrem address_line_2 musí byť vyplnený a email musí byť platná emailová adresa.
4. Pre country_code použite dvojpísmenový kód krajiny, napríklad GB, ES, DE alebo FR.
5. Nahrajte súbor.

## Zmena klienta

Otvorte klienta a stlačte <b>Upraviť</b>. Na stránke <b>Upraviť klienta</b> môžete zmeniť <b>Spoločnosť</b>, <b>Meno kontaktu</b>, <b>Email</b>, <b>telefón</b> a <b>Dodacia adresa</b>.

Nová adresa sa používa pre nové objednávky. Pri objednávke, ktorá je ešte v košíku, môžete dodaciu adresu zmeniť aj na stránke košíka cez <b>Upraviť</b> pod adresou.

## Deaktivácia klienta

Na stránke <b>Upraviť klienta</b> vypnite <b>stav</b>. Klient sa presunie na kartu <b>Neaktívne</b>. Jeho minulé objednávky zostanú. Ak ho chcete znova používať, zapnite <b>stav</b> späť.

## Klienti cez API

Váš vlastný systém môže vypisovať, vytvárať, meniť a deaktivovať klientov cez API a vytvárať pre nich objednávky. Pozrite si [Kanál Manual/API](/docs/manual-and-api-channel).

## Keď sa niečo pokazí

- <b>Nemôžem nájsť Vytvoriť koncového zákazníka.</b> Tlačidlo je iba v kanáloch Manual/API, a to iba kým je kanál otvorený. Iné kanály nemajú stránku <b>Klienti</b>.
- <b>Formulár hovorí, že mesto, PSČ alebo provincia sú povinné.</b> Adresa nie je pre danú krajinu úplná. Vyplňte pole, ktoré uvádza. Skontrolujte, či je krajina správna.
- <b>Formulár hovorí, že email nie je platný.</b> Skontrolujte medzery a chýbajúcu @ alebo bodku. Email môžete tiež nechať prázdny.
- <b>Môj klient nie je v zozname.</b> Pozrite sa na kartu <b>Neaktívne</b>. Skontrolujte aj, či ste v správnom kanáli: klienti jedného kanála sa v inom nezobrazujú.
- <b>Nahrávanie mojej tabuľky zlyhalo pri niektorých riadkoch.</b> Skontrolujte, či je vyplnený každý povinný stĺpec (prázdny môže byť iba address_line_2), email je platný, country_code je dvojpísmenový kód a adresa má polia, ktoré krajina potrebuje.
