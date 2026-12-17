=== Adrenaline Life TV ===
Contributors: freshcrackers
Stable tag: 0.1.0
Requires at least: 6.4
Requires PHP: 7.4

Pilot: vložení online videokanálů z oficiálního YouTube přehrávače.

== Instalace ==
1. WordPress > Pluginy > Instalace pluginů > Nahrát plugin > vyberte ZIP, aktivujte.
2. Nastavení > Adrenaline Life TV. Zkontrolujte a upravte tematické kanály.
3. Vložte shortcode [adrenaline_life_tv] do stránky (v Elementoru widget Shortcode).
4. Na stránce klikněte na Spustit přehrávání; ověřte mobil, přepnutí kanálu, poslední video a návrat na začátek playlistu.

== Obsah ==
Jeden kanál = jeden veřejný/unlisted playlist YouTube nebo až 150 jednotlivých
video odkazů, jeden na řádek. Pro stovky videí doporučujeme playlist na YouTube:
aktualizace se promítne bez dalšího importu. Lze použít i playlist jiného autora.
Až 12 tematických kanálů. Vymazání názvu i zdroje odstraní daný kanál.
Odkaz https://www.youtube.com/@AdrenalineLive zůstává u značky.
Pro vlastní kanál vytvořte playlist a vložte jeho URL do volného řádku.

Předvyplněné pilotní zdroje (zjištěné 17. 12. 2026):
* Cesty po světě – Tomík na cestách, 72 položek:
  https://www.youtube.com/playlist?list=PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3
* Stezka Českem – Po horách s Peťom, 41 položek:
  https://www.youtube.com/playlist?list=PLgn_isgHaA0K2UrB6qv5o2IQYflBPPd7-
* Na kole do Gruzie a zpět – Tomík na cestách, 32 položek:
  https://www.youtube.com/playlist?list=PLTEd1C6fN50wzS3NKFn99Nc0Peqd_dV6q
* Via ferrata – Po horách s Peťom, 7 položek:
  https://www.youtube.com/playlist?list=PLgn_isgHaA0Jwj1XQTqqjiF2qyw0Ugaw4
* Test – náš jediný aktuální Short:
  https://www.youtube.com/shorts/T0Q1qKXPFw4

Celkem orientačně 153 položek v pěti zdrojích; počet se může změnit.
Odkazy byly ověřeny na veřejných stránkách YouTube, nikoliv přehratelnost
všech jednotlivých videí v iframe. Nejedná se o 153 nahraných videí ve WordPressu.
Projděte obsah a ověřte možnost vložení před publikací.
Cizí videa nejsou vlastním obsahem ani potvrzenými partnery.

Nejsou potřeba API klíče, cron, databázové tabulky ani serverové ukládání videí.
Přehrávač se načte až po kliknutí návštěvníka. Obsah, reklamy, ovládání,
dostupnost, automatické přehrávání a opakování zajišťuje YouTube.
Nejde o synchronizované 24hodinové živé vysílání ani přesný televizní program.
Sestavy z jednotlivých videí jsou nativní fronty YouTube; pro jisté opakování
celé dramaturgie použijte playlist. Prohlížeč může autoplay zablokovat.
Na produkci ověřte režim cookie/consent dle konfigurace Complianz;
plugin sám nenahrazuje souhlasovou platformu.

== Changelog ==
= 0.1.0 =
* Pilotní shortcode, nastavení zdrojů, responzivní přehrávač a tematické kanály.
