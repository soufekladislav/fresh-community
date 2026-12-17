<?php
/**
 * Plugin Name: Adrenaline Life TV
 * Description: Online videokanály z YouTube na vlastním webu. Shortcode [adrenaline_life_tv].
 * Version: 0.1.1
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
    const VERSION = '0.1.1';
    const OPTION = 'adrenaline_life_tv_channels';
    const GROUP = 'adrenaline_life_tv_settings';
    const MAX_CHANNELS = 50;
    const MAX_VIDEOS = 150;
    const CHANNEL_URL = 'https://www.youtube.com/@AdrenalineLive';

    public static function boot() {
        add_shortcode('adrenaline_life_tv', [__CLASS__, 'shortcode']);
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'register_assets']);
    }

    private static function defaults() {
        // Externí pilotní zdroje, nikoli vlastní tvorba nebo potvrzené partnerství.
        return [
            ['title'=>'Cestování','credit'=>'Tomík na cestách · Cesty po světě','source'=>'https://www.youtube.com/playlist?list=PLTEd1C6fN50xwhBvMoGlqZibdRxcrwko3'],
            ['title'=>'Hory a turistika','credit'=>'Po horách s Peťom · Stezka Českem','source'=>'https://www.youtube.com/playlist?list=PLgn_isgHaA0K2UrB6qv5o2IQYflBPPd7-'],
            ['title'=>'Na kole','credit'=>'Tomík na cestách · Na kole do Gruzie a zpět','source'=>'https://www.youtube.com/playlist?list=PLTEd1C6fN50wzS3NKFn99Nc0Peqd_dV6q'],
            ['title'=>'Adrenalin a lezení','credit'=>'Po horách s Peťom · Via ferrata','source'=>'https://www.youtube.com/playlist?list=PLgn_isgHaA0Jwj1XQTqqjiF2qyw0Ugaw4'],
        ];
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
            $result[] = ['title'=>$title, 'credit'=>$credit, 'source'=>self::canonical_source($parsed)];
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
        foreach (self::channels() as $row) {
            if (!is_array($row) || empty($row['title'])) continue;
            $parsed = self::parse_source($row['source'] ?? '');
            if (!$parsed) continue;
            $channels[] = ['title'=>$row['title'],'credit'=>$row['credit'] ?? '', 'kind'=>$parsed['kind'],'ids'=>$parsed['ids']];
        }
        ob_start(); ?>
        <section class="altv" aria-label="Adrenaline Life TV">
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
                  <?php foreach ($channels as $index => $channel): ?>
                  <option value="<?php echo esc_attr($index); ?>"><?php echo esc_html($channel['title']); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <div class="altv-main">
                <div class="altv-screen">
                  <div class="altv-welcome">
                    <div class="altv-welcome-icon" aria-hidden="true">▶</div>
                    <h2><?php echo esc_html($channels[0]['title']); ?></h2>
                    <p>Pusťte si vybraný kanál. Přehrávání zajišťuje YouTube.</p>
                    <button class="altv-start" type="button">Spustit přehrávání</button>
                    <small>Spuštěním se připojíte k YouTube (třetí strana).</small>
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
                <?php foreach ($channels as $index => $channel): ?>
                <button class="altv-channel" type="button" aria-pressed="<?php echo $index === 0 ? 'true' : 'false'; ?>" data-index="<?php echo esc_attr($index); ?>">
                  <span class="altv-channel-icon" aria-hidden="true">▶</span><span class="altv-channel-copy"><strong><?php echo esc_html($channel['title']); ?></strong><small><?php echo esc_html($channel['credit']); ?></small></span><span aria-hidden="true" class="altv-chevron">›</span>
                </button>
                <?php endforeach; ?>
                </div>
              </aside>
            </div>
            <script type="application/json" class="altv-data"><?php echo wp_json_encode($channels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
          <?php endif; ?>
        </section>
        <?php return ob_get_clean();
    }
}

Adrenaline_Life_TV::boot();
