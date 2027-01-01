---
title: Végügyfelek létrehozása az API-val
summary: Hogyan hoz létre, módosít és keres végügyfeleket a rendszere az API-nkon keresztül, egy teljes példakéréssel és -válasszal, a küldhető mezőkkel, és azzal, hogy mit jelent az egyes hiba.
date: 2026-10-05
source_date: 2026-10-05
tags: api, végügyfelek, végügyfél létrehozása, cím, országkód, integráció, fejlesztő
category: sales-channels
series: manual
order: 5
shops: awd, dssk, dse
---

<aside class="tldr">
Küldjön <b>POST</b> kérést a <b>https://api.aiku.io/dropshipping/clients</b> címre az API-tokenjével és egy JSON-törzzsel. Csak a szállítási címre van szükségünk, az országgal együtt ISO-kódként, például <b>"country_code": "GB"</b>. <b>201</b> kóddal válaszolunk az új végügyféllel; őrizze meg az <b>id</b> értékét, hogy rendeléseket hozhasson létre ennek a végügyfélnek. Staging környezetben a <b>https://api.aiku-sandbox.uk</b> címet használja helyette.
</aside>

## Mi az a végügyfél

A végügyfél az a személy vagy vállalkozás, akinek a rendelést küldi: az Ön vevője. Minden, az API-n keresztül létrehozott rendelés egy végügyfélhez tartozik, ezért a rendszere először létrehozza a végügyfelet, majd rendeléseket hoz létre neki. Az API-n keresztül létrehozott végügyfelek a csatornája <b>Végügyfelek</b> oldalán jelennek meg, ugyanúgy, mint a kézzel hozzáadottak.

Először szüksége van egy API-tokenre. Lásd: [A Manual/API csatorna](/docs/manual-and-api-channel) a megszerzésének módjáról. A token határozza meg a csatornát: a végügyfelek abban a csatornában jönnek létre, amelyhez a token tartozik. A token nem lehet csak olvasható.

## A kérés

| | |
|---|---|
| Metódus | <b>POST</b> |
| Cím (éles) | <b>https://api.aiku.io/dropshipping/clients</b> |
| Cím (staging) | <b>https://api.aiku-sandbox.uk/dropshipping/clients</b> |
| Fejlécek | <b>Authorization: Bearer</b>, majd a tokenje<br><b>Content-Type: application/json</b> |

A válasz mindig JSON. Nem kell <b>Accept</b> fejlécet küldenie.

### Egy teljes példa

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

A legkisebb kérés, amelyet elfogadunk, csak az ország:

```json
{
  "address": { "country_code": "GB" }
}
```

Egy ilyen végügyfél nem tud csomagot fogadni, ezért ha megvan, mindig küldje el a teljes szállítási címet.

### A mezők

| Mező | Kötelező | Mit küldjön |
|---|---|---|
| <b>address</b> | Igen | A szállítási cím, objektumként az alábbi mezőkkel. |
| <b>address.country_code</b> | Igen | Az ország ISO-kódja: két betű (<b>GB</b>, <b>ES</b>, <b>DE</b>) vagy három betű (<b>GBR</b>, <b>ESP</b>, <b>DEU</b>). Kis- vagy nagybetűvel. |
| <b>address.address_line_1</b> | Kiszállításhoz | Utca és házszám. |
| <b>address.address_line_2</b> | Nem | Lakás, emelet, épület. |
| <b>address.locality</b> | Kiszállításhoz | Város vagy község. |
| <b>address.administrative_area</b> | Országtól függ | Megye, állam vagy tartomány, ahol az ország használ ilyet. |
| <b>address.postal_code</b> | Kiszállításhoz | Irányítószám. |
| <b>address.dependent_locality</b> | Nem | Kerület vagy városrész, ahol az ország használ ilyet. |
| <b>address.sorting_code</b> | Nem | Csak azokhoz az országokhoz, amelyek használnak rendezési kódot. |
| <b>reference</b> | Nem | A végügyfél saját kódja, például a vevőszám az áruházában. A csatornáján belül egyedinek kell lennie. |
| <b>contact_name</b> | Nem | A személy neve. |
| <b>company_name</b> | Nem | A cég neve. |
| <b>email</b> | Nem | Érvényes e-mail-cím. |
| <b>phone</b> | Nem | Legalább 6 karakter. Használja a nemzetközi formátumot, például <b>+44 7700 900123</b>, hogy a futár fel tudja hívni. |

Az ezen a listán nem szereplő címmezőket, például a <b>city</b>, <b>state</b>, <b>county</b> vagy <b>country</b> mezőt, figyelmen kívül hagyjuk. Használja a fenti neveket. Nincs <b>first_name</b> vagy <b>last_name</b> mező: a teljes nevet a <b>contact_name</b> mezőben küldje.

A régebbi integrációk küldhetik az <b>address.country_id</b> mezőt, amely az országnak a mi saját számunk. Még működik, de használja a <b>country_code</b> mezőt: ha mindkettőt elküldi, a <b>country_code</b> az érvényes.

### A válasz, ha sikerült

<b>201 Created</b> kóddal válaszolunk az új végügyféllel:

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

A <b>name</b> a cég neve, ha küld ilyet, különben a kapcsolattartó neve. A <b>formatted_address</b> a cím HTML-ként, megjelenítésre készen.

Őrizze meg a <b>data.id</b> értéket. Erre van szüksége ahhoz, hogy rendeléseket hozzon létre ennek a végügyfélnek: <b>POST /dropshipping/order/client/{id}/store</b>.

## Végügyfél módosítása

Küldjön <b>PATCH</b> kérést a <b>/dropshipping/clients/{id}</b> címre, csak a módosítani kívánt mezőkkel. Ha a címet módosítja, küldje el a teljes címet, a <b>country_code</b> mezővel együtt.

```bash
curl -X PATCH https://api.aiku.io/dropshipping/clients/52817 \
  -H "Authorization: Bearer 123|AbCdEf..." \
  -H "Content-Type: application/json" \
  -d '{ "phone": "+44 7700 900999" }'
```

<b>200</b> kóddal válaszolunk a végügyféllel, a fentivel azonos alakban, és <b>"message": "Client updated successfully"</b> üzenettel.

## A végügyfelek megkeresése

- A <b>GET /dropshipping/clients</b> oldalanként listázza a csatornája végügyfeleit.
- A <b>GET /dropshipping/clients/{id}</b> egy végügyfelet mutat.
- A <b>DELETE /dropshipping/clients/{id}</b> deaktivál egy végügyfelet. A korábbi rendelései megmaradnak.

Hogy ne hozza létre kétszer ugyanazt a vevőt, küldje el a saját vevőszámát <b>reference</b> mezőként. Ugyanabban a csatornában a második, azonos <b>reference</b> értékű végügyfelet elutasítjuk.

## Ha valami nem működik

Amikor az adatok miatt elutasítunk egy kérést, <b>422</b> kóddal válaszolunk egy <b>message</b> üzenettel, és a hibás mezővel az <b>errors</b> alatt:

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

- <b>"The client's delivery address is required"</b>. A törzsben nincs <b>address</b> objektum. A címmezőknek az <b>address</b> belsejében kell lenniük, nem a törzs legfelső szintjén.
- <b>"The country is required"</b>. A címben nincs <b>country_code</b>. Adja hozzá.
- <b>"Unknown country code"</b>. A kód nem ISO-országkód. Az Egyesült Királyság <b>GB</b> vagy <b>GBR</b>, nem <b>UK</b>.
- <b>"The reference has already been taken"</b>. Ebben a csatornában egy másik végügyfélnek már ez a <b>reference</b> értéke. Használjon másikat, vagy módosítsa a meglévő végügyfelet <b>PATCH</b> kéréssel.
- <b>"The phone must be at least 6 characters"</b>. Küldje el a teljes telefonszámot, vagy hagyja ki a <b>phone</b> mezőt.
- <b>401</b>, az <b>Authorization</b> fejlécről szóló üzenettel. A token hiányzik, hiányos vagy törölve van. Másolja ki a teljes tokent, az elején lévő számmal és a <b>|</b> jellel együtt. A staging környezethez saját token kell.
- <b>403 "This API token is read only."</b>. Generáljon olyan tokent, amelyen nincs bejelölve a <b>Csak olvasható</b>.
- <b>429</b>. Minden token percenként legfeljebb 120 kérést tehet. Lassítson, és egy perc múlva próbálja újra.

A rendszere minden kérése szerepel a csatornája <b>API</b> oldalának <b>API-hívások</b> lapján, az általunk adott válasszal együtt. Ha egy kérés nem azt teszi, amit vár, először ott nézzen körül.
