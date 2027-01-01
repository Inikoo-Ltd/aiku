---
title: Zarządzanie produktami w kanale Manual/API
summary: Dodawaj produkty, które sprzedajesz, do Moje produkty w kanale Manual/API, importuj je z arkusza kalkulacyjnego lub innego kanału, pobieraj dane i zdjęcia produktów oraz usuwaj produkty, których już nie sprzedajesz.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, moje produkty, portfolio, dodawanie produktów, import, csv, zdjęcia
category: products
series: manual
order: 2
shops: awd, dssk, dse
---

<aside class="tldr">
<b>Moje produkty</b> to lista produktów, które sprzedajesz w kanale. Otwórz ją w swoim kanale Manual/API i kliknij <b>Dodaj produkty</b>, aby wybrać produkty z naszego katalogu. W kanale Manual/API nic nie jest nigdzie przesyłane: lista służy do własnego użytku i dla API. Nie jest potrzebna do ręcznego składania zamówień. Aby przestać sprzedawać produkt, kliknij przycisk <b>X</b> w jego wierszu.
</aside>

## Otwieranie Moje produkty

Przejdź do kanału Manual/API w menu i otwórz <b>Moje produkty</b>. Można też kliknąć <b>Zobacz wszystko</b> w polu <b>Produkty</b> na stronie kanału.

Jeśli lista jest pusta, strona informuje <b>Brak pozycji w portfolio</b> i pokazuje przycisk <b>Dodaj produkt</b>.

Każdy wiersz produktu pokazuje zdjęcie, nazwę i kod, posiadany przez nas zapas (<b>Zapasy:</b>), wagę, Państwa cenę (<b>Cena:</b>) i sugerowaną cenę detaliczną (<b>SCD:</b>).

## Dodawanie produktów

1. Kliknij <b>Dodaj produkty</b>.
2. Otworzy się okno <b>Dodaj produkty do swojego produktu</b>.
3. Wybierz, po czym wyszukiwać: <b>Produkt</b> przeszukuje nazwy i kody produktów, a <b>Kategoria</b>, <b>Podkategoria</b> i <b>Rodzina</b> znajdują produkty z grupy o danej nazwie.
4. Wpisz tekst w polu wyszukiwania i zaznacz wybrane produkty.
5. Kliknij <b>Dodaj … products and close</b>. Liczba oznacza, ile zaznaczono.

<!-- screenshot: the Add products window with the Product / Department / Sub-department / Family filter and the Add products and close button -->

Zobaczysz <b>Pomyślnie dodano portfolia</b>, a produkty pojawią się na liście.

## Dodawanie wielu produktów naraz

### Z arkusza kalkulacyjnego

1. Kliknij przycisk przesyłania obok <b>Dodaj produkty</b> (podpowiedź <b>Importuj z pliku xlsx</b>).
2. W oknie <b>Zbiorczy import portfoliów</b> kliknij <b>Pobierz szablon (.xlsx)</b>.
3. Wypełnij kolumnę <b>sku</b> naszymi kodami produktów, po jednym w wierszu. Kolumna <b>title</b> jest opcjonalna.
4. Prześlij plik.

Wiersze są pomijane, gdy kod nie istnieje w naszym sklepie lub produkt nie jest na sprzedaż. Historia przesyłania pokazuje, co zostało dodane, a co się nie powiodło.

### Z innego kanału

Jeśli masz już produkty w innym kanale, możesz je skopiować. Kliknij przycisk z trzema kropkami obok <b>Dodaj produkty</b>. W sekcji <b>Klonuj portfolio z kanału:</b> wybierz kanał, z którego chcesz kopiować. Liczba w nawiasie oznacza, ile ma produktów. Kopiowanie działa w tle, a po zakończeniu strona odświeża się.

## Wyszukiwanie produktów na liście

Użyj pola wyszukiwania lub przycisków filtrów nad listą:

- <b>Tylko na sprzedaż</b>: produkty, które można teraz zamówić.
- <b>Nie na sprzedaż</b>: produkty, których chwilowo nie sprzedajemy.
- <b>Wycofane ze sprzedaży</b>: produkty, których nie będziemy już sprzedawać.
- <b>Brak w magazynie</b>: produkty bez zapasu w tej chwili.

Przekreślona ikona pudełka oznacza, że produkt jest wycofany. Jej podpowiedź brzmi <b>Ta linia produktów została wycofana ze sprzedaży. Proszę usunąć ten produkt.</b> Przekreślona ikona pieniędzy oznacza <b>Ta linia produktów nie jest obecnie dostępna w sprzedaży</b>. Zdejmij te produkty ze swojej strony internetowej, aby kupujący nie mogli ich zamawiać.

## Dane i zdjęcia produktów dla Państwa strony

W kanale Manual/API nie przesyłamy produktów na Państwa stronę internetową. Dane pobierz stąd:

- <b>CSV</b>: pobiera listę produktów z cenami, zapasami i opisami.
- Przycisk z trzema kropkami obok <b>CSV</b> otwiera <b>Opcje eksportu</b>. Wybierz kolumny, <b>Status produktu</b> i <b>Status Sprzedaży Produktu</b>, a następnie kliknij <b>Eksportuj rozszerzone właściwości</b>. Zaznacz <b>Dołącz zestawy</b>, aby dodać swoje zestawy.
- <b>Obrazy</b>: przygotowuje pobranie zdjęć produktów. Gdy będzie gotowe, kliknij <b>Pobierz obrazy</b>. Link działa tylko przez ograniczony czas, pokazany w podpowiedzi przycisku.
- Przez API system może odczytać tę samą listę i pobrać ją jako plik CSV lub JSON. Zobacz [Kanał Manual/API](/docs/manual-and-api-channel).

Zapasy i ceny się zmieniają. Pobieraj listę ponownie lub odczytuj ją przez API wystarczająco często, aby Państwa strona była aktualna.

## Usuwanie produktu

Kliknij przycisk <b>X</b> w wierszu produktu (podpowiedź <b>Usuń produkt z listy</b>). Produkt znika z listy. Zamówienia, które już z nim złożono, nie zmieniają się. Można go później dodać ponownie przez <b>Dodaj produkty</b>.

## Gdy coś pójdzie nie tak

- <b>Nie mogę znaleźć produktu w oknie Dodaj produkty.</b> Sprawdź, czy szukasz we właściwej zakładce: <b>Produkt</b> szuka nazw i kodów produktów, <b>Rodzina</b> i <b>Kategoria</b> szukają nazw grup. Okno nie pokazuje produktów, które są już na liście, produktów niedostępnych na sprzedaż ani wycofanych.
- <b>Przesłanie arkusza pominęło wiersze z komunikatem "Nie znaleziono SKU w tym sklepie".</b> Kod w kolumnie <b>sku</b> nie jest jednym z naszych kodów produktów na tej stronie. Skopiuj kod dokładnie tak, jak widnieje przy produkcie.
- <b>Przesłanie arkusza pominęło wiersze z komunikatem "Produkt nie jest na sprzedaż".</b> Obecnie nie sprzedajemy tego produktu. Pomiń go.
- <b>Produkt jest oznaczony jako wycofany lub niedostępny na sprzedaż.</b> Nie można go zamówić. Usuń go ze swojej strony internetowej i z <b>Moje produkty</b>.
- <b>Produktu nie ma w magazynie.</b> Pozostaje na liście. Użyj <b>Brak w magazynie</b>, aby znaleźć te produkty i ukryć je na swojej stronie, dopóki nie wrócą.
- <b>Link do pobrania zdjęć już nie działa.</b> Link wygasa. Kliknij <b>Obrazy</b> ponownie, aby utworzyć nowy.
- <b>Moich produktów nie ma na mojej stronie.</b> Nigdy nie przesyłamy z kanału Manual/API. Załaduj je samodzielnie z pliku CSV lub przez API. Jeśli sprzedajesz na platformie widocznej na stronie <b>Dodaj kanał sprzedaży</b>, takiej jak Shopify, WooCommerce, eBay lub TikTok Shop, połącz tę platformę jako osobny kanał, a produkty zostaną przesłane za Państwa.
