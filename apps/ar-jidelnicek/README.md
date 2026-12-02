# AR Jídelníček 0.3.0 – Buď FIT

Samostatný update původního pluginu `ar-jidelnicek/ar-jidelnicek.php`. Fresh Community 0.2.25+ povinná. Staré tabulky `arj_week_plans`, `arj_legacy_plans` se nemažou ani nepřepisují; nová tabulka `arj_bud_fit` ukládá preference, aktuální 7denní plán, stav asynchronní úlohy a záznam ranního oznámení. Bez evidence konzumace nebo nové historie.

1. Nainstalovat Fresh Community a AR Jídelníček (přepsat existující plugin, nevytvářet druhý).
2. Nastavení → Buď FIT: API klíč pro samostatnou aplikaci nebo konstanta AR_BUD_FIT_API_KEY v wp-config.php. Klíč se nevrací do klienta. Test směrování není placený test generování.
3. Na /premium/jidelnicek/ zachovat [ar_jidelnicek]. Na /premium/ [ar_live_premium].
4. Skutečný cron každou minutu (např. WP-CLI wp cron event run --due-now --path=/cesta/k/wordpressu); zamezit překryvu procesů pomocí flock. WordPress cron závisí na návštěvnosti, pokud není nahrazen serverovým cronem. WP timezone Europe/Prague.
5. Otestovat jako správce, poté jako aktivní předplatitel: první 7 dní, změna konkrétního dne, doplnění osmého dne, denní notifikace po 6:00, ukončené členství. Výchozí limit 4 odeslání AI úloh na uživatele a den; odhadovaný rozpočet úlohy 0.08 USD za více dnů / 0.02 USD za jeden den. Po nejistém POST neprobíhá slepé automatické opakování.
6. Vypnout piloty, vyloučit Premium z LiteSpeed cache a vymazat starou cache.

Pouze orientační inspirace pro dospělé. Před publikací ověř souhlasy, podmínky zpracování dat AI Engine a dobu uchovávání jeho úloh; nastavení se předává bez jména, e-mailu nebo ID uživatele. Uživatel může vypnout aplikaci a odstranit nové lokální údaje. Historická data mají vlastní retenční pravidla; žádné mazání starých tabulek. Živé AI volání a Stripe nebyly provedeny v CI.
