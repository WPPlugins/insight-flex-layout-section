<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin Name:       Insight Flex Layout Section
 * Description:       A nestable layout section block for Gutenberg — full-width backgrounds, inner content width, and responsive flow, flex, or grid layouts.
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Version:           2.4.44
 * Author:            WPinsight.eu - Bas Buis
 * Author URI:        https://wpinsight.eu/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       insight-flex-layout-section
 *
 * @package BbLayoutDiv
 */

define( 'BB_LAYOUT_DIV_VERSION', '2.4.44' );

if ( ! defined( 'BB_LAYOUT_DIV_SUPPORT_URL' ) ) {
	define( 'BB_LAYOUT_DIV_SUPPORT_URL', 'https://wpinsight.eu/support/' );
}
define( 'BB_LAYOUT_DIV_PATH', plugin_dir_path( __FILE__ ) );
define( 'BB_LAYOUT_DIV_URL', plugin_dir_url( __FILE__ ) );
define( 'BB_LAYOUT_DIV_FILE', __FILE__ );

/**
 * Load the settings class. Admin screens, or a request that renders a section.
 *
 * @return void
 */
function bb_layout_div_load_settings() {
	if ( ! class_exists( 'Bb_Layout_Div_Settings', false ) ) {
		require_once BB_LAYOUT_DIV_PATH . 'includes/class-settings.php';
	}
}

/**
 * Load the render class after this request is known to print a section.
 *
 * @return void
 */
function bb_layout_div_load_render() {
	bb_layout_div_load_settings();
	if ( ! class_exists( 'Bb_Layout_Div_Render', false ) ) {
		require_once BB_LAYOUT_DIV_PATH . 'includes/class-render.php';
	}
}

/**
 * Whether this request is REST or admin-ajax.
 *
 * @return bool
 */
function bb_layout_div_is_rest_or_ajax() {
	if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
		return true;
	}
	return function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
}

/**
 * Whether a classic-theme widget stores this block.
 *
 * @return bool
 */
function bb_layout_div_widgets_have_block() {
	if ( ! function_exists( 'has_block' ) ) {
		return false;
	}

	$options = array(
		'widget_block'       => 'content',
		'widget_text'        => 'text',
		'widget_custom_html' => 'content',
	);

	foreach ( $options as $option => $field ) {
		$widgets = get_option( $option, array() );
		if ( ! is_array( $widgets ) ) {
			continue;
		}
		foreach ( $widgets as $widget ) {
			if ( ! is_array( $widget ) || empty( $widget[ $field ] ) || ! is_string( $widget[ $field ] ) ) {
				continue;
			}
			if ( has_block( 'bb/layout-div', $widget[ $field ] ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether this view contains a layout section.
 *
 * @return bool
 */
function bb_layout_div_content_has_block() {
	static $found = null;

	if ( null !== $found ) {
		return $found;
	}

	$found = false;
	if ( ! function_exists( 'has_block' ) ) {
		return false;
	}

	if ( has_block( 'bb/layout-div' ) ) {
		$found = true;
		return true;
	}

	if ( is_admin() && isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post id. Does not change state.
		$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post id. Does not change state.
		if ( $post_id && has_block( 'bb/layout-div', $post_id ) ) {
			$found = true;
			return true;
		}
	}

	global $wp_query;
	if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
		foreach ( $wp_query->posts as $candidate ) {
			if ( $candidate instanceof WP_Post && has_block( 'bb/layout-div', $candidate ) ) {
				$found = true;
				return true;
			}
		}
	}

	if ( ! is_admin() && bb_layout_div_widgets_have_block() ) {
		$found = true;
		return true;
	}

	return false;
}

/**
 * Block category is only used by the editor and the REST editor.
 *
 * @return void
 */
function bb_layout_div_load_block_category() {
	static $loaded = false;

	if ( $loaded ) {
		return;
	}
	if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return;
	}

	$loaded = true;
	require_once BB_LAYOUT_DIV_PATH . 'includes/wpinsight-block-category.php';
}
add_action( 'init', 'bb_layout_div_load_block_category' );
add_action( 'rest_api_init', 'bb_layout_div_load_block_category', 0 );

/**
 * Print a section. The render class stays unloaded until this runs.
 *
 * @param array<string, mixed> $attributes Block attributes.
 * @param string               $content    Inner blocks.
 * @param WP_Block|null        $block      Block instance.
 * @return string
 */
function bb_layout_div_render_callback( $attributes, $content, $block ) {
	bb_layout_div_load_render();
	return Bb_Layout_Div_Render::render( $attributes, $content, $block );
}

/**
 * Register block and assets.
 *
 * @return void
 */
function bb_layout_div_init() {
	register_block_type(
		BB_LAYOUT_DIV_PATH . 'blocks/layout-div',
		array(
			'render_callback' => 'bb_layout_div_render_callback',
		)
	);
}
add_action( 'init', 'bb_layout_div_init' );

/**
 * Drop the block stylesheet on a classic theme page that has no section.
 * A block theme keeps WordPress's print-when-rendered behavior.
 *
 * @return void
 */
function bb_layout_div_dequeue_front_style() {
	$handles = array( 'bb-layout-div-style' );
	if ( function_exists( 'generate_block_asset_handle' ) ) {
		$handle = generate_block_asset_handle( 'bb/layout-div', 'style' );
		if ( is_string( $handle ) && '' !== $handle ) {
			$handles[] = $handle;
		}
	}
	foreach ( array_unique( $handles ) as $handle ) {
		wp_dequeue_style( $handle );
	}
}

/**
 * Front and editor asset gate. Visibility and theme-width styles still skip
 * when the page has no section.
 *
 * @return void
 */
function bb_layout_div_enqueue_block_assets() {
	if ( bb_layout_div_is_rest_or_ajax() ) {
		return;
	}

	if ( is_admin() ) {
		bb_layout_div_load_settings();
		Bb_Layout_Div_Settings::enqueue_theme_width_styles();
		return;
	}

	$block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	$has_block   = bb_layout_div_content_has_block();

	if ( ! $block_theme && ! $has_block ) {
		bb_layout_div_dequeue_front_style();
		return;
	}

	if ( ! $has_block ) {
		return;
	}

	bb_layout_div_load_render();
	Bb_Layout_Div_Settings::enqueue_theme_width_styles();
}
add_action( 'enqueue_block_assets', 'bb_layout_div_enqueue_block_assets', 20 );

/**
 * Visibility and entry-wrap assets, only when a section is on the page.
 *
 * @return void
 */
function bb_layout_div_enqueue_front_assets() {
	if ( is_admin() || bb_layout_div_is_rest_or_ajax() || ! bb_layout_div_content_has_block() ) {
		return;
	}

	bb_layout_div_load_render();
	Bb_Layout_Div_Render::enqueue_visibility_styles();
	Bb_Layout_Div_Settings::enqueue_entry_wrap_padding_script();
}
add_action( 'wp_enqueue_scripts', 'bb_layout_div_enqueue_front_assets', 20 );

register_activation_hook(
	BB_LAYOUT_DIV_FILE,
	static function () {
		bb_layout_div_load_settings();
		Bb_Layout_Div_Settings::activate();
	}
);

if ( is_admin() ) {
	bb_layout_div_load_settings();
	require_once BB_LAYOUT_DIV_PATH . 'includes/class-wpinsight-plugin-list.php';
	Bb_Layout_Plugin_List::register( __FILE__, 'insight-flex-layout-section', '' );

	add_action( 'admin_menu', array( 'Bb_Layout_Div_Settings', 'register_menu' ) );
	add_action( 'admin_init', array( 'Bb_Layout_Div_Settings', 'register_settings' ) );
	add_action( 'admin_enqueue_scripts', array( 'Bb_Layout_Div_Settings', 'enqueue_admin_assets' ) );
	add_action( 'admin_init', array( 'Bb_Layout_Div_Settings', 'ensure_settings_exist' ), 5 );
}

/**
 * Settings link on Plugins page.
 *
 * @param array $links Plugin action links.
 * @return array
 */
function bb_layout_div_plugin_action_links( $links ) {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return $links;
	}

	$url = admin_url( 'options-general.php?page=bb-layout-div' );
	if ( ! current_user_can( 'manage_options' ) ) {
		$url = add_query_arg( 'tab', 'guide', $url );
	}

	$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'insight-flex-layout-section' ) . '</a>';
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'bb_layout_div_plugin_action_links' );

/**
 * Pass plugin defaults to the block editor.
 */
function bb_layout_div_editor_settings() {
	bb_layout_div_load_settings();

	$handle = 'bb-layout-div-editor-script';
	if ( ! wp_script_is( $handle, 'registered' ) && function_exists( 'generate_block_asset_handle' ) ) {
		$handle = generate_block_asset_handle( 'bb/layout-div', 'editorScript' );
	}

	if ( ! wp_script_is( $handle, 'registered' ) ) {
		return;
	}

	wp_add_inline_script(
		$handle,
		'window.bbLayoutDivDefaults = ' . wp_json_encode(
			array(
				'defaultCustomWidth' => Bb_Layout_Div_Settings::get( 'default_custom_width', '1200px' ),
				'defaultPadding'     => Bb_Layout_Div_Settings::get_resolved_default_padding(),
				'rootPaddingDesktop' => Bb_Layout_Div_Settings::get_resolved_root_padding_desktop(),
				'rootPaddingTablet'  => Bb_Layout_Div_Settings::get_resolved_root_padding_tablet(),
				'rootPaddingMobile'  => Bb_Layout_Div_Settings::get_resolved_root_padding_mobile(),
				'defaultMargin'      => Bb_Layout_Div_Settings::get_resolved_default_margin(),
				'defaultGap'         => Bb_Layout_Div_Settings::get_resolved_default_gap(),
				'tabletBreakpoint'   => Bb_Layout_Div_Settings::get( 'tablet_breakpoint', '782px' ),
				'mobileBreakpoint'   => Bb_Layout_Div_Settings::get( 'mobile_breakpoint', '480px' ),
				'themeWidths'        => Bb_Layout_Div_Settings::get_theme_width_editor_state(),
				'respectEntryContentWrap' => Bb_Layout_Div_Settings::respect_entry_content_wrap(),
				'entryContentWrapSelector' => Bb_Layout_Div_Settings::get_entry_content_wrap_selector(),
			)
		) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'bb_layout_div_editor_settings', 100 );
