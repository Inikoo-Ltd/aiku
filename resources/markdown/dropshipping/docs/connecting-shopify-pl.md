---
title: Połączenie sklepu Shopify
summary: Połącz sklep Shopify z kontem dropshippingowym za pomocą jego nazwy myshopify.com, zainstaluj naszą aplikację w Shopify i napraw sklep, który nadal wyświetla informację o braku połączenia.
date: 2026-11-30
source_date: 2026-11-30
tags: shopify, kanał sprzedaży, połączenie, instalacja, myshopify
category: sales-channels
series: shopify
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/316a13449a2eaa8e7a0909e3d96942cb.mp4, https://v.awreels.com/v/688dde11d720635f5602fd77897fea6b.mp4
---

<aside class="tldr">
Przejdź do <b>Kanały</b>, kliknij <b>Dodaj kanał sprzedaży</b>, a następnie <b>Połącz</b> na karcie Shopify. Wpisz nazwę sklepu <b>myshopify.com</b>, a nie własną domenę, i kliknij <b>Połącz</b>. Shopify otworzy się w nowej karcie: kliknij tam <b>Install</b>. Połączenie jest zakończone dopiero wtedy, gdy aplikacja jest zainstalowana w Shopify.
</aside>

## Zanim zaczniesz

- Potrzebna jest nazwa sklepu <b>myshopify.com</b>. Shopify nadał ją przy zakładaniu sklepu, na przykład <b>mystore.myshopify.com</b> albo kod w rodzaju <b>ab12cd-3e.myshopify.com</b>. Własna domena, taka jak <b>www.mystore.com</b>, nie działa.
- Aby ją znaleźć, otwórz panel administracyjny Shopify i przejdź do <b>Ustawienia</b>, <b>Domeny</b>. Można też sprawdzić pasek adresu panelu Shopify: w adresie <b>admin.shopify.com/store/ab12cd-3e</b> nazwą jest <b>ab12cd-3e</b>.
- Zaloguj się do panelu Shopify w tej samej przeglądarce, jako właściciel sklepu lub pracownik, który może instalować aplikacje.
- Shopify jest dostępny na wszystkich naszych stronach dropshippingowych. Połącz go ze strony, na której masz konto dropshippingowe.

## Połączenie sklepu

1. Otwórz <b>Kanały</b> w menu. Strona <b>Kanały sprzedaży</b> pokazuje kanały, które już Państwo mają.
2. Kliknij <b>Dodaj kanał sprzedaży</b>.
3. Znajdź kartę <b>Shopify</b> i kliknij <b>Połącz</b>. Otworzy się okno: <b>Proszę podać unikalną nazwę domeny Shopify</b>.
4. Wpisz nazwę sklepu w polu. Końcówka <b>.myshopify.com</b> jest już wpisana. Można też wkleić pełny adres <b>xxx.myshopify.com</b> lub adres <b>admin.shopify.com/store/...</b>: zachowamy tylko nazwę sklepu.
5. Kliknij <b>Połącz</b>.
6. Shopify otworzy się w nowej karcie i poprosi o zainstalowanie naszej aplikacji. Kliknij <b>Install</b>. Jeśli nowa karta się nie otworzy, przeglądarka ją zablokowała: zezwól na wyskakujące okna dla naszej strony albo użyj <b>Kliknij tutaj, aby zainstalować</b> na stronie kanału (patrz niżej).
7. Po zainstalowaniu aplikacji Shopify pokaże stronę aplikacji. Można zamknąć tę kartę i wrócić do konta dropshippingowego.

<!-- screenshot: the Shopify connect window with a store name typed and the .myshopify.com ending shown on the right -->

Nowy kanał znajduje się teraz na liście <b>Kanały sprzedaży</b>. Otwórz go, aby zobaczyć jego panel.

Jeśli nie są Państwo pewni, jaka jest nazwa sklepu, kliknij link <b>Kliknij tutaj</b> obok <b>Nie są Państwo pewni, jaka jest nazwa sklepu Shopify?</b> w tym samym oknie.

## Co konfigurujemy w Państwa sklepie

Po zainstalowaniu aplikacji wykonujemy w sklepie Shopify następujące czynności:

- Dodajemy lokalizację realizacji zamówień, której nazwa zaczyna się od <b>aiku-</b>. W tej lokalizacji przechowywany jest stan magazynowy połączonych produktów, a Shopify przekazuje nam przez nią zamówienia na te produkty.
- Dodajemy tę lokalizację do domyślnego profilu wysyłki, aby Shopify mógł sprzedawać i wysyłać z niej. Zobacz [Lokalizacja realizacji AW w Shopify](/docs/shopify-fulfilment-location).
- Konfigurujemy komunikaty, które Shopify wysyła do nas, gdy pojawiają się zamówienia.

Nie trzeba robić tego ręcznie.

## Sprawdzenie, czy kanał jest połączony

Otwórz kanał z poziomu <b>Kanały</b>. Gdy nasza aplikacja jest zainstalowana, obok nazwy sklepu pojawiają się trzy małe ikony. Najedź na nie myszą, aby przeczytać ich nazwy:

- <b>Aplikacja zainstalowana</b>: nasza aplikacja jest zainstalowana i możemy odczytywać Państwa sklep.
- <b>Istnieje na platformie</b> i <b>Status platformy</b>: nasza lokalizacja realizacji jest skonfigurowana w sklepie.

Gdy wszystkie trzy są zielonymi znacznikami, panel pokazuje pola <b>Zamówienia</b> i <b>Produkty</b>, a w menu po lewej pod kanałem pozycje <b>Moje produkty</b> i <b>Zamówienia</b>. Można teraz dodawać produkty: zobacz [Zarządzanie produktami w Shopify](/docs/managing-products-on-shopify).

<!-- screenshot: channel dashboard with the three green ticks, the Fetch orders button and the Orders and Products boxes -->

## Jeśli kanał nadal nie jest połączony

Jeśli widoczny jest komunikat <b>Kanał nie jest jeszcze połączony z platformą. Proszę go połączyć, aby móc synchronizować produkty.</b>, aplikacja nie została zainstalowana w Shopify. To najczęstszy problem. Występuje, gdy karta Shopify została zamknięta przed kliknięciem <b>Install</b> albo gdy przeglądarka zablokowała nową kartę.

1. Zaloguj się do panelu Shopify w tej samej przeglądarce.
2. Na stronie kanału kliknij <b>Kliknij tutaj, aby zainstalować</b>, na końcu komunikatu <b>Aby sfinalizować połączenie, kliknij przycisk „Instaluj” w panelu Shopify.</b>
3. Shopify otworzy się w tej samej karcie. Kliknij <b>Install</b>.
4. Wróć na stronę kanału i odśwież ją.

Jeśli to nadal nie pomaga, można kliknąć <b>Usuń</b> obok <b>Albo usuń kanał i spróbuj ponownie</b>, wpisać nazwę kanału i kliknąć <b>Zamknij kanał</b>, a następnie połączyć sklep od początku.

## Jeśli strona Shopify ładuje się zbyt długo (Hiszpania)

Po kliknięciu <b>Połącz</b> nowa karta otwiera adres zaczynający się od <b>pupil.aiku.io</b>. W Hiszpanii niektórzy dostawcy internetu podczas meczów piłki nożnej blokują na kilka godzin adresy sieciowe wielu stron, czasem także ten. Karta pokazuje wtedy w każdej przeglądarce, że strona zbyt długo nie odpowiada, a nasza strona internetowa działa normalnie. Z Państwa kontem i sklepem wszystko jest w porządku.

1. Proszę poczekać na koniec meczów i ponownie kliknąć <b>Połącz</b>. Blokada zwykle znika tej samej nocy lub następnego ranka.
2. Jeśli nie mogą Państwo czekać, proszę użyć połączenia innego dostawcy lub sieci VPN. Inne połączenie tego samego dostawcy zwykle nie pomaga.

Jeśli strona nie ładuje się także poza godzinami meczów, proszę podać nam na czacie godzinę próby, dostawcę internetu i nazwę myshopify.com.

## Usuwanie lub resetowanie kanału

- <b>Usuń kanał</b>: widoczne przy połączonym kanale. Pojawia się pytanie <b>Zamknąć ten kanał?</b>; wpisz nazwę kanału i kliknij <b>Zamknij kanał</b>, aby potwierdzić. Jeśli później ponownie połączą Państwo ten sam sklep Shopify, możemy ponownie otworzyć stary kanał wraz z jego produktami zamiast tworzyć nowy.
- <b>Zresetuj kanał</b>: widoczne, gdy kanał utracił połączenie, ale nadal ma produkty. Ponownie konfiguruje lokalizację realizacji i komunikaty o zamówieniach. Produkty trzeba wtedy powiązać na nowo. Złożone już zamówienia nie ulegają zmianie.

## Gdy coś pójdzie nie tak

**"This does not look like a Shopify store name. Use the .myshopify.com name, not your own domain."** Wpisano własną domenę, na przykład <b>mystore.com</b>. Wpisz zamiast niej nazwę <b>myshopify.com</b>. Znajdziesz ją w Shopify w <b>Ustawienia</b>, <b>Domeny</b>.

**"Shopify shop ... not found".** Żaden sklep Shopify nie ma takiej nazwy. Sprawdź pisownię. Nazwa jest często kodem z liter i cyfr, a nie nazwą sklepu.

**"Ten sklep Shopify jest już połączony z innym kontem."** Sklep jest połączony z innym kontem dropshippingowym, dlatego nie ma go tutaj na liście <b>Kanały sprzedaży</b>. Jeśli to Państwa konto, proszę się na nie zalogować i korzystać ze sklepu tam. Aby korzystać ze sklepu na tym koncie, najpierw proszę kliknąć <b>Usuń kanał</b> na tamtym koncie, a potem ponownie połączyć sklep tutaj. Jeśli tamto konto nie należy do Państwa, prosimy o kontakt.

**"Shop name cannot contain spaces".** Nazwa myshopify.com nigdy nie zawiera spacji. Skopiuj ją z Shopify zamiast wpisywać nazwę sklepu.

**Połączono Shopify, ale nadal wyświetla się brak połączenia.** Aplikacja nie została zainstalowana. Wykonaj kroki z sekcji <b>Jeśli kanał nadal nie jest połączony</b> powyżej.

**"Twój sklep nadal ma starszą lokalizację AW Connect, dlatego Twoje zamówienia do nas nie docierają".** Wcześniejsza instalacja naszej aplikacji pozostawiła w sklepie swoją lokalizację, a Shopify nie pozwala nam jej zmienić. Ponowne połączenie nie pomoże, dopóki aplikacja nie zostanie odinstalowana. Kliknij <b>Otwórz moje aplikacje w Shopify</b> i odinstaluj <b>AW Connect</b>; kanał zamknie się sam. Następnie przejdź do <b>Kanały</b>, kliknij <b>Dodaj kanał sprzedaży</b> i ponownie połącz ten sam sklep. Kanał otworzy się znowu ze swoimi produktami.

**"Click here to install" pokazuje "Something went wrong".** Kanał utracił powiązanie ze sklepem. Kliknij <b>Usuń</b> obok <b>Albo usuń kanał i spróbuj ponownie</b>, wpisz nazwę kanału i kliknij <b>Zamknij kanał</b>, a następnie połącz sklep ponownie.

**Po kliknięciu Połącz nie otwiera się karta Shopify.** Przeglądarka zablokowała nową kartę. Zezwól na wyskakujące okna dla naszej strony albo otwórz kanał i użyj <b>Kliknij tutaj, aby zainstalować</b>.

**Produkty nie sprzedają się w Shopify lub są oznaczone jako wyprzedane.** Sprawdź, czy lokalizacja <b>aiku-</b> znajduje się w profilu wysyłki. Zobacz [Lokalizacja realizacji AW w Shopify](/docs/shopify-fulfilment-location).

Jeśli nic z tego nie pomaga, napisz do nas na czacie na naszej stronie internetowej i podaj nazwę myshopify.com.

<aside class="wayfinder"><strong>Gdzie kliknąć</strong>
<ul>
<li><b>Połączenie nowego sklepu:</b> <b>Kanały</b> → <b>Dodaj kanał sprzedaży</b> → <b>Shopify</b> → <b>Połącz</b>.</li>
<li><b>Dokończenie instalacji:</b> otwórz kanał → <b>Kliknij tutaj, aby zainstalować</b> → <b>Install</b> w Shopify.</li>
<li><b>Sprawdzenie połączenia:</b> otwórz kanał → trzy ikony obok jego nazwy.</li>
<li><b>Zmiana ustawień zapasów:</b> otwórz kanał → <b>Zarządzaj kanałem sprzedaży</b>.</li>
</ul>
</aside>
