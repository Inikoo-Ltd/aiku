---
title: Połączenie sklepu WooCommerce
summary: Połącz sklep WooCommerce z kontem dropshippingowym, napraw komunikaty, które mogą pojawić się podczas łączenia, i ponownie połącz sklep, który przestał odpowiadać.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, wordpress, kanał sprzedaży, połączenie, klucze api
category: sales-channels
series: woocommerce
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/04e74bbae1750bef3e60a615e44bc096.mp4
---

<aside class="tldr">
Przejdź do <b>Kanały</b>, kliknij <b>Dodaj kanał sprzedaży</b>, a następnie <b>Połącz</b> na karcie Woocommerce. Wpisz nazwę sklepu i kliknij <b>Następny</b>. Wpisz adres sklepu, kliknij <b>Autoryzuj sklep</b>, zatwierdź naszą aplikację w WooCommerce, wróć i kliknij <b>Następny</b>. Jeśli hosting blokuje automatyczne klucze, można utworzyć klucze w WooCommerce i wkleić je samodzielnie.
</aside>

## Zanim zaczniesz

Sprawdź to najpierw w witrynie WordPress. Większość nieudanych połączeń wynika z jednej z tych rzeczy.

- WooCommerce jest zainstalowany i aktywny.
- Adres sklepu zaczyna się od <b>https://</b>. Nie łączymy się ze sklepami bez prawidłowego certyfikatu SSL.
- W WordPress w <b>Ustawienia</b>, <b>Permalinks</b> nie jest ustawione <b>Plain</b>. Przy trwałych odnośnikach typu Plain nie można znaleźć API WooCommerce.
- Wtyczka zabezpieczeń, zapora lub Cloudflare nie blokuje żądań do <b>/wp-json/</b>. Przez ten adres komunikujemy się ze sklepem.
- Można zalogować się do panelu WordPress jako administrator. Jest to potrzebne do zatwierdzenia połączenia.
- Opcjonalnie, ale przydatnie: przed połączeniem ustaw w WooCommerce wybraną jednostkę wagi (<b>Ustawienia</b>, <b>Produkty</b>). Odczytujemy ją podczas łączenia i wysyłamy wagi produktów w tej jednostce.

WooCommerce jest dostępny na wszystkich naszych stronach dropshippingowych. Połącz go ze strony, na której masz konto dropshippingowe.

## Połączenie sklepu

1. Otwórz <b>Kanały</b> w menu. Strona <b>Kanały sprzedaży</b> pokazuje kanały, które już Państwo mają.
2. Kliknij <b>Dodaj kanał sprzedaży</b>.
3. Znajdź kartę <b>Woocommerce</b> i kliknij <b>Połącz</b>. Otworzy się okno.
4. W polu <b>Nazwa konta Woocommerce</b> wpisz nazwę sklepu, na przykład nazwę firmy. Nazwa jest wymagana i będzie widoczna na liście kanałów. Kliknij <b>Następny</b>.
5. W sekcji <b>Ustawienia uwierzytelniania</b> wpisz pełny adres sklepu, na przykład <b>https://mystore.com</b>. Kliknij <b>Autoryzuj sklep</b>.
6. Najpierw sprawdzamy, czy sklep odpowiada. Jeśli tak, w nowej karcie otworzy się witryna WordPress. Zaloguj się, jeśli WordPress o to poprosi.
7. WooCommerce pokaże, że <b>AW Connect</b> prosi o dostęp <b>Read/Write</b>. Sprawdź, czy jesteś zalogowany do właściwego sklepu, a następnie kliknij <b>Zatwierdź</b>.
8. Karta pokaże krótki komunikat i zamknie się sama. Wróć do okna na koncie dropshippingowym i kliknij <b>Następny</b>.
9. Zobaczysz <b>Połączony!</b> Kliknij <b>OK</b>.

<!-- screenshot: the Woocommerce connect window, Authentication Settings step with the store address box and the Auth Store button -->

<!-- screenshot: the WooCommerce approval page with AW Connect asking for Read/Write access and the Approve button -->

Wykonaj wszystkie kroki w ciągu jednej godziny. Po tym czasie zapominamy wpisaną nazwę i klucze i trzeba zacząć od nowa od <b>Połącz</b>.

Jeśli przeglądarka zablokuje nową kartę, strona zatwierdzenia otworzy się w tej samej karcie i opuścisz okno łączenia. Zezwól na wyskakujące okna dla naszej strony, a następnie zacznij od nowa od <b>Połącz</b>.

## Jeśli sklep nie mógł wysłać nam kluczy

Po zatwierdzeniu WooCommerce wysyła nowe klucze z hostingu na nasze serwery. Niektóre firmy hostingowe to blokują. Zobaczysz wtedy <b>Twój sklep zatwierdził połączenie, ale nie mógł wysłać nam kluczy</b>, a <b>Następny</b> informuje: <b>Nie masz jeszcze połączenia</b>.

Nadal można się połączyć, wklejając klucze samodzielnie:

1. W WordPress przejdź do <b>WooCommerce</b>, <b>Ustawienia</b>, <b>Zaawansowany</b>, <b>REST API</b>.
2. Dodaj klucz. Wpisz dowolny opis, wybierz użytkownika administratora i ustaw <b>Uprawnienia</b> na <b>Read/Write</b>. Wygeneruj klucz.
3. Skopiuj <b>Consumer key</b> (zaczyna się od ck_) i <b>Consumer secret</b> (zaczyna się od cs_). WooCommerce pokazuje sekret tylko raz.
4. W oknie Woocommerce na koncie dropshippingowym upewnij się, że adres sklepu nadal znajduje się w polu adresu.
5. Kliknij <b>Mój sklep nie mógł wysłać kluczy, wkleję je ręcznie</b>.
6. Wklej klucz i sekret oraz kliknij <b>Użyj tych kluczy</b>.

<!-- screenshot: the Authentication Settings step with the manual keys section open, showing the ck_ and cs_ boxes and the Use these keys button -->

## Po połączeniu

Sklep pojawia się teraz na stronie <b>Kanały sprzedaży</b>. Kliknij jego nazwę, aby otworzyć panel kanału. Zobaczysz tam <b>Zamówienia</b>, <b>Klienci</b> i <b>Produkty</b>. Kliknij <b>Zobacz wszystko</b> pod <b>Produkty</b>, aby dodać produkty. Zobacz [Zarządzanie produktami w WooCommerce](managing-products-on-woocommerce).

Podczas łączenia dodajemy do sklepu także dwa webhooki: jeden dla nowych zamówień i jeden dla usuniętych produktów. Nie usuwaj ich w WooCommerce, <b>Ustawienia</b>, <b>Zaawansowany</b>, <b>Webhooks</b>. Bez nich nowe zamówienia nie docierają do nas od razu.

Importujemy zamówienia, które są opłacone, mają w WooCommerce status <b>Przetwarzanie</b> i mają kraj dostawy. Jeśli brakuje zamówienia, kliknij <b>Pobierz zamówienia</b> w panelu kanału. Sprawdza to w sklepie zamówienia z ostatnich 14 dni, które jeszcze do nas nie dotarły.

W <b>Zarządzaj kanałem sprzedaży</b> można zmienić nazwę sklepu, ustawienia zapasów i regułę cenową dla nowych produktów.

## Ponowne połączenie tego samego sklepu

Jeśli usuniesz kanał WooCommerce, a później ponownie połączysz ten sam adres sklepu, przywrócimy ten sam kanał wraz z jego produktami i zamówieniami. Nie zaczynasz od zera.

## Gdy sklep przestaje odpowiadać

Regularnie sprawdzamy połączony sklep. Jeśli sklep przestanie odpowiadać albo klucze przestaną działać, kanał pokaże <b>Kanał nie jest jeszcze połączony z platformą</b>. Nad nim może być widoczny komunikat o błędzie, który przysłał nam sklep. Gdy jest wyświetlany, lista produktów jest ukryta i nie można przesyłać produktów do sklepu.

Aby to naprawić:

1. Upewnij się, że witryna działa i można ją otworzyć w przeglądarce.
2. Na stronie kanału kliknij <b>Spróbuj ponownie się połączyć</b>. Otworzy się witryna WordPress. Zaloguj się jako administrator i ponownie kliknij <b>Zatwierdź</b>. Spowoduje to utworzenie nowych kluczy.
3. Jeśli to nadal nie działa, kliknij <b>Testuj połączenie</b>, aby ponownie sprawdzić połączenie.
4. Na koniec kliknij <b>Usuń</b> i połącz sklep ponownie. Produkty i zamówienia wrócą, jeśli użyjesz tego samego adresu sklepu.

Jeśli sklep przeniesiono pod nowy adres internetowy, wpisz nowy adres w polu pod <b>Spróbuj ponownie się połączyć</b>, zanim klikniesz ten przycisk. Zatwierdź w sklepie pod nowym adresem. Kanał zachowa produkty i zamówienia, a od tej pory będziemy używać nowego adresu. Nie usuwaj kanału i nie łącz nowego adresu jako nowego sklepu: spowoduje to utworzenie pustego kanału.

Jeśli sklep zawodzi przez długi czas, przestajemy go sprawdzać. Zacznie działać ponownie po ponownym połączeniu.

<!-- screenshot: the not connected warning on a WooCommerce channel with the Try to reconnect, Test Connection and Delete buttons -->

## Gdy coś pójdzie nie tak

Oto komunikaty, które mogą pojawić się po kliknięciu <b>Autoryzuj sklep</b>, i co zrobić.

- <b>Nie udało się rozpoznać domeny Twojego sklepu</b>: adres zawiera literówkę albo domena nie działa. Skopiuj adres z przeglądarki, gdy sklep jest otwarty.
- <b>Nie udało się zweryfikować certyfikatu SSL Twojego sklepu</b>: certyfikat wygasł, jest samopodpisany lub niekompletny. Poproś firmę hostingową o jego odnowienie lub naprawę.
- <b>Twój sklep odrzucił nasze połączenie</b> lub <b>Twój sklep nie odpowiedział w ciągu 2 minut</b>: hosting lub zapora blokuje nasze serwery. Komunikat zawiera listę naszych adresów IP. Prześlij je firmie hostingowej i poproś o ich odblokowanie.
- <b>Twój sklep przekierowuje do ...</b>: sklep działa pod innym adresem, na przykład z www lub bez. Wpisz adres podany w komunikacie.
- <b>Adres URL Twojego sklepu przekierowuje w pętli</b>: wpisz końcowy adres sklepu, czyli ten widoczny w przeglądarce po załadowaniu strony.
- <b>Nie znaleźliśmy API WooCommerce w tym sklepie</b>: WooCommerce nie jest aktywny, jego REST API jest wyłączone albo trwałe odnośniki są ustawione na <b>Plain</b>. Zmień trwałe odnośniki w WordPress, <b>Ustawienia</b>, <b>Permalinks</b>.
- <b>Twój sklep odpowiedział kodem 401</b> lub <b>403</b> <b>i zablokował nasze żądanie</b>: blokuje nas wtyczka zabezpieczeń, zapora lub Cloudflare. Zezwól w tym narzędziu na żądania do <b>/wp-json/</b>.
- <b>Twój sklep WooCommerce zwrócił błąd 500</b> (lub inny numer zaczynający się od 5): witryna ma błąd. Sprawdź dziennik błędów hostingu albo zapytaj firmę hostingową, a następnie spróbuj ponownie.
- <b>Twój sklep odpowiedział kodem ..., ale nie zwrócił interfejsu REST API WooCommerce</b>: adres nie wskazuje witryny WordPress. Sprawdź, czy wpisano sam sklep, a nie stronę docelową lub inną witrynę.
- <b>Nie masz jeszcze połączenia. Kliknij przycisk „Autoryzuj sklep”, aby nawiązać połączenie i postępuj zgodnie z instrukcjami</b>: kliknięto <b>Następny</b> przed zatwierdzeniem w WooCommerce, zatwierdzenie do nas nie dotarło albo minęła więcej niż godzina. Kliknij ponownie <b>Autoryzuj sklep</b> albo wklej klucze samodzielnie, jak opisano wyżej.
- <b>Nie możemy uzyskać dostępu do sklepu. Prosimy upewnić się, że podano poprawny adres URL sklepu</b>: otrzymaliśmy klucze, ale nie mogliśmy ich użyć pod tym adresem. Sprawdź adres oraz to, czy klucze mają uprawnienie <b>Read/Write</b>.

Problemy po stronie Państwa witryny, takie jak niedziałający lub wolny sklep albo blokowanie nas, może rozwiązać tylko Państwo lub firma hostingowa. Nie możemy zmieniać ustawień Państwa witryny.
