---
title: Usuwanie produktów z kanału
summary: Usuń produkt z Moich produktów lub tylko przerwij jego połączenie ze sklepem i sprawdź, co dzieje się w każdym przypadku z ofertą w sklepie.
date: 2026-10-23
source_date: 2026-10-23
tags: produkty, moje produkty, usuwanie, kasowanie, odłączanie, wycofane
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
W <b>Moje produkty</b> można usunąć produkt z kanału albo tylko go <b>odłączyć</b> od oferty w sklepie. Usunięcie jednego produktu jego własnym przyciskiem usuwa lub kończy także ofertę w sklepie w WooCommerce, Wix i eBay. W Shopify, TikTok Shop i Allegro oferta pozostaje w sklepie i trzeba ją usunąć tam samodzielnie. Usunięcie nigdy nie kasuje produktu z naszego katalogu: można go później dodać ponownie.
</aside>

## Usunąć czy odłączyć?

- **Usunięcie**: produkt znika z <b>Moje produkty</b> tego kanału. Przestajemy wysyłać jego stan magazynowy.
- **Odłączenie**: produkt pozostaje w <b>Moje produkty</b>, ale nie jest już połączony z ofertą w sklepie. Przestajemy wysyłać stan do tej oferty. Warto z tego skorzystać, gdy produkt połączono z niewłaściwą ofertą lub gdy chce się go utworzyć ponownie.

## Usunięcie jednego produktu

1. W menu należy otworzyć <b>Kanały</b>, kliknąć swój kanał i otworzyć <b>Moje produkty</b>.
2. Znaleźć produkt. Można użyć pola wyszukiwania lub filtra <b>Wycofane ze sprzedaży</b>.
3. W WooCommerce, eBay, TikTok Shop, Wix i Allegro należy kliknąć czerwony przycisk z czaszką na końcu wiersza. Jego podpowiedź brzmi <b>Unselect product. This will remove the product from ...</b>.
4. Okno pyta <b>Remove ... from ...?</b> i informuje, że <b>Produkt zostanie odznaczony z tego kanału.</b> Należy potwierdzić.

Co dzieje się z ofertą w sklepie:

| Platforma | Oferta w sklepie |
|---|---|
| WooCommerce | Produkt zostaje usunięty ze sklepu. |
| Wix | Produkt zostaje usunięty ze sklepu. |
| eBay | Oferta zostaje zakończona. |
| Shopify | Produkt pozostaje w Shopify. Jeśli nie jest potrzebny, należy go tam usunąć. |
| TikTok Shop, Allegro | Oferta pozostaje. Należy ją usunąć na koncie sprzedawcy. |

<!-- screenshot: the Remove ... from ...? confirmation window on My Products -->

### W Shopify

W Shopify przycisk na końcu wiersza zależy od produktu:

- Produkt połączony ma przycisk odłączenia, <b>Odłącz produkt od Shopify</b>. Przerywa on tylko połączenie. Produkt pozostaje w <b>Moje produkty</b> i w Shopify.
- Produkt niepołączony ma przycisk z czaszką, <b>Usuń produkt</b>. Usuwa produkt z <b>Moje produkty</b> od razu, bez pytania.

Aby więc usunąć połączony produkt Shopify: najpierw go odłączyć, a następnie kliknąć <b>Usuń produkt</b>.

### W kanale manualnym

W kanale manualnym należy kliknąć czerwony krzyżyk, <b>Usuń produkt z listy</b>. Nie ma sklepu do zmiany.

## Usuwanie lub odłączanie wielu produktów

Działa to w kanałach platform, a nie w kanale manualnym.

1. Zaznaczyć produkty na liście. Aby zaznaczyć wszystkie produkty na stronie, należy zaznaczyć pole na górze kolumny zaznaczania. Aby pracować szybciej, można wyświetlić więcej wierszy na stronie za pomocą selektora pod listą, do 150.
2. Kliknąć jeden z przycisków, które pojawią się nad listą:
   - <b>Unlink (...)</b>: przerywa połączenie ze sklepem. Produkty pozostają w <b>Moje produkty</b>, a oferty w sklepie.
   - <b>Unlink & Delete (...)</b>: usuwa produkty z <b>Moje produkty</b> i zmienia oferty w sklepie: w WooCommerce, Wix, Magento i Amazon produkty są usuwane ze sklepu, w eBay oferty są kończone, w Shopify produkty pozostają, ale przestajemy prowadzić ich stan, a w TikTok Shop i Allegro oferty pozostają. Zestawy usunięte w ten sposób są też kasowane z <b>Moje zestawy</b>.

Oba przyciski otwierają okno, które pokazuje, ile produktów zaznaczono, i prosi o potwierdzenie. Należy je przeczytać przed kliknięciem <b>Tak</b>: żadnej z tych czynności nie można cofnąć. Po <b>Unlink & Delete</b> produkty, wraz z nazwami, cenami i opisami ustawionymi przez Państwa, znikają z <b>Moje produkty</b> i w razie zmiany decyzji trzeba dodać je ponownie samodzielnie.

Aby wyczyścić setki produktów, na przykład po omyłkowym zaimportowaniu zbyt wielu, należy powtarzać te kroki strona po stronie: wyświetlić 150 wierszy, zaznaczyć pole na górze, kliknąć <b>Unlink & Delete (...)</b>, a kolejne produkty przesuną się na stronę. Gdy usuwa się więcej niż 20 produktów naraz, usuwamy je w tle, około jednego na sekundę: po kilku minutach należy odświeżyć stronę, aby zobaczyć listę bez nich.

## Usuwanie zestawu

Zestawy znajdują się w zakładce <b>Moje zestawy</b>. Zob. [Tworzenie zestawów](/docs/bundles).

## Produkty wycofane i niedostępne w sprzedaży

Gdy przestajemy sprzedawać produkt, jego wiersz pokazuje przekreślone pole: <b>Ta linia produktów została wycofana ze sprzedaży. Proszę usunąć ten produkt.</b> Należy usunąć go z kanału i ze sklepu, aby klienci nie mogli go zamówić.

Przekreślony dolar oznacza <b>Ta linia produktów nie jest obecnie dostępna w sprzedaży</b>. Wysyłamy dla niego zerowy stan. Może wrócić do sprzedaży, więc można zostawić go na liście.

## Gdy coś pójdzie nie tak

- **Usunąłem(-ęłam) produkt, ale nadal jest w moim sklepie.** W Shopify, TikTok Shop i Allegro oraz po <b>Odłącz</b> na dowolnej platformie oferta pozostaje w sklepie. Należy ją usunąć w swoim sklepie.
- **Usunąłem(-ęłam) produkt przez pomyłkę.** Należy dodać go ponownie przyciskiem <b>Dodaj produkty</b>, a następnie użyć <b>Dopasuj do tego produktu</b> (lub <b>Dopasuj do istniejącego produktu w swoim sklepie</b>), aby połączyć go z ofertą, która nadal jest w sklepie. W WooCommerce i Wix oferta została usunięta, więc należy użyć <b>Utwórz nowy produkt</b>. Zob. [Korzystanie z Moich produktów](/docs/my-products).
- **„Not allowed to revise an ended item” w eBay.** Oferta została zakończona przez Państwa, przez eBay lub przez usunięcie produktu. Należy odłączyć produkt i utworzyć go ponownie.
- **Wszystkie moje przedmioty w eBay nagle się zakończyły.** Usunięcie produktów z kanału kończy ich oferty w eBay. Warto też sprawdzić konto eBay: eBay kończy oferty, gdy konto jest ograniczone lub przekroczyło limity sprzedaży. Odpowiedź eBay znajduje się w zakładce <b>Logi</b>.
