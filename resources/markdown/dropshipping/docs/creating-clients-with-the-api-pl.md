---
title: Tworzenie klientów przez API
summary: Jak system tworzy, zmienia i wyszukuje klientów przez nasze API, z pełnym przykładem żądania i odpowiedzi, polami, które można wysłać, i znaczeniem każdego błędu.
date: 2026-10-05
source_date: 2026-10-05
tags: api, klienci, tworzenie klienta, adres, kod kraju, integracja, programista
category: sales-channels
series: manual
order: 5
shops: awd, dssk, dse
---

<aside class="tldr">
Wyślij <b>POST</b> na adres <b>https://api.aiku.io/dropshipping/clients</b> z tokenem API i treścią JSON. Potrzebujemy jedynie adresu dostawy z krajem w postaci kodu ISO, na przykład <b>"country_code": "GB"</b>. Odpowiadamy <b>201</b> i danymi nowego klienta; zachowaj jego <b>id</b>, aby tworzyć zamówienia dla tego klienta. W środowisku testowym użyj zamiast tego <b>https://api.aiku-sandbox.uk</b>.
</aside>

## Czym jest klient

Klient to osoba lub firma, do której wysyłane jest zamówienie: Państwa kupujący. Każde zamówienie tworzone przez API należy do klienta, więc system najpierw tworzy klienta, a potem zamówienia dla niego. Klienci utworzeni przez API pojawiają się w <b>Klienci</b> w Państwa kanale, tak samo jak ci dodani ręcznie.

Najpierw potrzebny jest token API. Jak go uzyskać, opisano w [Kanał Manual/API](/docs/manual-and-api-channel). Token określa kanał: klienci są tworzeni w kanale, do którego należy token. Token nie może być tylko do odczytu.

## Żądanie

| | |
|---|---|
| Metoda | <b>POST</b> |
| Adres (produkcyjny) | <b>https://api.aiku.io/dropshipping/clients</b> |
| Adres (testowy) | <b>https://api.aiku-sandbox.uk/dropshipping/clients</b> |
| Nagłówki | <b>Authorization: Bearer</b> a po nim token<br><b>Content-Type: application/json</b> |

Odpowiedź jest zawsze w formacie JSON. Nie trzeba wysyłać nagłówka <b>Accept</b>.

### Pełny przykład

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

Najmniejsze akceptowane żądanie zawiera tylko kraj:

```json
{
  "address": { "country_code": "GB" }
}
```

Taki klient nie może odbierać paczek, dlatego zawsze wysyłaj pełny adres dostawy, jeśli go masz.

### Pola

| Pole | Wymagane | Co wysłać |
|---|---|---|
| <b>address</b> | Tak | Adres dostawy jako obiekt z polami poniżej. |
| <b>address.country_code</b> | Tak | Kraj jako kod ISO: dwie litery (<b>GB</b>, <b>ES</b>, <b>DE</b>) lub trzy litery (<b>GBR</b>, <b>ESP</b>, <b>DEU</b>). Wielkie lub małe litery. |
| <b>address.address_line_1</b> | Do dostawy | Ulica i numer. |
| <b>address.address_line_2</b> | Nie | Mieszkanie, piętro, budynek. |
| <b>address.locality</b> | Do dostawy | Miejscowość. |
| <b>address.administrative_area</b> | Zależy od kraju | Hrabstwo, stan lub województwo, w krajach, w których jest używane. |
| <b>address.postal_code</b> | Do dostawy | Kod pocztowy. |
| <b>address.dependent_locality</b> | Nie | Dzielnica lub osiedle, w krajach, w których jest używane. |
| <b>address.sorting_code</b> | Nie | Tylko dla krajów, które używają kodu sortowania. |
| <b>reference</b> | Nie | Własny kod klienta, na przykład numer klienta w Państwa sklepie. Musi być unikalny w kanale. |
| <b>contact_name</b> | Nie | Imię i nazwisko osoby. |
| <b>company_name</b> | Nie | Nazwa firmy. |
| <b>email</b> | Nie | Prawidłowy adres e-mail. |
| <b>phone</b> | Nie | Co najmniej 6 znaków. Użyj formatu międzynarodowego, na przykład <b>+44 7700 900123</b>, aby kurier mógł zadzwonić. |

Pola adresu spoza tej listy, takie jak <b>city</b>, <b>state</b>, <b>county</b> lub <b>country</b>, są ignorowane. Używaj nazw podanych powyżej. Nie ma pól <b>first_name</b> ani <b>last_name</b>: pełne imię i nazwisko wyślij w <b>contact_name</b>.

Starsze integracje mogą wysyłać <b>address.country_id</b>, czyli nasz własny numer kraju. Nadal działa, ale używaj <b>country_code</b>: jeśli wyślesz oba, wygrywa <b>country_code</b>.

### Odpowiedź w razie powodzenia

Odpowiadamy <b>201 Created</b> i danymi nowego klienta:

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

<b>name</b> to nazwa firmy, jeśli ją wyślesz, w przeciwnym razie nazwa kontaktu. <b>formatted_address</b> to adres w formacie HTML, gotowy do wyświetlenia.

Zachowaj <b>data.id</b>. Jest potrzebne do tworzenia zamówień dla tego klienta: <b>POST /dropshipping/order/client/{id}/store</b>.

## Zmiana klienta

Wyślij <b>PATCH</b> na <b>/dropshipping/clients/{id}</b> wyłącznie z polami, które chcesz zmienić. Przy zmianie adresu wyślij cały adres wraz z <b>country_code</b>.

```bash
curl -X PATCH https://api.aiku.io/dropshipping/clients/52817 \
  -H "Authorization: Bearer 123|AbCdEf..." \
  -H "Content-Type: application/json" \
  -d '{ "phone": "+44 7700 900999" }'
```

Odpowiadamy <b>200</b> i danymi klienta w takiej samej postaci jak wyżej oraz <b>"message": "Client updated successfully"</b>.

## Wyszukiwanie klientów

- <b>GET /dropshipping/clients</b> wyświetla klientów kanału, strona po stronie.
- <b>GET /dropshipping/clients/{id}</b> pokazuje jednego klienta.
- <b>DELETE /dropshipping/clients/{id}</b> dezaktywuje klienta. Jego dotychczasowe zamówienia są zachowane.

Aby nie utworzyć dwa razy tego samego kupującego, wysyłaj własny numer klienta jako <b>reference</b>. Drugi klient z takim samym <b>reference</b> w tym samym kanale zostanie odrzucony.

## Gdy coś pójdzie nie tak

Gdy odrzucamy żądanie z powodu danych, odpowiadamy <b>422</b> z polem <b>message</b> oraz błędnym polem w <b>errors</b>:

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

- <b>"The client's delivery address is required"</b>. Treść nie zawiera obiektu <b>address</b>. Pola adresu muszą znajdować się wewnątrz <b>address</b>, a nie na najwyższym poziomie treści.
- <b>"The country is required"</b>. Adres nie ma <b>country_code</b>. Dodaj go.
- <b>"Unknown country code"</b>. Kod nie jest kodem kraju ISO. Wielka Brytania to <b>GB</b> lub <b>GBR</b>, a nie <b>UK</b>.
- <b>"The reference has already been taken"</b>. Inny klient w tym kanale ma takie <b>reference</b>. Użyj innego albo zmień istniejącego klienta przez <b>PATCH</b>.
- <b>"The phone must be at least 6 characters"</b>. Wyślij pełny numer telefonu albo pomiń <b>phone</b>.
- <b>401</b> z komunikatem o nagłówku <b>Authorization</b>. Token jest brakujący, niekompletny lub usunięty. Skopiuj cały token, łącznie z numerem i znakiem <b>|</b> na początku. Środowisko testowe wymaga własnego tokena.
- <b>403 "This API token is read only."</b>. Wygeneruj token bez zaznaczonej opcji <b>Tylko do odczytu</b>.
- <b>429</b>. Każdy token może wykonać do 120 żądań na minutę. Zwolnij i spróbuj ponownie po minucie.

Każde żądanie wysłane przez system jest wymienione w zakładce <b>Wywołania API</b> na stronie <b>API</b> kanału, wraz z naszą odpowiedzią. Zajrzyj tam najpierw, gdy żądanie nie działa tak, jak oczekujesz.
