# Fresh Community
**WordPress plugin pro vlastní mikrokomunitu** · aktuální verze `0.2.20`.

Fresh Community přidává na stávající WordPress web komunitní zeď, členské profily, přátele, pozvánky, příspěvky, reakce, komentáře, oznámení, zpětnou vazbu a možnost PWA instalace. Referenční implementace se jmenuje **Adrenaline Live** na Adrenaline Race. Cílem je použitelný základ také pro jiné komunity, např. Fresh Develop nebo podnikatelskou komunitu Fresh Crackers.

**Stav:** beta. Jednotlivé funkce existují ve zdrojovém kódu, ale univerzální nasazení mimo Adrenaline Race ani produkční end-to-end test nejsou potvrzené. Neprezentujte plugin jako otestovaný komerční produkt.

## Co plugin dělá
- Sdílený účet `wp_users` (nezakládá vlastní uživatelskou databázi), volitelná integrace WooCommerce a přihlášení Google.
- Profily s viditelností `private`, `network` (schválení přátelé), `public`; sociální vztahy oddělené od affiliate provizí.
- Komunitní zeď, fotografie, komentáře, reakce, oznámení, pozvání přátel, zpětná vazba.
- **Komunitní články (PR #27):** přihlášení členové s veřejným profilem mohou přes `[ar_community_submit_article]` rovnou vydat příspěvek do administrátorem zvoleného Blogu a jeho podkategorií. Součástí je editor médií, úvodní obrázek, kontrola limitů a pravidla. Redakce může obsah následně skrýt; před produkcí je nutné bezpečnostní QA.
- PWA (manifest, instalace, aktualizace). Kompletní serverové Web Push doručování zatím není hotové.
- Volitelné obchodní části: produkty WooCommerce, Premium, Affiliate, YouTube kanál a sportovní profily.

## Co je nastavitelné
V **Fresh Community → Nastavení** lze upravit:
- název a krátký název komunity, popis a hlavní stránku s `[ar_live]`;
- URL obchodu, zobrazení produktů, Premium, Affiliate a YouTube;
- zobrazení sportovních údajů v profilu;
- povolení frontend publisheru a kořenovou kategorii blogu (platí také pro child kategorie);
- komunitní úvodní nástěnku ve WooCommerce a globální spodní navigaci.

Stávající AR instalace se rozpoznává podle publikované stránky `/app/` se shortcode; původní nastavení zůstává výchozím stavem. Při vytváření jiné komunity zvolte vlastní stránku a název. Pro WordPress bez WooCommerce je třeba zvlášť zajistit povolenou registraci uživatelů a otestovat přihlašování.

## Instalace a aktualizace
Technický plugin adresář **zůstává `ar-community/`**, hlavní soubor `ar-community.php`; stejná ID zachovává aktualizační kompatibilitu s Adrenaline Live. Plugin se **neodinstalovává** mezi verzemi.

Aktualizační ZIP vytvoříte:
```bash
bash scripts/build-update.sh
```
Výstup do `dist/fresh-community-0.2.20-update.zip`. Soubory můžete nahrát jako **náhradu stávajícího pluginu** přes administraci WordPressu. Od verze 0.2.20 plugin kontroluje centrální manifest Fresh Crackers a ověřuje SHA-256 aktualizace. Jednorázově ručně nahraďte starou instalaci ZIPem z `Download/`; následně publikujte ZIP a manifest.json do stejnojmenné distribuční složky fresh-community na FTP.

Podrobný postup: [Aktualizace a nastavení](docs/AKTUALIZACE-A-NASTAVENI.md).

## První instalace a komunikátor
Pro čistý web otevřete **Fresh Community → První instalace** a bezpečně založte chybějící stránky (zeď, Moje komunita, profil, členové, přátelé, soukromé zprávy, oznámení). Registrace je nastavitelná jako veřejná nebo pouze na pozvánku. Soukromý textový chat funguje mezi potvrzenými přáteli a zatím je v beta režimu. Viz [První instalace a testy](docs/PRVNI-INSTALACE.md) a [stav projektu](docs/STAV-PROJEKTU.md).

## Struktura
- `ar-community.php` — hlavička pluginu, bootstrap a verze
- `includes/class-arc-config.php` — nastavení jednotlivých instalací
- `includes/` — profily, zeď, API, pozvánky, oznámení, integrace, PWA
- `assets/` — JS a CSS
- `templates/` — zobrazení zdi
- `scripts/build-update.sh` — reprodukovatelný aktualizační ZIP
- `.github/workflows/fresh-community-update.yml` — kontrola PHP/JS a sestavení balíčku

## Kompatibilita a hranice
Technické prefixy `ARC_*`, shortcody `[ar_live]`, `[ar_community_account]` a databázové klíče se **nepřejmenovávají**. WooCommerce vlastní objednávky/platby, Fresh Affiliate vlastní provize a stávající Stripe billing starého Adrenaline Live zůstává oddělený. Nenasazujte přímo na produkci bez zálohy a staging testu.

Historické dokumenty `README-ADRENALINE-LIVE.md`, `docs/ARCHITEKTURA-0.2.md` a dřívější changelogy popisují tehdejší vydání, nikoli automaticky současný stav. Stav implementace a známé úkoly evidujeme v [GitHub Issues](https://github.com/soufekladislav/fresh-community/issues).

## Změny 0.2.20
- Zapojen samostatný aktualizační klient a sjednocena Update URI.
- Zachován instalační adresář `ar-community/`, bez změny databázových klíčů.
- Aktualizační balíčky a manifest se sestavují do `Download/`.
- Živá aktualizace na vyšší verzi zatím vyžaduje ověření.

## Vývoj
PHP 8.0+, WordPress 6.3+. Změny vyvíjejte přes samostatnou větev a PR, po syntaktické kontrole proveďte testy na stagingu s dvěma uživateli (privátní obsah, přátelé, komentáře, registrace, e-mail, PWA; v případě AR také Woo, affiliate, Stripe a YouTube). Žádná změna v GitHubu se sama nenasazuje na produkční WordPress.


## 0.2.22 – integrační testovací vydání
Jednotný panel členů, editace článků, prioritní zeď a náhledy sdílení.
Instalace: aktualizace stávajícího pluginu, beze změny názvu adresáře. Nejdříve ověřit na stagingu.

## 0.2.22
- Restore existing affiliate share widget in signed-in topbar, including mobile.
- Recover uniquely identifiable legacy product shares; no remote fetching or guessed product.
- Defer auxiliary feed requests; reuse friend set for feed authorization; reduce notification polling.
- Compact reversible video sound toggle and larger responsive previews.

## 0.2.23 – veřejný katalog lidí
- `[ar_community_people]`: serverové vizitky, foto, profese, zkušenosti, bio, zájmy, odkaz na profil; 12 vizitek na dávku, automatické načítání a záložní odkaz.
- Pouze veřejné, neblokované profily s přístupem do komunity; žádné nové databázové klíče ani změny affiliate či eventů. Prázdné profesní údaje nejsou důvodem ke skrytí veřejného profilu.

## 0.2.24 – Přátelé na mobilu
- Oprava skutečné šířky karet, partnerských štítků, vyhledávání a pozvánek v `[ar_community_friends]`.
- Záložky mají vlastní vodorovný posuv, nikoli celý dokument; stávající spodní navigace se na mobilu ukotví mimo Elementor kontejnery.
- Žádné změny dat, přátelství, provizí, jiných shortcode ani globálních stylů stránek.

## 0.2.25 – Premium
- Jeden konfigurovatelný WooCommerce produkt a nadřazená stránka. `[ar_live_premium]` zobrazuje nabídku nebo členský přehled; všechny potomky chrání serverově. Pilotní scopes nejsou placeným členstvím.
- Fresh Community → Premium: vyber produkt typu jednoduché měsíční předplatné (150 Kč, 1 měsíc), ulož a vypni piloty. WooCommerce Subscriptions + Stripe zajišťují obnovy, nikoli vlastní cron Fresh Community. Zachován read-only legacy přístup. Vymaž LiteSpeed cache a vyluč Premium strom z veřejného cache.
- API pro aplikace: `ARC_Premium::has_membership($uid)`; `ARC_Notifications::system($uid,'bud_fit',wp_date('Y-m-d'))` (pouze in-app, idempotentní dokud záznam existuje). Další typy přes `arc_system_notification_types`. Aplikace sama plánuje doručení a udržuje vlastní příznak posledního dne odeslání.
- Buď FIT a Adrenaline Hory zůstávají označeny jako připravované do instalace skutečných modulů. Nemění se síť, menu, zeď ani účty.
- Před živým prodejem otestuj Stripe v test režimu: nákup, webhook, automatická obnova, neúspěšná obnova, zrušení a konec zaplaceného období. Vyžaduje kompatibilní WooCommerce Subscriptions; samotná brána Stripe nestačí.

Nové objednávky Premium jsou ve výchozím stavu vypnuté. Správce je zapne v Fresh Community → Premium pro testovací/živý režim až po ověření plateb a dostupnosti služeb. Při aktivním legacy ALF je nutné potvrdit, že nedojde k dvojímu vytvoření předplatného. Stávající členství zůstávají čitelná a žádný jejich billing se nemění.

## 0.2.26
Fresh Subscriptions integrace, ruční Premium v detailu člena, sloupec Premium, shortcode `[ar_premium_membership]`. Ruční změna nemění fakturaci.

## 0.2.28
Adrenaline Race: marketingová nabídka neaktivního Premium včetně veřejných cen, představení aplikací, odkazu na bezplatný účet a landing page /proc-adrenaline-live-premium/. Aktivní členská část, Stripe a ochrana podstránek se nemění. Neregistrovaný návštěvník si nejdříve vytváří účet stávajícím mechanismem WooCommerce. Ceny v pluginu vycházejí z produktu; plánované aplikace nejsou vydávány za dostupné.

### Buď FIT 0.3.2
Generování využívá standardní POST /v1/engine/run pouze z WP-CLI CRONu (PHP CLI), výsledek se validuje a ukládá přímo ve WordPressu. Není nutné zapínat STORE_PAYLOADS. Starší asynchronní úlohy se nejprve ověří; dokončené bez výsledku se nahradí v rámci stávajících limitů. Nejasný timeout vyžaduje ruční retry. Aktivní Premium je stále povinné. Nastavit serverový WP-CLI CRON každou minutu.

### Buď FIT 0.3.3
Přegenerování jednoho dne v CLI CRONu, původní plán zůstává až do úspěchu. Nový sloupec regen_date se přidá přes dbDelta bez mazání dat. Stejný limit 4 požadavků/den; nejistý timeout vyžaduje ruční potvrzení. Energetická bilance používá uživatelem zadaný celkový denní výdej podle typu dne (běžný jako označená reference), ne smyšlené měření. Úprava pouze energetických referencí zachová jídla. Kompaktní accordion a kcal u každého jídla, bez změny AI Engine.

### Buď FIT 0.3.4
Výchozí celkový denní výdej: zaokrouhlené NNR 2023 Appendix 4 Table 6 (25–50 let, PAL 1.4/1.6/1.8), muž 2350/2700/3050 kcal, žena 1900/2150/2450 kcal. https://pub.norden.org/nord2023-003/appendix.html . Vlastní hodnoty jsou volitelné pro každý typ dne a přepisují pouze jeho referenci. AI dostane hodnotu i zdroj; populační reference není osobní cíl pro hubnutí. Příjem v UI je součet jednotlivých jídel. Zjednodušený plochý layout, bez vnořených karet. Uložené plány ani nastavení se nemažou, AI Engine a CRON zůstávají beze změny.

### Buď FIT 0.3.5
Aktualizace preferencí ukládá frontu dat k nahrazení, původní plán zůstává až do úspěchu. Při změně vyloučených potravin se staré návrhy skryjí (nesmažou). Nové sloupce refresh_json a hidden_json přes dbDelta. Jednoduché šipky a uživatelské stavy; technická diagnostika v Nastavení > Buď FIT. Serverový CLI CRON nezávisle každou minutu: `wp eval 'AR_Bud_Fit::tick();'` s flock; původní WP-Cron zůstává jako fallback. Známé terminální chyby omezeně opakujeme s backoff, nejasný timeout vyžaduje ruční retry. Limit čtyř požadavků/den zachován. Polling rozpozná i nahrazení kompletního plánu. AI Engine beze změny. Produkční zátěžový test je nutný před širší propagací.

### Fresh Community 0.2.30
Zeď: portrétní fotografie ve čtverci s nezkráceným originálem a rozmazaným pozadím. Shorts a rozpoznaná výšková YouTube videa používají stejný čtverec a jediný přehrávač s rozmazaným statickým náhledem. Starší watch odkazy se detekují z náhledu pouze při viditelnosti, s cache a kontrolou oprávnění příspěvku. Nejednoznačné náhledy zůstávají v původním přehrávači. SVG sdílení a zvuk, stav zvuku v aria-pressed. Bez změn navigace, členství, oprávnění nebo dat příspěvků.


## Adrenaline Life – doplňkové aplikace

- **Adrenaline Life TV 0.1.2 (pilot)** – samostatný WordPress plugin pro až 50 programových zdrojů, pět tematických skupin, mobilní AR rozhraní, vizitky autorů, náhodné spuštění bez zvuku po souhlasu a integraci Fresh Core Console, shortcode `[adrenaline_life_tv]`. [Zdroj a návod](apps/adrenaline-life-tv/readme.txt) · [Instalační balíček a manifest](Download/adrenaline-life-tv/). Nejde o součást aktualizačního ZIPu jádra Fresh Community. Zbývá ověřit na WordPressu, včetně reálného přehrávání a souhlasové platformy.
