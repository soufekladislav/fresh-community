<?php
/**
 * Standalone Fresh Subscriptions updater. Its only trust root is the dedicated
 * Fresh Crackers HTTPS release directory, with a pinned SHA-256 per version.
 */
defined( 'ABSPATH' ) || exit;
final class FS_Updates {
	const HOST = 'www.freshcrackers.cz';
	const BASE = 'https://www.freshcrackers.cz/wp-content/uploads/fresh-crackers/fresh-subscriptions/';
	private static $release = null;

	public static function boot() {
		add_filter( 'update_plugins_' . self::HOST, array( __CLASS__, 'check' ), 10, 4 );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'verified_download' ), 10, 4 );
	}

	private static function is_trusted( $url ) {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& 'https' === ( $parts['scheme'] ?? '' )
			&& self::HOST === strtolower( (string) ( $parts['host'] ?? '' ) )
			&& ( ! isset( $parts['port'] ) || 443 === (int) $parts['port'] )
			&& 0 === strpos( (string) ( $parts['path'] ?? '' ), '/wp-content/uploads/fresh-crackers/fresh-subscriptions/' )
			&& ! isset( $parts['user'] )
			&& ! isset( $parts['pass'] )
			&& ! isset( $parts['query'] )
			&& ! isset( $parts['fragment'] );
	}

	private static function manifest() {
		if ( null !== self::$release ) {
			return self::$release ?: false;
		}
		$cached = get_transient( 'fs_update_manifest_v1' );
		if ( 'unavailable' === $cached ) { self::$release = false; return false; }
		if ( is_array( $cached ) ) {
			self::$release = $cached;
			return $cached;
		}
		$response = wp_safe_remote_get( self::BASE . 'manifest.json', array( 'timeout' => 8, 'redirection' => 0, 'headers' => array( 'Accept' => 'application/json' ) ) );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			self::$release = false;
			set_transient( 'fs_update_manifest_v1', 'unavailable', 5 * MINUTE_IN_SECONDS );
			return false;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || 'fresh-subscriptions' !== ( $data['slug'] ?? '' )
			|| empty( $data['version'] ) || ! preg_match( '/^\d+\.\d+\.\d+(?:[-.][a-zA-Z0-9.-]+)?$/', (string) $data['version'] )
			|| empty( $data['package'] ) || ! self::is_trusted( (string) $data['package'] )
			|| ! preg_match( '/^[0-9a-f]{64}$/i', (string) ( $data['sha256'] ?? '' ) ) ) {
			self::$release = false;
			set_transient( 'fs_update_manifest_v1', 'unavailable', 5 * MINUTE_IN_SECONDS );
			return false;
		}
		self::$release = $data;
		set_transient( 'fs_update_manifest_v1', $data, 15 * MINUTE_IN_SECONDS );
		return $data;
	}

	public static function check( $response, $plugin_data, $plugin_file, $locales ) {
		if ( plugin_basename( FRESH_SUBSCRIPTIONS_FILE ) !== $plugin_file ) {
			return $response;
		}
		$release = self::manifest();
		if ( ! $release || version_compare( $release['version'], FRESH_SUBSCRIPTIONS_VERSION, '<=' ) ) {
			return false;
		}
		return array(
			'id' => 'https://' . self::HOST . '/fresh-subscriptions',
			'slug' => 'fresh-subscriptions',
			'version' => $release['version'],
			'package' => $release['package'],
			'url' => 'https://' . self::HOST . '/',
			'requires_php' => '8.0',
			'autoupdate' => false,
		);
	}

	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || 'fresh-subscriptions' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::manifest();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name' => 'Fresh Subscriptions',
			'slug' => 'fresh-subscriptions',
			'version' => $release['version'],
			'author' => 'Fresh Crackers',
			'homepage' => 'https://' . self::HOST . '/',
			'requires' => '6.3',
			'requires_php' => '8.0',
			'download_link' => $release['package'],
			'sections' => array( 'description' => 'Komunitní síť pro WordPress.', 'changelog' => esc_html( (string) ( $release['changelog'] ?? '' ) ) ),
		);
	}

	public static function verified_download( $reply, $package, $upgrader, $hook_extra ) {
		if ( false !== $reply || ! is_array( $hook_extra ) || 'plugin' !== ( $hook_extra['type'] ?? '' )
			|| 'update' !== ( $hook_extra['action'] ?? '' ) || plugin_basename( FRESH_SUBSCRIPTIONS_FILE ) !== ( $hook_extra['plugin'] ?? '' ) ) {
			return $reply;
		}
		$release = self::manifest();
		if ( ! $release || $package !== $release['package'] || ! self::is_trusted( $package ) ) {
			return new WP_Error( 'fs_update_untrusted', __( 'Fresh Subscriptions: balíček aktualizace není důvěryhodný.', 'fresh-subscriptions' ) );
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$download = download_url( $package, 120 );
		if ( is_wp_error( $download ) ) {
			return $download;
		}
		if ( ! hash_equals( strtolower( (string) $release['sha256'] ), strtolower( hash_file( 'sha256', $download ) ) ) ) {
			@unlink( $download );
			return new WP_Error( 'fs_update_checksum', __( 'Fresh Subscriptions: kontrolní součet SHA-256 nesouhlasí.', 'fresh-subscriptions' ) );
		}
		return $download;
	}
}
