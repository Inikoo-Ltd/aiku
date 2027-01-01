---
title: Lokace pro vychystávání AW ve Shopify
summary: K čemu slouží lokace aiku- a přepravní profil AW Connect shipping ve vašem obchodě na Shopify, jaké ceny dopravy vidí vaši zákazníci u našich produktů a co dělat, když se produkty zobrazují jako vyprodané nebo objednávky k nám nedorazí.
date: 2026-11-02
source_date: 2026-11-02
tags: shopify, lokace pro vychystávání, přepravní profil, ceny dopravy, trhy, zásoby, vyprodáno, vrácení, směrování objednávek
category: sales-channels
series: shopify
order: 3
shops: awd, dssk, dse
---

<aside class="tldr">
Když nainstalujete naši aplikaci, přidáme do vašeho obchodu na Shopify lokaci pro vychystávání s názvem <b>aiku-</b> a nastavíme dopravu pro naše produkty. Obchod, který stále používá přepravní profily, si ponechá vaše vlastní ceny dopravy. Obchod s dopravou podle trhů dostane přepravní profil <b>AW Connect shipping</b> s našimi cenami dopravy: v pokladně vaši zákazníci u našich produktů uvidí dopravu <b>AW Standard</b>. Obvykle nemusíte dělat nic.
</aside>

## K čemu lokace slouží

Shopify vede zásoby podle lokací. Naše produkty se odesílají z našeho skladu, proto do vašeho obchodu přidáváme náš sklad jako lokaci pro vychystávání.

- Jmenuje se <b>aiku-</b>, poté kód našeho webu a kód vašeho kanálu v závorce. Například <b>aiku-awd (sho-ab12cd-3e)</b>.
- Zásoby každého produktu, který propojíte, se vedou na této lokaci. Aktualizujeme je za vás.
- Když zákazník koupí některý z těchto produktů, Shopify nám z této lokace pošle požadavek na vychystání. Tak se objednávka dostane k nám.

Tuto lokaci nemažte a naše produkty nepřesouvejte na jinou lokaci. Pokud to uděláte, zásoby se přestanou aktualizovat a objednávky k nám nebudou docházet.

## Doprava nastavená za vás

Pokud váš obchod stále používá přepravní profily, přidáme lokaci <b>aiku-</b> do vašeho výchozího přepravního profilu a vaši zákazníci platí u našich produktů vaše vlastní ceny. Když Shopify přesune váš obchod na dopravu podle trhů, přidáme místo toho vlastní přepravní profil. Jmenuje se <b>AW Connect shipping</b>, poté kód vašeho kanálu v závorce, například <b>AW Connect shipping (sho-ab12cd-3e)</b>. Obchod, který tento profil již má, si jej ponechá.

- Zasílá pouze z lokace <b>aiku-</b>.
- Obsahuje každý produkt, který od nás propojíte. Nové produkty přidáváme a odebrané vyřazujeme za vás, obvykle do deseti minut.
- Jeho ceny jsou naše ceny dopravy podle země a hmotnosti balíku, v měně vašeho obchodu. V pokladně se zobrazují jako <b>AW Standard</b>. Když změníme své ceny, profil je do jednoho dne následuje.
- Tam, kde dopravu oceňujeme ručně (velmi těžké balíky, země mimo naše zóny), profil žádnou cenu nemá, takže pokladna u našich produktů nenabídne žádnou dopravu, pokud nepřidáte vlastní cenu (viz níže). Tam, kde některá PSČ země stojí více (například Severní Irsko nebo skotská Vysočina), pokladna ukazuje cenu, kterou platí většina země. Za objednávky na tato PSČ vám i tak účtujeme vyšší cenu, takže za dopravu zaplatíte více, než zaplatil váš zákazník v pokladně.
- Shopify tyto ceny upravovat nedovoluje. Můžete je vypnout, ale pak vaši zákazníci u našich produktů neuvidí žádnou dopravu, pokud některá z vašich vlastních cen nezasílá z lokace <b>aiku-</b>.

Vaše ostatní produkty si ponechají vaše vlastní nastavení a ceny dopravy. Nic na nich neměníme.

## Obchody s dopravou podle trhů

Shopify převádí každý obchod z přepravních profilů na dopravu podle trhů. Takový obchod zobrazuje <b>Shipping has moved to Markets</b> v <b>Settings</b>, <b>Shipping and delivery</b>. Náš profil se v každém trhu zobrazuje jako služba naší aplikace vedle vašich vlastních cen.

Vaše vlastní cena trhu, která zasílá z lokace <b>aiku-</b>, platí i pro naše produkty a vaši zákazníci ji uvidí spolu s <b>AW Standard</b>.

Přidejte ji tam, kde náš profil cenu nemá, aby si vaši zákazníci naše produkty mohli i tak koupit: země mimo naše zóny nebo balíky těžší než nejtěžší hmotnost, kterou pro danou zemi oceňujeme. Cenu, kterou vaši zákazníci platí, určujete vy. Dopravu těchto objednávek i tak oceňujeme ručně, takže vaše cena nemění to, co účtujeme vám.

1. V administraci Shopify otevřete <b>Markets</b> a trh dané země.
2. V <b>Shipping</b> přidejte cenu. V <b>Ships from</b> zvolte lokaci <b>aiku-</b>.
3. Pokud oceňujeme zemi, ale ne její těžké balíky, přidejte podmínku hmotnosti, aby se vaše cena zobrazovala jen nad naší nejtěžší hmotností. Uložte.

Vaše cena, která zasílá z <b>aiku-</b> v zemi, kterou již oceňujeme, se zobrazí vedle naší, například proto, že jste ji přidali ručně, jak uváděla starší verze tohoto návodu. Chcete-li tam zobrazit jen naši, stiskněte <b>...</b> vedle této ceny, zvolte <b>Edit</b>, odeberte lokaci <b>aiku-</b> v <b>Ships from</b> a uložte.

Naše produkty se prodávají jen do zemí, které vaše trhy zahrnují. Zákazník v zemi, kterou nepokrývá žádný z vašich trhů, je uvidí jako vyprodané.

## Použití vlastních cen dopravy

Vaši zákazníci mohou u našich produktů platit vaši vlastní dopravu místo <b>AW Standard</b>, například abyste nabízeli dopravu zdarma nad určitou hodnotu objednávky.

1. V administraci Shopify otevřete <b>Markets</b>, poté každý trh, na který prodáváte, a <b>Shipping</b>. Upravte každou svou cenu a ujistěte se, že <b>Ships from</b> zahrnuje lokaci <b>aiku-</b>. Bez ní vaši zákazníci u našich produktů neuvidí žádnou dopravu.
2. V <b>Nastavení</b> svého kanálu zapněte v části <b>Doprava</b> <b>Používat vlastní sazby dopravy</b>. Během několika minut vypneme každou cenu <b>AW Standard</b> v profilu <b>AW Connect shipping</b> a při změně našich cen ji ponecháme vypnutou.
3. Zadejte zkušební objednávku s jedním z našich produktů, abyste v pokladně viděli jen své ceny.

To, co vám za každou objednávku účtujeme, se nemění: dopravu stále účtujeme podle našich cen. Chcete-li znovu zobrazit <b>AW Standard</b>, nastavení vypněte.

## Vaše vlastní zásoby našich produktů

Produkty v našem přepravním profilu se zasílají jen z lokace <b>aiku-</b>, takže je Shopify neodesílá z vašich vlastních lokací. Pokud některé z našich produktů držíte sami, například nepoužitou položku, kterou vám zákazník vrátil, uveďte je ve svém obchodě jako samostatný produkt a tyto objednávky odesílejte sami.

## Zkontrolujte to sami

Postupujte takto, když se naše produkty ve vašem obchodě zobrazují jako vyprodané nebo pokladna pro ně nezobrazuje žádnou cenu dopravy.

1. V administraci Shopify otevřete <b>Settings</b>.
2. Otevřete <b>Shipping and delivery</b>.
3. Najděte <b>AW Connect shipping</b> pod naší aplikací. Musí zasílat z lokace <b>aiku-</b> a uvádět naše produkty.
4. Pokud chybí, nebo v něm chybí produkt, počkejte den: každý obchod kontrolujeme každou noc. Pokud se neobjeví, kontaktujte nás.

<!-- screenshot: Shopify Shipping and delivery, the AW Connect shipping profile under the app, with the aiku-awd location -->

Shopify čas od času mění své nabídky, takže se názvy ve vaší administraci mohou mírně lišit.

## Když se něco pokazí

**Naše produkty se na Shopify zobrazují jako vyprodané.** Zkontrolujte profil <b>AW Connect shipping</b>, jak je uvedeno výše, a zda je země zákazníka v jednom z vašich trhů. Zkontrolujte také, zda je produkt propojen: v <b>Moje produkty</b> musí zobrazovat zelený stisk ruky. Viz [Správa produktů na Shopify](/docs/managing-products-on-shopify).

**Chyba nahrávání „No Shopify location, the AW fulfilment service is not installed on this store so stock can not be sent“.** Lokace <b>aiku-</b> chybí. Otevřete kanál. Pokud vidíte <b>Klikněte zde pro instalaci</b>, stiskněte je a nainstalujte aplikaci na Shopify. Pokud kanál zobrazuje <b>Obnovit kanál</b>, použijte je k opětovnému vytvoření lokace.

**Zpráva v protokolu „The specified inventory item is not stocked at the location“.** Produkt na Shopify není naskladněn na lokaci <b>aiku-</b>, například proto, že byl na Shopify přesunut na jinou lokaci. Propojte produkt znovu pomocí <b>Propojení s jiným produktem</b> v <b>Moje produkty</b>.

**Objednávky k nám nedorazí.** Shopify nám posílá jen objednávky položek naskladněných na lokaci <b>aiku-</b>. Pokud byl produkt naskladněn na vaší vlastní lokaci, Shopify očekává, že jej odešlete sami. Viz [Vaše objednávky ze Shopify a jejich stav](/docs/shopify-order-status).

<aside class="wayfinder"><strong>Kam kliknout</strong>
<ul>
<li><b>Zkontrolujte náš přepravní profil:</b> administrace Shopify → <b>Settings</b> → <b>Shipping and delivery</b> → <b>AW Connect shipping</b>.</li>
<li><b>Doprava podle trhů:</b> administrace Shopify → <b>Markets</b> → váš trh → <b>Shipping</b>.</li>
<li><b>Zkontrolujte kanál:</b> <b>Kanály</b> → váš obchod na Shopify → tři ikony vedle jeho názvu.</li>
</ul>
</aside>
