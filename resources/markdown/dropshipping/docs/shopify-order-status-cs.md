---
title: vaše objednávky ze Shopify a jejich stav
summary: Jak se objednávky z vašeho obchodu na Shopify dostávají k nám, jak se platí, co znamená každý stav, proč může objednávka čekat ve stavu Podáno nebo vůbec nedorazit a co posíláme zpět na Shopify.
date: 2026-10-21
source_date: 2026-10-21
tags: shopify, objednávky, stav, platba, podáno, nezaplaceno, požadavek na vychystání
category: orders
series: shopify
order: 4
shops: awd, dssk, dse
---

<aside class="tldr">
Když zákazník koupí propojený produkt ve vašem obchodě na Shopify, Shopify nám pošle požadavek na vychystání a objednávka se objeví v <b>Objednávky</b> vašeho kanálu. Zaplatíme ji z vašeho zůstatku a poté z vaší uložené karty. Zaplacená objednávka jde do našeho skladu sama. Objednávka, kterou jsme nemohli zaplatit, zůstává <b>Podáno</b> a <b>Nezaplaceno</b>, dokud ji nezaplatíte. Když ji odešleme, označíme ji na Shopify jako vychystanou se sledovacím číslem.
</aside>

## Jak se objednávka dostane k nám

1. Zákazník koupí na Shopify jeden z vašich propojených produktů.
2. Shopify pošle požadavek na vychystání těchto položek na lokaci <b>aiku-</b>.
3. Požadavek přijmeme a objednávku vytvoříme ve vašem kanálu. Najdete ji pod svým kanálem v <b>Objednávky</b>.

K nám se mohou dostat jen produkty, které jsou propojeny v <b>Moje produkty</b>. Pokud objednávka obsahuje některé naše produkty a některé vaše vlastní, naše produkty přijmeme a zbytek odešlete sami.

## Jak se objednávka platí

Každou novou objednávku se pokusíme zaplatit hned:

1. Nejprve z vašeho zůstatku.
2. Pokud zůstatek nestačí, z karet uložených v <b>Uložené karty</b>, podle vašeho pořadí priority.

Pokud platba projde, objednávka jde do našeho skladu sama. Pokud ne, objednávka čeká a pošleme vám e-mail, že je pozastavena. Nejčastěji se to stává proto, že není uložena žádná karta. Aby se to neopakovalo, uložte kartu: viz [Platební karty a možnosti platby](/docs/payment-cards-and-options).

## Zaplacení čekající objednávky

Objednávka, kterou jsme nemohli zaplatit, zobrazuje vedle svého čísla <b>Nezaplaceno</b> a zůstává <b>Podáno</b>.

1. Dobijte zůstatek alespoň o dlužnou částku, přes <b>Dobití</b> v nabídce.
2. Otevřete svůj kanál, <b>Objednávky</b>, a otevřete objednávku.
3. Stiskněte <b>Platba ... se zůstatkem</b>. Tlačítko se zobrazí, jen když váš zůstatek pokrývá dlužnou částku.

Objednávka poté jde do našeho skladu sama.

<!-- screenshot: an unpaid order with the Unpaid label and the Pay with balance button -->

## Co znamenají jednotlivé stavy

- <b>Podáno</b>: objednávku máme. Pokud zobrazuje také <b>Nezaplaceno</b>, čeká na vaši platbu.
- <b>Ve skladu</b>: zaplacena a čeká na vychystání.
- <b>Zacházení</b>: vychystává se.
- <b>Čekání</b>: sklad musel objednávku na chvíli zastavit, než bude moci pokračovat.
- <b>Vybráno</b>, <b>Balení</b>, <b>Zabaleno</b>: balík se připravuje.
- <b>Finalizováno</b>: vyfakturováno a připraveno k odeslání.
- <b>Odesláno</b>: odesláno. Pokud nebylo možné některé položky odeslat, uvidíte <b>Modified</b> a peníze za ně se vrací automaticky.
- <b>Zrušeno</b>: objednávka nebude odeslána. Důvod je uveden nahoře u objednávky.

Více o stránce objednávky viz [Přehled vašich objednávek](/docs/reviewing-orders).

## Co posíláme zpět na Shopify

- Když je objednávka odeslána, označíme ji na Shopify jako vychystanou se sledovacím číslem a odkazem. Shopify o tom informuje vašeho zákazníka.
- Když je balík, který jsme odeslali přes GLS nebo CTT ze Španělska, doručen, označíme jej na Shopify také jako <b>Doručeno</b>, obvykle do hodiny po doručení dopravcem. Na Shopify to sami nastavit nemůžete; pochází od nás.
- Když je objednávka zrušena, sdělíme Shopify, že ji nepošleme: požadavek uzavřeme, nebo jej zamítneme, pokud jsme jej ještě nepřijali. Objednávka ve vašem Shopify zůstane otevřená a zaplacená, protože ve vašem obchodě objednávky nikdy nerušíme ani nevracíme peníze. Chcete-li vašemu zákazníkovi peníze vrátit, otevřete objednávku na Shopify a zvolte <b>More actions → Cancel order</b>. U zrušené objednávky můžete stisknout tlačítko synchronizace (<b>Synchronizovat stav objednávky</b>), aby se zrušení v případě potřeby znovu odeslalo na Shopify.

## Objednávka není v mých Objednávkách

Otevřete kanál a stiskněte <b>Vyzvednutí objednávek</b>. <b>Zkontroluje platformu Shopify, zda nejsou objednávky, které k nám ještě nedorazily</b>: podívá se na nedávné nevychystané objednávky a přenese ty, které patří na naši lokaci. Pokud není nic nového, uvidíte <b>Žádné nové objednávky</b>. Po několika minutách jej můžete stisknout znovu. Pokud má Shopify objednávku pro naši lokaci, která nám nikdy nebyla odeslána, zpráva ji uvede a požádá vás, abyste na Shopify požádali o její vychystání: otevřete objednávku na Shopify a stiskněte <b>Request fulfillment</b>. Za okamžik k nám dorazí. Aby se to neopakovalo, nechte Shopify požadovat vychystání pro naši lokaci <b>aiku-</b> automaticky.

Pokud objednávka stále nepřichází, zkontrolujte:

- Produkty jsou v <b>Moje produkty</b> propojeny (zelený stisk ruky).
- Položky jsou na Shopify naskladněny na lokaci <b>aiku-</b> a lokace je ve vašem přepravním profilu. Viz [Lokace pro vychystávání AW ve Shopify](/docs/shopify-fulfilment-location).
- Objednávka nebyla na Shopify již vychystána ani odeslána na jinou lokaci.

## Když se něco pokazí

**Zrušená objednávka hlásí „Fulfilment request declined: The items can't be fulfilled because you don't have the items in your portfolio.“** Žádný z produktů v objednávce není propojen v <b>Moje produkty</b>. Přidejte a propojte je a poté znovu požádejte o vychystání na Shopify.

**Zrušená objednávka hlásí „Fulfilment request declined: Order don't have shipping information“.** Objednávka na Shopify nemá doručovací adresu. Doplňte adresu na Shopify a znovu požádejte o vychystání.

**Požadavek na vychystání byl na Shopify přijat, ale nevidím objednávku k zaplacení.** Otevřete <b>Objednávky</b> v kanálu: tam jsou uvedeny objednávky ze Shopify. Hledejte objednávku s <b>Nezaplaceno</b>, nebo stiskněte <b>Vyzvednutí objednávek</b>.

**Má zkušební objednávka na Shopify nepřišla.** Zkušební objednávka k nám přijde, jen pokud obsahuje propojené produkty naskladněné na lokaci <b>aiku-</b>. Pozor: objednávka, která k nám dorazí, je skutečná objednávka. Zaplatíme ji a odešleme. Pokud jste ji vytvořili omylem, požádejte nás rychle v chatu na našem webu o zrušení. Zrušit ji můžeme jen před odesláním.

**Objednávka už je u vás zadaná ručně a Shopify stále ukazuje Request fulfillment.** Nestiskněte <b>Request fulfillment</b>: požadavek k nám dorazí jako nová objednávka pro každý propojený produkt v ní, zaplatíme ji a odešleme druhý balík. Dokud o vychystání nepožádáte, nic k nám nedorazí. Chcete-li položky na Shopify uzavřít sami, otevřete objednávku, u nevychystaných položek klikněte na <b>…</b>, zvolte <b>Change location</b> a vyberte jednu ze svých lokací místo <b>aiku-</b>. Pak stiskněte <b>Mark as fulfilled</b> a doplňte sledovací číslo své ruční objednávky, jakmile ji odešleme. Příště produkt propojte v <b>Moje produkty</b> a místo ruční objednávky stiskněte <b>Request fulfillment</b>.

**Objednávka zůstává Podáno a Nezaplaceno.** Nebyl dostatečný zůstatek a žádná karta nefungovala. Zaplaťte ji podle části <b>Zaplacení čekající objednávky</b> a uložte kartu pro další objednávky.

**Objednávka hlásí „We cannot deliver to ...“.** Z tohoto webu do této země nezasíláme. Objednávka není zaplacena a není odeslána. Upravte doručovací adresu, nebo se obraťte na nás v chatu na našem webu.

**Objednávka je zaplacena, ale dlouho se nehýbe.** Napište nám do chatu na našem webu a uveďte číslo objednávky. Číslo objednávky je <b>Reference</b> v <b>Objednávky</b>.

<aside class="wayfinder"><strong>Kam kliknout</strong>
<ul>
<li><b>Zobrazení objednávek ze Shopify:</b> <b>Kanály</b> → váš obchod na Shopify → <b>Objednávky</b>.</li>
<li><b>Zaplacení čekající objednávky:</b> otevřete objednávku → <b>Platba ... se zůstatkem</b>.</li>
<li><b>Přenesení chybějící objednávky:</b> otevřete kanál → <b>Vyzvednutí objednávek</b>.</li>
<li><b>Uložení karty:</b> <b>Uložené karty</b> v nabídce.</li>
</ul>
</aside>
