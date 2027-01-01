---
title: Kraje, do których nie dostarczamy
summary: Co oznacza komunikat "We cannot deliver to" w koszyku lub zamówieniu oraz jak naprawić kasy Shopify, które odmawiają wysyłki naszych produktów do danego kraju.
date: 2026-10-28
source_date: 2026-10-28
tags: dostawa, kraje, wysyłka, shopify, profil wysyłki, zabroniony adres
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Każda z naszych stron ma listę krajów, do których nie dostarcza. Gdy adres dostawy zamówienia znajduje się w jednym z nich, widoczny jest komunikat <b>Nie dostarczamy do ...</b>, nie można zapłacić, a zamówienie nie trafia do magazynu. Zamówienie Shopify do jednego z tych krajów zostaje odrzucone w Shopify i pozostaje w Państwa sklepie. Zmień adres, gdy zamówienie jest jeszcze koszykiem, albo napisz do nas na czacie na naszej stronie internetowej. Innym problemem jest kasa Shopify, która nie chce wysyłać naszych produktów do danego kraju: to ustawienie wysyłki w Państwa sklepie Shopify.
</aside>

## "We cannot deliver to ..." w koszyku lub zamówieniu

Jeśli adres dostawy znajduje się w kraju, do którego strona nie dostarcza, na czerwono widoczny jest komunikat:

<b>Nie dostarczamy do (kraj). Prosimy o aktualizację adresu lub kontakt z działem obsługi klienta.</b>

Co się wtedy dzieje:

- W koszyku przyciski <b>Przejdź do kasy</b> i <b>Złóż zamówienie</b> są ukryte.
- **Shopify**: odrzucamy w Shopify żądanie realizacji z komunikatem <b>Nie dostarczamy do kraju (kraj).</b> Zamówienie pozostaje w Państwa sklepie Shopify, więc to Państwo decydują, co przekazać kupującemu. Tutaj widoczne jest jako zamówienie <b>Anulowany</b> z tym samym powodem.
- **Pozostałe sklepy** (WooCommerce, eBay, Wix, TikTok Shop i inne): zamówienie nie jest opłacone i pozostaje w statusie <b>Złożony</b>, z <b>Wstrzymane: Nie dostarczamy do kraju (kraj).</b> w uwagach. Nie jest wysyłane do magazynu, a my wysyłamy wiadomość e-mail, że jest wstrzymane.
- Na stronie zamówienia żółte pole z prośbą o doładowanie i przycisk <b>Zapłać ... saldem</b> są ukryte, ponieważ zamówienia nie można wysłać. Zamówienie nadal jest oznaczone jako <b>Niezapłacony</b>.

Co zrobić:

- **Koszyk (kanał Manual/API)**: kliknij <b>Edytuj</b> obok adresu dostawy i zmień go, jeśli adres był błędny.
- **Zamówienie Shopify**: jeśli adres był błędny, popraw go w Shopify i ponownie poproś o realizację. Nowe żądanie zastąpi tutaj anulowane zamówienie.
- **Zamówienie z innego sklepu**: nie można zmienić adresu w zamówieniu. Poinformuj kupującego i anuluj zamówienie w swoim sklepie albo napisz do nas na czacie na naszej stronie internetowej, podając numer zamówienia.

Niektóre kraje są blokowane tylko częściowo, według kodu pocztowego. Wyświetlany jest ten sam komunikat.

Lista jest inna dla każdej strony. Ta strona nie dostarcza do następujących krajów:

{blocked_delivery_countries}

## "Your current billing address is marked as forbidden"

Ten komunikat dotyczy Państwa własnego adresu rozliczeniowego, a nie adresu kupującego. Zaktualizuj adres na koncie albo napisz do nas na czacie na naszej stronie internetowej.

## Shopify: "unable to deliver" w kasie sklepu

Dzieje się to w Państwa sklepie Shopify, zanim zamówienie do nas dotrze. Shopify blokuje kasę, gdy nie ma stawki wysyłki z lokalizacji produktu do kraju kupującego. Produkty własne mogą nadal działać, ponieważ korzystają z innej lokalizacji.

Nasze produkty są w Shopify przechowywane w naszej lokalizacji realizacji. Jej nazwa to <b>aiku-</b> a po niej kod strony, następnie kod kanału w nawiasie, na przykład <b>aiku-awd (my-store)</b>. Zobacz [Lokalizacja realizacji AW w Shopify](/docs/shopify-fulfilment-location). Sprawdź te ustawienia w panelu Shopify:

1. **Locations** (Settings → Locations): nasza lokalizacja musi być aktywna. Usuń stare lub zduplikowane lokalizacje dropshippingowe, z których już nie korzystasz.
2. **Shipping profile** (Settings → Shipping and delivery): otwórz profil, który zawiera nasze produkty, i sprawdź, czy jest w nim nasza lokalizacja.
3. **Zones and rates**: w tym profilu kraj kupującego musi należeć do strefy wysyłki, a strefa musi mieć co najmniej jedną stawkę (płatną lub bezpłatną).
4. **Product**: otwórz produkt, który nie działa, i sprawdź, z jakiego profilu wysyłki korzysta. W razie potrzeby przenieś go do profilu z kroku 2.

<!-- screenshot: Shopify shipping profile with the aiku- location and a zone that contains the buyer's country -->

Jeśli wszystkie cztery ustawienia są poprawne, a kasa nadal nie działa, skontaktuj się z pomocą techniczną Shopify. Strefy i stawki wysyłki ustawia się w Państwa sklepie, więc nie możemy zmienić ich za Państwa.

Nawet gdy Shopify zezwala na kasę, możemy wysłać zamówienie tylko wtedy, gdy kraju nie ma na naszej liście powyżej.

## Gdy coś pójdzie nie tak

**Moje zamówienie od kilku dni ma status Złożony i nie ma przycisku płatności.** Otwórz zamówienie. Jeśli widać <b>Nie dostarczamy do ...</b>, kraj jest zablokowany. Napisz do nas na czacie na naszej stronie internetowej, podając numer zamówienia.

**Kupujący omyłkowo podał zły kraj.** W Shopify popraw adres i ponownie poproś o realizację. W pozostałych sklepach napisz do nas na czacie na naszej stronie internetowej, podając numer zamówienia i właściwy adres.
