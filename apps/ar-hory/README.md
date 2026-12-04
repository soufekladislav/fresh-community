# Adrenaline Hory – Premium (0.2.5)

Samostatný plugin pro WordPress a **Fresh Community 0.2.25+**. Aplikace se připojí ke stávajícímu Premium, neřeší vlastní platby, role ani předplatné.

## Instalace

1. Ve WordPressu **Pluginy → Instalace pluginů → Nahrát plugin** vyber `ar-hory-0.2.5.zip` a aktivuj.
2. Po aktivaci vznikne nabídka **Adrenaline Hory** s ukázkovými českými areály. Každý lze upravit či přidat nový.
3. Pokud už existuje nadřazená stránka `/premium/`, vytvoří se její podstránka **Hory** s obsahem `[ar_hory]` — **bez přepisování existujících stránek**.
4. Pokud Premium ještě není nastavené, otevři **Adrenaline Hory → Nastavení a synchronizace**, po nastavení Premium klikni na **Vytvořit chybějící stránku**.
5. U již existující stránky `/premium/hory/` vlož do Elementoru widget **Shortcode** s `[ar_hory]` (plugin na existující obsah nesahá).
6. Zkontroluj **Fresh Community → Premium**, aktuální placené členství a viditelnost karty „Adrenaline Hory“.
7. **LiteSpeed Cache:** vyluč `/premium/` včetně potomků, následně vyprázdni cache. Premium obsah nesmí být veřejně cachovaný.

## Verze 0.2.3

- Katalog sedmi zemí, včetně Polska (pět nových středisek). Kliknutí na „Zobrazit informace“ v mapě přesune uživatele přímo na profil.
- Denní import OpenSkiData (ODbL): délky zelených, modrých, červených, černých a dalších mapovaných sjezdovek, výšky a lanovky. Pouze jednoznačné přiřazení podle názvu, země a polohy; nejde o stav otevření. Otevřený export odvozených dat: `/wp-json/arh/v1/open-terrain`.
- Ceníky: tři doložené výchozí ceny, další automaticky jen při jednoznačném aktuálním ceníku dospělého na jeden den. Ručně zadané ceny s platností mají přednost. Dynamické, PDF nebo nejednoznačné ceníky zůstávají jako odkazy.
- Facebook: oficiální časová osa stránky, načtení až po kliknutí; Instagram odkaz. Počet příspěvků, fotografie a dostupnost řídí Facebook. Je-li dostupné RSS/Atom oficiálního webu, zobrazí se až tři poslední datované novinky. Fotografie se nekopírují do databáze.
- Počasí: MET Norway (model, nikoli hlášení sněhu); sněhové údaje pouze od skutečných zdrojů.
- Automatický import vyžaduje WP-Cron, dostupné HTTPS zdroje, PHP DOM/XML pro HTML/RSS, zlib pro případný gzip. Zdroje mohou měnit strukturu a blokovat přístup. Živý test proběhne po instalaci; lokální smoke testy nepředstavují staging.
- Aktualizace: ZIP a manifest publikovat společně na `https://www.freshcrackers.cz/wp-content/uploads/fresh-crackers/ar-hory/`. Manifest obsahuje SHA-256; instalace ověřuje integritu balíčku.

## Původní funkce (historie 0.1.0)

- Mapa českých lyžařských areálů (Leaflet 1.9.4 + OpenStreetMap), výběr bodu na mapě nebo v seznamu.
- Okamžité vyhledávání názvu/pohoří a filtr provozu, mobilní rozložení.
- Detail areálu se zdrojem, časem hlášení, sněhem v cm a počty otevřených sjezdovek/lanovek — **pouze pokud jsou údaje k dispozici**.
- Stránky oficiálních webkamer a zpravodajství; volitelný přímý obraz kamery nebo vložený přehrávač **pouze když existuje veřejně použitelná URL a oprávnění**.
- Správa areálů, polohy a zdrojů ve WordPress administraci.
- Výchozí katalog 7 lokalit v ČR; souřadnice jsou **orientační body areálů** (nikoli hranice sjezdovek).
- Volitelná automatická hodinová synchronizace **schválených JSON API** přes WordPress WP-Cron. Správce může spustit ručně.
- Fresh Community karta `ar-hory`: existující placeholder se nahradí stavem `available` bez duplicit.
- Serverové ověření Premium přes `ARC_Premium::can_open()`; nepřidává bezplatný pilot ani vlastní placený scope.

## Omezení verze 0.1.0

- **Žádný skiareál nemá automatické živé sněhové hodnoty bez připojeného datového zdroje.** Ukázková instalace obsahuje odkazy na webkamery a provozovatele, nikoli domnělé centimetrové hodnoty.
- Automatické parsování HTML třetích stran, kopírování webcam streamů a přebírání dat OnTheSnow/Holidayinfo **není součástí**. Pro takové zdroje je nutno vyřešit kompatibilní API nebo oprávnění/licenci.
- Externí weby nemusí povolit vložení kamery (`X-Frame-Options`, CSP), proto vždy zůstává odkaz na originál.
- Přímý obrázek kamery a `iframe` se nastavují ručně jen při výslovném oprávnění. Připojením kamery může prohlížeč kontaktovat třetí stranu.
- Větší provoz vyžaduje smluvního poskytovatele mapových dlaždic; veřejný OSM tile server není určen pro neomezené zatěžování.
- WP-Cron běží při návštěvě webu (nebo přes nastavený serverový cron); není garantovaná přesnost aktualizace na minutu.
- Skutečné přihlášení/Stripe, Elementor, LiteSpeed a načítání konkrétních kamer je nutné otestovat na stagingu.

## Datový formát pro vlastní JSON API

V administraci konkrétního areálu vyplň **Volitelné JSON API zdroje**. Používej pouze HTTPS endpointy, které má provozovatel či partner povoleny k využití. Endpoint musí vracet HTTP 200, hlavičku `application/json`, objekt JSON:

```json
{
  "status": "open",
  "snow_cm": 35,
  "slopes_open": 4,
  "slopes_total": 9,
  "lifts_open": 2,
  "lifts_total": 5,
  "updated_at": "2026-12-02T07:00:00+01:00"
}
```

**Výše uvedená čísla jsou pouze fiktivní příklad schématu, nikoli informace o konkrétním areálu.**

- `status`: `unknown`, `open`, `partial`, `closed`.
- Číselné položky jsou nezáporná celá čísla (max 1000). Neznámé položky lze vynechat.
- `updated_at` je ISO-8601 čas **skutečného hlášení od zdroje**. Pokud chybí, aplikace čas nevymýšlí a stav označí jako bez času.
- Automatickou synchronizaci provádí server. Odpověď je omezena na 128 KiB, timeout 8 s, max 2 přesměrování; WordPress blokuje nebezpečné cíle přes `wp_safe_remote_get`.
- Při selhání se starší uložené údaje nepřepisují; po 48 hodinách od času hlášení je aplikace označí jako staré.
- JSON zdroj **nesmí vyžadovat veřejný přístupový token v URL**, pokud by mohl uniknout v logu či administraci. Soukromé autentizační integrace budou oddělené adaptéry.

## Integrační body

- PHP třída `ARH_Hory` v `ar-hory.php`.
- Shortcode `[ar_hory]`.
- Filtr `arc_premium_apps` se stejnojmenným klíčem `ar-hory`.
- `ARC_Premium::can_open($user_id)` – jediná autorita pro otevření placené aplikace.
- CPT `arh_resort` je **neverejný**; údaje se renderují pouze uvnitř placeného shortcode.
- Žádné REST rozhraní se sněhovými daty (neobchází serverovou Premium kontrolu).
- WP-Cron hook `arh_update_feeds_hourly`.
- Nezasahuje do databázových tabulek, rolí, Stripe ani konfigurace Fresh Community.

## QA před produkcí

1. Administrátor vidí aplikaci bez platby; platící uživatel ji vidí také.
2. Nepřihlášený a neplatící uživatel nevidí obsah aplikace a je odkloněn na Premium.
3. S veřejnou LiteSpeed cache není možné získat HTML Premium obsahu jiného účtu.
4. Stránka `/premium/hory/` funguje v Elementoru i bez něj, mapa se načítá na PC a mobilu.
5. Kliknutí na bod, hledání, filtr a přímé odkazy fungují v prohlížečích Chrome/Firefox/Safari.
6. Žádné sněhové hodnoty se neukážou pro zdroj bez dat; stará data jsou označená.
7. JSON feed, ruční obnova, chybová odpověď, neplatná data a přesnost času hlášení.
8. V administraci jsou ověřená práva k použití každé vložené kamery; u ostatních je pouze odkaz.

## Lokální kontroly

```bash
php -l ar-hory.php
node --check assets/app.js
php tests/smoke.php
```

### Licence mapy

Leaflet je open-source knihovna (BSD-2-Clause); při distribuci webu se Leaflet načítá z veřejného CDN a jeho licence se řídí publikovanou verzí. Mapová data/tile podklad mají atribuci **© OpenStreetMap contributors**. Pro produkční výkon, GDPR/cookies a podmínky licencovaných kamer proveď individuální kontrolu.

## 0.2.0
38 výchozích areálů (27 CZ/SK dohromady, 11 dalších), orientační polohy. Nové položky mají základní web, nikoli ověřený odkaz na kameru. OSM Overpass jednou denně přidává koncepty k ověření, země rotují; ODbL atribuce a povinnosti při distribuci odvozené databáze. MET Norway Locationforecast poskytuje modelovou teplotu, vítr a srážky, nikoli měřený sníh; hodinové dávky po 12 položkách, respektování Expires, žádný placený klíč. Skutečné hlášení areálu nadále přes autorizovaný JSON nebo ruční administraci. Národní staniční adaptéry nejsou součástí tohoto vydání. Poppins se použije, pokud jej načítá web. Test na stagingu a reálné HTTP požadavky nutno ověřit. Aktualizace zachovává stávající areály a stránky.

## 0.2.4
ČHMÚ denní sníh v okolí (CC BY 4.0), automatická fronta `arh_live_tick`, živé náhledy Foto-Webcam.eu, mapa OpenSnowMap, odstranění filtru provozu a Facebook timeline. Aktualizace sněhu na serveru, snímky přímo od poskytovatele; přímé fotografie ze sociálních sítí nejsou garantované.

## 0.2.5
Fotogalerie Wikimedia Commons (CC BY/BY-SA, autor a licence u snímku); samostatná od živých kamer. Fronta `arh_gallery_tick` dva areály za pět minut, obnovování po 30 dnech, žádné placené API. Výchozí fotografie Flachau ověřené na Commons; další fotky přibývají po spuštění cronu, relevance je heuristická. 11 nových rakouských profilů, bez přepisu existujících polí. Odstranění duplicitních sociálních odkazů.

### 0.2.6
Země omezuje nabídku pohoří; neplatná volba se vynuluje. Zoom kolečkem je aktivní na obou mapách. Karty zobrazují dostupnou vlastní nebo licencovanou fotografii, s kreditem a odkazem na licenci v detailu; bez fotografie zůstane kompaktní karta. Commons import má druhý pokus se širším geografickým rozsahem.
Ceníky: strukturované ceny 1–7 dnů (dospělý, mládež, dítě, senior, pokud uvedeno), tarif a zdroj. Parser bere pouze jednoznačné HTML tabulky s měnou a aktuální sezónou; nepřebírá PDF/JS rezervace, nejasné skupinové/sportovní tarify. U dat bez platného zdroje zůstává odkaz. Ruční cena má přednost. Výchozí ceníky Benecko a Saalbach podle stránek provozovatelů kontrolovaných 2026-12-04.
