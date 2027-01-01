---
title: Przeglądanie zamówień
summary: Znajdź zamówienia każdego kanału sprzedaży, sprawdź ich status, zobacz, co wysłano i ile zapłacono, oraz dowiedz się, dlaczego zamówienie jest nieopłacone, anulowane lub w ogóle go nie ma.
date: 2026-09-25
source_date: 2026-09-25
tags: zamówienia, status zamówienia, nieopłacone, anulowane, lista zamówień
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Zamówienia są przechowywane osobno dla każdego kanału sprzedaży. W menu po lewej należy otworzyć swój kanał i kliknąć <b>Zamówienia</b>. Każde zamówienie pokazuje swój status oraz czerwoną etykietę <b>Niezapłacony</b>, gdy nie udało się jeszcze pobrać środków. Nieopłacone zamówienie czeka i nie trafia do magazynu, dopóki nie zostanie opłacone. Po kliknięciu numeru zamówienia widać produkty, adres dostawy, numer śledzenia i fakturę.
</aside>

## Gdzie są zamówienia

Każdy połączony kanał (Shopify, eBay, TikTok, WooCommerce i inne oraz kanał manualny) ma własną listę zamówień.

1. W menu po lewej należy znaleźć swój kanał w sekcji <b>Kanały</b>.
2. Kliknąć pod nim <b>Zamówienia</b>.

Lista ma kolumny: <b>Status</b>, <b>Numer</b>, <b>Klient</b>, <b>Data</b>, <b>Przedmioty</b> i <b>Łącznie</b>. Najnowsze zamówienia są na górze. Zamówienie można znaleźć po numerze za pomocą pola wyszukiwania.

<b>Numer</b> to nasz numer zamówienia. Nie jest to numer zamówienia w Państwa sklepie ani numer śledzenia. Aby znaleźć numer śledzenia, zob. [Jak znaleźć numer śledzenia zamówienia](/docs/tracking-numbers).

W kanale Manual/API zamówienia, które jeszcze Państwo przygotowują, nie znajdują się na tej liście. Do chwili złożenia są w <b>Koszyki</b>, pod tym samym kanałem.

Aby pobrać listę, należy użyć przycisku eksportu u góry strony i wybrać <b>Excel</b> lub <b>CSV</b>.

<!-- screenshot: the Orders list of one channel, with the Status column, a reference with the red Unpaid label, and the export button -->

## Co oznaczają statusy

- <b>Złożony</b>: mamy zamówienie. Jeśli nie jest opłacone, pozostaje w tym statusie do czasu zapłaty.
- <b>W magazynie</b>: zamówienie jest opłacone i czeka na kompletację.
- <b>W kompletacji</b>: magazyn kompletuje produkty.
- <b>Oczekuje</b>: kompletacja jest wstrzymana, na przykład gdy magazyn sprawdza produkt.
- <b>Skompletowane</b>, <b>W trakcie pakowania</b>, <b>Zapakowane</b>: paczka jest przygotowywana.
- <b>Zakończono</b>: zamówienie jest zafakturowane i gotowe do wyjazdu.
- <b>Wysłano</b>: paczka opuściła nasz magazyn. Numer śledzenia znajduje się przy zamówieniu.
- <b>Anulowany</b>: zamówienie nie zostanie wysłane.

Obok numeru mogą być widoczne także małe ikony <b>Wysyłka premium</b>, <b>Dodatkowe pakowanie</b> i <b>Ubezpieczenie</b>, jeśli wybrano je dla danego zamówienia.

## Zamówienia nieopłacone

Czerwona etykieta <b>Niezapłacony</b> oznacza, że nie udało się jeszcze pobrać pełnej kwoty. Zamówienie pozostaje w statusie <b>Złożony</b> i nie trafia do magazynu.

Gdy zamówienie napływa ze sklepu, opłacamy je w następujący sposób:

1. Najpierw z salda.
2. Jeśli saldo nie wystarcza, z zapisanych kart, zaczynając od karty domyślnej.

Jeśli żadna z tych metod nie zadziała, zamówienie czeka, a my wysyłamy wiadomość e-mail, że jest wstrzymane. Najczęściej dzieje się tak, ponieważ dla kanału nie zapisano żadnej karty. Aby temu zapobiec, należy zapisać kartę: zob. [Opłacanie zamówień](/docs/topping-up-and-paying-with-balance).

Aby opłacić oczekujące zamówienie:

1. Doładować saldo kwotą co najmniej równą należnej. Zob. [Opłacanie zamówień](/docs/topping-up-and-paying-with-balance).
2. Otworzyć zamówienie ponownie. Żółte pole informuje <b>Zamówienie ... nie zostało jeszcze opłacone</b> i pokazuje <b>Saldo</b>.
3. Kliknąć przycisk <b>Zapłać ... saldem</b>. Pokazuje on należną kwotę.

Zamówienie trafi wtedy do magazynu. Przycisk pojawia się tylko wtedy, gdy saldo pokrywa całą należną kwotę, a zamówienie ma status <b>Złożony</b> lub <b>W kompletacji</b>.

<b>Notatka</b>: nie próbujemy ponownie obciążyć karty samodzielnie. Oczekujące zamówienie czeka, dopóki go Państwo nie opłacą.

## Wnętrze zamówienia

Po kliknięciu numeru zamówienia otwiera się ono. Widoczne są:

- U góry oś czasu z krokami, przez które przeszło zamówienie, oraz etykieta <b>Zapłacono</b> lub <b>Niezapłacony</b>.
- Klient: imię i nazwisko, e-mail, telefon i adres dostawy.
- <b>Waga</b>: szacowana waga wszystkich produktów.
- <b>Dowody dostawy</b>: paczki, ich status, a pod <b>Przesyłki</b> kurier i numer śledzenia. Ikona PDF (<b>Pobierz listę kompletacji</b>) pobiera listę produktów w paczce.
- <b>Faktury</b>: nasza faktura do zamówienia, do otwarcia lub pobrania jako PDF. Zob. [Państwa faktury](/docs/invoices).
- Podsumowanie cen: <b>Przedmioty</b>, opłaty, <b>Netto</b>, podatek i <b>Łącznie</b>.

Oto dodatkowe opłaty w tym serwisie:

{order_charges}

- Zakładka <b>Transakcje</b>: każdy produkt z jego <b>Ilość</b>. Gdy wysłano mniej niż zamówiono, wysłana ilość jest pokazana na czerwono nad ilością zamówioną, która jest przekreślona.
- <b>Notatki od personelu</b>, <b>Instrukcje dostawy</b> i <b>Inne instrukcje</b>. Instrukcje dostawy są drukowane na etykiecie wysyłkowej.

<!-- screenshot: an order page showing the timeline, the Delivery Notes box with a tracking number and the Invoices box -->

## Gdy nie wszystko zostało wysłane

Czasami nie możemy wysłać każdego produktu, na przykład gdy któryś skończy się w trakcie kompletacji. Strona zamówienia pokazuje wtedy <b>Wysłano | Modified</b>, a na liście obok statusu pojawia się żółta ikona ostrzeżenia. Zakładka <b>Transakcje</b> pokazuje, których produktów nie wysłano. Środki za produkty, których nie wysłaliśmy, wracają na Państwa saldo samoczynnie w chwili fakturowania zamówienia.

## Zamówienia anulowane

Anulowane zamówienie pokazuje u góry status <b>Anulowany</b>, a gdy zapisano powód, także czerwone pole <b>Zamówienie anulowane</b>. Środki już za nie zapłacone wracają na Państwa saldo.

Przy zamówieniu Shopify u góry jest też przycisk synchronizacji (podpowiedź <b>Synchronizuj stan zamówienia</b>). Po jego kliknięciu Shopify dowiaduje się, że zamówienie zostało anulowane. Jeśli widać <b>Stan zamówienia w Shopify jest aktualny</b>, Shopify już o tym wie.

Nie ma przycisku anulowania. Aby anulować zamówienie, prosimy napisać do nas na czacie na naszej stronie, podając numer zamówienia. Możemy je anulować tylko przed wysyłką. Gdy zamówienie zostanie zapakowane, może być już za późno.

## Wystawienie opinii

Na niektórych naszych stronach jakiś czas po wysłaniu zamówienia u góry zamówienia pojawia się przycisk <b>Recenzja</b>. Można za jego pomocą ocenić zamówienie i produkty.

## Gdy coś pójdzie nie tak

**Zamówienia z mojego sklepu nie ma na liście.** Należy sprawdzić w tej kolejności:

- Przychodzą tylko produkty, które są w <b>Moje produkty</b> tego kanału. Jeśli żadnego z produktów z zamówienia nie ma w <b>Moje produkty</b>, zamówienie nie pojawia się w <b>Zamówienia</b>, ponieważ nie mamy czego wysłać.
- Sprawdzić, czy patrzą Państwo na właściwy kanał. Każdy kanał ma własną listę.
- Kanał musi nadal być połączony. Jeśli strona kanału informuje, że nie jest połączony, należy najpierw połączyć go ponownie.
- **Shopify**: przychodzą tylko zamówienia, które Shopify wysyła do naszej lokalizacji realizacji, i docierają jako żądanie realizacji. Jeśli produktu z zamówienia nie ma w <b>Moje produkty</b>, ta część żądania jest odrzucana w Shopify, a reszta dociera do nas. Gdy całe żądanie zostaje odrzucone (żadnego z produktów nie ma w <b>Moje produkty</b> lub zamówienie nie ma adresu dostawy), zamówienie pojawia się w <b>Zamówienia</b> jako <b>Anulowany</b>, z powodem w <b>Notatki od personelu</b>. Należy poprawić zamówienie w Shopify i ponownie poprosić o realizację. Zamówienie realizowane przez Państwa sklep, już zrealizowane lub z żądaniem anulowanym w Shopify do nas nie dotrze. To zwykła przyczyna, dla której zamówienie testowe nie dociera: należy sprawdzić w Shopify, czy jego produkty mają stan w naszej lokalizacji.

**Moje żądanie realizacji w Shopify zostało przyjęte, ale nie widzę zamówienia do opłacenia.** Należy sprawdzić w <b>Zamówienia</b> kanału Shopify jego status i czerwoną etykietę <b>Niezapłacony</b>. Jeśli go tam nie ma, prosimy napisać do nas na czacie na naszej stronie, podając numer zamówienia z Shopify.

**Zamówienie od dawna ma status Złożony.** Prawie zawsze oznacza to, że jest nieopłacone. Należy wykonać kroki z sekcji „Zamówienia nieopłacone” powyżej.

**Zamówienie pokazuje „We cannot deliver to ...”.** Z tej strony nie wysyłamy do tego kraju. Zob. [Kraje, do których nie dostarczamy](/docs/delivery-restrictions).

**Produkt dotarł uszkodzony lub mój kupujący chce coś zwrócić.** Prosimy napisać do nas na czacie na naszej stronie, podając numer zamówienia i zdjęcia. Kupujący nie może niczego odsyłać, dopóki nie zostanie to uzgodnione z nami na czacie. Zwroty środków trafiają na Państwa saldo.
