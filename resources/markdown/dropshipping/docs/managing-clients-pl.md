---
title: Zarządzanie klientami
summary: Dodawaj kupujących, do których wysyłasz, jako klientów kanału Manual/API, pojedynczo lub z arkusza kalkulacyjnego, a później edytuj ich lub dezaktywuj.
date: 2026-09-25
source_date: 2026-09-25
tags: manual, api, klienci, adres dostawy, import
category: orders
series: manual
order: 3
shops: awd, dssk, dse
videos: https://v.awreels.com/v/700042737fbd9873bef6608bee6b8079.mp4
---

<aside class="tldr">
Klient to osoba, której sprzedajesz: wysyłamy paczkę na adres klienta. W kanale Manual/API otwórz <b>Klienci</b> i kliknij <b>Utwórz klienta końcowego</b>, aby dodać jednego, albo <b>Prześlij plik</b>, aby dodać wielu z arkusza kalkulacyjnego. Każde zamówienie w kanale Manual/API tworzy się ze strony klienta.
</aside>

## Gdzie znajdują się klienci

Klienci należą do jednego kanału. Otwórz kanał Manual/API w menu, a następnie <b>Klienci</b>, albo kliknij <b>Zobacz wszystko</b> w polu <b>Klienci</b> na stronie kanału.

Lista pokazuje <b>Nazwa</b>, <b>E-mail</b>, <b>telefon</b>, <b>lokalizacja</b> i <b>od</b> (kiedy dodano klienta). Ma dwie zakładki:

- <b>Aktywny</b>: obecni klienci.
- <b>Nieaktywny</b>: klienci, których wyłączono.

Tylko kanały Manual/API mają stronę <b>Klienci</b>. W kanałach połączonych dane kupującego przychodzą razem z każdym zamówieniem z Państwa sklepu.

## Dodawanie klienta

1. Na stronie <b>Klienci</b> kliknij <b>Utwórz klienta końcowego</b>.
2. Otworzy się formularz <b>Nowy klient</b>. Wypełnij:
   - <b>Firma</b>: jeśli kupujący jest firmą.
   - <b>Nazwa kontaktu</b>: nazwa na etykiecie wysyłkowej.
   - <b>E-mail</b>
   - <b>telefon</b>: co najmniej 6 znaków, jeśli to pole jest wypełniane.
   - <b>Adres</b>: adres dostawy. Kraj jest początkowo ustawiony na kraj naszego sklepu. Zmień go, jeśli kupujący mieszka gdzie indziej.
3. Kliknij <b>Zapisz</b>.

<!-- screenshot: the New client form with Company, Contact name, Email, phone and Address -->

Otworzy się strona klienta. Stąd można kliknąć <b>Utwórz zamówienie</b>. Zobacz [Ręczne składanie zamówień](/docs/placing-orders-manually).

Adres musi być kompletny dla wybranego kraju. Formularz informuje, czego brakuje, na przykład <b>Adres jest wymagany</b>, <b>Miejscowość jest wymagana</b>, <b>Kod pocztowy jest wymagany</b> lub <b>Województwo jest wymagane</b>. Niektóre kraje nie mają kodu pocztowego lub miejscowości i wtedy formularz o nie nie prosi.

## Dodawanie wielu klientów z arkusza kalkulacyjnego

1. Na stronie <b>Klienci</b> kliknij <b>Prześlij plik</b>.
2. W oknie <b>Zaimportuj swoich klientów</b> pobierz szablon.
3. Wpisz jednego klienta w wierszu, w następujących kolumnach: contact_name, company_name, email, phone, address_line_1, address_line_2, postal_code, locality, country_code. Każda kolumna oprócz address_line_2 musi być wypełniona, a email musi być prawidłowym adresem e-mail.
4. W country_code użyj dwuliterowego kodu kraju, na przykład GB, ES, DE lub FR.
5. Prześlij plik.

## Zmiana klienta

Otwórz klienta i kliknij <b>Edytuj</b>. Strona <b>Edytuj klienta</b> pozwala zmienić <b>Firma</b>, <b>Nazwa kontaktu</b>, <b>E-mail</b>, <b>telefon</b> i <b>Adres dostawy</b>.

Nowy adres jest używany dla nowych zamówień. W przypadku zamówienia, które nadal jest w koszyku, można też zmienić adres dostawy na stronie koszyka przyciskiem <b>Edytuj</b> pod adresem.

## Dezaktywacja klienta

Na stronie <b>Edytuj klienta</b> wyłącz <b>status</b>. Klient przejdzie do zakładki <b>Nieaktywny</b>. Jego dotychczasowe zamówienia pozostają. Włącz <b>status</b> ponownie, aby znów z niego korzystać.

## Klienci przez API

System może wyświetlać, tworzyć, zmieniać i dezaktywować klientów przez API oraz tworzyć dla nich zamówienia. Zobacz [Kanał Manual/API](/docs/manual-and-api-channel).

## Gdy coś pójdzie nie tak

- <b>Nie mogę znaleźć Utwórz klienta końcowego.</b> Przycisk jest tylko w kanałach Manual/API i tylko wtedy, gdy kanał jest otwarty. Inne kanały nie mają strony <b>Klienci</b>.
- <b>Formularz informuje, że miejscowość, kod pocztowy lub województwo jest wymagane.</b> Adres nie jest kompletny dla tego kraju. Wypełnij wskazane pole. Sprawdź, czy kraj jest właściwy.
- <b>Formularz informuje, że adres e-mail jest nieprawidłowy.</b> Sprawdź, czy nie ma spacji oraz czy nie brakuje @ lub kropki. Można też zostawić pole e-mail puste.
- <b>Mojego klienta nie ma na liście.</b> Zajrzyj do zakładki <b>Nieaktywny</b>. Sprawdź też, czy jesteś we właściwym kanale: klienci jednego kanału nie są widoczni w innym.
- <b>Przesłanie arkusza nie powiodło się dla niektórych wierszy.</b> Sprawdź, czy każda wymagana kolumna jest wypełniona (tylko address_line_2 może być pusta), e-mail jest prawidłowy, country_code jest kodem dwuliterowym, a adres zawiera pola wymagane dla kraju.
