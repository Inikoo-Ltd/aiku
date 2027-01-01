---
title: Ręczne składanie zamówień
summary: Utwórz zamówienie dla klienta w kanale Manual/API, dodaj produkty, wybierz opcje dostawy, zapłać w kasie i śledź zamówienie aż do wysyłki.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, zamówienia, koszyk, kasa, płatność, saldo, odbiór, wysyłka
category: orders
series: manual
order: 4
shops: awd, dssk, dse
videos: https://v.awreels.com/v/efe14100c3a8837fd1b0b1ad777795b9.mp4
---

<aside class="tldr">
Należy otworzyć klienta w kanale Manual/API i kliknąć <b>Utwórz zamówienie</b>. Otworzy się koszyk: produkty dodaje się przyciskiem <b>Dodaj produkty</b>, następnie wybiera opcje dostawy i klika <b>Przejdź do kasy</b>. Najpierw wykorzystujemy saldo konta, a resztę płaci się kartą. Gdy zamówienie jest opłacone, trafia do magazynu, a Państwo śledzą je w <b>Zamówienia</b>.
</aside>

## Zanim Państwo zaczną

- Potrzebny jest kanał Manual/API. Zob. [Kanał Manual/API](/docs/manual-and-api-channel).
- Osoba, do której wysyłamy, musi być klientem tego kanału. Zob. [Zarządzanie klientami](/docs/managing-clients).

## Tworzenie zamówienia

1. Należy otworzyć swój kanał Manual/API, a następnie <b>Klienci</b>.
2. Kliknąć nazwę klienta. Otworzy się strona klienta.
3. Kliknąć <b>Utwórz zamówienie</b>.

Otworzy się koszyk nowego zamówienia. U góry widoczny jest klient, jego dane kontaktowe i adres dostawy. Przed przejściem dalej należy sprawdzić nazwę i adres.

## Dodawanie produktów

- <b>Dodaj produkty</b> otwiera okno <b>Dodaj produkty do zamówienia</b>. Można wyszukać po nazwie lub kodzie produktu, wpisać ilość i dodać produkty. Można wybrać dowolny sprzedawany przez nas produkt, nie tylko te z <b>Moje produkty</b>.
- <b>Prześlij produkty</b> dodaje wiele produktów z arkusza kalkulacyjnego. W oknie należy pobrać szablon (.xlsx), wypełnić kolumny <b>code</b> i <b>quantity</b> i go przesłać.

Produkty pojawią się na liście. Można tam zmieniać ilości lub usunąć pozycję. Szacowana waga paczki jest widoczna obok adresu.

<!-- screenshot: a basket with the client and address at the top, products in the list, the delivery options and the Continue to Checkout button -->

## Wybór opcji dostawy

- <b>Do odbioru</b>: należy ją włączyć, jeśli Państwo lub zamówiony przez Państwa kurier odbierze zamówienie z naszego magazynu, zamiast wysyłki przez nas. Wiąże się z dodatkową opłatą. Gdy jest wyłączona, wysyłamy zamówienie na wskazany adres. Aby zmienić adres dla tego zamówienia, należy kliknąć <b>Edytuj</b> pod adresem.
- Szybsza wysyłka: w AW Dropship UK opcja nazywa się <b>Same Day Dispatch</b>, w AW Dropship Europe <b>Wysyłka premium</b>, a w AW Dropship España <b>Envío Premium</b>. Wiąże się z dodatkową opłatą. Warunki opisuje ikona informacji obok niej.
- <b>Extra protective packing for fragile items</b> (tylko AW Dropship UK): dodatkowe pakowanie produktów delikatnych. Wiąże się z dodatkową opłatą.
- <b>Instrukcje dostawy</b>: notatka dla kuriera. <b>Ta wiadomość zostanie wydrukowana na etykiecie wysyłkowej</b>, więc należy pisać ją dla kuriera, a nie dla nas.
- <b>Inne instrukcje</b>: notatka dla naszego zespołu.

Opłaty i suma zamówienia aktualizują się po przełączeniu opcji.

Oto dodatkowe opłaty w tym serwisie:

{order_charges}

## Płatność

Jeśli saldo konta pokrywa całe zamówienie, koszyk pokazuje <b>Złóż zamówienie</b> zamiast <b>Przejdź do kasy</b>. Po jego kliknięciu zamówienie zostaje opłacone z salda. Widoczna jest informacja: <b>To ostateczne potwierdzenie. Całą kwotę można zapłacić z aktualnego salda.</b>

W pozostałych przypadkach:

1. Kliknąć <b>Przejdź do kasy</b>.
2. Kasa pokazuje numer zamówienia. Jeśli na saldzie są środki, informuje, ile zostanie zapłacone z salda, i prosi o zapłacenie reszty.
3. W sekcji <b>Płatności online</b> należy wpisać dane karty i potwierdzić. Bank może poprosić o zatwierdzenie płatności w aplikacji lub kodem.
4. Gdy płatność zostanie dokonana, strona pokaże <b>Płatność dokonana. Czekam na potwierdzenie...</b>, a następnie otworzy zamówienie.

Aby zmienić zamówienie przed zapłatą, należy kliknąć <b>Powrót do koszyka</b> na stronie kasy.

## Niedokończone zamówienia: Koszyki

Zamówienie utworzone, ale nieopłacone, pozostaje w <b>Koszyki</b> pod Państwa kanałem. Liczba obok <b>Koszyki</b> w menu pokazuje, ile ich jest. Można otworzyć koszyk, aby go dokończyć, lub kliknąć <b>Usuń</b> w jego wierszu (podpowiedź <b>Usuń koszyk</b>), aby go skasować. Koszyk nie trafia do magazynu, dopóki nie zostanie opłacony.

## Śledzenie zamówień

Pod kanałem należy otworzyć <b>Zamówienia</b>. Lista pokazuje <b>Status</b>, <b>Numer</b>, klienta, <b>Data</b>, pozycje i sumę. Po kliknięciu zamówienia widać jego produkty, dowody dostawy, przesyłki z linkami do śledzenia i faktury.

Ikona statusu wskazuje, na jakim etapie jest zamówienie. Po najechaniu na nią widać nazwę:

- <b>Złożony</b>: otrzymaliśmy zamówienie.
- <b>W magazynie</b>, <b>W kompletacji</b>, <b>Skompletowane</b>, <b>W trakcie pakowania</b>, <b>Zapakowane</b>: nasz zespół je przygotowuje.
- <b>Oczekuje</b>: zamówienie jest wstrzymane w magazynie.
- <b>Zakończono</b>: gotowe do wyjazdu.
- <b>Wysłano</b>: wysłane. Link do śledzenia znajduje się przy zamówieniu.
- <b>Anulowany</b>: zamówienie zostało anulowane.

Ikony u góry zamówienia pokazują wybrane opcje: gwiazdka oznacza <b>Wysyłka premium</b>, pudełko <b>Dodatkowe pakowanie</b>.

Jeśli nie możemy wysłać niektórych pozycji, zamówienie pokazuje, że <b>Niektóre przedmioty nie zostały wysłane</b>. Środki za te pozycje są zwracane automatycznie.

Strona zamówienia zawiera listę jego faktur z przyciskiem pobierania. Wszystkie faktury znajdują się też w menu w pozycji <b>Faktury</b>.

## Gdy coś pójdzie nie tak

- <b>Nie widzę Utwórz zamówienie na stronie klienta.</b> Przycisk jest tylko przy klientach kanału Manual/API. W kanałach połączonych zamówienia napływają ze sklepu.
- <b>Koszyk pokazuje „We cannot deliver to …”.</b> Nie wysyłamy do tego kraju. Należy zmienić adres dostawy lub włączyć <b>Do odbioru</b>, jeśli transport organizują Państwo sami.
- <b>Koszyk pokazuje, że adres rozliczeniowy jest oznaczony jako zabroniony.</b> Należy zaktualizować adres rozliczeniowy na koncie lub napisać do nas na czacie na naszej stronie.
- <b>Przejdź do kasy jest wyszarzone i prosi o przesłanie pliku.</b> Wybrano drukowaną wkładkę, która wymaga Państwa projektu. Przed przejściem do kasy należy przesłać do niej plik lub usunąć wkładkę.
- <b>Płatność kartą nie powiodła się.</b> Kasa pokazuje <b>Coś poszło nie tak</b>. Należy sprawdzić dane karty i czy bank zatwierdził płatność, a następnie spróbować ponownie. Można też doładować saldo i zapłacić nim.
- <b>Kasa pokazuje „Payment still processing”.</b> Nie należy płacić ponownie. Zamówienie zostanie złożone automatycznie po potwierdzeniu płatności.
- <b>Kasa pokazuje „Order already submitted”.</b> Zamówienie jest już opłacone. Należy otworzyć je w <b>Zamówienia</b>.
- <b>Moje zamówienie ma status Niezapłacony.</b> Płatność nie pokryła zamówienia. Należy zasilić saldo przyciskiem <b>Doładuj</b>, otworzyć zamówienie i kliknąć <b>Zapłać … saldem</b>. Przycisk pojawia się, gdy saldo pokrywa należną kwotę. Zamówienie trafi wtedy do magazynu.
- <b>Muszę zmienić lub anulować już opłacone zamówienie.</b> Nie ma przycisku anulowania. Prosimy jak najszybciej napisać do nas na czacie na naszej stronie. Zamówienie możemy anulować lub zmienić tylko przed wysyłką. Gdy zostanie zapakowane, może być już za późno.
