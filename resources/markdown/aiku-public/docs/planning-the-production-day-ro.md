---
title: Planificarea zilei de producție
summary: Pentru managerul de producție și supervizorul de hală - cum pui sarcinile în planul unei zile fără să numești pe nimeni, cum dai fiecare pas unui operator și ce se întâmplă cu munca nefinalizată în ziua ei.
date: 2026-10-15
source_date: 2026-12-02
tags: production, planning, floor
category: production
series: Ordering from partners
order: 13
---

<aside class="tldr">
Două persoane, două treburi. <b>Managerul</b> hotărăște ce se face într-o zi: pe tabla <b>To produce</b> (De produs) alege cartelele și apasă <b>Plan for this day</b> (planifică pentru această zi), fără să numească pe nimeni. <b>Supervizorul</b> deschide <b>Operations → Day plan</b> (Operațiuni → Planul zilei) și dă fiecare pas al fiecărei sarcini planificate unui operator. Fiecare operator își vede apoi pașii pe ecranul de fabrică. Ce nu e terminat în ziua lui rămâne în plan, în chihlimbariu, până când cineva îl confirmă pentru o zi nouă.
</aside>

## Managerul planifică ziua

Pe **Factory → To produce** (Fabrică → De produs), tabla funcționează ca până acum: cartelele merg din **Backlog** (restanțe) în **Preparing** (în pregătire), unde se stabilește cantitatea, și din **Preparing** în **Assigned** (repartizate), unde se creează ordinul de lucru.

Când o cartelă e lăsată pe **Assigned**, fereastra mică care întreabă *Who makes it?* (cine o face?) începe acum cu o dată și un buton:

1. Alege ziua. Se deschide pe azi.
2. Apasă **Plan for this day**.

Se creează un ordin de lucru pentru acea zi, fără nimeni numit pe el. Fiecare cartelă devine propriul ei ordin de lucru, deci fiecare poate fi ordonat și mutat separat. Mai multe cartele selectate și lăsate împreună sunt planificate împreună, câte un ordin de lucru fiecare.

Alegerea unui nume din lista de mai jos funcționează ca întotdeauna: toată sarcina merge la acea persoană și nu e în planul niciunei zile.

O sarcină care are deja pe cineva numit poate fi pusă și ea într-un plan: apasă creionul de lângă nume pe cardul ei, apoi **Plan for this day**. Numele este scos de pe sarcină, iar supervizorul dă pașii ei.

## Supervizorul dă pașii

**Factory → Operations → Day plan** listează sarcinile planificate pentru zi, un rând pentru fiecare produs de pe o sarcină.

| Coloană | Ce înseamnă |
| --- | --- |
| Order | locul sarcinii în zi - scrie un număr ca s-o muți |
| Job | ordinul de lucru și starea lui |
| Product | ce se face |
| Qty | câte |
| Steps and operators | fiecare pas din rețetă: făcut până acum / cerut, și cui e dat |
| Planned | ziua pentru care a fost planificată |

Fiecare pas are propria listă de nume. Alege unul și pasul apare pe ecranul de fabrică al acelei persoane, și al nimănui altcuiva. Un pas cu chenar chihlimbariu nu are încă pe nimeni; bara de sus îi numără, *3 steps without an operator* (3 pași fără operator), ca să nu rămână nimic uitat.

Sub un pas care nu este încă terminat, **Fastest** (cei mai rapizi) arată cel mult trei artizani care fac acel pas cel mai repede, cu ritmul lor obișnuit pe oră, aproximativ câte ore le-ar lua restul și din câte sesiuni provine cifra. Apasă pe un nume pentru a-i da pasul. Este doar un ghid: nu se atribuie nimic până nu apeși, iar aceleași nume apar și pe pagina comenzii de lucru. Ritmul provine din ultimele 180 de zile, din același pas al aceleiași familii de produse, și doar pentru artizanii cu cel puțin 3 sesiuni. Nu se numără sesiunile făcute când ținta pasului era foarte diferită de cea de azi (de peste o dată și jumătate mai mare sau mai mică), pentru că pasul putea fi numărat altfel atunci, iar produsele din familie se compară doar dacă au aceeași țintă. Dacă pasul are țintă, nu se numără nici sesiunile înregistrate fără țintă. Nu se numără sesiunile mai scurte de 15 minute, munca de dezvoltare, loturile combinate și lucrările rămase deschise după tură pe care nu le-a corectat nimeni. *Not clocked in today* înseamnă că artizanul nu s-a pontat încă astăzi; Aiku nu verifică aici concediile. Când nimeni nu are destule sesiuni, nu se afișează nimic. Doar managerul de producție și supervizorii văd aceste cifre.

**Fastest for the whole job** (cei mai rapizi pentru toată lucrarea) arată o listă asemănătoare oriunde o lucrare întreagă se dă unui singur artizan: în fereastra care întreabă cine o face din **To produce** și **To restock**, la schimbarea artizanului unei lucrări pe tablă, în **Create job order** și la **For** pe pagina comenzii de lucru. Adună orele tuturor pașilor pe care i-ar face artizanul, deci nu numără pașii rezervați anumitor artizani sau deja dați cuiva, și arată doar artizanii cu destule sesiuni la fiecare dintre acești pași. Când nu este nimeni, nu se afișează nimic: dă pașii unul câte unul.

Ca să schimbi cine face un pas în cursul zilei, alege alt nume. Ca să iei un pas de la cineva, apasă cruciulița din listă. Dacă persoana începuse deja, munca făcută rămâne înregistrată pe numele ei: lista hotărăște doar cine vede pasul de acum încolo.

Data din partea de sus trece la altă zi. Planul de mâine poate fi dat de azi.

## Planul propus de Aiku

În **Day plan** (Planul zilei), **Plan the day** (Planifică ziua) deschide o pagină în care Aiku propune cine face fiecare pas. Este doar o ciornă: pentru artizani nu se schimbă nimic până când managerul de producție apasă **Approve** (Aprobă). Supervizorii pot vedea planul, dar nu îl pot schimba.

Apasă **Propose a plan** (Propune un plan). Aiku umple ziua fiecărui artizan cu orele din tura lui, cel mult până la **Hours to fill per artisan** (Ore pentru fiecare artizan). Nu include sărbătorile, concediile aprobate și persoanele marcate ca absente. Mai întâi vine ce este întârziat sau necesar până în acea zi, apoi ce este deja planificat, apoi restul, după data necesară, prioritate și vechime. Un pas intră în plan doar dacă pașii pe care îi așteaptă sunt terminați sau sunt înaintea lui. Nu intră lucrările puse în așteptare, probele și lucrările planificate pentru o zi ulterioară. Un lot combinat sau un amestec comun se numără o singură dată.

Timpul vine din viteza artizanului. Dacă nu are una, se folosește ținta pasului sau, dacă lipsește, viteza obișnuită a echipei, iar pasul este marcat *Learning* (Învață). Pașii fără cronometru rămân la artizanul lor sau deschiși celor care îi pot face și nu adaugă ore. O lucrare lungă arată partea care încape în zi.

Un produs în dezvoltare nu are țintă, așa că Aiku îi planifică pașii doar după ce au fost începuți. Rămân la artizanul care îi are sau care a lucrat ultimul la ei, iar timpul rămas vine din *Pace so far on this product step* (Ritmul de până acum la acest pas al produsului): cât s-a făcut la acest pas al produsului în ultimele 180 de zile, la această lucrare sau la altele, împărțit la orele lucrate. Până nu se închide o sesiune la el, nu există estimare. Un pas mai lung decât ziua artizanului său arată *Too long for one day, it could be shared* (Prea lung pentru o zi, poate fi împărțit) și până la trei artizani cu timp liber, cu cât ar putea face fiecare. Apasă **Share** (Împarte) ca să împarți lucrarea între ei: își fac partea la toți pașii rămași, ea ajunge imediat pe tablete, ambele părți sunt blocate și planul este propus din nou. Apare doar într-un plan ciornă, la un pas neînceput, pe o lucrare care nu a fost împărțită, mutată sau recepționată și la care niciun pas anterior nu este în lucru. Dacă producția e gata, partea nouă începe de la ambalare: bucățile deja făcute se socotesc pentru ea.

În lateral apare ce a rămas pe dinafară și de ce: lipsesc materiale, timpul estimat, un artizan sau timp liber, pasul este în dezvoltare sau așteaptă un pas anterior. Pentru a-l adăuga oricum, alege un nume în **Give to…** (Dă-l lui…). *Materials not checked* înseamnă că rețeta nu are materiale. Aiku avertizează despre o întârziere doar dacă lucrarea are o dată necesară.

Trage un pas de mâner la alt artizan sau în alt loc, schimbă orele cu creionul sau scoate-l cu crucea. Un pas mutat este blocat, iar **Propose again** (Propune din nou) îl lasă unde l-ai pus. Apasă lacătul pentru a-l debloca.

De la 5 sesiuni, cele recente contează mai mult în viteza artizanului, aici și în listele **Fastest**: o sesiune contează pe jumătate la fiecare 30 de zile vechime. Cu 3 sau 4 sesiuni, toate contează la fel. De la 5 sesiuni vezi și intervalul obișnuit, de exemplu *usually 60–75* (de obicei 60–75): cam jumătate din munca lui se află aici, iar un interval îngust înseamnă un ritm constant. Intervalul este doar informativ. Aiku nu îl folosește ca să aleagă.

Pentru ca Aiku să nu mai aleagă un artizan pentru un produs, apasă cercul tăiat de la pasul lui și apoi **Don't suggest** (Nu sugera). Se aplică listelor Fastest și planurilor noi. O ciornă este propusă din nou imediat; un plan aprobat nu se schimbă. Lucrul deja început rămâne la el și îi poți da în continuare lucrul chiar tu, cu un avertisment. Nu este o interdicție: un pas deschis artizanilor desemnați apare în continuare pe tableta lui. Nu schimbă nici cui îi dă Aiku o lucrare nouă când nu alegi pe nimeni. Artizanul stabilit pentru produsul respectiv nu poate fi exclus. **Products not suggested for an artisan** (Produse nesugerate pentru un artizan), în partea de sus, arată cine a fost exclus, de cine și când. **Suggest again** (Sugerează din nou) anulează excluderea. Doar managerul de producție poate face asta.

Dacă contul tău poate vedea câștigurile artizanilor (managerii de producție cu acces la contabilitate și contabilitatea), la fiecare artizan apare și o estimare, în fabricile care plătesc pe benzi de viteză. Supervizorii nu o văd. **Speed bonus** (Bonus de viteză) este suma pe care benzile atinse cu viteza lui obișnuită ar adăuga-o la orele planificate; intervalul vine din vitezele lui obișnuite mai mică și mai mare. **Day** (Ziua) adaugă acest bonus și eventualul bonus Guru la orele plătite din tură, la tariful de bază. Este orientativ, nu salariul: o viteză aproape de limită poate schimba banda, iar orele reale decid. Un pas fără viteză proprie, cronometru sau țintă, cu ore scrise de mână, în dezvoltare sau comun cu alte lucrări se numără ca *not estimated* (neestimat). Cu mai puțin de 5 sesiuni nu există interval. Artizanii plătiți cu ora nu au bonus de viteză. Orele suplimentare, concediul plătit și modificările de salarizare nu sunt incluse. Dacă unii pași nu sunt estimați, la zi apare *part estimated* (estimat parțial) și câte dintre orele planificate acoperă bonusul, așa că nu o compara cu ziua altui artizan. Câștigurile sunt ascunse când începe prima tură a zilei. Nu se salvează nimic și nu se schimbă nimic în salarizare.

Când aprobi, Aiku verifică din nou fiecare pas și arată de ce vreunul nu a putut fi aplicat. Ce face cineva acum rămâne la acea persoană. Aprobarea planului pentru o zi ulterioară dă pașii imediat. După aceea, fiecare schimbare ajunge imediat pe tablete și rămâne în istoric. Un pas scos nu mai este la nimeni, cu excepția cazului în care toată lucrarea are un artizan: rămâne la el. **Look for new work** (Caută lucru nou) adaugă pașii creați între timp: cei fără cronometru intră în plan, iar ceilalți așteaptă în lateral să îi dai cuiva.

**Tablets only show work from approved plans** (Tabletele arată doar lucrul din planurile aprobate) este oprit până când îl pornește managerul de producție. Când este pornit, artizanii văd și pot începe doar pașii din planurile aprobate, pașii deja începuți și probele. **Comenzile noi ale clienților de umplut nu apar până când nu apeși Look for new work.** Managerii de producție și supervizorii văd în continuare totul.

## Ziua a mers conform planului?

Când aprobi un plan, Aiku păstrează o copie care nu se mai schimbă. Din ziua planului, **Planned vs actual** (Planificat și realizat), în **Plan the day**, o compară cu lucrul înregistrat în acea zi; ziua de azi apare cu *So far today* (până acum). O văd managerii de producție și supervizorii. Arată ore și cantități, niciodată salarii. Planurile aprobate înainte de adăugarea acestei funcții nu au o copie de comparat.

Deschide un artizan ca să vezi fiecare lucrare: terminată, terminată cu alții, terminată înainte de acea zi, făcută parțial, neîncepută sau neatribuită. Un pas făcut parțial sau neînceput în acea zi arată *now finished* (acum terminat) dacă între timp a fost terminat sau închis cu o cantitate mai mică. Dacă a fost mutată, scoasă sau ștearsă după aprobare, se arată. Apare și restul lucrului său: adăugat mai târziu, în afara planului, făcut înainte de aprobare sau fără comandă, de exemplu curățenia. Rândurile unui artizan dau totalul lui, cu diferențe doar din rotunjire. Lucrul la mai multe comenzi deodată se împarte între ele, așa că timpul nu se numără niciodată de două ori. Lucrul deschis mai multor artizani este grupat la final, iar cine l-a făcut îl are și în lista lui.

**Planned for what was made** (Planificat pentru ce s-a făcut) este timpul planificat pentru cantitatea făcută cu adevărat: jumătate din lucru în jumătate din timp este conform planului. Sus, timpii planificați sunt grupați după sursă (viteza proprie, ținta, echipa sau scriși de mână), ca să vezi care sunt realiști. Lucrul fără cronometru nu are ore. O lucrare lăsată pornită după tură are cantitate, dar nu are ore până când cineva îi verifică timpii în **Performance**. Și corecțiile făcute mai târziu apar aici. Aiku învață vitezele din aceleași sesiuni, așa că nu trebuie trimis nimic.

## Urmărirea zilei

Aceeași pagină arată cum merge ziua și se reîmprospătează singură:

- bara de sus: câte sarcini, *12 of 18 steps done* (12 din 18 pași făcuți), pași fără operator, sarcini nefinalizate în ziua lor;
- lângă fiecare pas: un cerc gri (neînceput), un cerc chihlimbariu care se învârte (început) sau o bifă verde (făcut), cu numărul făcut până acum;
- *working now* (lucrează acum) și numele, când cineva are pasul deschis pe hală.

Cei care văd pagina dar nu conduc hala văd numele, nu listele.

## Când supervizorul lipsește

Managerul deschide aceeași pagină și dă pașii el însuși. Planificarea și darea pașilor cer aceeași poziție.

## Ce nu s-a terminat

O sarcină planificată cu pași încă deschiși după ziua ei nu este abandonată. Din ziua următoare apare pe Day plan cu data veche în chihlimbariu, iar bara o numără ca *not finished on its day* (nefinalizată în ziua ei). Pentru fiecare, alege:

- **Confirm for** (confirmă pentru) ziua la care te uiți - sarcina trece în planul acelei zile, la sfârșitul ordinii;
- **Take off the plan** (scoate din plan) - sarcina rămâne ordin de lucru, dar nu e în planul niciunei zile.

Până nu apeși una dintre cele două, sarcina rămâne în fața ta în fiecare zi. Pașii ei rămân și pe ecranele de fabrică ale operatorilor cărora le-au fost dați, așa că cine a pus ieri un mix în pauză poate continua în dimineața asta.

Când un operator închide o sarcină cu mai puțin și mută restul într-una nouă (vezi [Lucrul cu ecranul de fabrică](/docs/working-the-floor-screen-ro)), sarcina nouă păstrează ziua planificată, locul în ordine și operatorul fiecărui pas.

## Când un produs se face din alt produs

Unele produse se fac dintr-un alt produs al fabricii: un jumbo bath bomb Puckator (PuckJBB-04) este o bilă de baie JBB-04 din stoc, învelită în folie termocontractibilă și etichetată. Când nu sunt destule JBB-04 în stoc pentru el, cartela de pe tabla **To produce** și sarcina ei din **Day plan** spun asta în chihlimbariu, de exemplu *Needs 3 SKO JBB-04, not in stock: make JBB-04 first* (are nevoie de 3 SKO JBB-04, nu sunt în stoc: fă mai întâi JBB-04). Sarcinile deja puse în plan iau primele din stoc, apoi cartelele din backlog, cele mai vechi întâi.

Apasă **Create JBB-04 job** lângă mesaj: se deschide fereastra **Create job order** cu JBB-04 și SKO-urile lipsă deja completate, plus o notă care spune pentru ce produs este. Verific-o, alege artizanul și salvează. Odată ce o sarcină JBB-04 este făcută pentru stoc, mesajul devine albastru, *Waits for 3 SKO JBB-04 from* (așteaptă 3 SKO JBB-04 de la) noua sarcină, până când bilele de baie sunt gata. O sarcină JBB-04 făcută pentru o comandă de client sau de partener nu se numără, pentru că acele bile de baie sunt deja promise.

Mesajul dispare când pasul care folosește JBB-04 este terminat.

## Reambalarea stocului sau realizarea doar a unor pași

Uneori un produs se face din stoc deja existent, fără toată rețeta lui: bilele de baie cu pietre prețioase, fără etichetă, ambalate câte 8 (GBBBUL-04), reambalate ca GBBB-04 în cutii de câte 4, au nevoie doar de **Packing**. Nu schimba rețeta pentru asta; ar schimba și toate sarcinile GBBB-04 deschise.

În **Creați comandă de producție**, adaugă GBBB-04 și apasă **Repack from stock / only some steps** sub linie:

- **Steps in this job**: debifează pașii pe care sarcina îi sare, aici **Mixing** și **Making**. Ultimul pas al rețetei rămâne mereu, pentru că el pune produsul în stoc. Pașii lăsați deoparte nu ajung niciodată pe ecranele din hală și nu sunt necesari pentru a termina sarcina.
- **Take the pieces from**: alege GBBBUL-04. Când sarcina este recepționată, pentru fiecare bilă de baie GBBB-04 făcută iese din stoc o bilă de baie GBBBUL-04 (un pachet GBBBUL-04 de 8 face două cutii de 4), împreună cu materialele pașilor pe care îi parcurge sarcina, cum ar fi cutia de la **Packing**. Materialele pașilor săriți rămân în stoc.

Din stoc poate veni și doar o parte a unui set cadou. Dacă stelele XBB-03 sunt deja în stoc, dar fulgii se fac în sarcină, debifează doar **Mixing**, **Making** și **Shrinking** pentru stea, alege SKO-ul stelei la **Take the pieces from** și pune 2 la **Pieces of it for each piece made**, pentru că fiecare set are 2 stele. Pașii fulgului și **Packing** se fac ca de obicei. Steaua are nevoie de propriul SKO și artefact, iar rețeta de un pas cu etichetă pentru fiecare parte. Se alege la crearea sarcinii; nu se poate adăuga mai târziu.

Din stoc pot veni și toate părțile unui set. Ca să ambalezi XBB-02 din bombe aflate deja în stoc, păstrează doar **Packing**, alege XBB-Tree la **Take the pieces from** și scrie 2 în căsuța de alături, apoi apasă **Another part from stock**, alege XBB-Star și scrie 2. La recepția sarcinii ies din stoc 2 XBB-Tree și 2 XBB-Star pentru fiecare set făcut, împreună cu materialele de Packing.

O sarcină de reambalare se face exact pentru SKO-urile cerute, niciodată rotunjite în sus la un lot de amestec. Țintele și plata pentru pașii ei funcționează ca la orice altă sarcină. Rețeta și celelalte sarcini ale produsului nu se schimbă.

## Cererea de materiale la depozit

Ori de câte ori fabrica are nevoie de ceva de la depozit, oricine lucrează în producție cere asta sus în **Factory → Operations → Materials check** (Fabrică → Operațiuni → Verificarea materialelor), sub **Ask the warehouse** (Cere de la depozit). Fiecare rând este:

| Câmp | Ce pui |
| --- | --- |
| SKO | scrie codul sau numele; lista arată câte SKO au depozitul și fabrica |
| Quantity and unit | cum i-ai spune depozitului: *3 Boxes*, *1 Pallet*, *80 Bags*, *2 SKOs* sau *All there is* |
| Drop point | unde în fabrică să fie lăsat (*Storage room*, *Clean room*, *Bath bomb area*...) |
| Urgent | depozitul vede primele rândurile urgente |
| Note | orice trebuie să știe depozitul (*250ml*, *vă rog afară pe paleți*) |

**Add line** (Adaugă rând) cere mai multe lucruri deodată, iar **Send to warehouse** (trimite la depozit) le trimite. **Asked this week** (Cerut săptămâna aceasta) de mai jos arată fiecare cerere cu cine a făcut-o și când, iar pentru fiecare rând dacă este *To bring* (de adus), *Delivered* (livrat; câte SKO, de cine, când) sau *Can't bring* (nu se poate aduce) cu motivul depozitului.

Managerul și supervizorul țin lista punctelor de predare cu butonul **Drop points** (Puncte de predare): adaugă, redenumesc, mută în sus și în jos sau șterg. Un punct de predare șters își păstrează numele pe cererile deja trimise acolo.

## Verificarea de dimineață a materialelor

Depozitul aduce materialele în fabrică în cutii întregi, nu în cantitățile exacte ale zilei. **Factory → Operations → Materials check** (Fabrică → Operațiuni → Verificarea materialelor) listează ce mai are nevoie planul zilei, ca fabrica să verifice ce are și să ceară depozitului restul într-o singură listă clară.

Fiecare rând este un material, însumat pe toate sarcinile zilei, cu sarcinile care îl cer (*JOaroma-0141, JOaroma-0145*). Se numără doar pașii încă nefăcuți: când fabricarea s-a terminat și a rămas doar ambalarea, rândul arată cutiile și etichetele, nu mai sticlele. Mixurile se fac în fabrică și nu apar pe listă. Cantitățile vin din rețete, deci o sarcină a cărei rețetă nu listează materiale nu cere nimic: bara chihlimbarie de deasupra listei numește aceste sarcini, ca golul din rețetă să fie văzut.

| Coloană | Ce înseamnă |
| --- | --- |
| Material | materialul și codul de stoc din depozit |
| For jobs | sarcinile zilei care îl cer |
| Needed | câte consumă pașii rămași de făcut |
| At the factory | câte sunt acum în locația din fabrică și câte au fost deja cerute azi |
| Check | bifează **Have enough** (sunt suficiente) sau scrie aproximativ câte lipsesc |

Când scrii un număr de lipsă, rândul arată ce va aduce depozitul, rotunjit în sus la cutiile lui: dacă lipsesc 1.200 și într-o cutie sunt 500, apare *bring 3 boxes (1.500)* (adu 3 cutii). Un *Warehouse short* (depozitul nu are destul) roșu înseamnă că depozitul nu are atâtea, deci știi imediat.

Apasă **Send to warehouse** (trimite la depozit). Rândurile cu lipsă merg la depozit ca o singură cerere, iar cererea apare sub **Asked this week**, fiecare material marcat *To bring* (de adus), *Delivered* (livrat) sau *Can't bring*. Dacă bifezi totul ca suficient și trimiți, se înregistrează că verificarea s-a făcut. O a doua verificare mai târziu în zi adaugă doar ce lipsește în continuare.

Managerul sau supervizorul face verificarea sau o dă unui operator prin **Checked by** (verificat de), din partea de sus. Acel operator vede apoi pe ecranul de fabrică un memento care deschide verificarea.

## Depozitul aduce materialele

În depozit, cardul **For production** (Pentru producție) de sub **Action needed** (Necesită acțiune) din **Inventory** (Inventar) arată câte rânduri așteaptă fabrica, cu cele urgente pe insigna mică. Deschide **Inventory → For production**: fiecare rând încă de adus, întâi cele urgente și apoi cele mai vechi, cu ce s-a cerut, punctul de predare, cine a cerut și când, nota și raftul de unde se ia. Cel care pregătește alege raftul, scrie SKO aduse și apasă **Delivered**. Când depozitul nu poate aduce, **Can't bring** întreabă motivul (*out of stock*, *ordered from supplier*) și anunță fabrica. **Done** (Gata) listează ce s-a adus sau refuzat, cu cât a durat.

Dacă Aiku arată pe raft mai puține SKO decât s-au adus, livrarea trece oricum: ce avea Aiku se mută în fabrică, iar restul este marcat *not in Aiku, count it* (nu e în Aiku, numără-l), astfel încât SKO să fie numărat.

Stocul livrat trece de pe raft în locația din fabrică. Rămâne stoc: este numărat și văzut ca înainte, iar o comandă de client îl mai poate culege de acolo când rafturile depozitului sunt goale, rafturile având mereu prioritate. Materialele nefolosite pot fi mutate înapoi pe un raft din pagina locației din fabrică, ca orice altă mutare între locații.

Când o sarcină terminată este recepționată în stoc, materialele ei se consumă mai întâi din locația din fabrică, după cantitățile din rețetă, și abia apoi din alte locații. Numără din când în când locația din fabrică, ca să corectezi spargerile și pierderile.

<aside class="wayfinder"><strong>Unde apeși în aiku</strong>
<ul>
<li><b>Planifici o sarcină pe o zi:</b> <b>Factory</b> → <b>To produce</b> → lasă cartela pe <b>Assigned</b> → alege ziua → <b>Plan for this day</b>.</li>
<li><b>Dai un pas unui operator:</b> <b>Factory</b> → <b>Operations</b> → <b>Day plan</b> → lista de lângă pas.</li>
<li><b>Schimbi ordinea zilei:</b> scrie un număr în <b>Order</b>.</li>
<li><b>Sarcina nefinalizată de ieri:</b> <b>Confirm for</b> ziua, sau <b>Take off the plan</b>.</li>
<li><b>De pe tablă în plan:</b> linkul <b>Day plan</b> de deasupra tablei.</li>
<li><b>Ceri ceva de la depozit:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Ask the warehouse</b> → <b>Send to warehouse</b>.</li>
<li><b>Schimbi punctele de predare:</b> <b>Materials check</b> → <b>Drop points</b>.</li>
<li><b>Verifici materialele zilei:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Have enough</b> sau un număr de lipsă → <b>Send to warehouse</b>.</li>
<li><b>Dai verificarea unui operator:</b> <b>Materials check</b> → <b>Checked by</b>.</li>
<li><b>Aduci materialele (depozit):</b> <b>Inventory</b> → <b>For production</b> → <b>Delivered</b>, sau <b>Can't bring</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permisiuni de care ai nevoie</strong>
<ul>
<li>Pozițiile se setează pe fișa angajatului sub Human Resources și aduc cu ele drepturile.</li>
<li>Planificarea unei zile, darea pașilor, schimbarea ordinii: poziția <b>Floor supervisor</b> pentru fabrică.</li>
<li>Propunerea, modificarea și aprobarea unui plan și setarea tabletelor: <b>Production manager</b>; un <b>Floor supervisor</b> îl poate vedea.</li>
<li>Vizualizarea Day plan fără a o modifica: <b>Foreman</b>.</li>
<li>Lucrul la un pas dat ție: <b>Operative</b>, pe ecranul de fabrică.</li>
<li>Cererea de materiale la depozit: oricine vede Operations din fabrică.</li>
<li>Verificarea materialelor și punctele de predare: <b>Floor supervisor</b>; verificarea și operatorul căruia i-a fost dată.</li>
<li>Aducerea materialelor în fabrică: o poziție de depozit care lucrează în depozit.</li>
</ul>
</aside>
