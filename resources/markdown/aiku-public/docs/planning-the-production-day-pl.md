---
title: Planowanie dnia produkcji
summary: Dla kierownika produkcji i kierownika hali - wstawianie zadań do planu dnia bez wskazywania osoby, przydzielanie każdego kroku pracownikowi oraz co dzieje się z pracą niezakończoną w swoim dniu.
date: 2026-10-15
source_date: 2026-12-02
tags: production, planning, floor
category: production
series: Ordering from partners
order: 13
---

<aside class="tldr">
Dwie osoby, dwa zadania. <b>Kierownik produkcji</b> decyduje, co powstaje danego dnia: na tablicy <b>To produce</b> (Do produkcji) wybiera karty i naciska <b>Plan for this day</b> (Zaplanuj na ten dzień), nie wskazując nikogo. <b>Kierownik hali</b> (Floor supervisor) otwiera <b>Operations → Day plan</b> (Operacje → Plan dnia) i przydziela pracownikowi każdy krok każdego zaplanowanego zadania. Każdy pracownik widzi potem swoje kroki na ekranie hali. Wszystko, co nie zostało skończone w swoim dniu, zostaje w planie na bursztynowo, dopóki ktoś nie potwierdzi tego na nowy dzień.
</aside>

## Kierownik produkcji planuje dzień

Na **Factory → To produce** (Fabryka → Do produkcji) tablica działa jak dotąd: karty przechodzą z **Backlog** (Zaległe) do **Preparing** (W przygotowaniu), gdzie ustawia się ilość, a z **Preparing** do **Assigned** (Przypisane), gdzie powstaje zlecenie produkcyjne.

Gdy karta zostaje upuszczona na **Assigned**, małe okno z pytaniem *Kto to robi?* zaczyna się teraz od daty i przycisku:

1. Wybierz dzień. Okno otwiera się na dzisiaj.
2. Naciśnij **Plan for this day**.

Powstaje zlecenie produkcyjne na ten dzień, bez wskazanej osoby. Każda karta staje się osobnym zleceniem, więc każde można ustawiać w kolejności i przesuwać osobno. Kilka kart zaznaczonych i upuszczonych razem jest planowanych razem, po jednym zleceniu na kartę.

Wybranie nazwiska z listy poniżej działa tak jak zawsze: całe zadanie trafia do tej osoby i nie ma go w planie żadnego dnia.

Zadanie, które ma już wskazaną osobę, też można wstawić do planu: naciśnij ołówek obok nazwiska na jego karcie, a potem **Plan for this day**. Nazwisko zostaje zdjęte z zadania, a jego kroki przydziela kierownik hali.

## Kierownik hali przydziela kroki

**Factory → Operations → Day plan** wyświetla zadania zaplanowane na dany dzień, jeden wiersz na produkt w zadaniu.

| Kolumna | Znaczenie |
| --- | --- |
| Order (Kolejność) | miejsce zadania w dniu - wpisz numer, żeby je przesunąć |
| Job (Zadanie) | zlecenie produkcyjne i jego stan |
| Product (Produkt) | co jest wytwarzane |
| Qty (Ilość) | ile |
| Steps and operators (Kroki i pracownicy) | każdy krok receptury: zrobiono dotąd / zamówiono, oraz komu jest przydzielony |
| Planned (Zaplanowano) | dzień, na który zaplanowano |

Każdy krok ma własną listę nazwisk. Wybierz jedno, a krok pojawi się na ekranie hali tej osoby i niczyim innym. Krok z bursztynową ramką nie ma jeszcze nikogo; pasek u góry je zlicza, *3 kroki bez pracownika*, więc nic nie zostanie pominięte przez pomyłkę.

Pod krokiem, który nie jest jeszcze gotowy, **Fastest** (najszybsi) pokazuje do trzech rzemieślników, którzy wykonują ten krok najszybciej, ich zwykłe tempo na godzinę, przybliżoną liczbę godzin potrzebnych im na resztę oraz liczbę sesji, z których pochodzi wynik. Naciśnij imię, aby przydzielić krok. To tylko wskazówka: nic nie zostanie przydzielone, dopóki nie naciśniesz, a te same osoby widać na stronie zlecenia produkcyjnego. Tempo pochodzi z ostatnich 180 dni z tego samego kroku w tej samej rodzinie produktów i tylko dla rzemieślników z co najmniej 3 sesjami. Nie liczą się sesje z czasu, gdy cel kroku bardzo różnił się od dzisiejszego (był ponad półtora raza wyższy lub niższy), bo krok mógł być wtedy liczony inaczej, a produkty z rodziny porównuje się tylko wtedy, gdy mają ten sam cel. Jeśli krok ma cel, nie liczą się też sesje zapisane bez celu. Nie liczą się sesje krótsze niż 15 minut, praca rozwojowa, połączone partie ani prace pozostawione otwarte po zmianie, których nikt nie poprawił. *Not clocked in today* oznacza, że rzemieślnik nie odbił się jeszcze dzisiaj; Aiku nie sprawdza tu urlopów. Gdy nikt nie ma wystarczającej liczby sesji, nic się nie pokazuje. Te dane widzą tylko kierownik produkcji i brygadziści.

**Fastest for the whole job** (najszybsi dla całej pracy) pokazuje podobną listę wszędzie tam, gdzie całą pracę przydziela się jednemu rzemieślnikowi: w oknie z pytaniem, kto to zrobi, na **To produce** i **To restock**, przy zmianie rzemieślnika pracy na tablicy, w **Create job order** oraz przy **For** na stronie zlecenia produkcyjnego. Sumuje godziny wszystkich kroków, które wykonałby rzemieślnik, więc nie liczy kroków zastrzeżonych dla wybranych rzemieślników ani już komuś przydzielonych, i pokazuje tylko osoby z wystarczającą liczbą sesji w każdym z tych kroków. Gdy nikogo takiego nie ma, nic się nie pokazuje: przydziel kroki pojedynczo.

Aby zmienić, kto wykonuje krok w ciągu dnia, wybierz inne nazwisko. Aby odebrać krok komuś, naciśnij mały krzyżyk na liście. Jeśli ta osoba już zaczęła, jej praca zostaje zapisana na jej nazwisko: lista decyduje tylko o tym, kto widzi krok od teraz.

Data u góry przenosi na inny dzień. Plan na jutro można przydzielić już dzisiaj.

## Plan proponowany przez Aiku

Na stronie **Day plan** (Plan dnia) przycisk **Plan the day** (Zaplanuj dzień) otwiera stronę, na której Aiku proponuje, kto wykona które kroki. To tylko wersja robocza: dla rzemieślników nic się nie zmienia, dopóki kierownik produkcji nie naciśnie **Approve** (Zatwierdź). Kierownicy hali mogą oglądać plan, ale nie mogą go zmieniać.

Naciśnij **Propose a plan** (Zaproponuj plan). Aiku wypełnia dzień każdego rzemieślnika według godzin jego zmiany, najwyżej do wartości **Hours to fill per artisan** (Godziny na rzemieślnika). Pomija święta, zatwierdzone urlopy i osoby oznaczone jako nieobecne. Najpierw idzie praca spóźniona lub potrzebna na ten dzień, potem już zaplanowana, a na końcu reszta według wymaganej daty, priorytetu i wieku. Krok trafia do planu tylko wtedy, gdy kroki, na które czeka, są gotowe albo są przed nim. Pomijane są zlecenia wstrzymane, próbne i zaplanowane na późniejszy dzień. Połączona partia lub wspólna mieszanka liczy się raz.

Czas wynika z własnego tempa rzemieślnika. Jeśli go nie ma, liczy się cel kroku, a gdy i jego brak, zwykłe tempo zespołu, i krok jest oznaczony *Learning* (Uczy się). Kroki bez licznika czasu zostają u swojego rzemieślnika albo są otwarte dla osób, które mogą je wykonać, i nie dodają godzin. Długa praca pokazuje część, która zmieści się w ciągu dnia.

Produkt w fazie rozwoju nie ma celu, więc Aiku planuje jego kroki dopiero po ich rozpoczęciu. Zostają u rzemieślnika, który je ma albo pracował nad nimi ostatni, a pozostały czas wynika z *Pace so far on this product step* (Dotychczasowe tempo na tym kroku produktu): ile zrobiono na tym kroku produktu w ostatnich 180 dniach, w tej lub innej pracy, podzielone przez przepracowane godziny. Dopóki nie zamknie się na nim choć jedna sesja, nie ma szacunku. Krok dłuższy niż dzień jego rzemieślnika pokazuje *Too long for one day, it could be shared* (Za długie na jeden dzień, można podzielić) i do trzech rzemieślników z wolnym czasem wraz z tym, ile każdy mógłby zrobić. Naciśnij **Share** (Podziel), aby podzielić pracę między nich: swoją część robią we wszystkich pozostałych krokach, od razu trafia ona na tablety, obie części są zablokowane, a plan jest proponowany ponownie. Opcja jest tylko w szkicu planu, przy kroku jeszcze nierozpoczętym, przy pracy, która nie została podzielona, przeniesiona ani przyjęta i w której żaden wcześniejszy krok nie jest w toku. Gdy produkcja jest zakończona, nowa część zaczyna od pakowania: już zrobione sztuki liczą się dla niej.

Z boku widać, co nie weszło do planu i dlaczego: brakuje materiałów, szacowanego czasu, rzemieślnika lub wolnego czasu, krok jest w fazie rozwoju albo czeka na wcześniejszy krok. Aby mimo to go dodać, wybierz nazwisko w **Give to…** (Przydziel…). *Materials not checked* oznacza, że receptura nie ma materiałów. Aiku ostrzega o spóźnieniu tylko wtedy, gdy praca ma wymaganą datę.

Przeciągnij krok za uchwyt do innego rzemieślnika lub w inne miejsce, ustaw godziny ołówkiem albo usuń go krzyżykiem. Przeniesiony krok jest blokowany, a **Propose again** (Zaproponuj ponownie) zostawia go tam, gdzie go umieszczono. Aby go odblokować, naciśnij kłódkę.

Od 5 sesji nowsze liczą się bardziej w tempie rzemieślnika, tutaj i na listach **Fastest**: za każde 30 dni sesja liczy się o połowę mniej. Przy 3 lub 4 sesjach wszystkie liczą się tak samo. Od 5 sesji widać też zwykły zakres, na przykład *usually 60–75* (zwykle 60–75): mieści się w nim około połowy pracy, a wąski zakres oznacza równe tempo. Zakres jest tylko informacją. Aiku nie używa go przy wyborze.

Aby Aiku nie wybierało rzemieślnika do danego produktu, naciśnij przekreślone kółko przy jego kroku, a potem **Don't suggest** (Nie proponuj). Dotyczy to list Fastest i nowych planów. Wersja robocza planu jest od razu proponowana ponownie, a zatwierdzony plan się nie zmienia. Rozpoczęta praca zostaje u tej osoby i nadal możesz sam przydzielić jej pracę, ale pojawi się ostrzeżenie. To nie jest blokada: krok otwarty dla wskazanych rzemieślników nadal pojawia się na jej tablecie. Nie zmienia to też tego, komu Aiku daje nowe zlecenie, gdy nikogo nie wybierzesz. Nie można wykluczyć rzemieślnika przypisanego do danego produktu. **Products not suggested for an artisan** (Produkty nieproponowane rzemieślnikowi) u góry pokazuje, kogo wykluczono, kto to zrobił i kiedy. **Suggest again** (Proponuj ponownie) to cofa. Może to zrobić tylko kierownik produkcji.

Jeśli twoje konto może zobaczyć zarobki rzemieślników (kierownicy produkcji z dostępem do księgowości oraz księgowość), przy każdym rzemieślniku jest też szacunek, w fabrykach, które płacą według progów szybkości. Kierownicy hali go nie widzą. **Speed bonus** (Premia za szybkość) to kwota, którą do zaplanowanych godzin dodałyby progi osiągane przy ich zwykłym tempie; zakres wynika z ich zwykłego niższego i wyższego tempa. **Day** (Dzień) dodaje tę premię i ewentualną premię Guru do płatnych godzin zmiany według stawki podstawowej. To wskazówka, a nie wypłata: tempo blisko granicy może zmienić próg, a decydują rzeczywiste godziny. Krok bez własnego tempa, licznika czasu lub celu, z godzinami wpisanymi ręcznie, w fazie rozwoju albo wspólny z innymi zleceniami liczy się jako *not estimated* (bez szacunku). Przy mniej niż 5 sesjach nie ma zakresu. Rzemieślnicy na stawce godzinowej nie mają premii za szybkość. Nadgodziny, płatny urlop i korekty płac nie są uwzględnione. Jeśli część kroków nie ma szacunku, przy dniu widać *part estimated* (częściowy szacunek) oraz liczbę zaplanowanych godzin objętych premią, więc nie porównuj go z dniem innego rzemieślnika. Zarobki są ukrywane, gdy zaczyna się pierwsza zmiana dnia. Nic się nie zapisuje i nic się nie zmienia w płacach.

Przy zatwierdzaniu Aiku ponownie sprawdza każdy krok i pokazuje, dlaczego któregoś nie udało się zastosować. Praca, którą ktoś teraz wykonuje, zostaje u tej osoby. Zatwierdzenie planu na późniejszy dzień od razu przydziela kroki. Potem każda zmiana od razu trafia na tablety i do historii. Zdjęty krok nie ma już nikogo, chyba że całe zlecenie ma rzemieślnika: wtedy zostaje u niego. **Look for new work** (Szukaj nowej pracy) dodaje kroki utworzone później: te bez licznika czasu trafiają do planu, a pozostałe czekają z boku na przydzielenie.

**Tablets only show work from approved plans** (Tablety pokazują tylko pracę z zatwierdzonych planów) jest wyłączone, dopóki nie włączy go kierownik produkcji. Po włączeniu rzemieślnicy widzą i mogą zacząć tylko kroki z zatwierdzonych planów, a także kroki już rozpoczęte i zlecenia próbne. **Nowe zamówienia klientów do napełnienia nie pojawią się, dopóki nie naciśniesz Look for new work.** Kierownicy produkcji i kierownicy hali nadal widzą wszystko.

## Czy dzień poszedł zgodnie z planem?

Przy zatwierdzaniu planu Aiku zapisuje kopię, która już się nie zmienia. Od dnia planu **Planned vs actual** (Plan i wykonanie) na stronie **Plan the day** porównuje ją z pracą zapisaną tego dnia; dzisiejszy dzień ma oznaczenie *So far today* (do tej pory). Widzą to kierownicy produkcji i kierownicy hali. Pokazuje godziny i ilości, nigdy płace. Plany zatwierdzone przed dodaniem tej funkcji nie mają kopii do porównania.

Otwórz rzemieślnika, aby zobaczyć każdą pracę: wykonana, wykonana z innymi, wykonana przed tym dniem, częściowo wykonana, nierozpoczęta albo nieprzydzielona. Krok wykonany tego dnia częściowo lub nierozpoczęty ma oznaczenie *now finished* (już zakończone), jeśli później został ukończony albo zamknięty z mniejszą ilością. Jeśli po zatwierdzeniu ją przeniesiono, zdjęto lub usunięto, jest to podane. Widać też jego pozostałą pracę: dodaną później, spoza planu, wykonaną przed zatwierdzeniem albo bez zlecenia, na przykład sprzątanie. Wiersze rzemieślnika dają jego sumę, z dokładnością do zaokrągleń. Praca nad kilkoma zleceniami naraz jest między nie dzielona, więc jej czas nigdy nie liczy się dwa razy. Praca otwarta dla kilku rzemieślników jest razem na końcu, a ten, kto ją wykonał, ma ją też na swojej liście.

**Planned for what was made** (Plan na wykonaną ilość) to czas zaplanowany na ilość faktycznie wykonaną: połowa pracy w połowie czasu jest zgodna z planem. U góry zaplanowane czasy są pogrupowane według źródła (własne tempo, cel, zespół lub wpisane ręcznie), aby było widać, które są realne. Praca bez licznika czasu nie ma godzin. Praca pozostawiona włączona po zmianie ma ilość, ale nie ma godzin, dopóki ktoś nie sprawdzi jej czasu w **Performance**. Późniejsze poprawki też są tu widoczne. Aiku uczy się tempa z tych samych sesji, więc niczego nie trzeba przesyłać.

## Śledzenie dnia

Ta sama strona pokazuje, jak idzie dzień, i odświeża się sama:

- pasek u góry: ile zadań, *12 z 18 kroków zrobionych*, kroki bez pracownika, zadania niezakończone w swoim dniu;
- obok każdego kroku: szare kółko (niezaczęty), bursztynowy znacznik ładowania (zaczęty) lub zielony ptaszek (zrobiony), z dotychczasową liczbą wykonanych sztuk;
- *working now* (teraz pracuje) i nazwisko, gdy ktoś ma ten krok otwarty na hali.

Osoby, które widzą stronę, ale nie prowadzą hali, widzą nazwiska, nie listy.

## Gdy kierownika hali nie ma

Kierownik produkcji otwiera tę samą stronę i sam przydziela kroki. Planowanie i przydzielanie kroków wymagają tego samego stanowiska.

## Co nie zostało skończone

Zaplanowane zadanie z otwartymi krokami po upływie swojego dnia nie przepada. Od następnego dnia pokazuje się w Day plan ze starą datą na bursztynowo, a pasek liczy je jako *niezakończone w swoim dniu*. Dla każdego z nich wybierz:

- **Confirm for** (Potwierdź na) dzień, który właśnie oglądasz - zadanie przechodzi do planu tego dnia, na koniec kolejności;
- **Take off the plan** (Zdejmij z planu) - zadanie zostaje jako zlecenie produkcyjne, ale nie ma go w planie żadnego dnia.

Dopóki nie zostanie naciśnięte jedno z dwóch, zadanie zostaje przed Tobą każdego dnia. Jego kroki zostają też na ekranach hali pracowników, którym je przydzielono, więc ktoś, kto wczoraj zatrzymał mieszankę, może ją dokończyć dziś rano.

Gdy pracownik zamyka zadanie z mniejszą ilością i przenosi resztę do nowego zadania (zobacz [Praca z ekranem hali](/docs/working-the-floor-screen-pl)), nowe zadanie zachowuje zaplanowany dzień, miejsce w kolejności i pracownika każdego kroku.

## Gdy produkt powstaje z innego produktu

Niektóre produkty powstają z innego produktu fabryki: jumbo kula do kąpieli Puckator (PuckJBB-04) to kula JBB-04 ze stanu magazynowego, zafoliowana i oznaczona etykietą. Gdy JBB-04 nie ma dość na stanie, karta na tablicy **To produce** i jej zadanie w **Day plan** mówią o tym na bursztynowo, na przykład *Needs 3 SKO JBB-04, not in stock: make JBB-04 first* (Potrzeba 3 SKO JBB-04, brak na stanie: najpierw wykonaj JBB-04). Zadania już w planie biorą stan jako pierwsze, potem karty z zaległości, od najstarszej.

Naciśnij **Create JBB-04 job** (Utwórz zadanie JBB-04) obok komunikatu: otworzy się okno **Create job order** (Utwórz zlecenie produkcyjne) z już wpisanym JBB-04 i brakującymi SKO oraz z notatką, dla jakiego produktu jest to zadanie. Sprawdź je, wybierz pracownika i zapisz. Gdy zadanie JBB-04 jest wykonywane na stan, komunikat zmienia się na niebieski, *Waits for 3 SKO JBB-04 from* (Czeka na 3 SKO JBB-04 z) nowego zadania, aż kule do kąpieli powstaną. Zadanie JBB-04 wykonywane na zamówienie klienta lub partnera się nie liczy, bo te kule są już obiecane.

Komunikat znika, gdy krok używający JBB-04 jest zrobiony.

## Przepakowanie ze stanu albo wykonanie tylko niektórych kroków

Czasem produkt powstaje ze stanu, który już masz, bez całej receptury: kule do kąpieli z bransoletką z kamieniem, bez etykiety, pakowane po 8 (GBBBUL-04), przepakowane jako GBBB-04 w pudełka po 4, wymagają tylko kroku **Packing**. Nie zmieniaj w tym celu receptury; zmieniłaby się też we wszystkich otwartych zadaniach GBBB-04.

W oknie **Utwórz zlecenie produkcyjne** dodaj GBBB-04 i naciśnij **Repack from stock / only some steps** (Przepakuj ze stanu / tylko niektóre kroki) pod linią:

- **Steps in this job** (Kroki w tym zadaniu): odznacz kroki, które zadanie pomija, tutaj **Mixing** i **Making**. Ostatni krok receptury zawsze zostaje, bo to on wprowadza produkt na stan. Pominięte kroki nie trafiają na ekrany hali i nie są potrzebne do zakończenia zadania.
- **Take the pieces from** (Weź sztuki z): wybierz GBBBUL-04. Gdy zadanie zostanie przyjęte, na każdą wykonaną kulę GBBB-04 ze stanu schodzi jedna kula GBBBUL-04 (jedna paczka GBBBUL-04 po 8 daje dwa pudełka po 4), razem z materiałami kroków, które zadanie wykonuje, na przykład pudełkiem do pakowania. Materiały pominiętych kroków zostają na stanie.

Ze stanu może pochodzić także tylko jedna część zestawu prezentowego. Jeśli gwiazdki XBB-03 są już na stanie, a śnieżynki powstają w zadaniu, odznacz tylko **Mixing**, **Making** i **Shrinking** gwiazdki, w **Take the pieces from** wybierz SKO gwiazdki, a w **Pieces of it for each piece made** wpisz 2, bo każdy zestaw ma 2 gwiazdki. Kroki śnieżynki i **Packing** przebiegają jak zwykle. Gwiazdka potrzebuje własnego SKO i artefaktu, a receptura osobnego kroku z etykietą dla każdej części. Ustaw to przy tworzeniu zadania; później nie można tego dodać.

Ze stanu mogą pochodzić także wszystkie części zestawu. Aby zapakować XBB-02 z kul, które są już na stanie, zostaw tylko **Packing**, w **Take the pieces from** wybierz XBB-Tree i wpisz 2 w polu obok, potem kliknij **Another part from stock**, wybierz XBB-Star i wpisz 2. Przy przyjęciu zadania ze stanu schodzą 2 XBB-Tree i 2 XBB-Star na każdy zrobiony zestaw, razem z materiałami do Packing.

Zadanie przepakowania powstaje dokładnie dla tylu SKO, o ile prosisz, nigdy nie jest zaokrąglane w górę do partii mieszania. Cele i płace za jego kroki działają jak w każdym innym zadaniu. Receptura i pozostałe zadania produktu się nie zmieniają.

## Prośba do magazynu o materiały

Kiedy fabryka czegoś potrzebuje z magazynu, każdy pracujący w produkcji prosi o to u góry **Factory → Operations → Materials check** (Fabryka → Operacje → Kontrola materiałów), pod **Ask the warehouse** (Poproś magazyn). Każdy wiersz to:

| Pole | Co wpisać |
| --- | --- |
| SKO | wpisz kod lub nazwę; lista pokazuje, ile SKO ma magazyn i fabryka |
| Quantity and unit (Ilość i jednostka) | tak, jak powiedziałbyś to magazynowi: *3 Boxes*, *1 Pallet*, *80 Bags*, *2 SKOs* albo *All there is* |
| Drop point (Miejsce rozładunku) | gdzie w fabryce to zostawić (*Storage room*, *Clean room*, *Bath bomb area*...) |
| Urgent (Pilne) | magazyn widzi pilne wiersze jako pierwsze |
| Note (Notatka) | wszystko, co magazyn powinien wiedzieć (*250ml*, *proszę na zewnątrz na paletach*) |

**Add line** (Dodaj wiersz) prosi o kilka rzeczy naraz, a **Send to warehouse** (Wyślij do magazynu) je wysyła. **Asked this week** (Zamówione w tym tygodniu) poniżej pokazuje każdą prośbę z tym, kto ją zgłosił i kiedy, a dla każdego wiersza, czy jest *To bring* (Do przywiezienia), *Delivered* (Dostarczono; ile SKO, kto, kiedy) czy *Can't bring* (Nie można przywieźć) z powodem podanym przez magazyn.

Kierownik produkcji i kierownik hali prowadzą listę miejsc rozładunku przyciskiem **Drop points** (Miejsca rozładunku): dodają, zmieniają nazwy, przesuwają w górę i w dół albo usuwają. Usunięte miejsce rozładunku zachowuje swoją nazwę przy prośbach, które już tam wysłano.

## Poranna kontrola materiałów

Magazyn dowozi materiały do fabryki w całych kartonach, a nie w dokładnych ilościach na dany dzień. **Factory → Operations → Materials check** (Fabryka → Operacje → Kontrola materiałów) pokazuje, czego plan dnia jeszcze potrzebuje, żeby fabryka sprawdziła, co ma, i poprosiła magazyn o resztę jedną czytelną listą.

Każdy wiersz to jeden materiał, zsumowany po wszystkich zadaniach dnia, razem z zadaniami, które go potrzebują (*JOaroma-0141, JOaroma-0145*). Liczone są tylko kroki jeszcze niezrobione: gdy wytwarzanie jest skończone i zostało samo pakowanie, wiersz pokazuje kartony i etykiety, a nie już butelki. Mieszanki powstają w fabryce i nie ma ich na liście. Ilości pochodzą z receptur, więc zadanie, którego receptura nie wymienia materiałów, niczego nie potrzebuje: bursztynowy pasek nad listą wymienia takie zadania, żeby luka w recepturze była widoczna.

| Kolumna | Znaczenie |
| --- | --- |
| Material (Materiał) | materiał i kod towaru w magazynie |
| For jobs (Dla zadań) | zadania dnia, które go potrzebują |
| Needed (Potrzeba) | ile zużyją kroki, które zostały do zrobienia |
| At the factory (W fabryce) | ile jest teraz w lokalizacji fabryki i ile już zamówiono dzisiaj |
| Check (Kontrola) | zaznacz **Have enough** (Wystarczy) albo wpisz, mniej więcej ile brakuje |

Gdy wpiszesz brakującą ilość, wiersz pokazuje, ile przywiezie magazyn, zaokrąglone w górę do jego kartonów: brakuje 1 200 przy 500 w kartonie to *bring 3 boxes (1 500)* (przywieź 3 kartony). Czerwone *Warehouse short* (Brak w magazynie) oznacza, że magazyn nie ma tyle na stanie, więc wiadomo to od razu.

Naciśnij **Send to warehouse** (Wyślij do magazynu). Brakujące wiersze trafiają do magazynu jako jedno zamówienie, a ono pojawia się pod **Asked this week**, z każdym materiałem oznaczonym jako *To bring* (Do przywiezienia), *Delivered* (Dostarczono) lub *Can't bring*. Zaznaczenie wszystkiego jako wystarczające i wysłanie zapisuje, że kontrola została wykonana. Kolejna kontrola później w ciągu dnia dodaje tylko to, czego nadal brakuje.

Kontrolę wykonuje kierownik produkcji albo kierownik hali, albo przekazuje ją pracownikowi przez **Checked by** (Sprawdza) u góry. Ten pracownik widzi wtedy na ekranie hali przypomnienie, które otwiera kontrolę.

## Magazyn dowozi materiały

W magazynie karta **For production** (Dla produkcji) pod **Action needed** (Wymaga działania) w **Inventory** (Zapasy) pokazuje, na ile wierszy czeka fabryka, a pilne na małej plakietce. Otwiera **Inventory → For production**: każdy wiersz, który jeszcze trzeba przywieźć, najpierw pilne, potem najstarsze, z tym, o co poproszono, miejscem rozładunku, kto prosił i kiedy, notatką i regałem, z którego trzeba wziąć. Kompletujący wybiera regał, wpisuje przywiezione SKO i naciska **Delivered**. Gdy magazyn nie może dowieźć, **Can't bring** pyta o powód (*out of stock*, *ordered from supplier*) i informuje fabrykę. **Done** (Zrobione) pokazuje to, co przywieziono lub odmówiono, wraz z czasem realizacji.

Jeśli Aiku pokazuje na regale mniej SKO, niż przywieziono, dostawa i tak przechodzi: to, co Aiku miało, trafia do fabryki, a reszta jest oznaczona jako *not in Aiku, count it* (nie ma w Aiku, policz), żeby SKO zostało przeliczone.

Dostarczony towar przechodzi z regału do lokalizacji fabryki. Nadal jest zapasem: jest liczony i widoczny jak dotąd, a zamówienie klienta może go tam jeszcze skompletować, gdy regały w magazynie są puste, przy czym regały zawsze mają pierwszeństwo. Niewykorzystane materiały można przenieść z powrotem na regał ze strony lokalizacji fabryki, jak każde inne przeniesienie między lokalizacjami.

Gdy gotowe zadanie jest przyjmowane na stan, jego materiały są zużywane najpierw z lokalizacji fabryki, według ilości z receptury, i dopiero potem z innych lokalizacji. Od czasu do czasu przelicz lokalizację fabryki, żeby skorygować stłuczki i straty.

<aside class="wayfinder"><strong>Gdzie kliknąć w aiku</strong>
<ul>
<li><b>Zaplanuj zadanie na dzień:</b> <b>Factory</b> → <b>To produce</b> → upuść kartę na <b>Assigned</b> → wybierz dzień → <b>Plan for this day</b>.</li>
<li><b>Przydziel krok pracownikowi:</b> <b>Factory</b> → <b>Operations</b> → <b>Day plan</b> → lista obok kroku.</li>
<li><b>Zmień kolejność dnia:</b> wpisz numer w <b>Order</b>.</li>
<li><b>Wczorajsze niezakończone zadanie:</b> <b>Confirm for</b> dzień, albo <b>Take off the plan</b>.</li>
<li><b>Z tablicy do planu:</b> link <b>Day plan</b> nad tablicą.</li>
<li><b>Poproś magazyn o coś:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Ask the warehouse</b> → <b>Send to warehouse</b>.</li>
<li><b>Zmień miejsca rozładunku:</b> <b>Materials check</b> → <b>Drop points</b>.</li>
<li><b>Sprawdź materiały na dzień:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Have enough</b> albo brakująca ilość → <b>Send to warehouse</b>.</li>
<li><b>Przekaż kontrolę pracownikowi:</b> <b>Materials check</b> → <b>Checked by</b>.</li>
<li><b>Dowiezienie materiałów (magazyn):</b> <b>Inventory</b> → <b>For production</b> → <b>Delivered</b> albo <b>Can't bring</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Wymagane uprawnienia</strong>
<ul>
<li>Stanowiska są ustawiane na karcie pracownika w module Human Resources i niosą ze sobą uprawnienia.</li>
<li>Planowanie dnia, przydzielanie kroków, zmiana kolejności: <b>Floor supervisor</b> dla fabryki.</li>
<li>Proponowanie, zmienianie i zatwierdzanie planu oraz ustawienie tabletów: <b>Production manager</b>; <b>Floor supervisor</b> może go obejrzeć.</li>
<li>Podgląd Day plan bez zmian: <b>Foreman</b>.</li>
<li>Praca nad przydzielonym krokiem: <b>Operative</b>, na ekranie hali.</li>
<li>Prośba do magazynu o materiały: każdy, kto widzi Operations fabryki.</li>
<li>Kontrola materiałów i miejsca rozładunku: <b>Floor supervisor</b>; kontrolę także pracownik, któremu ją przekazano.</li>
<li>Dowożenie materiałów do fabryki: stanowisko w magazynie, które pracuje w magazynie.</li>
</ul>
</aside>
