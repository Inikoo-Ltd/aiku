---
title: Zarządzanie produktami w WooCommerce
summary: Dodaj nasze produkty do kanału WooCommerce, utwórz je w sklepie lub powiąż z produktami, które już sprzedajesz, aktualizuj zapasy i napraw błędy przesyłania.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, produkty, przesyłanie, dopasowanie, sku, zapasy
category: products
series: woocommerce
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
Otwórz kanał WooCommerce i przejdź do <b>Moje produkty</b>. Kliknij <b>Dodaj produkty</b> i wybierz produkty, które chcesz sprzedawać. Następnie wyślij każdy z nich do sklepu: <b>Utwórz nowy produkt</b> tworzy nowy produkt w WooCommerce, a <b>Dopasuj do tego produktu</b> łączy go z produktem, który już masz w sklepie. Zielony znacznik oznacza, że produkt jest aktywny i aktualizujemy jego zapas.
</aside>

## Otwieranie listy produktów

1. Otwórz <b>Kanały</b> w menu i kliknij nazwę sklepu WooCommerce.
2. W panelu kanału kliknij <b>Zobacz wszystko</b> pod <b>Produkty</b>. Otworzy się strona <b>Moje produkty</b>.

Jeśli strona pokazuje <b>Kanał nie jest jeszcze połączony z platformą</b>, najpierw napraw połączenie. Zobacz [Połączenie sklepu WooCommerce](connecting-woocommerce).

## Dodawanie produktów do listy

1. Kliknij <b>Dodaj produkty</b>. Otworzy się okno <b>Wybierz produkty do dodania do sklepu</b>.
2. Szukaj po nazwie lub kodzie. Zamiast pojedynczych produktów można też wybrać całą <b>Kategoria</b>, <b>Podkategoria</b> lub <b>Rodzina</b>.
3. Zaznacz wybrane produkty. Kliknij <b>Dodaj</b>. Przycisk pokazuje, ile zaznaczono.

Produkty są teraz na liście, ale nie ma ich jeszcze w sklepie WooCommerce. Najpierw trzeba je utworzyć lub dopasować.

Wiele produktów można też dodać naraz z arkusza kalkulacyjnego przyciskiem przesyłania obok <b>Dodaj produkty</b> (<b>Importuj z pliku xlsx</b>). Jeśli masz produkty w innym kanale, przycisk <b>⋮</b> pozwala użyć <b>Klonuj portfolio z kanału</b>.

<!-- screenshot: the Select products to be added to shop window with a few products ticked and the Add button -->

## Wysyłanie produktów do sklepu

Każdy produkt ma kolumnę <b>Woo Commerce product</b>. To, co tam widać, zależy od produktu:

- <b>Utwórz nowy produkt</b>: tworzy nowy produkt w sklepie WooCommerce, z nazwą, opisem i ceną z Państwa listy produktów oraz z naszymi zdjęciami, SKU, kodem kreskowym, wagą, wymiarami i zapasem.
- <b>Dopasuj do tego produktu</b>: znaleźliśmy w sklepie produkt z takim samym SKU lub podobną nazwą. Sprawdź, czy to właściwy, a następnie kliknij, aby połączyć oba. Użyj tego, gdy już sprzedajesz ten produkt i nie chcesz drugiej kopii.
- <b>Wybierz inny produkt ze swojego sklepu</b> (gdy znaleźliśmy możliwe dopasowanie) lub <b>Dopasuj do istniejącego produktu w swoim sklepie</b> (gdy nie znaleźliśmy żadnego): otwiera listę produktów ze sklepu. Wyszukaj produkt, wybierz go i kliknij <b>Połącz ... z wybranym produktem na Państwa platformie</b>.

Gdy to się uda, produkt pokazuje zielony znacznik i nazwę produktu WooCommerce. Od tej chwili aktualizujemy jego zapas. Aby później powiązać go z innym produktem WooCommerce, kliknij <b>Zmień powiązaną ofertę</b>.

Przy dopasowaniu produktu tylko go łączymy i aktualizujemy jego zapas. Nie zmieniamy nazwy, opisu, ceny ani zdjęć, które już masz w WooCommerce.

<!-- screenshot: My Products rows showing Create new product, Match with this product, and a green tick on a linked product -->

### Wiele produktów naraz

- Zaznacz kilka produktów na liście. Nad listą pojawią się przyciski: <b>Utwórz nowy</b> wysyła je wszystkie jako nowe produkty, <b>Dopasuj</b> łączy je z produktami w sklepie o takim samym SKU.
- Jeśli niektórych produktów nie ma jeszcze w sklepie, zobaczysz <b>Liczba niezsynchronizowanych produktów: ...</b>. Kliknij <b>Prześlij wszystko jako nowe produkty</b>, aby utworzyć je wszystkie, albo <b>Dopasuj wszystko do domyślnego produktu</b>, aby połączyć każdy produkt z takim samym SKU w sklepie.

Duże przesyłania działają w tle i pokazują okno postępu. Można dalej pracować w trakcie ich trwania.

Dopasowanie szuka w sklepie naszego SKU lub naszego kodu produktu. Wielkość liter nie ma znaczenia. Jeśli Państwa SKU różnią się od naszych, użyj <b>Dopasuj do istniejącego produktu w swoim sklepie</b> i wybierz produkt samodzielnie.

## Co wysyłamy do WooCommerce

- Nazwę, opis i cenę z Państwa listy produktów.
- Nasze zdjęcia, SKU i kod kreskowy (jako GTIN, UPC, EAN lub ISBN).
- Wagę w jednostce używanej przez sklep oraz wymiary, gdy je mamy.
- Kraj pochodzenia i składniki jako atrybuty produktu oraz linki do dokumentów produktu w opisie.
- Zapas, który można sprzedać. Produkty, które są na sprzedaż, są publikowane. Produkty, których nie ma w magazynie, które wkrótce będą dostępne lub nie są jeszcze gotowe, są zapisywane jako wersje robocze.

Nie wybieramy za Państwa kategorii. Nowe produkty pojawiają się bez kategorii, więc dodaj własne kategorie w WooCommerce.

## Zapasy i ceny

Zmiany zapasów wysyłamy do sklepu automatycznie. Kliknij <b>Aktualizuj stan magazynowy</b> u góry <b>Moje produkty</b>, aby od razu wysłać do tego kanału bieżący zapas wszystkich produktów.

W <b>Zarządzaj kanałem sprzedaży</b> można zmienić sposób pokazywania zapasów:

- <b>Aktualizacja zapasów</b>: włącz lub wyłącz automatyczne aktualizacje zapasów.
- <b>Maksymalna ilość do reklamowania</b>: najwyższa liczba zapasu pokazywana w sklepie, nawet gdy mamy więcej.
- <b>Próg zapasów</b>: gdy nasz zapas spadnie do tej liczby, produkt w sklepie jest pokazywany jako niedostępny.

Państwa <b>Polityka cenowa</b> w <b>Zarządzaj kanałem sprzedaży</b> ustala cenę produktów dodawanych od teraz. Nie zmienia produktów, które już są na liście. Aby zmienić ich ceny, zaznacz je i kliknij <b>Edytuj cenę</b>.

## Usuwanie produktów

Są trzy sposoby usunięcia produktu. Wybieraj ostrożnie, ponieważ przycisk czaszki usuwa też produkt ze sklepu WooCommerce.

- Przycisk czaszki w wierszu produktu prosi o potwierdzenie, a następnie usuwa produkt z listy i, jeśli jest powiązany, trwale usuwa go ze sklepu WooCommerce. Nie trafia do kosza WooCommerce.
- <b>Odłącz i usuń</b> (po zaznaczeniu produktów) usuwa zaznaczone produkty z listy i usuwa powiązane także ze sklepu WooCommerce. Aby zachować produkt w sklepie WooCommerce, nie używaj go: produkty, które nie są powiązane, pozostają w sklepie.
- <b>Odłącz</b> (po zaznaczeniu produktów) zachowuje produkty na liście i w WooCommerce, ale zrywa powiązanie. Przestajemy aktualizować ich zapas. Można je później dopasować ponownie.

Jeśli sam usuniesz powiązany produkt w WooCommerce, usuniemy go także z listy.

Produkty, których już nie sprzedajemy, pokazują czerwony znak. <b>Ta linia produktów została wycofana ze sprzedaży. Proszę usunąć ten produkt.</b> oznacza, że należy usunąć go ze sklepu. <b>Ta linia produktów nie jest obecnie dostępna w sprzedaży</b> oznacza, że w tej chwili nie można go przesłać.

## Sprawdzanie, co się stało

Otwórz zakładkę <b>Logi</b> (ikona zegara po prawej stronie zakładek), aby zobaczyć każde przesyłanie, czy się powiodło, i komunikat odesłany przez sklep.

Kolumna <b>Status</b> pokazuje trzy znaczniki dla każdego produktu: <b>Posiada prawidłowy identyfikator produktu platformy</b>, <b>Istnieje na platformie</b> i <b>Status platformy</b>. Trzy zielone znaczniki oznaczają, że produkt jest powiązany i aktywny.

## Gdy coś pójdzie nie tak

Jeśli przesyłanie się nie powiedzie, wiersz produktu pokazuje komunikat ze sklepu i krótką wskazówkę. Najczęstsze:

- <b>Sklep odpowiedział stroną internetową zamiast danymi</b>, błąd 503, przekroczenie czasu lub pusta odpowiedź: witryna nie działa, jest zbyt wolna, jest w trybie konserwacji lub nas blokuje. To najczęstszy problem z przesyłaniem. Sprawdź, czy witryna otwiera się w przeglądarce, poproś firmę hostingową o odblokowanie naszych serwerów, a następnie prześlij ponownie.
- <b>Produkt z tym SKU już istnieje w Twoim sklepie</b>, <b>Invalid or duplicated SKU</b> lub <b>product with SKU ... already present in the lookup table</b>: w sklepie jest już produkt z tym SKU. Po kliknięciu <b>Utwórz nowy produkt</b> próbujemy sami powiązać go z tym produktem. Jeśli komunikat nadal się pojawia, dopasuj produkt ręcznie przez <b>Dopasuj do istniejącego produktu w swoim sklepie</b>. Jeśli nie możesz znaleźć produktu w sklepie, zajrzyj do kosza WooCommerce: usunięty produkt nadal zajmuje SKU, dopóki nie usuniesz go trwale.
- <b>Invalid or duplicated GTIN</b>: inny produkt w sklepie ma już ten sam kod kreskowy (GTIN, UPC, EAN lub ISBN). Dopasuj do tego produktu albo usuń kod kreskowy z drugiego produktu w WooCommerce, a następnie prześlij ponownie.
- <b>Twój sklep nie mógł zapisać zdjęć produktu</b>: folder uploads w WordPress nie jest zapisywalny. Poproś firmę hostingową o naprawę uprawnień folderu, a następnie prześlij ponownie.
- <b>Konto połączone z Twoim sklepem nie ma uprawnień do tworzenia produktów</b> (lub edytować albo odczytywać): klucze nie mają uprawnienia <b>Read/Write</b>. Połącz kanał ponownie, używając konta administratora.
- <b>Twój sklep odrzucił dane uwierzytelniające</b>: klucze zostały usunięte lub zmienione w WooCommerce. Kliknij <b>Spróbuj ponownie się połączyć</b> na stronie kanału.
- <b>Tego produktu nie ma już w Twoim sklepie</b>: produkt został usunięty w WooCommerce. Utwórz go ponownie albo dopasuj do innego produktu.
- Brak przycisku <b>Dodaj produkty</b>: sklep nie odpowiedział przy ostatniej próbie połączenia, więc wstrzymaliśmy kanał. Sprawdź, czy witryna jest online. Przycisk wróci, gdy ponownie połączymy się ze sklepem.

Problemy po stronie Państwa witryny, takie jak jej niedziałanie, wolne działanie lub blokowanie nas, oraz reguły produktów ustawione w WooCommerce może rozwiązać tylko Państwo lub firma hostingowa.
