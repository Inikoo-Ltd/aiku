---
title: Karty płatnicze i formy płatności
summary: Jak płacić za zamówienia, jakie metody płatności oferuje kasa oraz jak zapisać kartę, aby zamówienia z połączonych sklepów były opłacane automatycznie.
date: 2026-09-25
source_date: 2026-09-25
tags: płatność, karta, zapisane karty, kasa, paypal, apple pay, google pay, płatność automatyczna
category: payments
shops: awd, dssk, dse
---

<aside class="tldr">
Najpierw zawsze wykorzystywane jest Państwa saldo. To, czego saldo nie pokrywa, opłaca się w kasie w sekcji <b>Płatności online</b>: kartą, przez Apple Pay, Google Pay, PayPal i inne metody, zależnie od kraju i urządzenia. Zamówienia napływające z połączonych sklepów są opłacane bez Państwa udziału: najpierw z salda, potem z karty zapisanej w <b>Zapisane karty</b>. Warto zapisać kartę lub utrzymywać doładowane saldo, aby te zamówienia nie pozostawały nieopłacone.
</aside>

## Dwa sposoby opłacania zamówień

- <b>Zamówienia tworzone samodzielnie</b> (zamówienia ręczne): płacą Państwo w kasie na bieżąco.
- <b>Zamówienia z połączonych sklepów</b> (Shopify, WooCommerce, eBay, TikTok i inne lub przez API): nikogo nie ma w kasie, więc to my pobieramy środki. Najpierw wykorzystujemy saldo, potem zapisane karty. Zob. [Doładowanie i płatność saldem](/docs/topping-up-and-paying-with-balance).

## Płatność w kasie

1. Na <b>Panel</b>, w sekcji <b>Szybkie linki (skróty)</b>, należy kliknąć <b>Utwórz zamówienie ręczne</b>.
2. W polu <b>Wybierz klienta końcowego</b> należy wybrać osobę, do której wysyłamy, lub kliknąć <b>Utwórz nowego klienta tutaj</b>. Kliknąć <b>Utwórz zamówienie</b>.
3. Dodać produkty do koszyka, sprawdzić adres i kliknąć <b>Przejdź do kasy</b>. Jeśli saldo pokrywa całe zamówienie, w koszyku pojawi się zamiast tego <b>Złóż zamówienie</b>: po kliknięciu zamówienie zostanie opłacone z salda.
4. Kasa pokazuje <b>Numer zamówienia</b> i podsumowanie. Jeśli na saldzie są środki, zostaną wykorzystane w pierwszej kolejności: widoczna jest kwota płatności z salda oraz <b>Pozostałą kwotę prosimy uregulować wybraną metodą poniżej:</b>.
5. W sekcji <b>Płatności online</b> należy wybrać sposób zapłaty reszty i postępować zgodnie z krokami. Bank może poprosić o potwierdzenie płatności w aplikacji lub kodem.
6. Po zapłacie pojawi się <b>Płatność dokonana. Czekam na potwierdzenie...</b>. Gdy płatność zostanie potwierdzona, zamówienie trafia do naszego magazynu.

Jeśli saldo pokrywa całe zamówienie, nie ma formularza płatności: widoczne jest tylko <b>Złóż zamówienie</b>.

<!-- screenshot: the checkout page with the order summary and the Online payments form showing card, Apple Pay and PayPal -->

## Dostępne metody płatności

Formularz <b>Płatności online</b> pokazuje metody dostępne dla Państwa kraju, waluty i urządzenia. Klienci korzystają z:

- kart debetowych i kredytowych
- Apple Pay (na urządzeniach Apple) i Google Pay
- PayPal
- Klarna
- w niektórych krajach europejskich: iDEAL, Przelewy24 i Bancontact

Jeśli nie widać oczekiwanej metody, nie jest ona dostępna dla Państwa kraju, waluty lub urządzenia. Przelew bankowy i płatność za pobraniem nie są oferowane w kasie dropshippingu.

## Zapisanie karty do płatności automatycznych

Zapisane karty służą do opłacania zamówień z połączonych sklepów, gdy saldo nie wystarcza.

Pozycja <b>Zapisane karty</b> pojawia się w menu po lewej, gdy połączono sklep, utworzono token API lub zapisano kartę. Mała kropka przy niej oznacza, że nie ma jeszcze zapisanej karty.

Aby zapisać kartę:

1. Kliknąć <b>Zapisane karty</b> w menu po lewej. Strona nazywa się <b>Panel kart kredytowych</b>.
2. Kliknąć <b>Zapisz kartę kredytową</b> u góry (lub <b>Dodaj kartę kredytową</b> nad listą kart).
3. Wpisać dane karty. Bank poprosi o potwierdzenie. Jest to potrzebne, abyśmy mogli później obciążyć kartę bez Państwa udziału.
4. Karta pojawi się na liście, która pokazuje jej <b>Typ karty</b>, status <b>Wygasł</b>, <b>Ostatnie 4 cyfry</b> i <b>Data dodania</b>.

Tutaj można zapisać tylko karty. Apple Pay, Google Pay i PayPal nie mogą być zapisane do płatności automatycznych.

<!-- screenshot: the Credit Card Dashboard with one saved card marked as default and the Set as default and Unlink buttons -->

## Więcej niż jedna karta

- Karta domyślna ma zielony znacznik. Aby użyć innej karty w pierwszej kolejności, należy kliknąć <b>Ustaw jako domyślne</b> przy tej karcie.
- Gdy musimy opłacić zamówienie, próbujemy najpierw karty domyślnej, a potem pozostałych kart, jedna po drugiej, aż któraś zadziała.
- Aby usunąć kartę, należy kliknąć <b>Odłącz</b> i potwierdzić.

Należy pilnować dat ważności kart. Gdy karta wygaśnie, trzeba zapisać nową i odłączyć starą.

## Gdy coś pójdzie nie tak

- <b>Coś poszło nie tak</b> / <b>Nie udało się nawiązać połączenia z usługą płatniczą.</b>: płatność nie została rozpoczęta. Należy odświeżyć stronę kasy i spróbować ponownie lub wybrać inną metodę.
- <b>Płatność nadal przetwarzana</b> / <b>Zamówienie zostanie złożone automatycznie po potwierdzeniu płatności.</b>: bank jeszcze nie potwierdził. Nie należy płacić ponownie. Zamówienie warto sprawdzić za kilka minut.
- <b>Zamówienie już złożone</b> / <b>To zamówienie zostało już złożone i nie można go ponownie opłacić.</b>: zamówienie jest już opłacone. Nastąpi przekierowanie na stronę zamówienia.
- <b>Płatności online są chwilowo niedostępne</b>: usługa płatnicza nie odpowiada. Należy spróbować później lub doładować saldo i zapłacić nim.
- <b>Brak pliku wkładki do paczki</b>: wkładka w zamówieniu nie ma pliku. Należy wrócić do koszyka i przesłać plik przed przejściem do kasy.
- <b>Nie dostarczamy do …</b> lub <b>Państwa obecny adres rozliczeniowy (…) jest oznaczony jako zabroniony</b>: nie możemy przyjąć płatności dla tego adresu. Należy zmienić adres lub napisać do nas na czacie na naszej stronie.
- Zamówienie z Państwa sklepu pokazuje <b>Niezapłacony</b> i przyszedł e-mail, że jest wstrzymane: saldo nie wystarczyło i żadna zapisana karta nie zadziałała. Należy doładować saldo i kliknąć <b>Zapłać … saldem</b> przy zamówieniu. Zob. [Doładowanie i płatność saldem](/docs/topping-up-and-paying-with-balance).
- Karta została odrzucona przy płatności automatycznej: bank odmówił obciążenia. Należy sprawdzić ją w <b>Zapisane karty</b> — może być odrzucona lub wygasła — następnie doładować saldo i zapłacić nim albo zapisać inną kartę i ustawić ją jako domyślną.
