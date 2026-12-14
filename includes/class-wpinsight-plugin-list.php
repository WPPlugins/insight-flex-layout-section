<?php
/**
 * Plugins screen row.
 *
 * Shows the version, author, and View details links under the plugin on the plugins list.
 *
 * @package WPinsight
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Bb_Layout_Plugin_List', false ) ) {

	/**
	 * Plugins-list row for this plugin.
	 */
	class Bb_Layout_Plugin_List {

		const AUTHOR_URL  = 'https://wpinsight.eu';
		const AUTHOR_NAME = 'WPinsight.eu - Bas Buis';

		/**
		 * @var array<string,array{file:string,slug:string,homepage:string,row:bool}>
		 */
		private static $plugins = array();

		/**
		 * @var bool
		 */
		private static $hooked = false;

		/**
		 * @param string $file     Main plugin file.
		 * @param string $slug     Plugin slug used for the View details link.
		 * @param string $homepage Visit plugin site URL. Empty hides that link.
		 * @param bool   $row      False when the plugin builds the row itself.
		 * @return void
		 */
		public static function register( $file, $slug, $homepage = '', $row = true ) {
			$basename = plugin_basename( $file );

			self::$plugins[ $basename ] = array(
				'file'     => $file,
				'slug'     => (string) $slug,
				'homepage' => (string) $homepage,
				'row'      => (bool) $row,
			);

			if ( self::$hooked ) {
				return;
			}

			self::$hooked = true;
			add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 30, 4 );
		}

		/**
		 * Plugins-list line for one plugin.
		 *
		 * @param string $name     Plugin name.
		 * @param string $version  Installed version.
		 * @param string $slug     Plugin slug used for the View details link.
		 * @param string $homepage Visit plugin site URL. Empty hides that link.
		 * @return string[]
		 */
		public static function row( $name, $version, $slug, $homepage = '' ) {
			$details = network_admin_url(
				'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( (string) $slug ) . '&TB_iframe=true&width=600&height=550'
			);

			$row = array(
				sprintf(
					/* translators: %s: plugin version number. */
					__( 'Version %s', 'insight-flex-layout-section' ),
					esc_html( (string) $version )
				),
				sprintf(
					/* translators: %s: plugin author. */
					__( 'By %s', 'insight-flex-layout-section' ),
					'<a href="' . esc_url( self::AUTHOR_URL ) . '">' . esc_html( self::AUTHOR_NAME ) . '</a>'
				),
				sprintf(
					'<a href="%1$s" class="thickbox open-plugin-details-modal" aria-label="%2$s" data-title="%3$s">%4$s</a>',
					esc_url( $details ),
					esc_attr(
						sprintf(
							/* translators: %s: plugin name. */
							__( 'More information about %s', 'insight-flex-layout-section' ),
							(string) $name
						)
					),
					esc_attr( (string) $name ),
					__( 'View details', 'insight-flex-layout-section' )
				),
			);

			if ( '' !== (string) $homepage ) {
				$row[] = sprintf(
					'<a href="%1$s" aria-label="%2$s">%3$s</a>',
					esc_url( (string) $homepage ),
					esc_attr(
						sprintf(
							/* translators: %s: plugin name. */
							__( 'Visit plugin site for %s', 'insight-flex-layout-section' ),
							(string) $name
						)
					),
					__( 'Visit plugin site', 'insight-flex-layout-section' )
				);
			}

			return $row;
		}

		/**
		 * @param mixed  $meta   Row meta.
		 * @param string $file   Plugin basename.
		 * @param mixed  $data   Plugin header data.
		 * @param string $status List status.
		 * @return mixed
		 */
		public static function row_meta( $meta, $file, $data, $status = '' ) {
			unset( $status );

			if ( ! isset( self::$plugins[ $file ] ) || empty( self::$plugins[ $file ]['row'] ) ) {
				return $meta;
			}

			$plugin  = self::$plugins[ $file ];
			$name    = ( is_array( $data ) && ! empty( $data['Name'] ) ) ? (string) $data['Name'] : '';
			$version = ( is_array( $data ) && isset( $data['Version'] ) ) ? (string) $data['Version'] : '';

			return self::row( $name, $version, $plugin['slug'], $plugin['homepage'] );
		}
	}
}
