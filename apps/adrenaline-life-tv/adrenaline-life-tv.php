<?php
/**
 * Plugin Name: Adrenaline Life TV
 * Description: Online videokanály z YouTube na vlastním webu. Shortcode [adrenaline_life_tv].
 * Version: 0.1.3
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Plugin URI: https://www.freshcrackers.cz/
 * Author: Fresh Crackers
 * Author URI: https://www.freshcrackers.cz/
 * Update URI: https://www.freshcrackers.cz/adrenaline-life-tv
 * Fresh Console: yes
 * Fresh Admin Slug: options-general.php?page=adrenaline-life-tv
 * Fresh Icon: dashicons-video-alt3
 * Fresh Description: Online televize a tematické videokanály
 * Fresh Tabs: Nastavení|options-general.php?page=adrenaline-life-tv
 * Text Domain: adrenaline-life-tv
 */
defined('ABSPATH') || exit;

final class Adrenaline_Life_TV {
    const VERSION = '0.1.3';
    const OPTION = 'adrenaline_life_tv_channels';
    const CATALOG_OPTION = 'adrenaline_life_tv_catalog_012';
    const GROUP = 'adrenaline_life_tv_settings';
    const MAX_CHANNELS = 50;
    const MAX_VIDEOS = 150;
    const CHANNEL_URL = 'https://www.youtube.com/@AdrenalineLive';

    public static function boot() {
        add_shortcode('adrenaline_life_tv', [__CLASS__, 'shortcode']);
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'upgrade_catalog'], 5);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('admin_post_altv_add_recommendations', [__CLASS__, 'add_recommendations']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets']);
    }

    public static function themes() {
        return [
            'adrenaline'=>'Adrenalinové sporty', 'mountains'=>'Hory a turistika',
            'travel'=>'Cestování a expedice', 'cycling'=>'Cyklistika',
            'outdoor'=>'Outdoor a survival', 'community'=>'Adrenaline Live', 'other'=>'Ostatní',
        ];
    }

    private static function defaults() {
        // Public YouTube sources; editorial recommendations, not confirmed partners.
        $tomik = ['creator'=>'Tomík na cestách','creator_url'=>'https://www.youtube.com/channel/UCM2y_Dcvp4bp2WvPyE2KOBQ','creator_bio'=>'Dobrodružné cesty, dálkové expedice a život na cestách.'];
        $peto = ['creator'=>'Po horách s Peťom','creator_url'=>'https://www.youtube.com/channel/UCnsuDGz-wNTCPf7yyzg8KQA','creator_bio'=>'Turistika, dálkové treky, ferraty a zkušenosti s outdoorovým vybavením.'];
        $def = ['creator'=>'Deflector Bushcraft','creator_url'=>'https://www.youtube.com/channel/UCa9KJOyvq-1QgdAXEpegIew','creator_bio'=>'Pobyt v přírodě, vandry, táboření a zálesácké dovednosti.'];
        $trail = ['creator'=>'Trail Hunter','creator_url'=>'https://www.youtube.com/channel/UC751XuPbNnQafyMlUO1JgYA','creator_bio'=>'Horská kola, singletraily a návštěvy bikeparků v Česku i zahraničí.'];
        $summit = ['creator'=>'Summit Adventures | Marek Zíka','creator_url'=>'https://www.youtube.com/channel/UCx9ruQmEtrtLoAW0AD-28-A','creator_bio'=>'Horské výstupy, alpské ferraty a dobrodružství ve vysokých horách.'];
        return [
            ['title'=>'Cestování a expedice','theme'=>'travel','credit'=>'Tomík na cestách · Cesty po světě','source'=>'https://www.youtube.com/playlist?list=PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3'] + $tomik,
            ['title'=>'Hory a turistika','theme'=>'mountains','credit'=>'Po horách s Peťom · Stezka Českem','source'=>'https://www.youtube.com/playlist?list=PLgn_isgHaA0K2UrB6qv5o2IQYflBPPd7-'] + $peto,
            ['title'=>'Cyklistika – expedice','theme'=>'cycling','credit'=>'Tomík na cestách · Na kole do Gruzie a zpět','source'=>'https://www.youtube.com/playlist?list=PLTEd1C6fN50wzS3NKFn99Nc0Peqd_dV6q'] + $tomik,
            ['title'=>'Adrenalinové sporty – ferraty','theme'=>'adrenaline','credit'=>'Po horách s Peťom · Via ferrata','source'=>'https://www.youtube.com/playlist?list=PLgn_isgHaA0Jwj1XQTqqjiF2qyw0Ugaw4'] + $peto,
            ['title'=>'Outdoor a survival','theme'=>'outdoor','credit'=>'Deflector Bushcraft · Redakční výběr','source'=>"https://www.youtube.com/watch?v=y_7w8JbQny8\nhttps://www.youtube.com/watch?v=AY18GcgunJg\nhttps://www.youtube.com/watch?v=oT9on7NiRnA"] + $def,
            ['title'=>'Cyklistika – traily a bikeparky','theme'=>'cycling','credit'=>'Trail Hunter · Redakční výběr','source'=>"https://www.youtube.com/watch?v=F3klS7ZQqNQ\nhttps://www.youtube.com/watch?v=yEqWCw0YjAg\nhttps://www.youtube.com/watch?v=ixLUEUzXCfQ"] + $trail,
            ['title'=>'Adrenalinové sporty – horské výstupy','theme'=>'adrenaline','credit'=>'Summit Adventures | Marek Zíka · Redakční výběr','source'=>"https://www.youtube.com/watch?v=r21giMazuTU\nhttps://www.youtube.com/watch?v=AxlrYBuxSso"] + $summit,
        ];
    }

    // Only canonical YouTube channel URLs; no remote image or profile requests.
    public static function creator_url($raw) {
        if (!is_string($raw)) return '';
        $url = wp_parse_url(trim($raw));
        if (!is_array($url) || strtolower($url['scheme'] ?? '') !== 'https' || !in_array(strtolower($url['host'] ?? ''), ['youtube.com','www.youtube.com','m.youtube.com'], true) || isset($url['user']) || isset($url['pass']) || isset($url['port'])) return '';
        $path = $url['path'] ?? '';
        if (!preg_match('~^/(?:channel/UC[A-Za-z0-9_-]{22}|@[A-Za-z0-9_.-]{3,100})/?$~D', $path)) return '';
        return 'https://www.youtube.com' . rtrim($path,'/');
    }

    // Additive and idempotent: existing custom source, labels and explicit metadata survive.
    public static function merge_catalog($rows, $add_all = false) {
        $rows = is_array($rows) ? array_values(array_slice($rows, 0, self::MAX_CHANNELS)) : [];
        $old_titles = ['Cestování','Hory a turistika','Na kole','Adrenalin a lezení'];
        foreach (self::defaults() as $n => $item) {
            $found = false;
            foreach ($rows as $i => $row) {
                if (!is_array($row)) continue;
                $p = self::parse_source($row['source'] ?? '');
                if (!$p || self::canonical_source($p) !== $item['source']) continue;
                $found = true;
                // Only built-in pilot labels are renamed, not custom labels.
                if (isset($old_titles[$n]) && ($row['title'] ?? '') === $old_titles[$n] && ($row['credit'] ?? '') === $item['credit']) $row['title'] = $item['title'];
                $rows[$i] = $row + $item;
                break;
            }
            if (!$found && ($add_all || $n >= 4) && count($rows) < self::MAX_CHANNELS) $rows[] = $item;
        }
        return $rows;
    }

    public static function upgrade_catalog() {
        if (!current_user_can('manage_options') || get_option(self::CATALOG_OPTION, false)) return;
        $stored = get_option(self::OPTION, null);
        // An explicitly empty installation remains empty until the administrator adds sources.
        if (is_array($stored) && $stored) update_option(self::OPTION, self::merge_catalog($stored));
        update_option(self::CATALOG_OPTION, true, false);
    }

    public static function add_recommendations() {
        if (!current_user_can('manage_options')) wp_die('Nemáte oprávnění.');
        check_admin_referer('altv_add_recommendations');
        update_option(self::OPTION, self::merge_catalog(self::channels(), true));
        wp_safe_redirect(admin_url('options-general.php?page=adrenaline-life-tv'));
        exit;
    }

    public static function channels() {
        $items = get_option(self::OPTION, self::defaults());
        return is_array($items) ? array_values(array_slice($items, 0, self::MAX_CHANNELS)) : [];
    }

    /**
     * Accept a playlist ID, video ID, or HTTPS YouTube URL only.
     * Return a normalized descriptor or null; never fetch URLs server-side.
     */
    public static function parse_item($raw) {
        $raw = trim((string)$raw);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/D', $raw)) return ['video', $raw];
        if (preg_match('/^(PL|UU|UULF|UUSH|OLAK5uy_|FL|LL|RD)[A-Za-z0-9_-]{10,100}$/D', $raw)) return ['playlist', $raw];
        $url = wp_parse_url($raw);
        if (!is_array($url) || strtolower($url['scheme'] ?? '') !== 'https' || isset($url['user']) || isset($url['pass']) || isset($url['port'])) return null;
        $host = strtolower($url['host'] ?? '');
        if (!in_array($host, ['youtube.com','www.youtube.com','m.youtube.com','youtu.be','www.youtube-nocookie.com'], true)) return null;
        $path = $url['path'] ?? '';
        $q = [];
        parse_str($url['query'] ?? '', $q);
        if (isset($q['list']) && is_string($q['list']) && preg_match('/^[A-Za-z0-9_-]{12,110}$/D', $q['list'])) return ['playlist', $q['list']];
        $video = '';
        if ($host === 'youtu.be') $video = trim($path, '/');
        elseif ($path === '/watch' && isset($q['v']) && is_string($q['v'])) $video = $q['v'];
        elseif (preg_match('~^/(?:embed|shorts|live)/([A-Za-z0-9_-]{11})/?$~D', $path, $m)) $video = $m[1];
        return preg_match('/^[A-Za-z0-9_-]{11}$/D', $video) ? ['video', $video] : null;
    }

    /**
     * One playlist or a list of individual video links, one per line.
     * Keeping one playlist per channel makes its upkeep independent of WordPress.
     */
    public static function parse_source($raw) {
        if (!is_string($raw) || strlen($raw) > 40000) return null;
        $lines = preg_split('/\R/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
        if (!$lines || count($lines) > self::MAX_VIDEOS) return null;
        $videos = [];
        foreach ($lines as $line) {
            if (trim($line) === '') continue;
            $item = self::parse_item($line);
            if (!$item) return null;
            if ($item[0] === 'playlist') {
                if (count($lines) !== 1) return null;
                return ['kind'=>'playlist','ids'=>[$item[1]]];
            }
            $videos[$item[1]] = true;
        }
        return $videos ? ['kind'=>'videos','ids'=>array_keys($videos)] : null;
    }

    private static function canonical_source($parsed) {
        if ($parsed['kind'] === 'playlist') return 'https://www.youtube.com/playlist?list=' . $parsed['ids'][0];
        return implode("\n", array_map(static function ($id) { return 'https://www.youtube.com/watch?v=' . $id; }, $parsed['ids']));
    }

    public static function sanitize($input) {
        if (!is_array($input)) return self::channels();
        $result = [];
        foreach (array_slice($input, 0, self::MAX_CHANNELS) as $index => $row) {
            if (!is_array($row)) continue;
            $title = sanitize_text_field(is_string($row['title'] ?? null) ? $row['title'] : '');
            $credit = sanitize_text_field(is_string($row['credit'] ?? null) ? $row['credit'] : '');
            $source = is_string($row['source'] ?? null) ? trim($row['source']) : '';
            if ($title === '' && $source === '') continue;
            $parsed = self::parse_source($source);
            if ($title === '' || !$parsed) {
                add_settings_error(self::OPTION, 'altv-invalid', sprintf('Kanál %d: doplňte název a jeden playlist nebo maximálně 150 platných odkazů na videa. Změny nebyly uloženy.', (int)$index + 1));
                return self::channels();
            }
            $theme = is_string($row['theme'] ?? null) ? $row['theme'] : 'other';
            $creator = sanitize_text_field(is_string($row['creator'] ?? null) ? $row['creator'] : '');
            $bio = sanitize_text_field(is_string($row['creator_bio'] ?? null) ? $row['creator_bio'] : '');
            $creator_raw = is_string($row['creator_url'] ?? null) ? trim($row['creator_url']) : '';
            $creator_url = self::creator_url($creator_raw);
            if ($creator_raw && !$creator_url) {
                add_settings_error(self::OPTION, 'altv-invalid-creator', sprintf('Kanál %d: použijte platný HTTPS odkaz na YouTube profil tvůrce. Změny nebyly uloženy.', (int)$index + 1));
                return self::channels();
            }
            $result[] = ['title'=>$title, 'credit'=>$credit, 'source'=>self::canonical_source($parsed),
                'theme'=>array_key_exists($theme,self::themes()) ? $theme : 'other',
                'creator'=>$creator,'creator_bio'=>$bio,'creator_url'=>$creator_url];
        }
        return $result;
    }

    public static function register_settings() {
        register_setting(self::GROUP, self::OPTION, ['type'=>'array','sanitize_callback'=>[__CLASS__,'sanitize'],'default'=>self::defaults()]);
    }

    public static function menu() {
        add_options_page('Adrenaline Life TV', 'Adrenaline Life TV', 'manage_options', 'adrenaline-life-tv', [__CLASS__,'settings_page']);
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) return;
        $rows = self::channels();
        ?>
        <div class="wrap">
          <h1>Adrenaline Life TV</h1>
          <p>Shortcode: <code>[adrenaline_life_tv]</code> &nbsp;·&nbsp; <a href="<?php echo esc_url(self::CHANNEL_URL); ?>" target="_blank" rel="noopener noreferrer">Náš YouTube kanál</a></p>
          <p>Spravujete <?php echo esc_html(count($rows)); ?> z <?php echo esc_html(self::MAX_CHANNELS); ?> tematických kanálů. Do každého vložte jeden veřejný či neveřejně sdílený (unlisted) playlist, nebo až 150 odkazů na jednotlivá videa (jeden na řádek). Soukromá videa nepůjdou přehrát. Samotný odkaz na profil @tvůrce nestačí; použijte odkaz na jeho playlist.</p>
          <p><strong>Pilot:</strong> Před veřejným nasazením zkontrolujte obsah a přehratelnost předvyplněných externích zdrojů. Nejde o potvrzená partnerství. Nevyužívaný řádek vymažte (název i zdroj).</p>
          <p>Automatický výběr a přehrávání bez zvuku proběhne pouze po povolení YouTube v Complianz a až je přehrávač viditelný. Jinak návštěvník vybere přehrávání ručně.</p>
          <form action="admin-post.php" method="post">
            <input type="hidden" name="action" value="altv_add_recommendations">
            <?php wp_nonce_field('altv_add_recommendations'); submit_button('Doplnit doporučené pořady a vizitky', 'secondary', 'submit', false); ?>
          </form>
          <?php settings_errors(self::OPTION); ?>
          <form action="options.php" method="post">
            <?php settings_fields(self::GROUP); ?>
            <?php for ($i=0; $i<self::MAX_CHANNELS; $i++):
                $row = $rows[$i] ?? [];
                $name = self::OPTION . '[' . $i . ']';
                if ($i === count($rows)) {
                    echo '<details style="max-width:890px;margin:12px 0"><summary style="cursor:pointer;font-weight:600">Přidat další kanály</summary>';
                }
            ?>
            <details style="max-width:850px;background:#fff;border:1px solid #dcdcde;margin:10px 0;padding:14px 18px">
              <summary style="cursor:pointer;font-weight:600"><?php echo esc_html($row['title'] ?? ('Přidat kanál ' . ($i+1))); ?></summary>
              <p><label>Název<br><input type="text" class="regular-text" name="<?php echo esc_attr($name . '[title]'); ?>" value="<?php echo esc_attr($row['title'] ?? ''); ?>"></label></p>
              <p><label>Autor / zdroj (volitelné)<br><input type="text" class="regular-text" name="<?php echo esc_attr($name . '[credit]'); ?>" value="<?php echo esc_attr($row['credit'] ?? ''); ?>"></label></p>
              <p><label>Téma<br><select name="<?php echo esc_attr($name . '[theme]'); ?>">
                <?php foreach (self::themes() as $key=>$label): ?><option value="<?php echo esc_attr($key); ?>" <?php selected($row['theme'] ?? 'other',$key); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
              </select></label></p>
              <p><label>Jméno tvůrce<br><input type="text" class="regular-text" name="<?php echo esc_attr($name . '[creator]'); ?>" value="<?php echo esc_attr($row['creator'] ?? ''); ?>"></label></p>
              <p><label>Odkaz na YouTube profil tvůrce<br><input type="url" class="regular-text" name="<?php echo esc_attr($name . '[creator_url]'); ?>" value="<?php echo esc_attr($row['creator_url'] ?? ''); ?>"></label></p>
              <p><label>Krátká vizitka tvůrce<br><textarea class="large-text" rows="2" name="<?php echo esc_attr($name . '[creator_bio]'); ?>"><?php echo esc_textarea($row['creator_bio'] ?? ''); ?></textarea></label></p>
              <p><label>YouTube odkazy nebo ID<br><textarea name="<?php echo esc_attr($name . '[source]'); ?>" rows="3" class="large-text code"><?php echo esc_textarea($row['source'] ?? ''); ?></textarea></label></p>
            </details>
            <?php endfor; if (count($rows) < self::MAX_CHANNELS) echo '</details>'; ?>
            <?php submit_button('Uložit kanály'); ?>
          </form>
        </div>
        <?php
    }

    public static function register_assets() {
        wp_register_style('adrenaline-life-tv', plugins_url('assets/tv.css', __FILE__), [], self::VERSION);
        wp_register_script('adrenaline-life-tv', plugins_url('assets/tv.js', __FILE__), [], self::VERSION, true);
    }

    public static function shortcode() {
        // Also works in Elementor templates where shortcode rendering may be late.
        self::register_assets();
        wp_enqueue_style('adrenaline-life-tv');
        wp_enqueue_script('adrenaline-life-tv');
        $channels = [];
        $creators = [];
        $groups = [];
        $themes = self::themes();
        foreach (self::channels() as $row) {
            if (!is_array($row) || empty($row['title'])) continue;
            $parsed = self::parse_source($row['source'] ?? '');
            if (!$parsed) continue;
            $theme = array_key_exists($row['theme'] ?? 'other',$themes) ? ($row['theme'] ?? 'other') : 'other';
            $creator_url = self::creator_url($row['creator_url'] ?? '');
            $creator = $row['creator'] ?? '';
            $groups[$theme][] = count($channels);
            $channels[] = ['title'=>$row['title'],'credit'=>$row['credit'] ?? '', 'theme'=>$theme,'kind'=>$parsed['kind'],'ids'=>$parsed['ids']];
            if ($creator && $creator_url && !isset($creators[$creator_url])) $creators[$creator_url] = ['name'=>$creator,'bio'=>$row['creator_bio'] ?? '','url'=>$creator_url];

        }
        ob_start(); ?>
        <section class="altv" aria-label="Adrenaline Life TV" data-cmplz="<?php echo (defined('cmplz_version') || defined('CMPLZ_VERSION') || function_exists('cmplz_has_consent') || function_exists('cmplz_get_option')) ? '1' : '0'; ?>">
          <header class="altv-head">
            <div class="altv-brand"><span class="altv-mark" aria-hidden="true">▶</span><strong>ADRENALINE <span>LIFE TV</span></strong></div>
            <a href="<?php echo esc_url(self::CHANNEL_URL); ?>" target="_blank" rel="noopener noreferrer">Náš YouTube kanál ↗</a>
          </header>
          <?php if (!$channels): ?>
            <p class="altv-empty">Připravujeme pro vás nové pořady.</p>
          <?php else: ?>
            <div class="altv-layout">
              <label class="altv-channel-picker">
                <span>Vybrat kanál</span>
                <select class="altv-select">
                  <?php foreach ($themes as $key=>$label): if (empty($groups[$key])) continue; ?>
                  <optgroup label="<?php echo esc_attr($label); ?>">
                    <?php foreach ($groups[$key] as $index): $channel=$channels[$index]; ?>
                    <option value="<?php echo esc_attr($index); ?>" <?php selected($index,0); ?>><?php echo esc_html($channel['title']); ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                  <?php endforeach; ?>
                </select>
              </label>
              <div class="altv-main">
                <div class="altv-screen">
                  <div class="altv-welcome">
                    <div class="altv-welcome-icon" aria-hidden="true">▶</div>
                    <h2 class="altv-welcome-title"><?php echo esc_html($channels[0]['title']); ?></h2>
                    <p>Pusťte si vybraný kanál. Přehrávání zajišťuje YouTube.</p>
                    <button class="altv-start" type="button">Spustit přehrávání</button>
                    <small>Načtením přehrávače se připojíte k YouTube.</small>
                  </div>
                </div>
                <div class="altv-info">
                  <div><h2 class="altv-now"><?php echo esc_html($channels[0]['title']); ?></h2><p class="altv-credit"><?php echo esc_html($channels[0]['credit']); ?></p></div>
                  <a class="altv-source" href="<?php echo esc_url($channels[0]['kind'] === 'playlist' ? 'https://www.youtube.com/playlist?list=' . $channels[0]['ids'][0] : 'https://www.youtube.com/watch?v=' . $channels[0]['ids'][0]); ?>" target="_blank" rel="noopener noreferrer">Otevřít na YouTube ↗</a>
                </div>
                <p class="altv-status" role="status" aria-live="polite"></p>
              </div>
              <aside class="altv-sidebar">
                <h3>Tematické kanály</h3>
                <div class="altv-channel-list">
                <?php foreach ($themes as $key=>$label): if (empty($groups[$key])) continue; ?>
                <h4 class="altv-category"><?php echo esc_html($label); ?></h4>
                <?php foreach ($groups[$key] as $index): $channel=$channels[$index]; ?>
                <button class="altv-channel" type="button" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>" data-index="<?php echo esc_attr($index); ?>">
                  <span class="altv-channel-icon" aria-hidden="true">▶</span><span class="altv-channel-copy"><strong><?php echo esc_html($channel['title']); ?></strong><small><?php echo esc_html($channel['credit']); ?></small></span><span aria-hidden="true" class="altv-chevron">›</span>
                </button>
                <?php endforeach; endforeach; ?>
                </div>
              </aside>
            </div>
            <?php if ($creators): ?>
              <div class="altv-creators">
                <h3>Objevte tvůrce</h3>
                <div class="altv-creator-grid">
                  <?php foreach ($creators as $creator): ?>
                  <article class="altv-creator">
                    <h4><?php echo esc_html($creator['name']); ?></h4>
                    <p><?php echo esc_html($creator['bio']); ?></p>
                    <a href="<?php echo esc_url($creator['url']); ?>" target="_blank" rel="noopener noreferrer">Profil na YouTube ↗</a>
                  </article>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
            <script type="application/json" class="altv-data"><?php echo wp_json_encode($channels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
          <?php endif; ?>
        </section>
        <?php return ob_get_clean();
    }
}

Adrenaline_Life_TV::boot();
