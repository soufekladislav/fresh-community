=== Adrenaline Life TV ===
Contributors: freshcrackers
Stable tag: 0.1.4
Requires at least: 6.4
Requires PHP: 7.4

Pilot: vložení online videokanálů z oficiálního YouTube přehrávače.

== Instalace ==
1. WordPress > Pluginy > Instalace pluginů > Nahrát plugin > vyberte ZIP, aktivujte.
2. Fresh Core > Adrenaline Life TV > Nastavení, nebo Nastavení > Adrenaline Life TV. Zkontrolujte a upravte tematické kanály.
3. Vložte shortcode [adrenaline_life_tv] do stránky (v Elementoru widget Shortcode).
4. Ověřte náhodné spuštění bez zvuku po udělení souhlasu, ruční spuštění, mobil, přepnutí kanálu a opakování playlistu.

== Obsah ==
Jeden kanál = jeden veřejný/unlisted playlist YouTube nebo až 150 jednotlivých
video odkazů, jeden na řádek. Pro stovky videí doporučujeme playlist na YouTube:
aktualizace se promítne bez dalšího importu. Lze použít i playlist jiného autora.
Až 50 programových zdrojů seskupených do tematických kanálů. Odkaz na profil @tvůrce sám o sobě nestačí;
použijte jeho konkrétní playlist. Vymazání názvu i zdroje odstraní daný kanál.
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

* Outdoor a survival – Deflector Bushcraft, 3 videa:
  https://www.youtube.com/watch?v=y_7w8JbQny8
  https://www.youtube.com/watch?v=AY18GcgunJg
  https://www.youtube.com/watch?v=oT9on7NiRnA
* Cyklistika – Trail Hunter, 3 videa:
  https://www.youtube.com/watch?v=F3klS7ZQqNQ
  https://www.youtube.com/watch?v=yEqWCw0YjAg
  https://www.youtube.com/watch?v=ixLUEUzXCfQ
* Adrenalinové sporty – Summit Adventures | Marek Zíka, 2 videa:
  https://www.youtube.com/watch?v=r21giMazuTU
  https://www.youtube.com/watch?v=AxlrYBuxSso

Celkem orientačně 160 položek v sedmi zdrojích a pěti hlavních tématech; počet
položek playlistů se může měnit. Nové zdroje jsou ručně vybraná videa (ne celé
playlisty). Vizitky odkazují na veřejné profily pěti autorů bez tvrzení o spolupráci.
Odkazy byly ověřeny na veřejných stránkách YouTube, nikoliv přehratelnost
všech jednotlivých videí v iframe. Nejedná se o nahraná videa ve WordPressu.
Projděte obsah a ověřte možnost vložení před publikací.
Cizí videa nejsou vlastním obsahem ani potvrzenými partnery.

Nejsou potřeba API klíče, cron, databázové tabulky ani serverové ukládání videí.
Náhodný zdroj se vybere v prohlížeči při načtení shortcode, i při cachování stránky.
Jeden viditelný přehrávač se spustí ztlumeně. S Complianz čeká na souhlas pro YouTube nebo marketing, bez Complianz načte YouTube automaticky. Odvolání souhlasu odstraní iframe.
Pokud prohlížeč autoplay zablokuje, použijte nativní tlačítko přehrávače.
Obsah, reklamy, ovládání, dostupnost a opakování zajišťuje YouTube.
Nevytváříme souběžné přehrávače na pozadí, nenahráváme video na vlastní server.
Nejde o synchronizované 24hodinové živé vysílání ani přesný televizní program.
Sestavy z jednotlivých videí jsou nativní fronty YouTube; pro jisté opakování
celé dramaturgie použijte playlist. Prohlížeč může autoplay zablokovat.
Na produkci ověřte režim cookie/consent dle konfigurace Complianz;
plugin sám nenahrazuje souhlasovou platformu.

== Fresh Core ==
Plugin deklaruje standardní hlavičky Fresh Console, Fresh Admin Slug, Fresh Icon,
Fresh Description a Fresh Tabs. Fresh Core má modul rozpoznat automaticky po instalaci.
Je zachován původní shortcode, nastavení i administrační cesta. Update URI vyhrazuje
identitu pluginu; automatická distribuce přes centrální aktualizační službu není
součástí tohoto vydání. Mobilní zobrazení používá nativní výběr kanálu; na desktopu
je seznam samostatně rolovatelný. Styl AR podle Fresh Community: #9EC415,
#E40058, černá, Poppins (přebírá lokálně načtenou rodinu z webu; fallback Arial).
Na první administraci po aktualizaci se k uloženým neprázdným zdrojům doplní
nové doporučené pořady, metadata katalogu a názvy nezměněných pilotních řádků.
Vlastní zdroje, názvy a výslovně uložená metadata se nepřepisují; prázdná
konfigurace zůstane prázdná. Tlačítko Doplnit doporučené pořady a vizitky doplní
chybějící doporučené položky do limitu 50 bez duplikace identických zdrojů.
 Testovací Short byl odstraněn
jen z výchozích zdrojů nové konfigurace; u již uložených zdrojů jej lze odstranit
vymazáním názvu a zdroje kanálu. Samotné video na YouTube zůstává beze změny.

== Changelog ==
= 0.1.4 =
Aktualizace z Fresh Crackers, kontrola SHA-256, souhlas YouTube přes Complianz. Seznam kanálů na mobilu pod videem, bez veřejných vizitek.

= 0.1.3 =
Lokální Poppins, zalomení kanálů a automatické spuštění při návratu do záběru.

= 0.1.2 =
* AR vizuál: Poppins, černá, zelená #9EC415, růžová #E40058; mobilní 320 px a úzký kontejner.
* Pět témat, sedm zdrojů, pět vizitek; katalogové doplnění bez přepsání vlastního obsahu.
* Náhodný výběr, viditelnost a Complianz před automatickým spuštěním; oficiální API ztlumí přehrávač před spuštěním.
* Testy JS, PHP parseru/shortcode a CI browser testy s mockovaným YouTube (reálný WordPress zatím k ověření).

= 0.1.1 =
* Kompaktní výběr kanálu na mobilu, responzivní rozložení v úzkém kontejneru.
* Rozšíření limitu na 50 zdrojů, seskupení prázdných položek v administraci.
* Hlavičky Fresh Core Console, zachování existujícího nastavení a shortcode.
* Odstranění testovacího Shortu pouze z výchozí konfigurace.

= 0.1.0 =
* Pilotní shortcode, nastavení zdrojů, responzivní přehrávač a tematické kanály.
