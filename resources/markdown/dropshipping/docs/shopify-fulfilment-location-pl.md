---
title: Lokalizacja realizacji AW w Shopify
summary: Do czego służą lokalizacja aiku- i profil wysyłki AW Connect shipping w Państwa sklepie Shopify, jakie stawki wysyłki widzą klienci dla naszych produktów oraz co zrobić, gdy produkty są pokazywane jako wyprzedane lub zamówienia do nas nie docierają.
date: 2026-11-02
source_date: 2026-11-02
tags: shopify, lokalizacja realizacji, profil wysyłki, stawki wysyłki, rynki, zapasy, wyprzedane, zwroty, kierowanie zamówień
category: sales-channels
series: shopify
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Po zainstalowaniu naszej aplikacji dodajemy do Państwa sklepu Shopify lokalizację realizacji o nazwie <b>aiku-</b> i konfigurujemy wysyłkę naszych produktów. Sklep, który nadal korzysta z profili wysyłki, zachowuje Państwa własne stawki. Sklep z wysyłką według rynków otrzymuje profil wysyłki <b>AW Connect shipping</b> z naszymi cenami wysyłki: w kasie klienci widzą dla naszych produktów wysyłkę <b>AW Standard</b>. Zwykle nie trzeba nic robić.
</aside>

## Do czego służy lokalizacja

Shopify prowadzi stany według lokalizacji. Nasze produkty są wysyłane z naszego magazynu, więc dodajemy nasz magazyn do Państwa sklepu jako lokalizację realizacji.

- Jej nazwa to <b>aiku-</b>, następnie kod naszej strony, a w nawiasie kod Państwa kanału. Na przykład <b>aiku-awd (sho-ab12cd-3e)</b>.
- W tej lokalizacji prowadzony jest stan każdego podłączonego produktu. Aktualizujemy go za Państwa.
- Gdy klient kupuje jeden z tych produktów, Shopify wysyła do nas z tej lokalizacji żądanie realizacji. W ten sposób zamówienie do nas dociera.

Nie należy usuwać tej lokalizacji ani przenosić naszych produktów do innej lokalizacji. W przeciwnym razie stany przestaną się aktualizować, a zamówienia przestaną do nas docierać.

## Skonfigurowana dla Państwa wysyłka

Jeśli sklep nadal korzysta z profili wysyłki, dodajemy lokalizację <b>aiku-</b> do Państwa domyślnego profilu wysyłki, a klienci płacą za nasze produkty według Państwa własnych stawek. Gdy Shopify przeniesie sklep na wysyłkę według rynków, dodajemy zamiast tego własny profil wysyłki. Jego nazwa to <b>AW Connect shipping</b>, a w nawiasie kod Państwa kanału, na przykład <b>AW Connect shipping (sho-ab12cd-3e)</b>. Sklep, który już ma ten profil, zachowuje go.

- Wysyła wyłącznie z lokalizacji <b>aiku-</b>.
- Zawiera każdy produkt, który Państwo od nas podłączą. Nowe produkty dodajemy, a usunięte wyjmujemy za Państwa, zwykle w ciągu dziesięciu minut.
- Jego stawki to nasze ceny wysyłki, według kraju i wagi paczki, w walucie Państwa sklepu. W kasie są pokazywane jako <b>AW Standard</b>. Gdy zmieniamy nasze ceny, profil nadąża za nimi w ciągu doby.
- Tam, gdzie wysyłkę wyceniamy ręcznie (bardzo ciężkie paczki, kraje poza naszymi strefami), profil nie ma stawki, więc kasa nie oferuje wysyłki naszych produktów, chyba że dodają Państwo własną stawkę (zob. niżej). Tam, gdzie niektóre kody pocztowe w kraju kosztują więcej (na przykład Irlandia Północna lub szkockie Highlands), kasa pokazuje stawkę, którą płaci większość kraju. Za zamówienia na te kody pocztowe nadal obciążamy Państwa wyższą ceną, więc za wysyłkę płacą Państwo więcej, niż zapłacił klient w kasie.
- Shopify nie pozwala edytować tych stawek. Można je wyłączyć, ale wtedy klienci nie zobaczą wysyłki dla naszych produktów, chyba że któraś z Państwa własnych stawek wysyła z lokalizacji <b>aiku-</b>.

Pozostałe Państwa produkty zachowują własne ustawienia i stawki wysyłki. Nie zmieniamy ich.

## Sklepy z wysyłką według rynków

Shopify przenosi wszystkie sklepy z profili wysyłki na wysyłkę według rynków. Taki sklep pokazuje <b>Shipping has moved to Markets</b> w <b>Ustawienia</b>, <b>Shipping and delivery</b>. Nasz profil pojawia się w każdym rynku jako usługa naszej aplikacji, obok Państwa własnych stawek.

Własna stawka rynku, która wysyła z lokalizacji <b>aiku-</b>, obowiązuje także dla naszych produktów, a klienci widzą ją obok <b>AW Standard</b>.

Należy ją dodać tam, gdzie nasz profil nie ma stawki, aby klienci nadal mogli kupować nasze produkty: w kraju poza naszymi strefami lub dla paczek cięższych niż najcięższa waga, dla której wyceniamy wysyłkę do danego kraju. Cenę płaconą przez klientów ustalają Państwo sami. Wysyłkę tych zamówień nadal wyceniamy ręcznie, więc Państwa stawka nie zmienia tego, co Państwu naliczamy.

1. W panelu administracyjnym Shopify należy otworzyć <b>Rynki</b> i rynek danego kraju.
2. W <b>Dostawa</b> dodać stawkę. W <b>Ships from</b> wybrać lokalizację <b>aiku-</b>.
3. Jeśli wyceniamy kraj, ale nie jego ciężkie paczki, należy dodać warunek wagi, aby Państwa stawka pojawiała się tylko powyżej naszej największej wagi. Zapisać.

Państwa stawka wysyłająca z <b>aiku-</b> w kraju, który już wyceniamy, pojawia się obok naszej, na przykład dlatego, że dodano ją ręcznie, jak podawała starsza wersja tej instrukcji. Aby pokazywać tam tylko naszą, należy kliknąć <b>...</b> przy tej stawce, wybrać <b>Edytuj</b>, usunąć lokalizację <b>aiku-</b> w <b>Ships from</b> i zapisać.

Nasze produkty są sprzedawane tylko do krajów objętych Państwa rynkami. Klient z kraju, którego nie obejmuje żaden rynek, widzi je jako wyprzedane.

## Własne stawki wysyłki

Klienci mogą płacić za wysyłkę naszych produktów według Państwa własnych stawek zamiast <b>AW Standard</b>, na przykład aby oferować darmową wysyłkę powyżej określonej wartości zamówienia.

1. W panelu administracyjnym Shopify należy otworzyć <b>Rynki</b>, następnie każdy rynek, na którym Państwo sprzedają, a potem <b>Dostawa</b>. Każdą ze swoich stawek należy edytować i upewnić się, że <b>Ships from</b> zawiera lokalizację <b>aiku-</b>. Bez niej klienci nie zobaczą wysyłki dla naszych produktów.
2. W <b>Ustawienia</b> kanału, w sekcji <b>Dostawa</b>, należy włączyć <b>Użyj moich własnych stawek wysyłki</b>. W ciągu kilku minut wyłączamy każdą stawkę <b>AW Standard</b> w profilu <b>AW Connect shipping</b> i utrzymujemy je wyłączone, gdy zmieniają się nasze ceny.
3. Złożyć zamówienie testowe z jednym z naszych produktów, aby zobaczyć w kasie tylko Państwa stawki.

To, co naliczamy Państwu za każde zamówienie, się nie zmienia: nadal obciążamy Państwa naszymi kosztami wysyłki. Aby ponownie pokazywać <b>AW Standard</b>, należy wyłączyć to ustawienie.

## Własny zapas naszych produktów

Produkty w naszym profilu wysyłki są wysyłane wyłącznie z lokalizacji <b>aiku-</b>, więc Shopify nie wysyła ich z Państwa własnych lokalizacji. Jeśli niektóre z naszych produktów mają Państwo u siebie, na przykład niewykorzystany towar zwrócony przez klienta, należy wystawić je w sklepie jako osobny produkt i takie zamówienia wysyłać samodzielnie.

## Sprawdzenie na własną rękę

Należy to zrobić, jeśli nasze produkty są w sklepie pokazywane jako wyprzedane lub kasa nie pokazuje dla nich stawki wysyłki.

1. W panelu administracyjnym Shopify otworzyć <b>Ustawienia</b>.
2. Otworzyć <b>Shipping and delivery</b>.
3. Znaleźć <b>AW Connect shipping</b>, pod naszą aplikacją. Musi wysyłać z lokalizacji <b>aiku-</b> i zawierać nasze produkty.
4. Jeśli go brakuje lub produktu nie ma w profilu, należy poczekać dobę: każdej nocy sprawdzamy każdy sklep. Jeśli nie wróci, prosimy o kontakt.

<!-- screenshot: Shopify Shipping and delivery, the AW Connect shipping profile under the app, with the aiku-awd location -->

Shopify od czasu do czasu zmienia swoje menu, więc nazwy w Państwa panelu mogą się nieco różnić.

## Gdy coś pójdzie nie tak

**Nasze produkty są w Shopify pokazywane jako wyprzedane.** Należy sprawdzić profil <b>AW Connect shipping</b> jak wyżej oraz czy kraj klienta należy do któregoś z Państwa rynków. Należy też sprawdzić, czy produkt jest połączony: w <b>Moje produkty</b> musi pokazywać zielony uścisk dłoni. Zob. [Zarządzanie produktami w Shopify](/docs/managing-products-on-shopify).

**Błąd przesyłania „No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent”.** Brakuje lokalizacji <b>aiku-</b>. Należy otworzyć kanał. Jeśli widoczne jest <b>Kliknij tutaj, aby zainstalować</b>, należy to kliknąć i zainstalować aplikację w Shopify. Jeśli kanał pokazuje <b>Zresetuj kanał</b>, należy użyć tego przycisku, aby utworzyć lokalizację ponownie.

**Komunikat w logu „The specified inventory item is not stocked at the location”.** Produkt w Shopify nie ma stanu w lokalizacji <b>aiku-</b>, na przykład dlatego, że przeniesiono go w Shopify do innej lokalizacji. Należy ponownie połączyć produkt przyciskiem <b>Połącz z innym produktem</b> w <b>Moje produkty</b>.

**Zamówienia do nas nie docierają.** Shopify wysyła nam tylko zamówienia na towary, które mają stan w lokalizacji <b>aiku-</b>. Jeśli produkt miał stan w Państwa własnej lokalizacji, Shopify oczekuje, że wyślą go Państwo sami. Zob. [Zamówienia Shopify i ich status](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Gdzie kliknąć</strong>
<ul>
<li><b>Sprawdź nasz profil wysyłki:</b> panel administracyjny Shopify → <b>Ustawienia</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Wysyłka według rynków:</b> panel administracyjny Shopify → <b>Rynki</b> → Państwa rynek → <b>Dostawa</b>.</li>
<li><b>Sprawdź kanał:</b> <b>Kanały</b> → Państwa sklep Shopify → trzy ikony obok jego nazwy.</li>
</ul>
</aside>
