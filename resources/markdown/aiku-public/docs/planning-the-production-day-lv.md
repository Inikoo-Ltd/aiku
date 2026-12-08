---
title: Ražošanas dienas plānošana
summary: Ražošanas vadītājam un maiņas vadītājam - darbu ievietošana dienas plānā, nenorādot nevienu cilvēku, katra soļa nodošana strādniekam un kas notiek ar darbu, kas savā dienā nav pabeigts.
date: 2026-10-15
source_date: 2026-12-02
tags: production, planning, floor
category: production
series: Ordering from partners
order: 13
---

<aside class="tldr">
Divi cilvēki, divi uzdevumi. <b>Ražošanas vadītājs</b> izlemj, ko izgatavo konkrētā dienā: dēlī <b>To produce</b> (Ražojamie darbi) viņa izvēlas kartītes un nospiež <b>Plan for this day</b> (Ieplānot šai dienai), nenorādot nevienu cilvēku. <b>Maiņas vadītājs</b> atver <b>Operations → Day plan</b> (Darbības → Dienas plāns) un katru ieplānotā darba soli nodod kādam strādniekam. Katrs strādnieks pēc tam savus soļus redz ražotnes ekrānā. Viss, kas savā dienā nav pabeigts, paliek plānā oranžā krāsā, līdz kāds to apstiprina jaunai dienai.
</aside>

## Vadītājs plāno dienu

Sadaļā **Factory → To produce** (Ražotne → Ražojamie darbi) dēlis darbojas kā iepriekš: kartītes iet no **Backlog** (Rindā) uz **Preparing** (Sagatavošanā), kur norāda daudzumu, un no **Preparing** uz **Assigned** (Piešķirts), kur tiek izveidots darba uzdevums.

Kad kartīti nomet uz **Assigned**, nelielais logs ar jautājumu *Who makes it?* (Kas to izgatavo?) tagad sākas ar datumu un pogu:

1. Izvēlies dienu. Logs atveras ar šodienu.
2. Nospied **Plan for this day**.

Tiek izveidots darba uzdevums šai dienai, un uz tā nav norādīts neviens cilvēks. Katra kartīte kļūst par savu darba uzdevumu, tāpēc katru var sakārtot un pārvietot atsevišķi. Ja vairākas kartītes atlasa un nomet kopā, tās tiek ieplānotas kopā, katra ar savu darba uzdevumu.

Vārda izvēle no saraksta zemāk darbojas tāpat kā vienmēr: viss darbs nonāk pie šī cilvēka, un tas nav nevienas dienas plānā.

Arī darbu, kam jau ir norādīts cilvēks, var ielikt plānā: nospied zīmuli blakus vārdam uz tā kartītes un tad **Plan for this day**. Vārds no darba tiek noņemts, un tā soļus izdala maiņas vadītājs.

## Maiņas vadītājs izdala soļus

**Factory → Operations → Day plan** uzskaita dienai ieplānotos darbus, katram produktam darbā viena rinda.

| Kolonna | Nozīme |
| --- | --- |
| Order | darba vieta dienā - ieraksti skaitli, lai to pārvietotu |
| Job | darba uzdevums un tā stāvoklis |
| Product | kas tiek izgatavots |
| Qty | cik daudz |
| Steps and operators | katrs receptes solis: līdz šim izgatavots / prasīts, un kam tas nodots |
| Planned | diena, kurai tas ieplānots |

Katram solim ir savs vārdu saraksts. Izvēlies vienu, un šis solis parādās šī cilvēka ražotnes ekrānā un nevienam citam. Solis ar oranžu apmali vēl nav nevienam nodots; josla augšā tos saskaita, *3 steps without an operator* (3 soļi bez strādnieka), lai nekas netiktu aizmirsts.

Zem soļa, kas vēl nav pabeigts, **Fastest** (ātrākie) rāda līdz trim amatniekiem, kuri šo soli veic visātrāk, viņu parasto tempu stundā, aptuveno stundu skaitu, kas viņiem būtu vajadzīgs atlikušajam darbam, un no cik sesijām šis skaitlis iegūts. Nospiediet vārdu, lai uzticētu viņam soli. Tas ir tikai palīgs: nekas netiek piešķirts, kamēr nenospiežat, un tie paši vārdi redzami arī darba uzdevuma lapā. Temps iegūts no pēdējām 180 dienām tajā pašā solī tajā pašā produktu saimē un tikai amatniekiem ar vismaz 3 sesijām. Netiek skaitītas sesijas no laika, kad soļa mērķis ļoti atšķīrās no pašreizējā (bija vairāk nekā pusotru reizi lielāks vai mazāks), jo toreiz soli, iespējams, skaitīja citādi, un saimes produktus salīdzina tikai tad, ja tiem ir vienāds mērķis. Ja solim ir mērķis, netiek skaitītas arī sesijas, kas ierakstītas bez mērķa. Netiek skaitītas sesijas, kas īsākas par 15 minūtēm, izstrādes darbs, apvienotas partijas un darbi, kas pēc maiņas palikuši atvērti un ko neviens nav izlabojis. *Not clocked in today* nozīmē, ka amatnieks šodien vēl nav reģistrējis ierašanos; atvaļinājumus Aiku šeit nepārbauda. Ja nevienam nav pietiekami daudz sesiju, nekas netiek rādīts. Šos datus redz tikai ražošanas vadītājs un ceha uzraugi.

**Fastest for the whole job** (ātrākie visam darbam) rāda līdzīgu sarakstu visur, kur visu darbu uztic vienam amatniekam: logā ar jautājumu, kurš to izgatavos, sadaļās **To produce** un **To restock**, mainot darba amatnieku uz tāfeles, logā **Create job order** un pie **For** darba uzdevuma lapā. Tas saskaita stundas visiem soļiem, ko amatnieks veiktu, tāpēc neskaita soļus, kas paredzēti tikai noteiktiem amatniekiem vai jau kādam uzticēti, un rāda tikai amatniekus ar pietiekami daudz sesijām katrā no šiem soļiem. Ja tāda nav, nekas netiek rādīts: uzticiet soļus pa vienam.

Lai mainītu, kas veic soli dienas laikā, izvēlies citu vārdu. Lai soli atņemtu cilvēkam, nospied mazo krustiņu sarakstā. Ja cilvēks jau bija sācis, viņa padarītais darbs paliek reģistrēts zem viņa vārda: saraksts nosaka tikai to, kam solis būs redzams turpmāk.

Datums augšā pārslēdz uz citu dienu. Rītdienas plānu var izdalīt jau šodien.

## Aiku piedāvātais plāns

Lapā **Day plan** (Dienas plāns) poga **Plan the day** (Plānot dienu) atver lapu, kur Aiku piedāvā, kurš veiks katru soli. Tas ir tikai melnraksts: amatniekiem nekas nemainās, kamēr ražošanas vadītājs nenospiež **Approve** (Apstiprināt). Maiņas vadītāji plānu var skatīt, bet ne mainīt.

Nospiediet **Propose a plan** (Piedāvāt plānu). Aiku aizpilda katra amatnieka dienu pēc viņa maiņas stundām, bet ne vairāk kā **Hours to fill per artisan** (Stundas vienam amatniekam). Netiek iekļautas brīvdienas, apstiprināti atvaļinājumi un cilvēki, kurus atzīmējat kā prombūtnē esošus. Vispirms ir darbs, kas kavējas vai vajadzīgs līdz šai dienai, tad jau ieplānotais un pēc tam pārējais pēc vajadzīgā datuma, prioritātes un vecuma. Solis nonāk plānā tikai tad, ja soļi, kurus tas gaida, ir pabeigti vai ir pirms tā. Netiek iekļauti apturēti darbi, izmēģinājumi un darbi, kas ieplānoti vēlākai dienai. Apvienota partija vai kopīgs maisījums tiek skaitīts vienreiz.

Laiku aprēķina pēc amatnieka paša ātruma. Ja tā nav, izmanto soļa mērķi vai, ja nav arī tā, komandas parasto ātrumu, un solis tiek atzīmēts ar *Learning* (Mācās). Soļi bez taimera paliek savam amatniekam vai ir pieejami tiem, kas tos drīkst veikt, un nepievieno stundas. Garam darbam redzama daļa, kas ietilpst dienā.

Izstrādes produktam nav mērķa, tāpēc Aiku plāno tā soļus tikai tad, kad tie ir sākti. Tie paliek amatniekam, kuram tie ir vai kurš pie tiem strādāja pēdējais, un atlikušo laiku aprēķina pēc *Pace so far on this product step* (Līdzšinējais temps šajā produkta solī): cik šajā produkta solī izgatavots pēdējās 180 dienās, šajā vai citos darbos, dalīts ar nostrādātajām stundām. Kamēr tajā nav slēgta neviena sesija, aplēses nav. Solis, kas ir garāks par amatnieka dienu, rāda *Too long for one day, it could be shared* (Par garu vienai dienai, var sadalīt) un līdz trim amatniekiem ar brīvu laiku, kā arī cik katrs varētu paveikt. Nospiediet **Share** (Sadalīt), lai sadalītu darbu starp viņiem: savu daļu viņi veic visos atlikušajos soļos, tā uzreiz parādās planšetēs, abas daļas tiek fiksētas, un plāns tiek piedāvāts no jauna. Tas ir pieejams tikai plāna melnrakstā, solim, kas vēl nav sākts, darbam, kas nav sadalīts, pārnests vai pieņemts, un kurā neviens agrāks solis nav pusē. Ja ražošana ir pabeigta, jaunā daļa sākas ar iepakošanu: jau izgatavotie gabali tiek ieskaitīti tai.

Sānos redzams, kas nav iekļauts un kāpēc: trūkst materiālu, laika aplēses, amatnieka vai brīva laika, solis ir izstrādē vai gaida agrāku soli. Lai to tomēr pievienotu, izvēlieties vārdu laukā **Give to…** (Iedot…). *Materials not checked* nozīmē, ka receptē nav norādīti materiāli. Aiku brīdina par kavēšanos tikai tad, ja darbam ir vajadzīgais datums.

Velciet soli aiz roktura pie cita amatnieka vai uz citu vietu, ar zīmuli iestatiet stundas vai noņemiet to ar krustiņu. Pārvietots solis tiek bloķēts, un **Propose again** (Piedāvāt vēlreiz) to atstāj tur, kur ielikāt. Lai to atbloķētu, nospiediet slēdzeni.

No 5 darba sesijām jaunākās vairāk ietekmē amatnieka ātrumu gan šeit, gan **Fastest** sarakstos: ik pēc 30 dienām sesijas ietekme samazinās uz pusi. Ja ir 3 vai 4 sesijas, visas ietekmē vienādi. No 5 sesijām redzams arī parastais diapazons, piemēram, *usually 60–75* (parasti 60–75): tajā ietilpst apmēram puse darba, un šaurs diapazons nozīmē vienmērīgu tempu. Diapazons ir tikai informācijai. Aiku to neizmanto izvēlei.

Lai Aiku neizvēlētos amatnieku kādam izstrādājumam, pie viņa soļa nospiediet pārsvītroto apli un pēc tam **Don't suggest** (Neieteikt). Tas attiecas uz Fastest sarakstiem un jauniem plāniem. Melnraksts uzreiz tiek piedāvāts vēlreiz, bet apstiprināts plāns nemainās. Jau sākts darbs paliek viņam, un jūs joprojām varat pats viņam iedot darbu, bet būs brīdinājums. Tas nav aizliegums: solis, kas pieejams norādītajiem amatniekiem, joprojām ir redzams viņa planšetē. Tas arī nemaina to, kam Aiku iedod jaunu darbu, ja nevienu neizvēlaties. Pašam izstrādājumam noteikto amatnieku nevar izslēgt. **Products not suggested for an artisan** (Amatniekam neieteiktie izstrādājumi) augšā parāda, kurš izslēgts, kas to izdarīja un kad. **Suggest again** (Ieteikt vēlreiz) to atceļ. To var darīt tikai ražošanas vadītājs.

Ja jūsu kontam ir atļauts redzēt amatnieku izpeļņu (ražošanas vadītājiem ar piekļuvi grāmatvedībai un grāmatvedībai), pie katra amatnieka redzams arī aprēķins, rūpnīcās, kas maksā pēc ātruma joslām. Maiņas vadītāji to neredz. **Speed bonus** (Piemaksa par ātrumu) ir summa, ko plānotajām stundām pievienotu joslas, kuras sasniedz viņa parastais ātrums; diapazons ir no viņa parastā mazākā un lielākā ātruma. **Day** (Diena) šo piemaksu un Guru piemaksu, ja tāda ir, pieskaita maiņas apmaksātajām stundām pēc pamatlikmes. Tas ir orientējoši, nevis alga: ātrums tuvu robežai var mainīt joslu, un izšķir faktiskās stundas. Solis bez paša ātruma, taimera vai mērķa, ar ar roku ievadītām stundām, izstrādē vai kopīgs ar citiem darbiem tiek skaitīts kā *not estimated* (nav aprēķināts). Ja ir mazāk nekā 5 sesijas, diapazona nav. Amatniekiem ar stundas likmi nav piemaksas par ātrumu. Virsstundas, apmaksāts atvaļinājums un algu labojumi nav iekļauti. Ja daži soļi nav aprēķināti, pie dienas redzams *part estimated* (daļēji aprēķināts) un tas, uz cik no plānotajām stundām attiecas piemaksa, tāpēc nesalīdziniet to ar cita amatnieka dienu. Izpeļņa tiek paslēpta, kad sākas dienas pirmā maiņa. Nekas netiek saglabāts, un algās nekas nemainās.

Apstiprinot Aiku vēlreiz pārbauda katru soli un parāda, kāpēc kādu nevarēja piemērot. Darbs, ko kāds pašlaik dara, paliek viņam. Apstiprinot vēlākas dienas plānu, soļi tiek izdalīti uzreiz. Pēc tam katra izmaiņa uzreiz nonāk planšetēs un tiek saglabāta vēsturē. Noņemts solis vairs nav nevienam, ja vien visam darbam nav amatnieka: tad tas paliek viņam. **Look for new work** (Meklēt jaunu darbu) pievieno vēlāk izveidotus soļus: soļi bez taimera nonāk plānā, bet pārējie sānos gaida, kamēr tos izdalīsiet.

**Tablets only show work from approved plans** (Planšetēs redzams tikai darbs no apstiprinātiem plāniem) ir izslēgts, kamēr to neieslēdz ražošanas vadītājs. Kad tas ir ieslēgts, amatnieki redz un var sākt tikai soļus no apstiprinātiem plāniem, kā arī jau sāktus soļus un izmēģinājumus. **Jauni klientu pasūtījumi, kas jāpilda, neparādās, kamēr nenospiežat Look for new work.** Ražošanas vadītāji un maiņas vadītāji joprojām redz visu.

## Vai diena noritēja pēc plāna?

Apstiprinot plānu, Aiku saglabā kopiju, kas vairs nemainās. No plāna dienas **Planned vs actual** (Plānotais un faktiskais) lapā **Plan the day** to salīdzina ar tajā dienā reģistrēto darbu; šodienai ir norāde *So far today* (līdz šim). To redz ražošanas vadītāji un maiņas vadītāji. Redzamas stundas un daudzumi, bet nekad alga. Plāniem, kas apstiprināti pirms šīs funkcijas pievienošanas, nav kopijas, ar ko salīdzināt.

Atveriet amatnieku, lai redzētu katru darbu: pabeigts, pabeigts kopā ar citiem, pabeigts pirms šīs dienas, daļēji pabeigts, nav sākts vai nav izdalīts. Solim, kas tajā dienā bija daļēji pabeigts vai nesākts, ir norāde *now finished* (tagad pabeigts), ja tas pēc tam pabeigts vai aizvērts ar mazāku daudzumu. Ja pēc apstiprināšanas tas pārvietots, noņemts vai dzēsts, tas ir norādīts. Redzams arī pārējais viņa darbs: pievienots vēlāk, nav plānā, paveikts pirms apstiprināšanas vai nav pie darba uzdevuma, piemēram, uzkopšana. Amatnieka rindas kopā dod viņa kopsummu, neskaitot noapaļošanu. Darbs pie vairākiem uzdevumiem reizē tiek sadalīts starp tiem, tāpēc tā laiks nekad netiek skaitīts divreiz. Vairākiem amatniekiem pieejamais darbs ir kopā beigās, un tas ir arī tā cilvēka sarakstā, kurš to paveica.

**Planned for what was made** (Plānots paveiktajam) ir laiks, kas plānots patiešām saražotajam daudzumam: puse darba pusē laika atbilst plānam. Augšā plānotie laiki ir sagrupēti pēc avota (paša ātrums, mērķis, komanda vai ievadīts ar roku), lai redzētu, kuri ir reāli. Darbam bez taimera nav stundu. Darbam, kas pēc maiņas palicis ieslēgts, ir daudzums, bet nav stundu, kamēr kāds nepārbauda tā laikus sadaļā **Performance**. Šeit redzami arī vēlāki labojumi. Aiku ātrumus mācās no šīm pašām sesijām, tāpēc nekas nav jāsūta.

## Dienas gaitas uzraudzība

Tā pati lapa rāda, kā diena virzās, un atjaunojas pati:

- josla augšā: cik darbu, *12 of 18 steps done* (12 no 18 soļiem pabeigti), soļi bez strādnieka, darbi, kas savā dienā nav pabeigti;
- blakus katram solim: pelēks aplis (nav sākts), oranžs griežas aplis (sākts) vai zaļa ķeksīte (pabeigts) ar līdz šim izgatavoto skaitu;
- *working now* (strādā tagad) un vārds, kad kāds solis ir atvērts ražotnes ekrānā.

Cilvēki, kas lapu redz, bet nevada ražotni, redz vārdus, nevis sarakstus.

## Kad maiņas vadītāja nav

Ražošanas vadītājs atver to pašu lapu un soļus izdala pats. Plānošanai un soļu izdalīšanai vajadzīgs viens un tas pats amats.

## Kas netika pabeigts

Ieplānots darbs, kuram pēc savas dienas vēl ir atvērti soļi, netiek aizmirsts. No nākamās dienas tas parādās sadaļā Day plan ar savu veco datumu oranžā krāsā, un josla to saskaita kā *not finished on its day* (savā dienā nepabeigts). Katram no tiem izvēlies:

- **Confirm for** (Apstiprināt) dienu, kuru skati - darbs pāriet uz šīs dienas plānu, secības beigās;
- **Take off the plan** (Noņemt no plāna) - darbs paliek kā darba uzdevums, bet nav nevienas dienas plānā.

Kamēr nav nospiesta viena no abām, darbs katru dienu paliek tavā redzeslokā. Tā soļi paliek arī to strādnieku ražotnes ekrānos, kuriem tie nodoti, tāpēc tas, kurš vakar pārtrauca maisījumu, to var turpināt šorīt.

Kad strādnieks aizver darbu pie mazāka daudzuma un atlikumu pārceļ uz jaunu darbu (skaties [Darbs ar ražotnes ekrānu](/docs/working-the-floor-screen-lv)), jaunais darbs saglabā ieplānoto dienu, vietu secībā un katra soļa strādnieku.

## Kad produktu izgatavo no cita produkta

Daži produkti tiek izgatavoti no cita ražotnes produkta: Puckator liela vannas bumba (PuckJBB-04) ir JBB-04 vannas bumba no krājuma, kas ievilkta plēvē un apzīmēta ar etiķeti. Ja tai krājumā nepietiek JBB-04, kartīte dēlī **To produce** (Ražojamie darbi) un tās darbs sadaļā **Day plan** (Dienas plāns) to norāda oranžā krāsā, piemēram, *Needs 3 SKO JBB-04, not in stock: make JBB-04 first* (Vajag 3 SKO JBB-04, krājumā nav: vispirms izgatavo JBB-04). Plānā jau esošie darbi krājumu ņem pirmie, pēc tiem - pieprasījumu kartītes, vecākās pirmās.

Nospied **Create JBB-04 job** (Izveidot JBB-04 darbu) blakus ziņojumam: atveras logs **Create job order** (Izveidot darba uzdevumu), kurā JBB-04 un trūkstošie SKO jau ir ievadīti, ar piezīmi, kuram produktam tas paredzēts. Pārbaudi, izvēlies strādnieku un saglabā. Kad JBB-04 darbs krājumam ir izveidots, ziņojums kļūst zils, *Waits for 3 SKO JBB-04 from* (Gaida 3 SKO JBB-04 no) jaunā darba, līdz vannas bumbas ir izgatavotas. JBB-04 darbs, kas izgatavots klienta vai partnera pasūtījumam, neskaitās, jo šīs vannas bumbas jau ir apsolītas.

Ziņojums pazūd, kad solis, kas izmanto JBB-04, ir pabeigts.

## Pārpakošana no krājuma vai tikai daži soļi

Dažreiz produktu izgatavo no krājumā jau esošām precēm, neizpildot visu recepti: vannas bumbas ar dārgakmeņu rokassprādzēm bez etiķetes, iepakotas pa 8 (GBBBUL-04), pārpakotas kā GBBB-04 kastītēs pa 4, prasa tikai **Packing**. Receptei šim nolūkam nepieskaries; tā mainītos arī visi atvērtie GBBB-04 darbi.

Logā **Izveidot darba pasūtījumu** pievieno GBBB-04 un zem rindas nospied **Repack from stock / only some steps**:

- **Steps in this job**: noņem ķeksīti soļiem, kurus darbs izlaiž, šeit tie ir **Mixing** un **Making**. Receptes pēdējais solis vienmēr paliek, jo tieši tas ieliek produktu krājumā. Izlaistie soļi nekad nenonāk ražotnes ekrānos, un darba pabeigšanai tie nav vajadzīgi.
- **Take the pieces from**: izvēlies GBBBUL-04. Kad darbs ir saņemts, par katru izgatavoto GBBB-04 vannas bumbu no krājuma aiziet viena GBBBUL-04 vannas bumba (viena GBBBUL-04 pakā pa 8 dod divas kastītes pa 4), kā arī to soļu materiāli, kurus darbs izpilda, piemēram, Packing kastīte. Izlaisto soļu materiāli paliek krājumā.

No krājuma var ņemt arī tikai vienu dāvanu komplekta daļu. Ja XBB-03 zvaigznes jau ir krājumā, bet sniegpārslas izgatavo darbā, noņem ķeksīti tikai zvaigznes **Mixing**, **Making** un **Shrinking**, laukā **Take the pieces from** izvēlies zvaigznes SKO un laukā **Pieces of it for each piece made** ieraksti 2, jo katrā komplektā ir 2 zvaigznes. Sniegpārslas soļi un **Packing** notiek kā parasti. Zvaigznei vajag savu SKO un artefaktu, un receptē katrai daļai jābūt solim ar savu etiķeti. Norādi to, veidojot darbu; vēlāk darbam to pievienot nevar.

No krājuma var ņemt arī visas komplekta daļas. Lai iepakotu XBB-02 no bumbām, kas jau ir krājumā, atstāj tikai **Packing**, laukā **Take the pieces from** izvēlies XBB-Tree un blakus lodziņā ieraksti 2, tad noklikšķini **Another part from stock**, izvēlies XBB-Star un ieraksti 2. Kad darbu saņem, par katru izgatavoto komplektu no krājuma tiek noņemti 2 XBB-Tree un 2 XBB-Star kopā ar Packing materiāliem.

Pārpakošanas darbs tiek izveidots tieši tik SKO, cik pieprasīji, nekad netiek noapaļots līdz maisījuma partijai. Tā soļu normas un atalgojums darbojas kā jebkuram citam darbam. Receptes un produkta pārējie darbi nemainās.

## Materiālu pieprasīšana noliktavai

Kad ražotnei kaut kas vajadzīgs no noliktavas, ikviens, kas strādā ražošanā, to pieprasa **Factory → Operations → Materials check** (Ražotne → Darbības → Materiālu pārbaude) augšdaļā, sadaļā **Ask the warehouse** (Pieprasīt noliktavai). Katra rinda ir:

| Lauks | Ko ievadīt |
| --- | --- |
| SKO | ieraksti kodu vai nosaukumu; saraksts rāda, cik SKO ir noliktavā un ražotnē |
| Quantity and unit | kā to teiktu noliktavai: *3 Boxes*, *1 Pallet*, *80 Bags*, *2 SKOs* vai *All there is* |
| Drop point | kur ražotnē to atstāt (*Storage room*, *Clean room*, *Bath bomb area*...) |
| Urgent | noliktava steidzamās rindas redz pirmās |
| Note | viss, kas noliktavai jāzina (*250ml*, *lūdzu, ārā uz paletēm*) |

**Add line** (Pievienot rindu) pieprasa vairākas lietas uzreiz, un **Send to warehouse** (Nosūtīt noliktavai) tās nosūta. **Asked this week** (Pieprasīts šonedēļ) zemāk rāda katru pieprasījumu ar to, kas to pieprasīja un kad, un katrai rindai, vai tā ir *To bring* (Jāatved), *Delivered* (Piegādāts; cik SKO, kas, kad) vai *Can't bring* (Nevar atvest) ar noliktavas norādīto iemeslu.

Piegādes vietu sarakstu ar pogu **Drop points** (Piegādes vietas) uztur vadītājs un uzraugs: pievienot, pārdēvēt, pārvietot uz augšu un uz leju vai dzēst. Izdzēsta piegādes vieta saglabā savu nosaukumu jau nosūtītajos pieprasījumos.

## Rīta materiālu pārbaude

Noliktava materiālus uz ražotni atved veselās kastēs, nevis precīzos dienas daudzumos. **Factory → Operations → Materials check** (Ražotne → Darbības → Materiālu pārbaude) uzskaita to, kas dienas plānam vēl vajadzīgs, lai ražotne pārbauda, kas ir uz vietas, un pārējo noliktavai pasūta vienā skaidrā sarakstā.

Katra rinda ir viens materiāls, saskaitīts pa visiem dienas darbiem, ar darbiem, kam tas vajadzīgs (*JOaroma-0141, JOaroma-0145*). Tiek skaitīti tikai vēl neizpildītie soļi: kad izgatavošana ir pabeigta un atlicis tikai iepakošana, rindā redzamas kastes un etiķetes, bet vairs ne pudeles. Maisījumi tiek gatavoti ražotnē, un sarakstā tos nav. Daudzumi nāk no receptēm, tāpēc darbam, kura receptē nav norādīts neviens materiāls, nekas nav vajadzīgs: oranžā josla virs saraksta nosauc šos darbus, lai receptes trūkums būtu redzams.

| Kolonna | Nozīme |
| --- | --- |
| Material | materiāls un noliktavas krājuma kods |
| For jobs | dienas darbi, kuriem tas vajadzīgs |
| Needed | cik daudz patērē vēl veicamie soļi |
| At the factory | cik šobrīd ir ražotnes atrašanās vietā un cik šodien jau pasūtīts |
| Check | atzīmē **Have enough** (Pietiek) vai ieraksti aptuveni, cik trūkst |

Kad ierakstīts trūkstošais skaits, rindā redzams, ko noliktava atvedīs, noapaļojot uz augšu līdz tās kastēm: trūkst 1 200, kastē 500 - *bring 3 boxes (1,500)* (atvest 3 kastes (1 500)). Sarkans *Warehouse short* (Noliktavā nepietiek) nozīmē, ka noliktavā tik daudz nav, un to uzzini uzreiz.

Nospied **Send to warehouse** (Nosūtīt noliktavai). Trūkstošās rindas aiziet noliktavai kā viens pieprasījums, un pieprasījums parādās zem **Asked this week**, katrs materiāls ar atzīmi *To bring* (Jāatved), *Delivered* (Piegādāts) vai *Can't bring*. Ja visu atzīmē kā pietiekošu un nosūta, tiek reģistrēts, ka pārbaude ir veikta. Otra pārbaude vēlāk dienā pievieno tikai to, kas vēl trūkst.

Pārbaudi veic vadītājs vai maiņas vadītājs, vai arī nodod to strādniekam ar **Checked by** (Pārbaudīja) augšā. Šis strādnieks tad ražotnes ekrānā redz atgādinājumu, kas atver pārbaudi.

## Noliktava atved materiālus

Noliktavā karte **For production** (Ražošanai) zem **Action needed** (Nepieciešama rīcība) sadaļā **Inventory** (Krājumi) rāda, cik rindu gaida ražotne, steidzamās uz mazā nozīmītes. Tā atver **Inventory → For production**: katra rinda, ko vēl jāatved, vispirms steidzamās, tad vecākās, ar to, kas pieprasīts, piegādes vietu, kas pieprasīja un kad, piezīmi un plauktu, no kura ņemt. Komplektētājs izvēlas plauktu, ieraksta atvesto SKO skaitu un nospiež **Delivered**. Ja noliktava to nevar atvest, **Can't bring** jautā iemeslu (*out of stock*, *ordered from supplier*) un paziņo ražotnei. **Done** (Pabeigts) uzskaita, kas atvests vai atteikts, un cik ilgi tas aizņēma.

Ja Aiku plauktā rāda mazāk SKO, nekā atvests, piegāde tāpat notiek: tas, kas bija Aiku, pārceļas uz ražotni, bet pārējais tiek atzīmēts kā *not in Aiku, count it* (nav Aiku, saskaiti), lai SKO tiktu saskaitīts.

Piegādātais krājums no plaukta pāriet uz ražotnes atrašanās vietu. Tas paliek krājums: to skaita un redz kā agrāk, un klienta pasūtījums to tur joprojām var komplektēt, ja noliktavas plaukti ir tukši, vienmēr vispirms ņemot no plauktiem. Neizmantotos materiālus var pārvietot atpakaļ uz plauktu no ražotnes atrašanās vietas lapas, tāpat kā jebkuru citu pārvietošanu starp atrašanās vietām.

Kad pabeigts darbs tiek pieņemts krājumā, tā materiāli vispirms tiek norakstīti no ražotnes atrašanās vietas pēc receptes daudzumiem un tikai tad no citām vietām. Ražotnes atrašanās vietu laiku pa laikam saskaiti, lai izlabotu bojājumus un zudumus.

<aside class="wayfinder"><strong>Kur klikšķināt aiku sistēmā</strong>
<ul>
<li><b>Ieplānot darbu dienai:</b> <b>Factory</b> → <b>To produce</b> → nomet kartīti uz <b>Assigned</b> → izvēlies dienu → <b>Plan for this day</b>.</li>
<li><b>Nodot soli strādniekam:</b> <b>Factory</b> → <b>Operations</b> → <b>Day plan</b> → saraksts blakus solim.</li>
<li><b>Mainīt dienas secību:</b> ieraksti skaitli laukā <b>Order</b>.</li>
<li><b>Vakardienas nepabeigtais darbs:</b> <b>Confirm for</b> dienu vai <b>Take off the plan</b>.</li>
<li><b>No dēļa uz plānu:</b> saite <b>Day plan</b> virs dēļa.</li>
<li><b>Pieprasīt kaut ko noliktavai:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Ask the warehouse</b> → <b>Send to warehouse</b>.</li>
<li><b>Mainīt piegādes vietas:</b> <b>Materials check</b> → <b>Drop points</b>.</li>
<li><b>Pārbaudīt dienas materiālus:</b> <b>Factory</b> → <b>Operations</b> → <b>Materials check</b> → <b>Have enough</b> vai trūkstošais skaits → <b>Send to warehouse</b>.</li>
<li><b>Nodot pārbaudi strādniekam:</b> <b>Materials check</b> → <b>Checked by</b>.</li>
<li><b>Atvest materiālus (noliktava):</b> <b>Inventory</b> → <b>For production</b> → <b>Delivered</b> vai <b>Can't bring</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Nepieciešamās tiesības</strong>
<ul>
<li>Amati tiek piešķirti darbinieka kartītē sadaļā Human Resources un ar sevi nes tiesības.</li>
<li>Dienas plānošana, soļu izdalīšana, secības maiņa: <b>Floor supervisor</b> šai ražotnei.</li>
<li>Plāna piedāvāšana, mainīšana un apstiprināšana, kā arī planšetu iestatījums: <b>Production manager</b>; <b>Floor supervisor</b> to var apskatīt.</li>
<li>Dienas plāna skatīšana bez izmaiņām: <b>Foreman</b>.</li>
<li>Savam vārdam nodota soļa izpilde: <b>Operative</b>, ražotnes ekrānā.</li>
<li>Materiālu pieprasīšana noliktavai: ikviens, kas redz ražotnes Operations.</li>
<li>Materiālu pārbaude un piegādes vietas: <b>Floor supervisor</b>; pārbaudi arī strādnieks, kuram tā nodota.</li>
<li>Materiālu atvešana uz ražotni: noliktavas amats, kas strādā noliktavā.</li>
</ul>
</aside>
