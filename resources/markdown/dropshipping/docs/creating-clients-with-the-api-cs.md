---
title: Vytváření koncových zákazníků přes API
summary: Jak váš systém vytváří, mění a vyhledává koncové zákazníky přes naše API, s kompletním příkladem požadavku a odpovědi, poli, která můžete odeslat, a významem jednotlivých chyb.
date: 2026-10-05
source_date: 2026-10-05
tags: api, koncoví zákazníci, vytvoření zákazníka, adresa, kód země, integrace, vývojář
category: sales-channels
series: manual
order: 5
shops: awd, dssk, dse
---

<aside class="tldr">
Odešlete <b>POST</b> na <b>https://api.aiku.io/dropshipping/clients</b> se svým tokenem API a tělem ve formátu JSON. Potřebujeme jen dodací adresu se zemí jako kódem ISO, například <b>"country_code": "GB"</b>. Odpovíme <b>201</b> a novým koncovým zákazníkem; uložte si jeho <b>id</b>, abyste mohli vytvářet objednávky pro tohoto zákazníka. Na testovacím prostředí (staging) použijte místo toho <b>https://api.aiku-sandbox.uk</b>.
</aside>

## Co je koncový zákazník

Koncový zákazník je osoba nebo firma, které posíláte objednávku: váš kupující. Každá objednávka, kterou vytvoříte přes API, patří k nějakému koncovému zákazníkovi, takže váš systém nejprve vytvoří zákazníka a poté pro něj vytváří objednávky. Koncoví zákazníci vytvoření přes API se zobrazují v části <b>Koncoví zákazníci</b> pod vaším kanálem, stejně jako ti, které přidáte ručně.

Nejprve potřebujete token API. Jak ho získat, najdete v části [Kanál Manual/API](/docs/manual-and-api-channel). Token určuje kanál: koncoví zákazníci se vytvářejí v kanálu, ke kterému token patří. Token nesmí být pouze pro čtení.

## Požadavek

| | |
|---|---|
| Metoda | <b>POST</b> |
| Adresa (ostrý provoz) | <b>https://api.aiku.io/dropshipping/clients</b> |
| Adresa (staging) | <b>https://api.aiku-sandbox.uk/dropshipping/clients</b> |
| Hlavičky | <b>Authorization: Bearer</b> následované vaším tokenem<br><b>Content-Type: application/json</b> |

Odpověď je vždy ve formátu JSON. Hlavičku <b>Accept</b> posílat nemusíte.

### Kompletní příklad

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

Nejmenší požadavek, který přijmeme, obsahuje jen zemi:

```json
{
  "address": { "country_code": "GB" }
}
```

S takovým koncovým zákazníkem nelze doručovat zásilky, proto vždy posílejte celou dodací adresu, pokud ji máte.

### Pole

| Pole | Povinné | Co odeslat |
|---|---|---|
| <b>address</b> | Ano | Dodací adresa jako objekt s poli uvedenými níže. |
| <b>address.country_code</b> | Ano | Země jako kód ISO: dvě písmena (<b>GB</b>, <b>ES</b>, <b>DE</b>) nebo tři písmena (<b>GBR</b>, <b>ESP</b>, <b>DEU</b>). Velká nebo malá písmena. |
| <b>address.address_line_1</b> | Pro doručení | Ulice a číslo. |
| <b>address.address_line_2</b> | Ne | Byt, patro, budova. |
| <b>address.locality</b> | Pro doručení | Obec nebo město. |
| <b>address.administrative_area</b> | Podle země | Hrabství, stát nebo provincie, pokud je v dané zemi používá. |
| <b>address.postal_code</b> | Pro doručení | PSČ. |
| <b>address.dependent_locality</b> | Ne | Městská část nebo čtvrť, pokud ji daná země používá. |
| <b>address.sorting_code</b> | Ne | Jen pro země, které používají třídicí kód. |
| <b>reference</b> | Ne | Váš vlastní kód koncového zákazníka, například číslo zákazníka ve vašem obchodě. V rámci vašeho kanálu musí být jedinečný. |
| <b>contact_name</b> | Ne | Jméno osoby. |
| <b>company_name</b> | Ne | Název společnosti. |
| <b>email</b> | Ne | Platná e-mailová adresa. |
| <b>phone</b> | Ne | Alespoň 6 znaků. Použijte mezinárodní formát, například <b>+44 7700 900123</b>, aby mohl dopravce zavolat. |

Pole adresy, která nejsou v tomto seznamu, například <b>city</b>, <b>state</b>, <b>county</b> nebo <b>country</b>, se ignorují. Používejte výše uvedené názvy. Pole <b>first_name</b> ani <b>last_name</b> neexistují: celé jméno posílejte v <b>contact_name</b>.

Starší integrace mohou posílat <b>address.country_id</b>, naše vlastní číslo země. Stále funguje, ale používejte <b>country_code</b>: pokud pošlete obojí, má přednost <b>country_code</b>.

### Odpověď, když vše proběhne v pořádku

Odpovíme <b>201 Created</b> a novým koncovým zákazníkem:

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

<b>name</b> je název společnosti, pokud jej pošlete, jinak jméno kontaktu. <b>formatted_address</b> je adresa ve formátu HTML, připravená k zobrazení.

Uložte si <b>data.id</b>. Potřebujete ho k vytváření objednávek pro tohoto koncového zákazníka: <b>POST /dropshipping/order/client/{id}/store</b>.

## Změna koncového zákazníka

Odešlete <b>PATCH</b> na <b>/dropshipping/clients/{id}</b> jen s poli, která chcete změnit. Když měníte adresu, pošlete celou adresu včetně <b>country_code</b>.

```bash
curl -X PATCH https://api.aiku.io/dropshipping/clients/52817 \
  -H "Authorization: Bearer 123|AbCdEf..." \
  -H "Content-Type: application/json" \
  -d '{ "phone": "+44 7700 900999" }'
```

Odpovíme <b>200</b> a koncovým zákazníkem ve stejném tvaru jako výše a <b>"message": "Client updated successfully"</b>.

## Vyhledání koncových zákazníků

- <b>GET /dropshipping/clients</b> vypíše koncové zákazníky vašeho kanálu po stránkách.
- <b>GET /dropshipping/clients/{id}</b> zobrazí jednoho koncového zákazníka.
- <b>DELETE /dropshipping/clients/{id}</b> deaktivuje koncového zákazníka. Jeho dřívější objednávky zůstanou zachovány.

Abyste nevytvořili téhož kupujícího dvakrát, posílejte své vlastní číslo zákazníka jako <b>reference</b>. Druhý koncový zákazník se stejnou hodnotou <b>reference</b> ve stejném kanálu je odmítnut.

## Když se něco pokazí

Když požadavek odmítneme kvůli datům, odpovíme <b>422</b> s polem <b>message</b> a chybným polem v <b>errors</b>:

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

- <b>"The client's delivery address is required"</b>. Tělo požadavku neobsahuje objekt <b>address</b>. Pole adresy musí být uvnitř <b>address</b>, ne na nejvyšší úrovni těla.
- <b>"The country is required"</b>. Adresa nemá <b>country_code</b>. Doplňte ho.
- <b>"Unknown country code"</b>. Kód není kódem země podle ISO. Spojené království je <b>GB</b> nebo <b>GBR</b>, ne <b>UK</b>.
- <b>"The reference has already been taken"</b>. Jiný koncový zákazník v tomto kanálu má tutéž hodnotu <b>reference</b>. Použijte jinou, nebo existujícího zákazníka změňte pomocí <b>PATCH</b>.
- <b>"The phone must be at least 6 characters"</b>. Pošlete celé telefonní číslo, nebo pole <b>phone</b> vynechte.
- <b>401</b> se zprávou o hlavičce <b>Authorization</b>. Token chybí, je neúplný nebo smazaný. Zkopírujte celý token včetně čísla a znaku <b>|</b> na začátku. Staging potřebuje vlastní token.
- <b>403 "This API token is read only."</b>. Vygenerujte token bez zaškrtnutého <b>Pouze pro čtení</b>.
- <b>429</b>. Každý token může provést až 120 požadavků za minutu. Zpomalte a zkuste to znovu po minutě.

Každý požadavek, který váš systém odešle, je uveden na kartě <b>Volání API</b> na stránce <b>API</b> vašeho kanálu, spolu s naší odpovědí. Když požadavek nedělá, co očekáváte, podívejte se nejdřív tam.
