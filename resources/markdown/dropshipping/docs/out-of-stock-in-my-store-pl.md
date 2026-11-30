---
title: Dlaczego produkt w moim sklepie jest niedostępny
summary: Dowiedz się, dlaczego Państwa sklep pokazuje produkt jako niedostępny, mimo że mamy go na stanie, i jak to naprawić w Shopify, WooCommerce, eBay, TikTok Shop i Wix.
date: 2026-09-25
source_date: 2026-09-25
tags: zapasy, brak w magazynie, stan magazynowy, shopify, wix, woocommerce, ebay, tiktok, lokalizacja
category: troubleshooting
shops: awd, dssk, dse
---

<aside class="tldr">
Stany magazynowe wysyłamy do Państwa sklepu tylko dla produktów, które są <b>połączone</b> w <b>Moje produkty</b>, i tylko gdy kanał jest podłączony. Najczęstsze przyczyny „braku w magazynie” to: produkt nie jest połączony, rzeczywiście go u nas brakuje lub nie jest na sprzedaż, ustawienia kanału ukrywają niski stan albo (w Shopify) zapasy znajdują się w innej lokalizacji. Należy je sprawdzić w poniższej kolejności, a następnie kliknąć <b>Aktualizuj stan magazynowy</b>.
</aside>

## Jak stany docierają do sklepu

- Stany wysyłamy tylko dla produktów połączonych z ofertą w Państwa sklepie: zielony znacznik w kolumnie <b>Status</b> w <b>Moje produkty</b>.
- Gdy zmienia się nasz stan, sami aktualizujemy Państwa sklep. Nie trzeba nic robić.
- Dla produktów, które nie są na sprzedaż lub zostały wycofane, wysyłamy 0, nawet jeśli zostało kilka sztuk.
- Ustawienia kanału mogą obniżyć wysyłaną liczbę. Zob. krok 4.

## Co sprawdzić, krok po kroku

### 1. Czy kanał jest podłączony?

W menu należy otworzyć <b>Kanały</b>, kliknąć swój kanał i otworzyć <b>Moje produkty</b>. Jeśli czerwone pole informuje, że <b>Your channel is not connected yet to the platform</b>, nie możemy nic wysłać. Najpierw trzeba ponownie połączyć kanał. W Shopify należy upewnić się, że w Shopify kliknięto <b>Install</b>, aby dokończyć połączenie.

### 2. Czy produkt jest połączony?

Należy znaleźć produkt w <b>Moje produkty</b>. W Shopify status musi być zielonym uściskiem dłoni (<b>Produkt połączony z Shopify</b>). Na innych platformach wszystkie trzy znaczniki muszą być zielone.

Jeśli jest czerwony, oferta w sklepie nie jest, o ile wiemy, naszą ofertą, więc nigdy nie aktualizujemy jej stanu. Zdarza się to często, gdy produkt utworzono samodzielnie lub zaimportowano z innej aplikacji. Należy połączyć go przyciskiem <b>Dopasuj do tego produktu</b> lub połączyć wszystkie naraz przyciskiem <b>Dopasuj wszystko do domyślnego produktu</b>. Zob. [Korzystanie z Moich produktów](/docs/my-products).

### 3. Czy mamy go na stanie?

Należy spojrzeć na <b>Zapasy</b> (w Shopify <b>Zapas</b>) w wierszu. Poza Shopify można użyć filtra <b>Brak w magazynie</b>, aby wyświetlić wszystkie produkty bez stanu. Przekreślony dolar oznacza <b>Ta linia produktów nie jest obecnie dostępna w sprzedaży</b>, a przekreślone pole oznacza, że produkt został wycofany. We wszystkich tych przypadkach Państwa sklep słusznie pokazuje „brak w magazynie”.

Aby otrzymać powiadomienie o powrocie produktu, należy użyć przycisku z kopertą przy produkcie na naszej stronie. Przypomnienia znajdują się w menu w pozycji <b>Przypomnienia o dostępności</b>.

### 4. Ustawienia zapasów kanału

Na stronie kanału należy kliknąć <b>Zarządzaj kanałem sprzedaży</b> (lub <b>Edytuj</b>). W sekcji <b>Zarządzaj zapasami</b>:

- <b>Aktualizacja zapasów</b>: gdy jest wyłączona, przestajemy automatycznie aktualizować stany. Należy ją zostawić włączoną.
- <b>Próg zapasów</b>: gdy nasz stan spadnie do tej liczby lub poniżej, wysyłamy 0. Na przykład przy progu 10 produkt z 8 sztukami jest pokazywany jako niedostępny. Aby wysyłać rzeczywisty stan, należy zostawić pole puste.
- <b>Maksymalna ilość do reklamowania</b>: największa pokazywana ilość, nawet jeśli mamy więcej. Aby nie było limitu, należy zostawić pole puste.

<!-- screenshot: Manage Stock section of the channel settings with Stock Update, Max Quantity To Advertise and Stock Threshold -->

### 5. Wysłanie stanów od razu

W <b>Moje produkty</b> należy kliknąć <b>Aktualizuj stan magazynowy</b> (Shopify, WooCommerce, eBay, TikTok Shop i Wix). Pojawi się <b>Rozpoczęto aktualizację zapasów</b>. Może to potrwać kilka minut. Następnie należy otworzyć zakładkę <b>Logi</b>: wiersze typu <b>Aktualizuj stan magazynowy</b> pokazują <b>Zrobione</b> lub <b>Nie udało się</b> wraz z odpowiedzią platformy.

Jeśli pojawi się <b>Nie ma nic do aktualizacji</b>, żaden z produktów nie jest jeszcze połączony. Należy wrócić do kroku 2.

## Shopify

W Shopify nasz stan znajduje się w naszej własnej lokalizacji realizacji, o nazwie <b>aiku-</b>, po której następuje kod naszego sklepu i kod Państwa kanału w nawiasie, na przykład <b>aiku-awd (my-store)</b>.

1. W Shopify należy otworzyć <b>Produkty</b> i produkt pokazywany jako niedostępny.
2. W sekcji <b>Zapasy</b> sprawdzić, czy nasza lokalizacja jest na liście i ma stan.
3. Jeśli zapas znajduje się w innej lokalizacji (na przykład pod adresem Państwa sklepu) i wynosi 0, to ta liczba jest pokazywana przez Shopify dla tej lokalizacji. Nasz stan jest zawsze tylko w naszej lokalizacji.

Jeśli Shopify odpowie, że produkt nie jest prowadzony w naszej lokalizacji, sami dodajemy go do naszej lokalizacji, aby kolejna aktualizacja mogła się powieść. Jeśli zakładka <b>Logi</b> pokazuje <b>No variant on Shopify matches this sku</b>, SKU wariantu w Shopify nie jest naszym kodem produktu. Należy zmienić SKU w Shopify na nasz kod lub ponownie połączyć produkt przyciskiem <b>Połącz z innym produktem</b>.

## Wix

Nigdy nie wysyłamy stanów dla produktu Wix, który nie jest połączony. Jeśli Wix pokazuje, że wszystkie produkty są niedostępne, najprawdopodobniej dodano je bezpośrednio w Wix lub nie zostały dopasowane. W <b>Moje produkty</b> należy użyć <b>Dopasuj wszystko do domyślnego produktu</b>, aby połączyć je według SKU, lub <b>Utwórz nowy produkt</b>, aby to my je utworzyli. Następnie kliknąć <b>Aktualizuj stan magazynowy</b>.

## eBay

Gdy wysyłamy 0, eBay pokazuje ofertę jako niedostępną. Jeśli konto eBay nie korzysta z opcji niedostępności eBay, eBay może zamiast tego zakończyć ofertę. Należy włączyć tę opcję w preferencjach sprzedaży eBay, aby oferty pozostawały i wracały, gdy mamy towar na stanie.

## WooCommerce i TikTok Shop

Należy sprawdzić zakładkę <b>Logi</b>. W WooCommerce nieudana (<b>Nie udało się</b>) aktualizacja stanu z komunikatem „503”, „timed out” lub „The store answered with a web page instead of data” oznacza, że Państwa strona nas nie wpuściła. Należy sprawdzić, czy strona jest dostępna i czy hosting lub wtyczka zabezpieczeń nas nie blokuje, a następnie ponownie kliknąć <b>Aktualizuj stan magazynowy</b>.

## Gdy coś pójdzie nie tak

- **„Stock update failed. This channel is not connected to the platform, so stock cannot be updated.”** Należy ponownie połączyć kanał, a następnie spróbować jeszcze raz.
- **„Nie ma nic do aktualizacji”.** Żaden z produktów nie jest połączony. Najpierw należy je połączyć (krok 2).
- **Stan w Moich produktach jest prawidłowy, ale w sklepie błędny, a Logi pokazują Zrobione.** Sklep może dodawać stany z własnych lokalizacji lub aplikacji. Należy sprawdzić, czy żadna inna aplikacja ani lokalizacja nie zmienia stanu tego produktu.
- **Produkt wrócił na stan, ale sklep nadal pokazuje 0.** Należy kliknąć <b>Aktualizuj stan magazynowy</b> i sprawdzić zakładkę <b>Logi</b>. Jeśli aktualizacja pokazuje <b>Nie udało się</b>, znajdujący się tam komunikat wyjaśnia powód.
