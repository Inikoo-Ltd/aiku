---
title: Vytváranie klientov cez API
summary: Ako váš systém vytvára, mení a vyhľadáva klientov cez naše API, s kompletným príkladom požiadavky a odpovede, poľami, ktoré môžete poslať, a významom každej chyby.
date: 2026-10-05
source_date: 2026-10-05
tags: api, klienti, vytvorenie klienta, adresa, kód krajiny, integrácia, vývojár
category: sales-channels
series: manual
order: 5
shops: awd, dssk, dse
---

<aside class="tldr">
Pošlite <b>POST</b> na <b>https://api.aiku.io/dropshipping/clients</b> so svojím tokenom API a telom v JSON. Potrebujeme iba dodaciu adresu s krajinou ako kódom ISO, napríklad <b>"country_code": "GB"</b>. Odpovieme <b>201</b> s novým klientom; jeho <b>id</b> si uchovajte, aby ste pre tohto klienta mohli vytvárať objednávky. Na testovacom prostredí (staging) použite namiesto toho <b>https://api.aiku-sandbox.uk</b>.
</aside>

## Čo je klient

Klient je osoba alebo firma, ktorej posielate objednávku: váš kupujúci. Každá objednávka, ktorú vytvoríte cez API, patrí klientovi, preto váš systém najprv vytvorí klienta a potom preň vytvára objednávky. Klienti vytvorení cez API sa zobrazujú v <b>Klienti</b> pod vaším kanálom rovnako ako tí, ktorých pridáte ručne.

Najprv potrebujete token API. Ako ho získať, nájdete v [Kanál Manual/API](/docs/manual-and-api-channel). Token určuje kanál: klienti sa vytvárajú v kanáli, ku ktorému token patrí. Token nesmie byť iba na čítanie.

## Požiadavka

| | |
|---|---|
| Metóda | <b>POST</b> |
| Adresa (ostrá prevádzka) | <b>https://api.aiku.io/dropshipping/clients</b> |
| Adresa (staging) | <b>https://api.aiku-sandbox.uk/dropshipping/clients</b> |
| Hlavičky | <b>Authorization: Bearer</b> a za tým váš token<br><b>Content-Type: application/json</b> |

Odpoveď je vždy JSON. Hlavičku <b>Accept</b> posielať nemusíte.

### Kompletný príklad

```bash
curl -X POST https://api.aiku.io/dropshipping/clients \
  -H "Authorization: Bearer 123|AbCdEf..." \
  -H "Content-Type: application/json" \
  -d '{
    "reference": "WEB-10045",
    "contact_name": "Jane Smith",
    "company_name": "Smith Gifts Ltd",
    "email": "jane@example.com",
    "phone": "+44 7700 900123",
    "address": {
      "address_line_1": "12 High Street",
      "address_line_2": "Flat 3",
      "locality": "Sheffield",
      "administrative_area": "South Yorkshire",
      "postal_code": "S1 2AB",
      "country_code": "GB"
    }
  }'
```

Najmenšia požiadavka, ktorú prijmeme, je iba krajina:

```json
{
  "address": { "country_code": "GB" }
}
```

Takýto klient nemôže prijímať balíky, preto vždy posielajte celú dodaciu adresu, keď ju máte.

### Polia

| Pole | Povinné | Čo poslať |
|---|---|---|
| <b>address</b> | Áno | Dodacia adresa ako objekt s poľami uvedenými nižšie. |
| <b>address.country_code</b> | Áno | Krajina ako kód ISO: dve písmená (<b>GB</b>, <b>ES</b>, <b>DE</b>) alebo tri písmená (<b>GBR</b>, <b>ESP</b>, <b>DEU</b>). Veľké alebo malé písmená. |
| <b>address.address_line_1</b> | Pre doručenie | Ulica a číslo. |
| <b>address.address_line_2</b> | Nie | Byt, poschodie, budova. |
| <b>address.locality</b> | Pre doručenie | Obec alebo mesto. |
| <b>address.administrative_area</b> | Závisí od krajiny | Okres, štát alebo provincia, ak ju krajina používa. |
| <b>address.postal_code</b> | Pre doručenie | PSČ. |
| <b>address.dependent_locality</b> | Nie | Mestská časť alebo štvrť, ak ju krajina používa. |
| <b>address.sorting_code</b> | Nie | Iba pre krajiny, ktoré používajú triediaci kód. |
| <b>reference</b> | Nie | Váš vlastný kód klienta, napríklad číslo zákazníka vo vašom obchode. Musí byť jedinečný vo vašom kanáli. |
| <b>contact_name</b> | Nie | Meno osoby. |
| <b>company_name</b> | Nie | Názov spoločnosti. |
| <b>email</b> | Nie | Platná emailová adresa. |
| <b>phone</b> | Nie | Aspoň 6 znakov. Použite medzinárodný formát, napríklad <b>+44 7700 900123</b>, aby mohol kuriér zavolať. |

Polia adresy, ktoré nie sú v tomto zozname, napríklad <b>city</b>, <b>state</b>, <b>county</b> alebo <b>country</b>, sa ignorujú. Používajte názvy uvedené vyššie. Polia <b>first_name</b> ani <b>last_name</b> neexistujú: celé meno pošlite v <b>contact_name</b>.

Staršie integrácie môžu posielať <b>address.country_id</b>, naše vlastné číslo krajiny. Stále funguje, ale používajte <b>country_code</b>: ak pošlete obe, rozhodne <b>country_code</b>.

### Odpoveď, keď všetko funguje

Odpovieme <b>201 Created</b> s novým klientom:

```json
{
  "data": {
    "id": 52817,
    "ulid": "01M4639WS5Z7QT08CNW0M0DEJQ",
    "reference": "WEB-10045",
    "active": null,
    "name": "Smith Gifts Ltd",
    "contact_name": "Jane Smith",
    "company_name": "Smith Gifts Ltd",
    "location": ["GB", "United Kingdom", "Sheffield"],
    "email": "jane@example.com",
    "phone": "+44 7700 900123",
    "created_at": "2026-10-05T13:15:59.000000Z",
    "updated_at": "2026-10-05T13:15:59.000000Z",
    "address": {
      "id": 9123456,
      "address_line_1": "12 High Street",
      "address_line_2": "Flat 3",
      "sorting_code": null,
      "postal_code": "S1 2AB",
      "locality": "Sheffield",
      "dependent_locality": null,
      "administrative_area": "South Yorkshire",
      "country_code": "GB",
      "country_id": 48,
      "checksum": "74d55290109e98f64b7d908a3e66b9d8",
      "created_at": "2026-10-05T13:15:59.000000Z",
      "updated_at": "2026-10-05T13:15:59.000000Z",
      "country": { "code": "GB", "iso3": "GBR", "name": "United Kingdom" },
      "formatted_address": "<p translate=\"no\">...12 High Street<br>Flat 3<br>Sheffield<br>S1 2AB<br>United Kingdom</p>",
      "can_edit": null,
      "can_delete": null
    }
  },
  "message": "Client created successfully"
}
```

<b>name</b> je názov spoločnosti, ak ho pošlete, inak meno kontaktu. <b>formatted_address</b> je adresa ako HTML, pripravená na zobrazenie.

Uchovajte si <b>data.id</b>. Potrebujete ho na vytváranie objednávok pre tohto klienta: <b>POST /dropshipping/order/client/{id}/store</b>.

## Zmena klienta

Pošlite <b>PATCH</b> na <b>/dropshipping/clients/{id}</b> iba s poľami, ktoré chcete zmeniť. Keď meníte adresu, pošlite celú adresu vrátane <b>country_code</b>.

```bash
curl -X PATCH https://api.aiku.io/dropshipping/clients/52817 \
  -H "Authorization: Bearer 123|AbCdEf..." \
  -H "Content-Type: application/json" \
  -d '{ "phone": "+44 7700 900999" }'
```

Odpovieme <b>200</b> s klientom v rovnakom tvare ako vyššie a s <b>"message": "Client updated successfully"</b>.

## Vyhľadanie klientov

- <b>GET /dropshipping/clients</b> vypíše klientov vášho kanála po stránkach.
- <b>GET /dropshipping/clients/{id}</b> zobrazí jedného klienta.
- <b>DELETE /dropshipping/clients/{id}</b> deaktivuje klienta. Jeho minulé objednávky sa zachovajú.

Aby ste nevytvorili toho istého kupujúceho dvakrát, pošlite svoje číslo zákazníka ako <b>reference</b>. Druhý klient s rovnakou <b>reference</b> v tom istom kanáli sa odmietne.

## Keď sa niečo pokazí

Keď požiadavku odmietneme kvôli údajom, odpovieme <b>422</b> so správou <b>message</b> a chybným poľom v <b>errors</b>:

```json
{
  "message": "Unknown country code \"UK\". Send the ISO code of the country, two letters (GB) or three letters (GBR).",
  "errors": {
    "address.country_code": [
      "Unknown country code \"UK\". Send the ISO code of the country, two letters (GB) or three letters (GBR)."
    ]
  }
}
```

- <b>"The client's delivery address is required"</b>. Telo nemá objekt <b>address</b>. Polia adresy musia byť vnútri <b>address</b>, nie na najvyššej úrovni tela.
- <b>"The country is required"</b>. Adresa nemá <b>country_code</b>. Pridajte ho.
- <b>"Unknown country code"</b>. Kód nie je kódom krajiny ISO. Spojené kráľovstvo je <b>GB</b> alebo <b>GBR</b>, nie <b>UK</b>.
- <b>"The reference has already been taken"</b>. Iný klient v tomto kanáli má túto <b>reference</b>. Použite inú alebo zmeňte existujúceho klienta cez <b>PATCH</b>.
- <b>"The phone must be at least 6 characters"</b>. Pošlite celé telefónne číslo alebo <b>phone</b> vynechajte.
- <b>401</b> so správou o hlavičke <b>Authorization</b>. Token chýba, je neúplný alebo bol odstránený. Skopírujte celý token vrátane čísla a <b>|</b> na začiatku. Staging potrebuje vlastný token.
- <b>403 "This API token is read only."</b>. Vygenerujte token bez začiarknutého <b>Iba na čítanie</b>.
- <b>429</b>. Každý token môže vykonať najviac 120 požiadaviek za minútu. Spomaľte a skúste to znova o minútu.

Každá požiadavka vášho systému je uvedená na karte <b>Volania API</b> na stránke <b>API</b> vášho kanála spolu s odpoveďou, ktorú sme dali. Keď požiadavka nerobí to, čo očakávate, pozrite sa najprv tam.
