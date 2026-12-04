# Adrenaline ZOO 0.1.1

Samostatný plugin pro Fresh Community Premium; [ar_zoo], stránka `/premium/zoo/`, žádný zásah do Hory ani WooCommerce. Obrázek hlavičky a katalogu: https://adrenalinerace.eu/wp-content/uploads/2026/12/zoo.webp. WordPress >= 6.3, PHP >= 8.0, PHP DOM pro automatické parsování HTML, Poppins ze stávajícího webu. Pokud font není na webu načtený, použije se Arial.

## Data
44 výchozích profilů, z toho 14 CZ, 4 SK, 9 DE, 6 PL, 5 HU, 6 AT. Souřadnice jsou orientační; část domovských webů zatím nebyla živě ověřena. Devět rozpisů a šest ceníků bylo ručně založeno z veřejných zdrojů kontrolovaných 2026-12-04. Rozpisy s neznámou výjimkou nebo nepodporovanou syntaxí neoznačujeme jako zavřeno. Otevřeno podle rozpisu nemusí znamenat, že lze ještě vstoupit. OSM hodiny mají vlastní zdroj a datum. Rozpisy starší 90 dnů nezobrazují automatický stav. Jednorázové akce a sezónní ceny mají kontext v textu. Ruční údaje mají přednost před automatikou a nebudou přepisovány.

- OpenStreetMap / Overpass: denní dávky po zemi, nejvýše 100 objektů, nové záznamy jako koncepty k ověření, párování existujících dle OSM ID, názvu či webu a polohy. ODbL, atribuce v aplikaci.
- Obohacení po dvou publikovaných profilech každých 5 minut, opakování po 24 h. Na oficiálním webu hledá odkazy na hodiny, ceny, sociální sítě. Strukturované openingHours pouze z JSON-LD Zoo. Jednoduché jednoznačné dvousloupcové HTML ceníky s měnou; komplikované tabulky, PDF, dynamické ceny bez ručního zadání neimportuje. Složitější OSM opening_hours (PH, vícedílné časy) nevyhodnotí.
- Wikimedia Commons: kategorie konkrétní zoo nebo blízké geotagované fotografie s názvem zoo a města, CC BY / BY-SA 3.0/4.0, autor a licence. Fotky přímo z webu jen ručně s oprávněním. Tři snímky Budapešti připravené z Commons. Původní snímky na externím serveru, žádné kopírování cizích fotografií do mediální knihovny.
- Základní zdroje: https://www.zoopraha.cz/navsteva/oteviraci-doba ; https://www.zoopraha.cz/index.php/navsteva/vstupne ; https://www.zoobrno.cz/oteviraci-doba ; https://www.zoobrno.cz/caste-dotazy ; https://www.zoobrno.cz/snizene-vstupne ; https://zoobojnice.sk/ideme-do-zoo/otvaracie-hodiny/ ; https://zookosice.sk/navsteva-zoo/cennik/ ; https://www.zoobratislava.sk/pre-navstevnikov/otvaracie-hodiny/ ; https://www.zoo-berlin.de/en/tickets-service/opening-hours ; https://zoo.wroclaw.pl/en/prices/ ; https://zoo.wroclaw.pl/en/opening-hours/ ; https://zoobudapest.com/en/tickets-and-passes/prices/ ; https://zoobudapest.com/en/for-visitors/opening-hours/ ; https://www.zoovienna.at/en/zoo-and-visitors/visitor-information/ .

## Instalace
Nahrajte ZIP, aktivujte. Pokud je nastavený Premium root, vznikne podstránka zoo. Existující stránka se nepřepisuje. Admin menu Adrenaline ZOO → Synchronizace: lze spustit dávku nebo vytvořit stránku. Cron serveru může spouštět `wp cron event run --due-now` (z kořene WP); samostatně `wp cron event run arz_enrich_tick` nebo `wp cron event run arz_catalog_daily`. Vyloučit Premium z LiteSpeed Cache. Pro automatické aktualizace umístit ZIP a manifest do https://www.freshcrackers.cz/wp-content/uploads/fresh-crackers/ar-zoo/ . Aktualizační klient kontroluje přesnou URL a SHA-256. WordPress auto-update není nuceně povolen.

## Testy a omezení
PHP syntax, PHP smoke, Node test rozpisu. Lokální PHP nemá DOM; HTML parser v tomto prostředí nebyl runtime testován. Živý WordPress, externí HTTP a browser nebyly testovány. Nejde o úplný ani plně ověřený katalog. Nepřidává počasí, kamery nebo jiné horské funkce.

## 0.1.1
- Jedenáct nových ručně dohledaných míst, doplnění stávajících profilů, fotografie Commons a aktuality. Existující ruční hodnoty mají přednost.
- Zprávy: RSS/Atom, JSON-LD a datované články na webu ZOO. Datum publikace je povinné. Český zdroj používá krátkou citaci; ručně připravené české souhrny se zachovávají. Pro automatické překlady cizích zpráv nastavte vlastní HTTPS LibreTranslate endpoint `ARZ_TRANSLATE_URL` a případně `ARZ_TRANSLATE_KEY` ve wp-config.php nebo použijte serverový filtr `arz_translate_news_cs` vracející pole title/text. Bez překladače ukládáme nový cizojazyčný odkaz, nepředstíráme překlad.
- U obrázku aktuality lze zadat schválenou fotografii, kredit a přesnou URL článku. Pokud chybí, zobrazí se skutečná ilustrační fotografie dané zoo z galerie s označením.
- Galerie doplňuje chybějící fotografie po dávkách; OSM zahrnuje i menší parky a zookoutky. Nové automatické kandidáty je nutné ověřit v administraci před publikací.
