<?php

namespace WDG\SupportMonitor;

class Core {

	/**
	 * Package name
	 */
	const PACKAGE = 'wdgdc/wdg-wp-support-monitor';

	/**
	 * Package slug
	 */
	const SLUG = 'wdg-support-monitor';
	
	/**
	 * The url of the info.json file
	 *
	 * @var string
	 * @access public
	 */
	const UPDATE_INFO_FILE_URL = 'https://plugins.wdg.dev/info.json';

	/**
	 * WordPress version the plugin is tested up to, used when info.json has no `tested` field
	 */
	const TESTED_WP_VERSION = '7.1.5';
	

	/**
	 * Plugin version. Must match the Version header in wdg-support-monitor.php and the release tag.
	 */
	const VERSION = '1.1.4';

	/**
	 * Version of the package/plugin
	 *
	 * @return string
	 */
	public static function version() {
		return self::VERSION;
	}

	/**
	 * @var \WDG\SupportMonitor\Core
	 */
	private static $instance;

	/**
	 * Get the singleton instance.
	 *
	 * @return \WDG\SupportMonitor\Core
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	protected function __construct() {
		$this->init_hooks();
	}

	/**
	 * Init all hooks.
	 */
	public function init_hooks() {
		// add our activate/deactivate/uninstall hooks
		register_activation_hook( __FILE__, __NAMESPACE__ . '\Monitor::activation_hook' );
		register_deactivation_hook( __FILE__, __NAMESPACE__ . '\Monitor::deactivation_hook' );
		register_uninstall_hook( __FILE__, __NAMESPACE__ . '\Monitor::uninstall_hook' );
		// update hook
		add_filter( 'update_plugins_plugins.wdg.dev', [ $this, 'plugin_info' ], 20, 4 );
		// "View details" popup on the Plugins screen
		add_filter( 'plugins_api', [ $this, 'plugins_api' ], 20, 3 );

	}
	

	/**
	 * Fetch the latest release metadata from the update server.
	 *
	 * Cached in the object cache for 12 hours. Returns null when the server
	 * can't be reached or answers with something unusable.
	 *
	 * @return object|null
	 */
	protected function get_remote_info() {
		$remote = \wp_cache_get( self::SLUG . '-remote-info', 'plugins' );

		if ( false !== $remote ) {
			return is_object( $remote ) ? $remote : null;
		}

		$response = wp_remote_get(
			self::UPDATE_INFO_FILE_URL,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json'
				)
			)
		);

		// do nothing if we don't get the correct response from the server
		if (
			is_wp_error( $response )
			|| 200 !== wp_remote_retrieve_response_code( $response )
			|| empty( wp_remote_retrieve_body( $response ) )
		) {
			return null;
		}

		$remote = json_decode( wp_remote_retrieve_body( $response ) );

		// A non-string version reaches version_compare() here and in WordPress core, which throws on PHP 8.
		$is_valid = function ( $entry ) {
			return is_object( $entry )
				&& isset( $entry->version, $entry->download_url )
				&& is_string( $entry->version ) && '' !== $entry->version
				&& is_string( $entry->download_url ) && '' !== $entry->download_url;
		};

		// get latest version if array
		if ( is_array( $remote ) ) {
			$remote = array_reduce( array_filter( $remote, $is_valid ), function( $latest, $entry ) {
				return null === $latest || version_compare( $entry->version, $latest->version ) > 0 ? $entry : $latest;
			}, null );
		}

		if ( ! $is_valid( $remote ) ) {
			return null;
		}

		foreach ( [ 'tested', 'requires_php', 'name', 'slug', 'author', 'author_profile' ] as $field ) {
			if ( isset( $remote->$field ) ) {
				if ( is_scalar( $remote->$field ) ) {
					$remote->$field = (string) $remote->$field;
				} else {
					unset( $remote->$field );
				}
			}
		}

		\wp_cache_set( self::SLUG . '-remote-info', $remote, 'plugins', HOUR_IN_SECONDS * 12 );

		return $remote;
	}

	/**
	 * Supply update data for this plugin.
	 *
	 * Hooked to update_plugins_plugins.wdg.dev, which WordPress fires because
	 * of the plugin's Update URI header.
	 *
	 * @param array|false $update      The plugin update data, false by default.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin basename.
	 * @param string[]    $locales     Installed locales.
	 * @return array|object|false
	 */
	public function plugin_info( $update, $plugin_data, $plugin_file, $locales ) {

		if ( $plugin_file !== str_replace( '/src', '/wdg-support-monitor.php', plugin_basename( __DIR__ ) ) ) {
			return $update;
		}

		// WordPress unpacks the zip into wdg-support-monitor/ and deletes the old folder, so a copy in
		// any other folder would end up deactivated after the update.
		if ( dirname( $plugin_file ) !== self::SLUG ) {
			return $update;
		}

		$remote = $this->get_remote_info();

		if ( null === $remote ) {
			return $update;
		}

		$update = new \stdClass();
		$update->name = $remote->name ?? '';
		$update->slug = $remote->slug ?? self::SLUG;
		$update->author = $remote->author ?? '';
		$update->author_profile = $remote->author_profile ?? '';
		$update->version = $remote->version;
		$update->tested = $remote->tested ?? self::TESTED_WP_VERSION;
		$update->requires_php = $remote->requires_php ?? '8.1';
		$update->url = $remote->download_url ?? '';
		$update->package = $remote->download_url ?? '';

		return $update;

	}

	/**
	 * Serve the "View details" popup for this plugin.
	 *
	 * The Plugins screen links to plugin-install.php?tab=plugin-information
	 * for any plugin whose update data carries a slug. Without this filter
	 * plugins_api() asks wordpress.org, which answers "Plugin not found."
	 *
	 * @param false|object|array $result The result object or array. Default false.
	 * @param string             $action The type of information being requested.
	 * @param object             $args   Plugin API arguments.
	 * @return false|object|array
	 */
	public function plugins_api( $result, $action, $args ) {

		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}

		$plugin_file = dirname( __DIR__ ) . '/' . self::SLUG . '.php';
		$headers     = file_exists( $plugin_file ) && function_exists( '\get_plugin_data' )
			? \get_plugin_data( $plugin_file, false, false )
			: array();

		$remote = $this->get_remote_info();

		$name           = $remote->name ?? ( $headers['Name'] ?? 'WDG Support Monitor' );
		$author         = $remote->author ?? ( $headers['Author'] ?? '' );
		$author_profile = $remote->author_profile ?? ( $headers['AuthorURI'] ?? '' );

		$info = new \stdClass();
		$info->name           = $name;
		$info->slug           = self::SLUG;
		$info->version        = $remote->version ?? self::version();
		$info->author         = $author_profile ? sprintf( '<a href="%s">%s</a>', esc_url( $author_profile ), esc_html( $author ) ) : esc_html( $author );
		$info->author_profile = $author_profile;
		$info->homepage       = $author_profile;
		$info->requires_php   = $remote->requires_php ?? '8.1';
		$info->tested         = $remote->tested ?? self::TESTED_WP_VERSION;
		$info->download_link  = $remote->download_url ?? '';
		$info->sections       = array(
			'description' => '<p>' . esc_html( $headers['Description'] ?? 'Monitors site status for support.' ) . '</p>',
		);

		$changelog = $this->changelog_html( dirname( __DIR__ ) . '/CHANGELOG.md' );
		if ( '' !== $changelog ) {
			$info->sections['changelog'] = $changelog;
		}

		return $info;

	}

	/**
	 * Render the bundled CHANGELOG.md as simple HTML for the details popup.
	 *
	 * Handles only what the changelog uses: "## " headings, "- " list items,
	 * plain paragraphs, and `code` spans.
	 *
	 * @param string $file Path to the changelog.
	 * @return string HTML, or an empty string when the file is missing.
	 */
	protected function changelog_html( $file ) {
		if ( ! is_readable( $file ) ) {
			return '';
		}

		$html    = '';
		$in_list = false;

		foreach ( file( $file, FILE_IGNORE_NEW_LINES ) as $line ) {
			$line = trim( $line );

			if ( 0 === strpos( $line, '- ' ) ) {
				if ( ! $in_list ) {
					$html   .= '<ul>';
					$in_list = true;
				}
				$html .= '<li>' . $this->inline_code( substr( $line, 2 ) ) . '</li>';
				continue;
			}

			if ( $in_list ) {
				$html   .= '</ul>';
				$in_list = false;
			}

			if ( '' === $line || 0 === strpos( $line, '# ' ) ) {
				continue;
			}

			if ( 0 === strpos( $line, '## ' ) ) {
				$html .= '<h4>' . esc_html( substr( $line, 3 ) ) . '</h4>';
				continue;
			}

			$html .= '<p>' . $this->inline_code( $line ) . '</p>';
		}

		if ( $in_list ) {
			$html .= '</ul>';
		}

		return $html;
	}

	/**
	 * Escape a line of text and turn `backtick` spans into <code>.
	 *
	 * @param string $text Raw markdown text.
	 * @return string
	 */
	protected function inline_code( $text ) {
		return preg_replace( '/`([^`]+)`/', '<code>$1</code>', esc_html( $text ) );
	}


}
