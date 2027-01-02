---
title: Kanał Manual/API
summary: Utwórz kanał Manual/API, aby sprzedawać z własnej strony, platformy handlowej lub aplikacji, składać zamówienia ręcznie albo przesyłać je do nas przez nasze API.
date: 2027-01-02
source_date: 2027-01-02
tags: manual, api, kanał sprzedaży, własna strona, token api, integracja
category: sales-channels
series: manual
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/166a397ba5387bb6c37941df5ffd6c27.mp4
---

<aside class="tldr">
Kanał <b>Manual/API</b> przydaje się, gdy Państwa sklep nie działa na żadnej z platform, z którymi się łączymy, lub gdy zamówienia mają być wpisywane ręcznie. Należy przejść do <b>Kanały</b>, kliknąć <b>Dodaj kanał sprzedaży</b>, następnie <b>Utwórz</b> na karcie <b>Manual/API</b> i nadać kanałowi nazwę. Potem dodaje się produkty do <b>Moje produkty</b>, kupujących jako <b>Klienci</b> i tworzy dla nich zamówienia, ręcznie lub przez API.
</aside>

## Kiedy używać kanału Manual/API

Kanał Manual/API nie jest połączony z żadnym sklepem. Nic nie jest przesyłane na stronę internetową i żadne zamówienia nie napływają samoczynnie. Warto go użyć, gdy:

- sprzedają Państwo na własnej stronie, na platformie handlowej, z którą się nie łączymy, w mediach społecznościowych lub przez telefon i chcą Państwo samodzielnie przekazywać nam każde zamówienie,
- mają Państwo własny system lub programistę i chcą przesyłać nam zamówienia przez nasze API.

Jeśli Państwa sklep działa na platformie widocznej na stronie <b>Dodaj kanał sprzedaży</b>, takiej jak Shopify, WooCommerce, eBay lub TikTok Shop, lepiej połączyć właśnie tę platformę. Wtedy produkty są przesyłane za Państwa, a zamówienia napływają samoczynnie.

Można mieć więcej niż jeden kanał Manual/API, na przykład po jednym dla każdej strony.

## Tworzenie kanału

1. W menu należy otworzyć <b>Kanały</b>. Pojawi się lista <b>Kanały sprzedaży</b>.
2. Kliknąć <b>Dodaj kanał sprzedaży</b>. Na stronie widoczny jest napis <b>Wybierz kanał do utworzenia</b>.
3. Na karcie <b>Manual/API</b> kliknąć <b>Utwórz</b>.
4. Otworzy się okno <b>Utwórz platformę ręczną</b>. Należy wpisać nazwę kanału, na przykład nazwę swojej strony. Nazwa może mieć do 28 znaków.
5. Kliknąć <b>Utwórz</b>.

<!-- screenshot: the Add Sales Channel page with the Manual/API card and its Create button, and the Create platform manual window -->

Pojawi się komunikat <b>Państwa sklep Manual został utworzony.</b> i otworzy się strona kanału.

Każdy z Państwa kanałów potrzebuje własnej nazwy. Jeśli nazwa jest już używana przez inny Państwa kanał, w oknie pojawi się błąd. Wystarczy wybrać inną nazwę.

## Strona kanału

Tytułem strony kanału jest jego nazwa, a nagłówkiem <b>Zarządzanie zamówieniami Manual/API</b>. Widoczne są trzy pola, każde z linkiem <b>Zobacz wszystko</b>:

- <b>Zamówienia</b>: zamówienia złożone w tym kanale.
- <b>Klienci</b>: osoby, dla których składane są zamówienia.
- <b>Produkty</b>: produkty z listy <b>Moje produkty</b>.

W menu, pod nazwą kanału, znajdują się:

- <b>Koszyki</b>: zamówienia rozpoczęte, ale jeszcze nieopłacone.
- <b>Moje produkty</b>: produkty sprzedawane w tym kanale. Zob. [Zarządzanie produktami w kanale Manual/API](/docs/managing-products-on-the-manual-channel).
- <b>Klienci</b>: Państwa kupujący. Zob. [Zarządzanie klientami](/docs/managing-clients).
- <b>Zamówienia</b>: złożone zamówienia. Zob. [Ręczne składanie zamówień](/docs/placing-orders-manually).
- <b>API</b>: tokeny i dokumentacja do połączenia własnego systemu. Przycisk <b>API</b> u góry strony kanału, obok <b>Edytuj</b>, otwiera tę samą stronę. Gdy okno jest wąskie lub czat jest otwarty obok strony, menu może pokazywać tylko ikony, bez nazw: użyj przycisku albo poszukaj ikony wtyczki.

Zazwyczaj pracuje się w ten sposób:

1. Produkty, które Państwo sprzedają, dodaje się do <b>Moje produkty</b> przyciskiem <b>Dodaj produkty</b>. Jest to potrzebne dla API. Przy zamówieniach wpisywanych ręcznie jest to opcjonalne: w koszyku można wybrać dowolny produkt z naszej oferty.
2. Gdy przyjdzie zamówienie, należy otworzyć <b>Klienci</b>, znaleźć kupującego lub go dodać.
3. Na stronie klienta kliknąć <b>Utwórz zamówienie</b>, dodać produkty i ilości, a następnie zapłacić.

## Zmiana nazwy lub zamknięcie kanału

Aby zmienić nazwę kanału, należy kliknąć <b>Edytuj</b> na stronie kanału i zmienić <b>Nazwa sklepu</b>.

Aby zamknąć kanał, należy przejść do <b>Kanały</b> i kliknąć przycisk zamknięcia w kolumnie <b>Działanie</b> (podpowiedź <b>Zamknij kanał</b>). Okno <b>Zamknąć ten kanał?</b> wyjaśnia, co oznacza zamknięcie; należy wpisać nazwę kanału i kliknąć <b>Zamknij kanał</b>. Zamknięty kanał znika z menu. Dotychczasowe zamówienia i faktury są zachowane.

## Połączenie własnego systemu przez API

API pozwala Państwa stronie lub aplikacji samodzielnie robić to, co robi się na stronach kanału: odczytywać nasz katalog produktów z aktualnymi cenami, dodawać produkty do <b>Moje produkty</b>, tworzyć i zmieniać klientów, tworzyć zamówienia, dodawać do nich produkty, składać je i śledzić. Listę <b>Moje produkty</b> można też pobrać jako plik CSV lub kanał JSON, aby wczytać produkty na własną stronę. Oba pliki zawierają też dane o bezpieczeństwie każdego produktu: osobę odpowiedzialną w UE, producenta, ostrzeżenia, sposób użycia i linki do dokumentów bezpieczeństwa. Zobacz [Eksport danych produktów i zdjęć](/docs/exporting-product-data).

Pod swoim kanałem należy otworzyć <b>API</b>. Strona ma następujące zakładki:

- <b>Przegląd</b>: jak się połączyć, adres bazowy API i przycisk <b>Dokumentacja API</b>. Dokumentacja zawiera listę wszystkich endpointów z przykładami.
- <b>Tokeny API</b>: tokeny tego kanału.
- <b>Wywołania API</b>: żądania wysłane przez Państwa system.
- <b>Historia</b>: zmiany wprowadzone na Państwa koncie.

Najlepiej zacząć od klientów: każde zamówienie przez API należy do jakiegoś klienta, więc system najpierw tworzy klienta. [Tworzenie klientów przez API](/docs/creating-clients-with-the-api) zawiera kompletny przykład żądania i odpowiedzi, wszystkie pola oraz znaczenie każdego błędu.

### Uzyskanie tokenu

1. Kliknąć <b>Wygeneruj token API</b>.
2. Jeśli token ma służyć tylko do odczytu danych, zaznaczyć <b>Tylko do odczytu (nie można tworzyć, zmieniać ani składać zamówień)</b>.
3. Kliknąć <b>Kliknij, aby wygenerować</b>.
4. Skopiować token ikoną kopiowania i dobrze go przechować. W oknie widnieje komunikat <b>Proszę przechować ten token w bezpiecznym miejscu. Nie będzie można go już wyświetlić.</b> Krótka etykieta na liście tokenów jest tylko nazwą, a nie samym tokenem.

Token należy wysyłać z każdym żądaniem w nagłówku <b>Authorization: Bearer</b>, po którym następuje token. Każdy token należy do jednego kanału: produkty, klienci i zamówienia tworzone przez Państwa system trafiają do tego kanału. Aby token przestał działać, należy go usunąć w zakładce <b>Tokeny API</b>.

<!-- screenshot: the API page Overview tab with the API documentation and Generate API token buttons -->

### Najpierw test na środowisku testowym

Zakładka <b>Przegląd</b> zawiera także <b>Otwórz lustrzane środowisko testowe</b>. Środowisko testowe (staging) to osobna kopia serwisu, na której można testować bez prawdziwych zamówień i płatności. Logować się należy tym samym adresem e-mail i hasłem. Staging jest co niedzielę o 03:00 UTC zastępowany świeżą kopią, co kasuje wszystko, co tam utworzono. Tokeny z prawdziwego serwisu nie działają na stagingu: na stagingu trzeba wygenerować osobny token, a po każdym resecie nowy. Adres bazowy stagingu widoczny jest w zakładce <b>Przegląd</b>.

Aby opłacać zamówienia na stagingu bez prawdziwych pieniędzy, należy dodać saldo testowe: na stagingu otworzyć <b>Doładuj</b>, wpisać kwotę i zapłacić kartą testową podaną na stronie płatności. Nigdy nie należy używać tam prawdziwej karty. Żadne pieniądze nie są pobierane, saldo istnieje tylko na stagingu, a prawdziwe saldo się nie zmienia. Zamówienia złożone potem przez API stagingu są opłacane z tego salda. Reset kasuje saldo testowe, więc po każdym resecie trzeba je doładować ponownie.

Zamówienia na stagingu nie są kompletowane ani wysyłane przez magazyn. Aby sprawdzić, jak API zwraca wysłane zamówienie z numerem śledzenia, należy opłacić zamówienie na stagingu, poczekać, aż pokaże <b>W magazynie</b>, a następnie wysłać <code>PATCH dropshipping/order/{id}/dispatch-test</code> na adres bazowy stagingu z tokenem stagingowym. Zamówienie przejdzie kompletację i pakowanie, po czym wróci jako <b>Wysłano</b> z testowym numerem śledzenia <code>TEST-</code> i numerem zamówienia. Nic nie jest wysyłane, żaden przewoźnik nie jest wywoływany, nic w prawdziwym serwisie się nie zmienia, a to wywołanie działa tylko na stagingu. Należy je przetestować przed kolejnym resetem, który wszystko kasuje. Prosimy napisać na czacie na naszej stronie, co zadziałało, a czego zabrakło: czat jest w prawdziwym serwisie, więc Państwa uwagi zostaną zachowane po resecie.

Aby przetestować inne zakończenia, w treści tego samego wywołania należy wysłać <code>{"outcome": "partial"}</code> lub <code>{"outcome": "cancelled"}</code>. <code>partial</code> oznacza pierwszą pozycję jako niedostępną i wysyła resztę, więc zamówienie musi mieć co najmniej dwie pozycje. <code>cancelled</code> anuluje zamówienie i zwraca zapłaconą kwotę na Państwa saldo stagingowe. Bez <code>outcome</code> wysyłane jest całe zamówienie.

Co API zwraca dla zamówienia:

- <code>state</code>: <code>creating</code> (jeszcze niezłożone), <code>submitted</code>, <code>in_warehouse</code> (czeka na kompletację), <code>handling</code> (jest kompletowane), <code>handling_blocked</code> (kompletacja wstrzymana z powodu brakującego towaru: nasz zespół skontaktuje się z Państwem lub zastąpi towar, po czym kompletacja jest kontynuowana), <code>picked</code>, <code>packing</code>, <code>packed</code>, <code>finalised</code> (zafakturowane, gotowe do wysyłki), <code>dispatched</code> lub <code>cancelled</code>. Nie ma osobnego stanu wstrzymania: najbliższy jest <code>handling_blocked</code>, a nieopłacone zamówienie pozostaje w stanie <code>submitted</code>.
- <code>pay_status</code>: <code>unpaid</code>, <code>paid</code>, <code>no_need</code> (nic do zapłaty) lub <code>unknown</code>.
- Każda pozycja w <code>transactions</code>: <code>quantity_ordered</code>, a po wysłaniu zamówienia także <code>quantity_dispatched</code>. Pozycja, której nie mogliśmy wysłać, jest wysyłana w mniejszej ilości niż zamówiona: różnica to towar, którego zabrakło. <code>quantity_cancelled</code> jest ustawiane, gdy całe zamówienie zostaje anulowane. Jeśli zmienimy pozycję po złożeniu zamówienia, <code>quantity_ordered</code> pokazuje nową ilość. <code>quantity_fail</code> wynosi 0 w zamówieniach składanych przez API.
- <code>shipments</code>: jeden wpis na przesyłkę, z <code>shipper_label</code> (przewoźnik), <code>tracking_number</code>, <code>trackings</code> i <code>tracking_urls</code>. Zamówienie jest wysyłane jednorazowo, więc nie ma drugiej przesyłki z późniejszą częścią.

### Jak opłacane są zamówienia z API

Gdy Państwa system składa zamówienie, opłacamy je najpierw z salda konta, następnie z zapisanych kart. Przed rozpoczęciem należy dodać kartę. Gdy token jest już gotowy, w menu pojawia się <b>Zapisane karty</b>. Dopóki żadna karta nie jest zapisana, strona API pokazuje <b>Brak zapisanych kart.</b> oraz przycisk <b>Dodaj kartę</b>.

Jeśli ani saldo, ani karty nie pokrywają zamówienia, zostaje ono oznaczone jako <b>Niezapłacony</b> i nie trafia do magazynu. Należy zasilić saldo przyciskiem <b>Doładuj</b>, otworzyć zamówienie i kliknąć <b>Zapłać … saldem</b>. Przycisk pojawia się, gdy saldo pokrywa należną kwotę.

## Gdy coś pójdzie nie tak

- <b>Przy tworzeniu kanału nazwa jest już zajęta.</b> Inny z Państwa otwartych kanałów ma taką nazwę. Należy wpisać inną nazwę. Nazwy zamkniętego kanału można użyć ponownie.
- <b>Zamówienia nie napływają samoczynnie.</b> Kanał Manual/API nigdy nie pobiera zamówień ze strony internetowej. Należy tworzyć je na stronie klienta lub wysyłać z własnego systemu przez API. Jeśli sprzedają Państwo na platformie widocznej na stronie <b>Dodaj kanał sprzedaży</b>, należy połączyć tę platformę jako osobny kanał.
- <b>Moich produktów nie ma na mojej stronie.</b> Z kanału Manual/API niczego nie przesyłamy. Produkty trzeba wczytać na stronę samodzielnie, pobierając plik CSV z <b>Moje produkty</b> lub przez API.
- <b>Zgubiłem(-am) token API.</b> Nie można go ponownie wyświetlić. Należy wygenerować nowy token, wpisać go w systemie i usunąć stary.
- <b>API odmawia utworzenia klienta.</b> Adres należy wysłać w obiekcie <b>address</b>, a kraj jako kod ISO w <b>country_code</b>, na przykład <b>GB</b>. Zob. [Tworzenie klientów przez API](/docs/creating-clients-with-the-api).
- <b>API odpowiada, że nie mogę tworzyć ani zmieniać zamówień.</b> Token jest tylko do odczytu. Należy wygenerować token bez zaznaczonej opcji <b>Tylko do odczytu</b>.
- <b>API przez chwilę odrzuca moje żądania.</b> Każdy token może wykonać do 120 żądań na minutę. Należy zwolnić tempo wysyłania i spróbować ponownie po minucie.
- <b>API odpowiada „This order has no products yet”.</b> Przed złożeniem zamówienia należy dodać do niego co najmniej jeden produkt.
- <b>API odpowiada „Unable to find related portfolio item”.</b> Przez API produkt dodaje się do zamówienia za pomocą jego pozycji w <b>Moje produkty</b>, a nie samego produktu. Najpierw należy dodać produkt do <b>Moje produkty</b> i użyć identyfikatora tej pozycji.
- <b>API odpowiada, że istnieje już inna transakcja z tym samym produktem.</b> Produkt jest już w zamówieniu. Należy zmienić ilość w tej pozycji zamiast dodawać go ponownie.
- <b>API odpowiada, że zamówienie „is already in the 'submitted' state and cannot be updated”.</b> Złożonych zamówień nie można zmieniać ani usuwać przez API. Jeśli zamówienie musi zostać zmienione, prosimy napisać na czacie na naszej stronie.
- <b>Moje zamówienie z API ma status Niezapłacony.</b> Saldo i zapisane karty go nie pokryły. Należy doładować saldo, otworzyć zamówienie i kliknąć <b>Zapłać … saldem</b> oraz sprawdzić, czy zapisana karta jest nadal ważna.
