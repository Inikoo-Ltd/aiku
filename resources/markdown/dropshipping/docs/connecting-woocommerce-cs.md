---
title: Připojení obchodu WooCommerce
summary: Propojte svůj obchod WooCommerce se svým dropshippingovým účtem, opravte zprávy, které se mohou objevit při připojování, a znovu připojte obchod, který přestal odpovídat.
date: 2026-09-25
source_date: 2026-09-25
tags: woocommerce, wordpress, prodejní kanál, připojení, klíče api
category: sales-channels
series: woocommerce
order: 1
shops: awd, dssk, dse
videos: https://v.awreels.com/v/04e74bbae1750bef3e60a615e44bc096.mp4
---

<aside class="tldr">
Přejděte do části <b>Kanály</b>, stiskněte <b>Přidat prodejní kanál</b> a poté <b>Připojit</b> na kartě Woocommerce. Zadejte název svého obchodu a stiskněte <b>Další</b>. Zadejte adresu svého obchodu, stiskněte <b>Autorizovat obchod</b>, schvalte naši aplikaci ve WooCommerce, vraťte se a stiskněte <b>Další</b>. Pokud váš hosting automatické klíče blokuje, můžete klíče vytvořit ve WooCommerce a vložit je sami.
</aside>

## Než začnete

Nejprve zkontrolujte na svém webu WordPress následující. Většina neúspěšných připojení pochází z jedné z těchto věcí.

- WooCommerce je nainstalován a aktivní.
- Adresa vašeho obchodu začíná <b>https://</b>. K obchodům bez platného certifikátu SSL se nepřipojujeme.
- Ve WordPressu není v <b>Settings</b>, <b>Permalinks</b> nastaveno <b>Plain</b>. S trvalými odkazy Plain nelze rozhraní WooCommerce API najít.
- Váš bezpečnostní plugin, firewall nebo Cloudflare neblokuje požadavky na <b>/wp-json/</b>. S vaším obchodem komunikujeme přes tuto adresu.
- Můžete se přihlásit do správy WordPressu jako administrátor. Potřebujete to ke schválení připojení.
- Volitelné, ale užitečné: před připojením nastavte ve WooCommerce požadovanou jednotku hmotnosti (<b>Settings</b>, <b>Products</b>). Při připojení ji načteme a hmotnosti produktů odesíláme v této jednotce.

WooCommerce je dostupný na všech našich dropshippingových webech. Připojte ho z webu, kde máte dropshippingový účet.

## Připojení obchodu

1. V menu otevřete <b>Kanály</b>. Na stránce <b>Prodejní kanály</b> jsou uvedeny kanály, které už máte.
2. Stiskněte <b>Přidat prodejní kanál</b>.
3. Najděte kartu <b>Woocommerce</b> a stiskněte <b>Připojit</b>. Otevře se okno.
4. Do pole <b>Název účtu Woocommerce</b> zadejte název svého obchodu, například jeho jméno. Název je povinný a je to název, který uvidíte v seznamu kanálů. Stiskněte <b>Další</b>.
5. V části <b>Nastavení ověřování</b> zadejte celou adresu svého obchodu, například <b>https://mystore.com</b>. Stiskněte <b>Autorizovat obchod</b>.
6. Nejprve zkontrolujeme, zda váš obchod odpovídá. Pokud ano, otevře se na novém panelu váš web WordPress. Pokud o to WordPress požádá, přihlaste se.
7. WooCommerce zobrazí, že <b>AW Connect</b> žádá o přístup <b>Read/Write</b>. Zkontrolujte, že jste přihlášeni ke správnému obchodu, a stiskněte <b>Approve</b>.
8. Karta zobrazí krátkou zprávu a sama se zavře. Vraťte se do okna ve svém dropshippingovém účtu a stiskněte <b>Další</b>.
9. Zobrazí se <b>Připojeno!</b> Stiskněte <b>OK</b>.

<!-- screenshot: okno připojení Woocommerce, krok Authentication Settings s polem pro adresu obchodu a tlačítkem Auth Store -->

<!-- screenshot: stránka schválení ve WooCommerce, kde AW Connect žádá o přístup Read/Write, s tlačítkem Approve -->

Všechny kroky dokončete do jedné hodiny. Poté zapomeneme název a klíče, se kterými jste začali, a musíte začít znovu od <b>Připojit</b>.

Pokud váš prohlížeč novou kartu zablokuje, stránka pro schválení se otevře na stejné kartě a opustíte okno připojení. Povolte vyskakovací okna pro náš web a začněte znovu od <b>Připojit</b>.

## Pokud nám váš obchod nemohl poslat klíče

Při schválení WooCommerce odešle nové klíče z vašeho hostingu na naše servery. Někteří poskytovatelé hostingu to blokují. Pak se zobrazí <b>Váš obchod schválil připojení, ale nemohl nám poslat klíče.</b> a <b>Další</b> vám oznámí <b>Ještě nejste připojeni</b>.

Přesto se můžete připojit vložením klíčů sami:

1. Ve WordPressu přejděte do <b>WooCommerce</b>, <b>Settings</b>, <b>Advanced</b>, <b>REST API</b>.
2. Přidejte klíč. Zadejte libovolný popis, vyberte svého administrátorského uživatele a nastavte <b>Permissions</b> na <b>Read/Write</b>. Vygenerujte klíč.
3. Zkopírujte <b>Consumer key</b> (začíná na ck_) a <b>Consumer secret</b> (začíná na cs_). WooCommerce zobrazuje secret jen jednou.
4. V okně Woocommerce ve svém dropshippingovém účtu se ujistěte, že je adresa vašeho obchodu stále v poli adresy.
5. Stiskněte <b>Můj obchod nemohl poslat klíče, nechte mě je vložit.</b>
6. Vložte klíč a secret a stiskněte <b>Použít tyto klíče</b>.

<!-- screenshot: krok Authentication Settings s otevřenou sekcí ručních klíčů, s poli ck_ a cs_ a tlačítkem Use these keys -->

## Po připojení

Váš obchod se nyní zobrazuje na stránce <b>Prodejní kanály</b>. Kliknutím na jeho název otevřete přehled kanálu. Uvidíte tam <b>Objednávky</b>, <b>Koncoví zákazníci</b> a <b>Produkty</b>. Stisknutím <b>Zobrazit vše</b> pod položkou <b>Produkty</b> přidáte produkty. Viz [Správa produktů ve WooCommerce](managing-products-on-woocommerce).

Při připojení do vašeho obchodu přidáme také dva webhooky: jeden pro nové objednávky a jeden pro smazané produkty. Nemažte je ve WooCommerce v <b>Settings</b>, <b>Advanced</b>, <b>Webhooks</b>. Bez nich se nové objednávky k nám nedostanou okamžitě.

Importujeme objednávky, které jsou zaplaceny, mají ve WooCommerce stav <b>Zpracování</b> a mají zemi doručení. Pokud nějaká objednávka chybí, stiskněte <b>Vyzvednutí objednávek</b> v přehledu kanálu. Zkontroluje se, zda ve vašem obchodě nejsou objednávky z posledních 14 dnů, které k nám ještě nedorazily.

V části <b>Správa prodejního kanálu</b> můžete změnit název obchodu, nastavení zásob a cenové pravidlo pro nové produkty.

## Opětovné připojení téhož obchodu

Pokud svůj kanál WooCommerce smažete a později znovu připojíte stejnou adresu obchodu, vrátíme stejný kanál s jeho produkty a objednávkami. Nezačínáte od nuly.

## Když váš obchod přestane odpovídat

Připojený obchod pravidelně kontrolujeme. Pokud váš obchod přestane odpovídat nebo klíče přestanou fungovat, kanál zobrazí <b>Váš kanál ještě není připojen k platformě</b>. Nad tím se může zobrazit chybová zpráva, kterou nám váš obchod poslal. Dokud se toto zobrazuje, je seznam vašich produktů skrytý a nemůžete do obchodu nahrávat produkty.

Oprava:

1. Ujistěte se, že je váš web online a že ho můžete otevřít v prohlížeči.
2. Na stránce kanálu stiskněte <b>Zkuste se znovu připojit</b>. Otevře se váš web WordPress. Přihlaste se jako administrátor a znovu stiskněte <b>Approve</b>. Tím se vytvoří nové klíče.
3. Pokud to stále nefunguje, stisknutím <b>Testovací připojení</b> zkontrolujte připojení znovu.
4. Jako poslední krok stiskněte <b>Vymazat</b> a obchod připojte znovu. Produkty a objednávky se vrátí, pokud použijete stejnou adresu obchodu.

Pokud se váš obchod přestěhoval na novou webovou adresu, zadejte před stisknutím <b>Zkuste se znovu připojit</b> novou adresu do pole pod tímto tlačítkem. Schvalte na svém obchodě na jeho nové adrese. Váš kanál si ponechá své produkty a objednávky a od té chvíle používáme novou adresu. Nemažte kanál a nepřipojujte novou adresu jako nový obchod: tím vznikne prázdný kanál.

Pokud váš obchod dlouhodobě selhává, přestaneme ho kontrolovat. Znovu začne fungovat, když ho znovu připojíte.

<!-- screenshot: varování o nepřipojení u kanálu WooCommerce s tlačítky Try to reconnect, Test Connection a Delete -->

## Když se něco pokazí

Toto jsou zprávy, které se mohou zobrazit po stisknutí <b>Autorizovat obchod</b>, a co dělat.

- <b>Nepodařilo se nám rozpoznat doménu vašeho obchodu</b>: adresa je chybně napsaná nebo doména není aktivní. Zkopírujte adresu z prohlížeče, když je váš obchod otevřený.
- <b>SSL certifikát vašeho obchodu se nepodařilo ověřit</b>: váš certifikát vypršel, je self-signed nebo neúplný. Požádejte svého poskytovatele hostingu o jeho obnovení nebo opravu.
- <b>Váš obchod odmítl naše připojení</b> nebo <b>Váš obchod neodpověděl do 2 minut</b>: váš hosting nebo firewall blokuje naše servery. Zpráva uvádí naše IP adresy. Pošlete je svému poskytovateli hostingu a požádejte ho, aby je povolil.
- <b>Váš obchod přesměrovává na ...</b>: váš obchod sídlí na jiné adrese, například s www nebo bez něj. Zadejte adresu uvedenou ve zprávě.
- <b>URL adresa vašeho obchodu přesměrovává ve smyčce</b>: zadejte konečnou adresu svého obchodu, tu, kterou vidíte v prohlížeči po načtení stránky.
- <b>V tomto obchodě se nám nepodařilo najít WooCommerce API</b>: WooCommerce není aktivní, jeho REST API je vypnuté nebo máte trvalé odkazy nastavené na <b>Plain</b>. Změňte trvalé odkazy ve WordPressu v <b>Settings</b>, <b>Permalinks</b>.
- <b>Váš obchod odpověděl chybou 401</b> nebo <b>403</b> <b>a zablokoval náš požadavek</b>: bezpečnostní plugin, firewall nebo Cloudflare nás blokuje. V tomto nástroji povolte požadavky na <b>/wp-json/</b>.
- <b>Váš obchod WooCommerce vrátil chybu 500</b> (nebo jiné číslo začínající 5): váš web má chybu. Zkontrolujte chybový protokol hostingu nebo se zeptejte svého poskytovatele hostingu a zkuste to znovu.
- <b>Váš obchod odpověděl s chybou ..., ale nevrátil WooCommerce REST API</b>: adresa neodkazuje na váš web WordPress. Zkontrolujte, že jste zadali samotný obchod, ne vstupní stránku nebo jiný web.
- <b>Ještě nejste připojeni, klikněte na tlačítko „Autorizovat obchod“ pro připojení a postupujte podle pokynů</b>: stiskli jste <b>Další</b> dříve, než jste schválili ve WooCommerce, schválení k nám nedorazilo, nebo uplynula více než hodina. Znovu stiskněte <b>Autorizovat obchod</b> nebo vložte klíče sami, jak je uvedeno výše.
- <b>Nemáme přístup k vašemu obchodu, ujistěte se, že jste již zadali správnou URL adresu obchodu</b>: klíče jsme dostali, ale na dané adrese je nelze použít. Zkontrolujte adresu a zda mají klíče oprávnění <b>Read/Write</b>.

Problémy na vašem vlastním webu, například že je váš obchod nedostupný, pomalý nebo nás blokuje, může vyřešit jen vy nebo váš poskytovatel hostingu. Nastavení na vašem webu změnit nemůžeme.
