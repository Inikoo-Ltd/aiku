---
title: Země, do kterých nemůžeme dodávat
summary: Co znamená zpráva "We cannot deliver to" u košíku nebo objednávky a jak opravit pokladny Shopify, které odmítají posílat naše produkty do některé země.
date: 2026-10-28
source_date: 2026-10-28
tags: doručení, země, doprava, shopify, profil dopravy, zakázaná adresa
category: orders
shops: awd, dssk, dse
---

<aside class="tldr">
Každý z našich webů má seznam zemí, do kterých nedodává. Pokud je dodací adresa objednávky v jedné z nich, zobrazí se <b>Nemůžeme doručit do země ...</b>, nemůžete zaplatit a objednávka nejde do skladu. Objednávka ze Shopify do některé z těchto zemí je ve Shopify odmítnuta a zůstane ve vašem obchodě. Změňte adresu, dokud je objednávka ještě košík, nebo se na nás obraťte v chatu na našem webu. Jiným problémem je pokladna Shopify, která odmítá posílat naše produkty do některé země: to je nastavení dopravy ve vašem obchodě Shopify.
</aside>

## "We cannot deliver to ..." u košíku nebo objednávky

Pokud je dodací adresa v zemi, do které web nedodává, uvidíte červeně toto:

<b>Nemůžeme doručit do země (země). Aktualizujte prosím adresu nebo kontaktujte podporu.</b>

Co se pak stane:

- V košíku jsou skrytá tlačítka <b>Pokračovat k pokladně</b> a <b>Odeslat objednávku</b>.
- **Shopify**: požadavek na vyřízení ve Shopify odmítneme se zprávou <b>Do země (země) nedoručujeme.</b> Objednávka zůstane ve vašem obchodě Shopify, takže sami rozhodnete, co kupujícímu sdělíte. Zde se zobrazí jako objednávka <b>Zrušeno</b> se stejným důvodem.
- **Ostatní obchody** (WooCommerce, eBay, Wix, TikTok Shop a další): objednávka se nezaplatí a zůstane ve stavu <b>Podáno</b>, s poznámkou <b>Pozastaveno: Do země (země) nedoručujeme.</b> Nepošle se do skladu a pošleme vám e-mail, že je pozastavena.
- Na stránce objednávky je skryt žlutý rámeček, který vás žádá o dobití zůstatku, i tlačítko <b>Platba ... se zůstatkem</b>, protože objednávku nelze odeslat. Objednávka se stále zobrazuje jako <b>Nezaplaceno</b>.

Co dělat:

- **Košík (kanál Manual/API)**: klikněte na <b>Upravit</b> vedle dodací adresy a změňte ji, pokud byla adresa špatně.
- **Objednávka ze Shopify**: pokud byla adresa špatně, opravte ji ve Shopify a znovu požádejte o vyřízení. Nový požadavek zde nahradí zrušenou objednávku.
- **Objednávka z jiného obchodu**: adresu na objednávce změnit nelze. Informujte svého kupujícího a objednávku zrušte ve svém obchodě, nebo nám napište do chatu na našem webu s referencí objednávky.

Některé země jsou blokovány jen pro část území, podle PSČ. Zobrazí se stejná zpráva.

Seznam je pro každý web jiný. Tento web nedodává do těchto zemí:

{blocked_delivery_countries}

## "Your current billing address is marked as forbidden"

Tato zpráva se týká vaší vlastní fakturační adresy, nikoli adresy vašeho kupujícího. Aktualizujte adresu ve svém účtu nebo nám napište do chatu na našem webu.

## Shopify: "unable to deliver" v pokladně vašeho obchodu

To se děje ve vašem obchodě Shopify, ještě než objednávka dorazí k nám. Shopify zablokuje pokladnu, když nemá žádnou sazbu dopravy z místa produktu do země kupujícího. Produkty, které jste vyrobili sami, mohou stále fungovat, protože používají jiné místo.

Naše produkty jsou ve Shopify skladovány v našem místě vyřízení objednávek. Jeho název je <b>aiku-</b> následované kódem webu a poté kódem vašeho kanálu v závorce, například <b>aiku-awd (my-store)</b>. Viz [Místo vyřízení AW v Shopify](/docs/shopify-fulfilment-location). Zkontrolujte tato nastavení ve správě Shopify:

1. **Locations** (Settings → Locations): naše místo musí být aktivní. Odeberte staré nebo duplicitní dropshippingové lokace, které už nepoužíváte.
2. **Shipping profile** (Settings → Shipping and delivery): otevřete profil, který obsahuje naše produkty, a zkontrolujte, že je v něm naše místo.
3. **Zones and rates**: v tomto profilu musí být země kupujícího v nějaké zóně dopravy a zóna potřebuje alespoň jednu sazbu (placenou nebo zdarma).
4. **Product**: otevřete produkt, který selhává, a zkontrolujte, jaký profil dopravy používá. V případě potřeby ho přesuňte do profilu z kroku 2.

<!-- screenshot: profil dopravy Shopify s místem aiku- a zónou, která obsahuje zemi kupujícího -->

Pokud jsou všechny čtyři body správně a pokladna stále selhává, obraťte se na podporu Shopify. Zóny a sazby dopravy se nastavují ve vašem obchodě, takže je za vás změnit nemůžeme.

I když Shopify pokladnu povolí, objednávku můžeme odeslat jen tehdy, pokud země není na našem seznamu výše.

## Když se něco pokazí

**Moje objednávka je několik dní ve stavu Podáno a není tam tlačítko pro platbu.** Otevřete objednávku. Pokud vidíte <b>Nemůžeme doručit do země ...</b>, země je blokována. Napište nám do chatu na našem webu s referencí objednávky.

**Kupující omylem uvedl špatnou zemi.** Ve Shopify opravte adresu a znovu požádejte o vyřízení. U ostatních obchodů nám napište do chatu na našem webu s referencí objednávky a správnou adresou.
