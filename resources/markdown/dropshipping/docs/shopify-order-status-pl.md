---
title: Zamówienia ze Shopify i ich status
summary: Jak zamówienia z Państwa sklepu Shopify docierają do nas, jak są opłacane, co oznacza każdy status, dlaczego zamówienie może czekać jako Złożony lub w ogóle nie dotrzeć oraz co odsyłamy do Shopify.
date: 2026-10-21
source_date: 2026-10-21
tags: shopify, zamówienia, status, płatność, złożony, nieopłacone, żądanie realizacji
category: orders
series: shopify
order: 4
shops: awd, dssk, dse
---

<aside class="tldr">
Gdy klient kupuje połączony produkt w Państwa sklepie Shopify, Shopify wysyła do nas żądanie realizacji, a zamówienie pojawia się w <b>Zamówienia</b> Państwa kanału. Opłacamy je z Państwa salda, a następnie z zapisanej karty. Opłacone zamówienie trafia do naszego magazynu samoczynnie. Zamówienie, którego nie udało się opłacić, pozostaje <b>Złożony</b> i <b>Niezapłacony</b>, dopóki Państwo go nie opłacą. Po wysłaniu oznaczamy je w Shopify jako zrealizowane wraz z numerem śledzenia.
</aside>

## Jak zamówienie do nas dociera

1. Klient kupuje w Shopify jeden z Państwa połączonych produktów.
2. Shopify wysyła do lokalizacji <b>aiku-</b> żądanie realizacji tych pozycji.
3. Przyjmujemy żądanie i tworzymy zamówienie w Państwa kanale. Można je znaleźć pod swoim kanałem, w <b>Zamówienia</b>.

Do nas mogą trafić tylko produkty połączone w <b>Moje produkty</b>. Jeśli w zamówieniu są zarówno nasze produkty, jak i Państwa własne, przyjmujemy nasze produkty, a resztę wysyłają Państwo sami.

## Jak zamówienie jest opłacane

Każde nowe zamówienie próbujemy opłacić od razu:

1. Najpierw z salda.
2. Jeśli saldo nie wystarcza, z kart zapisanych w <b>Zapisane karty</b>, według Państwa kolejności priorytetów.

Jeśli płatność się powiedzie, zamówienie trafia do naszego magazynu samoczynnie. Jeśli nie, zamówienie czeka, a my wysyłamy wiadomość e-mail, że jest wstrzymane. Najczęściej dzieje się tak, ponieważ nie zapisano żadnej karty. Aby temu zapobiec, należy zapisać kartę: zob. [Karty płatnicze i formy płatności](/docs/payment-cards-and-options).

## Opłacenie oczekującego zamówienia

Zamówienie, którego nie udało się opłacić, pokazuje obok numeru <b>Niezapłacony</b> i pozostaje <b>Złożony</b>.

1. Doładować saldo kwotą co najmniej równą należnej, przez <b>Doładuj</b> w menu.
2. Otworzyć swój kanał, <b>Zamówienia</b>, a następnie zamówienie.
3. Kliknąć <b>Pay ... with balance</b>. Przycisk pojawia się tylko wtedy, gdy saldo pokrywa należną kwotę.

Zamówienie trafia wtedy do naszego magazynu samoczynnie.

<!-- screenshot: an unpaid order with the Unpaid label and the Pay with balance button -->

## Co oznaczają statusy

- <b>Złożony</b>: mamy zamówienie. Jeśli pokazuje też <b>Niezapłacony</b>, czeka na Państwa płatność.
- <b>W magazynie</b>: opłacone i czeka na kompletację.
- <b>W realizacji</b>: jest kompletowane.
- <b>Oczekuje</b>: magazyn musiał na chwilę zatrzymać zamówienie, zanim będzie mogło być kontynuowane.
- <b>Skompletowane</b>, <b>W trakcie pakowania</b>, <b>Zapakowane</b>: paczka jest przygotowywana.
- <b>Zakończono</b>: zafakturowane i gotowe do wysyłki.
- <b>Wysłano</b>: wysłane. Jeśli nie można było wysłać niektórych pozycji, widoczne jest <b>Modified</b>, a środki za nie są zwracane automatycznie.
- <b>Anulowany</b>: zamówienie nie zostanie wysłane. Powód widoczny jest u góry zamówienia.

Więcej o stronie zamówienia: zob. [Przeglądanie zamówień](/docs/reviewing-orders).

## Co odsyłamy do Shopify

- Gdy zamówienie zostanie wysłane, oznaczamy je w Shopify jako zrealizowane wraz z numerem i linkiem do śledzenia. Shopify powiadamia Państwa klienta.
- Gdy paczka wysłana przez nas z Hiszpanii przez GLS lub CTT zostanie dostarczona, oznaczamy ją w Shopify także jako <b>Dostarczony</b>, zwykle w ciągu godziny od doręczenia przez przewoźnika. Nie można tego ustawić samodzielnie w Shopify; pochodzi to od nas.
- Gdy zamówienie zostaje anulowane, informujemy Shopify, że go nie wyślemy: zamykamy żądanie lub odrzucamy je, jeśli jeszcze go nie przyjęliśmy. Zamówienie pozostaje w Państwa Shopify otwarte i opłacone, ponieważ nigdy nie anulujemy ani nie zwracamy zamówień w Państwa sklepie. Aby zwrócić środki klientowi, należy otworzyć zamówienie w Shopify i wybrać <b>More actions → Cancel order</b>. Przy anulowanym zamówieniu można w razie potrzeby kliknąć przycisk synchronizacji (<b>Synchronizuj stan zamówienia</b>), aby ponownie wysłać anulowanie do Shopify.

## Zamówienia nie ma w Zamówienia

Należy otworzyć kanał i kliknąć <b>Pobierz zamówienia</b>. Przycisk <b>Checks Shopify for orders that have not reached us yet</b>: sprawdza ostatnie niezrealizowane zamówienia i wprowadza te, które dotyczą naszej lokalizacji. Jeśli nie ma nic nowego, pojawi się <b>Brak nowych zamówień</b>. Po kilku minutach można kliknąć ponownie. Jeśli Shopify ma zamówienie dla naszej lokalizacji, które nigdy do nas nie dotarło, komunikat wskazuje je i prosi o wysłanie dla niego żądania realizacji w Shopify: należy otworzyć zamówienie w Shopify i kliknąć <b>Request fulfillment</b>. Dotrze do nas za chwilę. Aby temu zapobiec, należy pozwolić Shopify automatycznie żądać realizacji dla naszej lokalizacji <b>aiku-</b>.

Jeśli zamówienie nadal nie dociera, należy sprawdzić:

- Czy produkty są połączone (zielony uścisk dłoni) w <b>Moje produkty</b>.
- Czy pozycje mają stan w lokalizacji <b>aiku-</b> w Shopify oraz czy lokalizacja jest w Państwa profilu wysyłki. Zob. [Lokalizacja realizacji AW w Shopify](/docs/shopify-fulfilment-location).
- Czy zamówienie nie zostało już zrealizowane w Shopify ani wysłane do innej lokalizacji.

## Gdy coś pójdzie nie tak

**Anulowane zamówienie pokazuje „Fulfilment request declined: The items can't be fulfilled because you don't have the items in your portfolio.”** Żaden z produktów w zamówieniu nie jest połączony w <b>Moje produkty</b>. Należy je dodać i połączyć, a następnie ponownie poprosić o realizację w Shopify.

**Anulowane zamówienie pokazuje „Fulfilment request declined: Order don't have shipping information”.** Zamówienie w Shopify nie ma adresu dostawy. Należy dodać adres w Shopify i ponownie poprosić o realizację.

**Żądanie realizacji zostało przyjęte w Shopify, ale nie widzę zamówienia do opłacenia.** Należy otworzyć <b>Zamówienia</b> w kanale: tam wyświetlane są zamówienia ze Shopify. Należy poszukać zamówienia z <b>Niezapłacony</b> lub kliknąć <b>Pobierz zamówienia</b>.

**Moje zamówienie testowe w Shopify nie dotarło.** Zamówienie testowe trafia do nas tylko wtedy, gdy zawiera połączone produkty mające stan w lokalizacji <b>aiku-</b>. Prosimy o ostrożność: zamówienie, które do nas dociera, jest prawdziwym zamówieniem. Opłacamy je i wysyłamy. Jeśli zostało złożone przez pomyłkę, prosimy szybko poprosić nas o anulowanie na czacie na naszej stronie. Możemy anulować tylko przed wysyłką.

**Zamówienie zostało już złożone u nas ręcznie, a Shopify nadal pokazuje Request fulfillment.** Prosimy nie klikać <b>Request fulfillment</b>: żądanie dotrze do nas jako nowe zamówienie na każdy połączony produkt, który zawiera, a my je opłacimy i wyślemy drugą paczkę. Dopóki żądanie nie zostanie wysłane, nic do nas nie dociera. Aby samodzielnie zamknąć pozycje w Shopify, należy otworzyć zamówienie, kliknąć <b>…</b> przy niezrealizowanych pozycjach, wybrać <b>Change location</b> i wskazać jedną z własnych lokalizacji zamiast <b>aiku-</b>. Następnie należy kliknąć <b>Mark as fulfilled</b> i dodać numer przesyłki zamówienia ręcznego, gdy je wyślemy. Następnym razem należy połączyć produkt w <b>Moje produkty</b> i kliknąć <b>Request fulfillment</b> zamiast zamawiać ręcznie.

**Zamówienie pozostaje Złożony i Niezapłacony.** Saldo było za małe i żadna karta nie zadziałała. Należy je opłacić zgodnie z sekcją <b>Opłacenie oczekującego zamówienia</b> i zapisać kartę na przyszłość.

**Zamówienie pokazuje „We cannot deliver to ...”.** Z tej strony nie wysyłamy do tego kraju. Zamówienie nie jest opłacone i nie zostanie wysłane. Należy zaktualizować adres dostawy lub napisać do nas na czacie na naszej stronie.

**Zamówienie jest opłacone, ale od dawna się nie zmienia.** Prosimy napisać do nas na czacie na naszej stronie, podając numer zamówienia. Numer zamówienia to <b>Numer</b> w <b>Zamówienia</b>.

<aside class="wayfinder"><strong>Gdzie kliknąć</strong>
<ul>
<li><b>Zobacz swoje zamówienia Shopify:</b> <b>Kanały</b> → Państwa sklep Shopify → <b>Zamówienia</b>.</li>
<li><b>Opłać oczekujące zamówienie:</b> otworzyć zamówienie → <b>Pay ... with balance</b>.</li>
<li><b>Sprowadź brakujące zamówienie:</b> otworzyć kanał → <b>Pobierz zamówienia</b>.</li>
<li><b>Zapisz kartę:</b> <b>Zapisane karty</b> w menu.</li>
</ul>
</aside>
