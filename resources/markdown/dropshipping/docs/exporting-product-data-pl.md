---
title: Eksport danych produktów i zdjęć
summary: Pobierz produkty kanału jako plik CSV, wybierz własne kolumny i filtry oraz pobierz wszystkie zdjęcia produktów jako jeden plik zip.
date: 2027-01-02
source_date: 2027-01-02
tags: produkty, eksport, csv, zdjęcia, pobieranie, plik danych
category: products
shops: awd, dssk, dse
---

<aside class="tldr">
W <b>Moje produkty</b> kanału znajdują się trzy przyciski pobierania: <b>CSV</b> daje pełne dane każdego produktu z listy, <b>⋮</b> pozwala wybrać kolumny i filtry dla mniejszego pliku CSV, a <b>Obrazy</b> umieszcza wszystkie zdjęcia w jednym pliku zip. Można też pobrać pojedynczy produkt, rodzinę, kategorię lub kolekcję z jej strony w <b>Katalog</b>.
</aside>

## Gdzie są przyciski

1. Otwórz <b>Kanały</b> w menu, kliknij swój kanał i otwórz <b>Moje produkty</b>.
2. W prawym górnym rogu widoczna jest grupa przycisków: <b>CSV</b>, <b>⋮</b> i <b>Obrazy</b>.

Przyciski pojawiają się tylko wtedy, gdy kanał ma produkty i nie jest zamknięty, oraz nie w zakładce <b>Moje zestawy</b>. Pliki zawierają wyłącznie produkty tego kanału. Aby wyeksportować inny kanał, otwórz jego <b>Moje produkty</b>.

<!-- screenshot: the CSV / ⋮ / Images button group at the top of My Products -->

## Pełne dane produktów (CSV)

Kliknij <b>CSV</b>. Plik pobiera się od razu. Otwórz go w Excelu, Arkuszach Google lub dowolnym arkuszu kalkulacyjnym. Każdy wiersz to jeden produkt, każda kolumna to jedna informacja.

Kolumny to:

- <b>Status</b>: <b>Active</b>, <b>Discontinuing</b> lub <b>Discontinued</b>.
- <b>Product code</b>, <b>Product user reference</b> (Państwa własny numer referencyjny produktu, jeśli został ustawiony).
- <b>Department code</b>, <b>Department</b>, <b>Subdepartment code</b>, <b>Subdepartment</b>, <b>Family code</b>, <b>Family</b>.
- <b>Barcode</b>, <b>CPNP number</b> (unijny numer kosmetyku, jeśli produkt go ma).
- <b>Price</b>: Państwa cena za jeden karton zbiorczy (opakowanie, które zamawiają Państwo). <b>Units per outer</b>, <b>Unit label</b>, <b>Unit price</b>.
- <b>Unit Name</b>: nazwa produktu.
- <b>Unit RRP</b>: sugerowana cena detaliczna jednej sztuki.
- <b>Unit net weight</b> i <b>Package weight (shipping)</b>, w kilogramach. <b>Unit dimensions</b>.
- <b>Materials/Ingredients</b>.
- <b>Webpage description (html)</b> i <b>Webpage description (plain text)</b>.
- <b>Country of origin</b>, <b>Tariff code</b>, <b>Duty rate</b>, <b>HTS US</b>.
- <b>Stock</b>: poziom zapasu, a nie liczba: <b>Normal</b>, <b>Low</b> (poniżej 20), <b>VeryLow</b> (poniżej 5), <b>OutofStock</b>, <b>Discontinuing</b> lub <b>Discontinued</b>.
- <b>Images</b>: linki do zdjęć w pełnym rozmiarze, oddzielone przecinkami.
- <b>Data updated</b>, <b>Stock updated</b>, <b>Price updated</b>, <b>Images updated</b>: kiedy dana część została ostatnio zmieniona.
- <b>Available Quantity</b>: ile sztuk tego produktu możemy teraz wysłać, liczone w opakowaniach, które Państwo zamawiają (a nie w pojedynczych sztukach w opakowaniu). Produkty, które sami wytwarzamy lub zamawiamy na życzenie, zawsze pokazują 250. Wartość to 0, gdy produkt nie jest na sprzedaż.
- <b>For sale</b>: <b>Yes</b> lub <b>No</b>.
- <b>EU responsible person</b>: nazwa, adres i e-mail firmy, która odpowiada za produkt w UE.
- <b>Manufacturer</b>: kto wyprodukował produkt. Kolumna jest pusta, gdy nie mamy tej informacji.
- <b>Warnings</b> i <b>How to use</b>: teksty dotyczące bezpieczeństwa, które mamy dla produktu. Niektóre są napisane w innym języku niż język sklepu.
- <b>SDS</b>, <b>IFRA</b>, <b>Allergen Declarations</b>, <b>CPSR</b>, <b>Declaration of Conformity</b>, <b>Test Reports</b>: linki do opublikowanych dokumentów produktu. Kilka linków jest oddzielonych przecinkami, najnowszy jest pierwszy.

Zestawy są pomijane. Aby je uwzględnić, najpierw otwórz <b>⋮</b> i zaznacz <b>Dołącz zestawy</b>.

## Własne kolumny i filtry

Kliknij <b>⋮</b> (<b>Inne Opcje Eksportu</b>). Otworzy się panel:

- <b>Zestawy</b>: zaznacz <b>Dołącz zestawy</b>, aby dodać swoje zestawy. Domyślnie opcja jest wyłączona i dotyczy obu pobrań CSV.
- <b>Kolumny do eksportu</b>: zaznacz kolumny, które chcesz mieć. <b>Zaznacz wszystko</b> i <b>Odznacz wszystko</b> znajdują się u góry. Kolumny to kody i nazwy produktu, kategorii, podkategorii i rodziny, kod kreskowy, materiały, wymiary, wagi, pochodzenie i kody celne, <b>Zapas</b> (liczba), <b>Status</b> (<b>W magazynie</b> lub <b>Brak w magazynie</b>), <b>Na sprzedaż</b> i <b>Dane zaktualizowane</b>. Ostatnie kolumny to dane o bezpieczeństwie z pełnego CSV: osoba odpowiedzialna, producent, ostrzeżenia, sposób użycia i linki do dokumentów.
- <b>Status produktu</b>: <b>Aktywny</b>, <b>Wycofywany</b>, <b>Wycofane ze sprzedaży</b>. Na początku zaznaczony jest tylko <b>Aktywny</b>.
- <b>Status Sprzedaży Produktu</b>: <b>Wyklucz produkty, które nie są na sprzedaż</b>, <b>Wyklucz produkty, których nie ma w magazynie</b>, <b>Tylko produkty, które nie są na sprzedaż</b>.

Kliknij <b>Eksportuj rozszerzone właściwości</b>. Plik otworzy się w nowej karcie i zostanie pobrany. Ten plik nie zawiera cen, opisów ani linków do zdjęć: do tego użyj pełnego <b>CSV</b>.

<!-- screenshot: the Export Options panel with Columns to Export, Product State and Product Sale Status -->

## Wszystkie zdjęcia produktów (zip)

1. Kliknij <b>Obrazy</b>. Okno informuje: <b>Your download images request is being processed.</b> Zbieramy zdjęcia każdego produktu z listy.
2. Gdy plik jest gotowy, okno informuje: <b>Twoje obrazy są gotowe do pobrania.</b> Kliknij <b>Pobierz</b> i zapisz plik zip.
3. Przycisk nazywa się teraz <b>Pobierz obrazy</b>. Najedź na niego myszą, aby zobaczyć, jak długo link jeszcze działa. Link wygasa po jednym dniu od utworzenia.

Każde zdjęcie ma nazwę złożoną z kodu produktu i numeru, na przykład <b>abc-01__12345.jpg</b>, dzięki czemu widać, do którego produktu należy.

Gdy produkty w kanale zostaną dodane lub zmienione, stary plik zip jest usuwany. Kliknij <b>Obrazy</b> ponownie, aby utworzyć nowy.

Pobranie nie zawiera filmów produktowych.

## Jeden produkt, rodzina lub kolekcja

W <b>Katalog</b> otwórz produkt, rodzinę, podkategorię, kategorię lub kolekcję. W prawym górnym rogu:

- <b>CSV</b> pobiera jej produkty z tymi samymi kolumnami co pełny CSV.
- Na stronach produktu, rodziny i kolekcji kliknij <b>⋮</b> i wybierz <b>Obrazy</b> w <b>Wybierz inny typ pliku do pobrania</b>, aby pobrać ich zdjęcia jako plik zip.

Na stronach katalogu naszej strony internetowej każda rodzina i każdy produkt na liście mają dwie ikony pobierania: <b>Pobierz produkty (CSV)</b> i <b>Pobierz obrazy (zip)</b>.

## Gdy coś pójdzie nie tak

- **Nie widzę przycisków CSV i Images.** Kanał nie ma jeszcze produktów, kanał jest zamknięty albo jesteś w zakładce <b>Moje zestawy</b>. Najpierw dodaj produkty albo wróć do zakładki <b>Moje produkty</b>.
- **Plik CSV ma mniej produktów niż Moje produkty.** Pełny <b>CSV</b> pomija zestawy. Plik <b>Eksportuj rozszerzone właściwości</b> korzysta też z filtrów <b>Status produktu</b> i <b>Status Sprzedaży Produktu</b>: zaznacz wszystkie statusy, aby uzyskać wszystko.
- **"Select at least one column".** Zaznacz co najmniej jedną kolumnę w <b>Kolumny do eksportu</b>.
- **Link do obrazów pokazuje Expired lub się nie otwiera.** Kliknij <b>Obrazy</b> ponownie, aby utworzyć nowy plik zip.
- **Plik zip zawiera tylko plik error.txt.** Żaden produkt z listy nie ma zdjęcia. Sprawdź, czy kanał ma produkty.
- **Kolumna Manufacturer, Warnings lub kolumna z dokumentem jest pusta.** Nie mamy tej informacji dla produktu. Nie każdy produkt potrzebuje każdego dokumentu. Zestaw złożony z kilku produktów nie ma linków do dokumentów: należy sprawdzić każdy produkt w zestawie.
- **Excel pokazuje dziwne znaki.** Otwórz plik przez <b>Data → From Text/CSV</b> i wybierz UTF-8 albo otwórz go w Arkuszach Google.
- **"The data feed for ... is not available yet, please try again later."** Plik dla tej rodziny lub kategorii jest jeszcze tworzony. Spróbuj ponownie za kilka minut.
