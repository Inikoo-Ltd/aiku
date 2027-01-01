---
title: Prečo sa produkt v mojom obchode zobrazuje ako vypredaný
summary: Zistite, prečo váš obchod zobrazuje produkt ako vypredaný, hoci je u nás na sklade, a opravte to v Shopify, WooCommerce, eBay, TikTok Shop a Wix.
date: 2026-09-25
source_date: 2026-09-25
tags: zásoby, vypredané, inventár, shopify, wix, woocommerce, ebay, tiktok, lokalita
category: troubleshooting
shops: awd, dssk, dse
---

<aside class="tldr">
Zásoby do vášho obchodu posielame len pri produktoch, ktoré sú v <b>Moje produkty</b> <b>prepojené</b>, a len dovtedy, kým je váš kanál pripojený. Najčastejšie dôvody "vypredaného" sú: produkt nie je prepojený, u nás je naozaj vypredaný alebo nie je na predaj, nastavenia vášho kanála skrývajú nízke zásoby, alebo (v Shopify) sú zásoby v inej lokalite. Skontrolujte ich v poradí uvedenom nižšie a potom stlačte <b>Aktualizovať zásoby</b>.
</aside>

## Ako sa zásoby dostanú do vášho obchodu

- Zásoby posielame len pri produktoch, ktoré sú prepojené s ponukou vo vašom obchode: zelené v stĺpci <b>Stav</b> v <b>Moje produkty</b>.
- Keď sa zmenia naše zásoby, váš obchod aktualizujeme sami. Nemusíte robiť nič.
- Pri produktoch, ktoré nie sú na predaj alebo sú vyradené, posielame 0, aj keď nejaké kusy zostali.
- Nastavenia vášho kanála môžu znížiť číslo, ktoré posielame. Pozrite krok 4.

## Skontrolujte to, jedno po druhom

### 1. Je kanál pripojený?

V menu otvorte <b>Kanály</b>, kliknite na svoj kanál a otvorte <b>Moje produkty</b>. Ak červené políčko hlási <b>Váš kanál ešte nie je pripojený k platforme</b>, nemôžeme nič poslať. Najprv kanál znova pripojte. V Shopify sa uistite, že ste na dokončenie pripojenia v Shopify stlačili <b>Install</b>.

### 2. Je produkt prepojený?

Nájdite produkt v <b>Moje produkty</b>. V Shopify musí byť stav zelený stisk ruky (<b>Produkt pripojený k Shopify</b>). Na iných platformách musia byť všetky tri zaškrtnutia zelené.

Ak je červený, ponuka vo vašom obchode nie je podľa našich informácií naša, a preto jej zásoby nikdy neaktualizujeme. Stáva sa to často, keď ste produkt vytvorili sami alebo ho importovali z inej aplikácie. Prepojte ho cez <b>Spárovať s týmto produktom</b> alebo spárujte všetky naraz cez <b>Spárovať všetko s predvoleným produktom</b>. Pozrite [Používanie Moje produkty](/docs/my-products).

### 3. Je u nás na sklade?

Pozrite sa na <b>Zásoby</b> (v Shopify <b>Sklad</b>) v riadku. Okrem Shopify môžete použiť filter <b>Nie je na sklade</b>, ktorý zobrazí všetky produkty bez zásob. Preškrtnutý dolár znamená <b>Táto produktová rada momentálne nie je na predaj</b> a preškrtnutý box znamená, že je vyradený. Vo všetkých týchto prípadoch váš obchod správne zobrazuje "vypredané".

Ak chcete dostať upozornenie, keď sa produkt vráti, použite tlačidlo s obálkou pri produkte na našom webe. Vaše pripomienky nájdete v menu pod <b>Pripomienky opätovného naskladnenia</b>.

### 4. Skontrolujte nastavenia zásob kanála

Na stránke kanála stlačte <b>Spravovať predajný kanál</b> (alebo <b>Upraviť</b>). V časti <b>Správa zásob</b>:

- <b>Aktualizácia zásob</b>: keď je vypnutá, prestaneme zásoby aktualizovať automaticky. Nechajte ju zapnutú.
- <b>Prahová hodnota zásob</b>: keď zásoby klesnú na toto číslo alebo pod, pošleme 0. Napríklad pri prahu 10 sa produkt s 8 kusmi zobrazí ako vypredaný. Ak ho necháte prázdny, pošleme skutočné zásoby.
- <b>Maximálne množstvo na inzerciu</b>: najviac, čo zobrazíme, aj keď máme viac. Ak ho necháte prázdne, nie je žiadny strop.

<!-- screenshot: Manage Stock section of the channel settings with Stock Update, Max Quantity To Advertise and Stock Threshold -->

### 5. Odoslanie zásob hneď

V <b>Moje produkty</b> stlačte <b>Aktualizovať zásoby</b> (Shopify, WooCommerce, eBay, TikTok Shop a Wix). Zobrazí sa <b>Aktualizácia zásob sa začala</b>. Môže to trvať niekoľko minút. Potom otvorte záložku <b>Záznamy</b>: riadky typu <b>update-stock</b> zobrazujú <b>Hotovo</b> alebo <b>Nepodarilo sa</b> s odpoveďou vašej platformy.

Ak sa zobrazí <b>Nie je čo aktualizovať</b>, žiadny z vašich produktov ešte nie je prepojený. Vráťte sa ku kroku 2.

## Shopify

V Shopify sú naše zásoby v našej vlastnej lokalite plnenia, ktorá sa volá <b>aiku-</b>, za ktorým nasleduje kód nášho obchodu a v zátvorke kód vášho kanála, napríklad <b>aiku-awd (my-store)</b>.

1. V Shopify otvorte <b>Produkty</b> a produkt, ktorý sa zobrazuje ako vypredaný.
2. V sekcii <b>Inventár</b> skontrolujte, či je naša lokalita uvedená a má zásoby.
3. Ak sú zásoby v inej lokalite (napríklad na adrese vášho vlastného obchodu) s hodnotou 0, je to číslo, ktoré Shopify pre túto lokalitu zobrazuje. Naše zásoby sú vždy len v našej lokalite.

Ak Shopify odpovie, že produkt nie je v našej lokalite na sklade, pridáme ho do našej lokality sami, aby mohla ďalšia aktualizácia zásob prejsť. Ak záložka <b>Záznamy</b> hlási <b>No variant on Shopify matches this sku</b>, SKU variantu v Shopify nie je náš kód produktu. Zmeňte SKU v Shopify na náš kód alebo produkt prepojte znova cez <b>Prepojiť s iným produktom</b>.

## Wix

Zásoby pre produkt vo Wix, ktorý nie je prepojený, nikdy neposielame. Ak Wix hlási, že všetky vaše produkty sú vypredané, produkty boli s najväčšou pravdepodobnosťou pridané priamo vo Wix alebo neboli spárované. V <b>Moje produkty</b> použite <b>Spárovať všetko s predvoleným produktom</b>, aby sa prepojili podľa SKU, alebo <b>Vytvoriť nový produkt</b>, aby sme ich vytvorili my. Potom stlačte <b>Aktualizovať zásoby</b>.

## eBay

Keď pošleme 0, eBay zobrazí ponuku ako vypredanú. Ak váš účet eBay nepoužíva možnosť eBay pre vypredané položky, eBay môže ponuku namiesto toho ukončiť. Zapnite túto možnosť v predajných preferenciách eBay, aby ponuky zostali a vrátili sa, keď budeme mať zásoby.

## WooCommerce a TikTok Shop

Skontrolujte záložku <b>Záznamy</b>. Vo WooCommerce znamená aktualizácia zásob so stavom <b>Nepodarilo sa</b> a hláškou "503", "timed out" alebo "The store answered with a web page instead of data", že váš web nás nepustil. Skontrolujte, či je váš web online a či nás neblokuje váš hosting alebo bezpečnostný doplnok, a potom znova stlačte <b>Aktualizovať zásoby</b>.

## Keď sa niečo pokazí

- **"Aktualizácia zásob zlyhala. Tento kanál nie je pripojený k platforme, preto sa zásoby nedajú aktualizovať."** Znova pripojte kanál a skúste to znova.
- **"Nie je čo aktualizovať".** Žiadny z vašich produktov nie je prepojený. Najprv ich prepojte (krok 2).
- **Zásoby sú v Moje produkty správne, ale v mojom obchode nesprávne a v Záznamoch je Hotovo.** Váš obchod môže pripočítavať zásoby zo svojich vlastných lokalít alebo aplikácií. Skontrolujte, či zásoby tohto produktu nemení iná aplikácia alebo lokalita.
- **Produkt sa vrátil na sklad, ale môj obchod stále zobrazuje 0.** Stlačte <b>Aktualizovať zásoby</b> a skontrolujte záložku <b>Záznamy</b>. Ak aktualizácia zobrazuje <b>Nepodarilo sa</b>, správa tam uvádza dôvod.
