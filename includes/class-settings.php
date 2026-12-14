<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin settings.
 *
 * @package BbLayoutDiv
 */

/**
 * Flex Layout Section plugin settings.
 */
class Bb_Layout_Div_Settings {

	const OPTION_KEY = 'bb_layout_div_settings';
	const PAGE_SLUG  = 'bb-layout-div';

	/**
	 * Built-in fallback values (shown as placeholders when nothing is saved).
	 *
	 * @return array<string, string>
	 */
	public static function get_defaults() {
		return array(
			'default_custom_width'    => '1200px',
			'theme_content_width'     => '840px',
			'theme_wide_width'        => '1280px',
			'use_plugin_theme_widths' => '',
			'respect_entry_content_wrap' => '',
			'entry_content_wrap_selector' => '.entry-content-wrap',
			'default_padding'         => '20px',
			'root_padding_desktop'    => '0',
			'root_padding_tablet'     => '0',
			'root_padding_mobile'     => '0',
			'default_margin'          => '15px',
			'default_gap'             => '15px',
			'tablet_breakpoint'       => '782px',
			'mobile_breakpoint'       => '480px',
		);
	}

	/**
	 * Seed plugin settings on first activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( null === get_option( self::OPTION_KEY, null ) ) {
			add_option( self::OPTION_KEY, self::get_defaults(), '', false );
			return;
		}

		self::maybe_seed_spacing_defaults();
		self::maybe_migrate_outer_to_root_padding();
	}

	/**
	 * Ensure settings exist when the option was never created (e.g. copied plugin files).
	 *
	 * @return void
	 */
	public static function ensure_settings_exist() {
		if ( null === get_option( self::OPTION_KEY, null ) ) {
			add_option( self::OPTION_KEY, self::get_defaults(), '', false );
			return;
		}

		self::maybe_seed_spacing_defaults();
		self::maybe_migrate_outer_to_root_padding();
	}

	/**
	 * Persist built-in margin/gap defaults when older saves left them empty in the database.
	 *
	 * @return void
	 */
	public static function maybe_seed_spacing_defaults() {
		$stored  = get_option( self::OPTION_KEY, array() );
		$changed = false;

		if ( ! is_array( $stored ) ) {
			update_option( self::OPTION_KEY, self::get_defaults() );
			return;
		}

		$built_in = self::get_defaults();
		foreach ( array( 'default_padding', 'default_margin', 'default_gap' ) as $key ) {
			if ( ! array_key_exists( $key, $stored ) || '' === trim( (string) $stored[ $key ] ) ) {
				if ( ! empty( $built_in[ $key ] ) ) {
					$stored[ $key ] = (string) $built_in[ $key ];
					$changed        = true;
				}
			}
		}

		if ( $changed ) {
			update_option( self::OPTION_KEY, $stored );
		}
	}

	/**
	 * Effective site-wide vertical margin for auto-managed sections.
	 *
	 * @return string
	 */
	public static function get_resolved_default_padding() {
		$value = self::sanitize_size( self::get_effective( 'default_padding' ) );
		if ( '0' === $value ) {
			return '0';
		}
		if ( '' !== $value ) {
			return $value;
		}

		return '20px';
	}

	/**
	 * Migrate legacy single outer_padding into the three root-padding keys once.
	 *
	 * @return void
	 */
	public static function maybe_migrate_outer_to_root_padding() {
		if ( get_option( 'bb_layout_div_outer_padding_migrated' ) ) {
			return;
		}

		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			update_option( 'bb_layout_div_outer_padding_migrated', '1', false );
			return;
		}

		$old = isset( $stored['outer_padding'] ) ? trim( (string) $stored['outer_padding'] ) : '';
		$desktop = isset( $stored['root_padding_desktop'] ) ? trim( (string) $stored['root_padding_desktop'] ) : '';
		$tablet  = isset( $stored['root_padding_tablet'] ) ? trim( (string) $stored['root_padding_tablet'] ) : '';
		$mobile  = isset( $stored['root_padding_mobile'] ) ? trim( (string) $stored['root_padding_mobile'] ) : '';

		$changed = false;

		if ( '' !== $old && '' === $desktop && '' === $tablet && '' === $mobile ) {
			$stored['root_padding_desktop'] = $old;
			$stored['root_padding_tablet']  = $old;
			$stored['root_padding_mobile']  = $old;
			$changed = true;
		}

		if ( array_key_exists( 'outer_padding', $stored ) ) {
			unset( $stored['outer_padding'] );
			$changed = true;
		}

		if ( $changed ) {
			update_option( self::OPTION_KEY, $stored );
		}

		update_option( 'bb_layout_div_outer_padding_migrated', '1', false );
	}

	/**
	 * Resolve a root-padding compensation size for a device (default 0).
	 *
	 * @param string $key root_padding_desktop|root_padding_tablet|root_padding_mobile.
	 * @return string
	 */
	private static function get_resolved_root_padding_for_key( $key ) {
		$value = trim( self::get_effective( $key ) );
		if ( '0' === $value || '0px' === $value ) {
			return '0';
		}
		if ( '' !== $value ) {
			return $value;
		}

		return '0';
	}

	/**
	 * Desktop root-padding compensation (Settings).
	 *
	 * @return string
	 */
	public static function get_resolved_root_padding_desktop() {
		return self::get_resolved_root_padding_for_key( 'root_padding_desktop' );
	}

	/**
	 * Tablet root-padding compensation (Settings).
	 *
	 * @return string
	 */
	public static function get_resolved_root_padding_tablet() {
		return self::get_resolved_root_padding_for_key( 'root_padding_tablet' );
	}

	/**
	 * Mobile root-padding compensation (Settings).
	 *
	 * @return string
	 */
	public static function get_resolved_root_padding_mobile() {
		return self::get_resolved_root_padding_for_key( 'root_padding_mobile' );
	}

	/**
	 * Sanitize a CSS length for root-pad custom properties (never empty).
	 *
	 * @param string $value Raw size.
	 * @return string
	 */
	public static function sanitize_root_pad_css_value( $value ) {
		$sanitized = self::sanitize_size( $value );
		if ( '' === $sanitized || '0px' === $sanitized ) {
			return '0px';
		}

		return $sanitized;
	}

	public static function get_resolved_default_margin() {
		$value = self::sanitize_size( self::get_effective( 'default_margin' ) );
		if ( '0' === $value ) {
			return '0';
		}
		if ( '' !== $value ) {
			return $value;
		}

		return '15px';
	}

	public static function get_theme_block_gap() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}

		$global = wp_get_global_settings();
		if ( ! is_array( $global ) ) {
			return '';
		}

		$gap = $global['styles']['spacing']['blockGap'] ?? '';
		if ( ! is_string( $gap ) || '' === trim( $gap ) ) {
			return '';
		}

		return trim( $gap );
	}

	/**
	 * Effective site-wide gap between child blocks inside a section.
	 *
	 * @return string
	 */
	public static function get_resolved_default_gap() {
		$stored = trim( self::get_effective( 'default_gap' ) );
		if ( '0' === $stored ) {
			return '0';
		}
		if ( '' !== $stored ) {
			return $stored;
		}

		$theme_gap = self::get_theme_block_gap();
		if ( '' !== $theme_gap ) {
			return $theme_gap;
		}

		return '15px';
	}

	/**
	 * Raw values saved in the database (empty string = use built-in default where applicable).
	 *
	 * @return array<string, string>
	 */
	public static function get_stored() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$output = array();
		foreach ( self::get_defaults() as $key => $default ) {
			if ( ! isset( $stored[ $key ] ) ) {
				$output[ $key ] = '';
				continue;
			}

			$raw = $stored[ $key ];
			if ( is_string( $raw ) || is_numeric( $raw ) ) {
				$output[ $key ] = (string) $raw;
			} else {
				$output[ $key ] = '';
			}
		}

		return $output;
	}

	/**
	 * Effective setting value (stored value or built-in default).
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function get_effective( $key ) {
		$defaults = self::get_defaults();
		$stored   = self::get_stored();
		$value    = isset( $stored[ $key ] ) ? trim( (string) $stored[ $key ] ) : '';

		if ( '' !== $value ) {
			return $value;
		}

		return isset( $defaults[ $key ] ) ? (string) $defaults[ $key ] : '';
	}

	/**
	 * Get all effective settings merged with defaults.
	 *
	 * @return array<string, string>
	 */
	public static function get_all() {
		$effective = array();
		foreach ( array_keys( self::get_defaults() ) as $key ) {
			$effective[ $key ] = self::get_effective( $key );
		}

		$effective['default_padding']        = self::get_resolved_default_padding();
		$effective['root_padding_desktop']   = self::get_resolved_root_padding_desktop();
		$effective['root_padding_tablet']    = self::get_resolved_root_padding_tablet();
		$effective['root_padding_mobile']    = self::get_resolved_root_padding_mobile();
		$effective['default_margin']         = self::get_resolved_default_margin();
		$effective['default_gap']            = self::get_resolved_default_gap();

		return $effective;
	}

	/**
	 * Get a single effective setting.
	 *
	 * @param string $key     Setting key.
	 * @param string $default Fallback when key is unknown.
	 * @return string
	 */
	public static function get( $key, $default = '' ) {
		$defaults = self::get_defaults();
		if ( ! array_key_exists( $key, $defaults ) ) {
			return $default;
		}

		if ( 'default_padding' === $key ) {
			$value = self::get_resolved_default_padding();
		} elseif ( 'root_padding_desktop' === $key ) {
			$value = self::get_resolved_root_padding_desktop();
		} elseif ( 'root_padding_tablet' === $key ) {
			$value = self::get_resolved_root_padding_tablet();
		} elseif ( 'root_padding_mobile' === $key ) {
			$value = self::get_resolved_root_padding_mobile();
		} elseif ( 'default_margin' === $key ) {
			$value = self::get_resolved_default_margin();
		} elseif ( 'default_gap' === $key ) {
			$value = self::get_resolved_default_gap();
		} else {
			$value = self::get_effective( $key );
		}

		if ( '' === $value && '' !== $default ) {
			return $default;
		}

		return $value;
	}

	/**
	 * Whether the current user can view and save site-wide settings.
	 *
	 * @return bool
	 */
	private static function can_manage_settings() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user can open the plugin options page.
	 *
	 * @return bool
	 */
	private static function can_view_page() {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Active settings tab slug.
	 *
	 * @return string
	 */
	private static function get_active_tab() {
		$can_manage = self::can_manage_settings();
		$default    = $can_manage ? 'settings' : 'guide';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default;

		if ( ! in_array( $tab, array( 'settings', 'guide', 'license' ), true ) ) {
			$tab = $default;
		}

		if ( 'settings' === $tab && ! $can_manage ) {
			$tab = 'guide';
		}

		return $tab;
	}

	/**
	 * Settings page URL for a tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	private static function get_tab_url( $tab ) {
		return add_query_arg(
			array(
				'page' => self::PAGE_SLUG,
				'tab'  => $tab,
			),
			admin_url( 'options-general.php' )
		);
	}

	/**
	 * Register admin menu under Settings.
	 */
	public static function register_menu() {
		add_options_page(
			__( 'Insight Flex Layout Section', 'insight-flex-layout-section' ),
			__( 'Insight Flex Layout Section', 'insight-flex-layout-section' ),
			'edit_posts',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Register settings fields.
	 */
	public static function register_settings() {
		register_setting(
			'bb_layout_div_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
				'capability'        => 'manage_options',
			)
		);

		// options.php uses this filter for Settings API saves (group = option_page).
		add_filter(
			'option_page_capability_bb_layout_div_settings_group',
			static function () {
				return 'manage_options';
			}
		);
	}

	/**
	 * Enqueue admin styles on the settings page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'bb-layout-div-admin',
			BB_LAYOUT_DIV_URL . 'admin/css/admin.css',
			array(),
			BB_LAYOUT_DIV_VERSION
		);
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$output = self::get_stored();
		if ( ! current_user_can( 'manage_options' ) ) {
			return $output;
		}
		if ( ! is_array( $input ) ) {
			return $output;
		}

		$size_fields = array(
			'default_custom_width',
			'theme_content_width',
			'theme_wide_width',
			'tablet_breakpoint',
			'mobile_breakpoint',
			'default_gap',
			'root_padding_desktop',
			'root_padding_tablet',
			'root_padding_mobile',
		);
		foreach ( $size_fields as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$output[ $field ] = self::sanitize_size( $input[ $field ] );
			}
		}

		$output['use_plugin_theme_widths'] = ! empty( $input['use_plugin_theme_widths'] ) ? '1' : '';
		$output['respect_entry_content_wrap'] = ! empty( $input['respect_entry_content_wrap'] ) ? '1' : '';
		if ( array_key_exists( 'entry_content_wrap_selector', $input ) ) {
			$output['entry_content_wrap_selector'] = self::sanitize_wrapper_selector( $input['entry_content_wrap_selector'] );
		}

		foreach ( array( 'default_padding', 'default_margin' ) as $field ) {
			if ( array_key_exists( $field, $input ) ) {
				$output[ $field ] = self::sanitize_size( $input[ $field ] );
			}
		}

		return $output;
	}

	/**
	 * Sanitize CSS size.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_size( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^\d+(\.\d+)?$/', $value ) ) {
			return $value . 'px';
		}
		if ( preg_match( '/^(\d+(\.\d+)?(px|em|rem|%)|0)$/', $value ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Whether the site forces plugin theme/wide widths instead of the active theme.
	 *
	 * @return bool
	 */
	public static function use_plugin_theme_widths() {
		return '1' === self::get_stored()['use_plugin_theme_widths'];
	}

	/**
	 * Whether full-width root-padding compensation should reuse .entry-content-wrap padding.
	 *
	 * Off by default. Does not change .has-global-padding behavior when off.
	 *
	 * @return bool
	 */
	public static function respect_entry_content_wrap() {
		return '1' === self::get_stored()['respect_entry_content_wrap'];
	}

	/**
	 * Theme wrapper selector used when the toggle is on. Empty falls back to .entry-content-wrap.
	 *
	 * @return string
	 */
	public static function get_entry_content_wrap_selector() {
		$stored = self::get_stored();
		$clean  = self::sanitize_wrapper_selector( $stored['entry_content_wrap_selector'] ?? '' );

		return '' !== $clean ? $clean : '.entry-content-wrap';
	}

	/**
	 * Keep one class selector (.example) or one element selector (article).
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty when the value is not a single selector.
	 */
	public static function sanitize_wrapper_selector( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || strlen( $value ) > 80 ) {
			return '';
		}

		if ( preg_match( '/^\.[_a-zA-Z-][_a-zA-Z0-9-]*$/', $value ) ) {
			return $value;
		}

		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9]*$/', $value ) ) {
			return $value;
		}

		return '';
	}

	/**
	 * Copy the theme wrapper's content inset onto root variables.
	 *
	 * Runs only when the theme setting is on. A real wrapper is measured from the
	 * viewport to its content edge (own padding, or an ancestor gutter when the
	 * wrapper padding is 0). Values follow media queries and are not a fixed length.
	 *
	 * @return void
	 */
	public static function enqueue_entry_wrap_padding_script() {
		if ( ! self::respect_entry_content_wrap() || is_admin() || self::is_rest_or_ajax_request() ) {
			return;
		}

		if ( ! self::content_has_layout_block() ) {
			return;
		}

		$handle = 'bb-layout-div-entry-wrap-pad';
		wp_register_script( $handle, false, array(), BB_LAYOUT_DIV_VERSION, true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, self::entry_wrap_padding_script() );
	}

	/**
	 * Frontend reader for the theme wrapper's content inset.
	 *
	 * The wrapper's own padding is not enough. Kadence FSE unboxed sets
	 * .entry-content-wrap { padding: 0 } and keeps the gutter on an ancestor
	 * (.site-container padding: 0 var(--global-content-edge-padding)). A real
	 * wrapper is measured from the viewport to its content edge so that
	 * ancestor padding is included. A probe (selector missing on the page)
	 * uses only its own padding.
	 *
	 * @return string
	 */
	private static function entry_wrap_padding_script() {
		$selector = wp_json_encode( self::get_entry_content_wrap_selector() );

		$js = <<<'JS'
(function () {
  function selectorFrom(raw) {
    var value = String(raw || '').trim();
    if (!/^\.[_a-zA-Z-][_a-zA-Z0-9-]*$/.test(value) && !/^[a-zA-Z][a-zA-Z0-9]*$/.test(value)) {
      value = '.entry-content-wrap';
    }
    return value;
  }
  function px(value) {
    var n = parseFloat(value);
    return n > 0 ? n : 0;
  }
  function readEdges(wrap, view, fromBox) {
    var cs = view.getComputedStyle(wrap);
    var left = px(cs.paddingLeft) + px(cs.borderLeftWidth);
    var right = px(cs.paddingRight) + px(cs.borderRightWidth);
    if (fromBox && wrap.getBoundingClientRect) {
      var rect = wrap.getBoundingClientRect();
      var docEl = wrap.ownerDocument && wrap.ownerDocument.documentElement;
      var width = (docEl && docEl.clientWidth) || view.innerWidth || 0;
      var edgeLeft = rect.left + left;
      var edgeRight = width - rect.right + right;
      if (edgeLeft > left) {
        left = edgeLeft;
      }
      if (edgeRight > right) {
        right = edgeRight;
      }
    }
    return {
      left: left > 0 ? left : 0,
      right: right > 0 ? right : 0
    };
  }
  function apply(doc) {
    if (!doc || !doc.documentElement || !doc.body) {
      return;
    }
    var selector = selectorFrom(window.bbLayoutDivEntryWrapSelector);
    var section = doc.querySelector('.bb-layout-div--compensate-root-pad');
    var wrap = section && section.closest ? section.closest(selector) : null;
    if (!wrap) {
      wrap = doc.querySelector(selector);
    }
    var probe = null;
    if (!wrap) {
      if (selector.charAt(0) === '.') {
        probe = doc.createElement('div');
        probe.className = selector.slice(1);
      } else {
        probe = doc.createElement(selector);
      }
      probe.setAttribute('aria-hidden', 'true');
      probe.style.position = 'absolute';
      probe.style.visibility = 'hidden';
      probe.style.pointerEvents = 'none';
      doc.body.appendChild(probe);
      wrap = probe;
    }
    var view = doc.defaultView || window;
    var edges = readEdges(wrap, view, !probe);
    if (probe && probe.parentNode) {
      probe.parentNode.removeChild(probe);
    }
    doc.documentElement.style.setProperty('--bb-layout-div-entry-wrap-pad-left', edges.left + 'px');
    doc.documentElement.style.setProperty('--bb-layout-div-entry-wrap-pad-right', edges.right + 'px');
  }
  function run() {
    apply(document);
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
  window.addEventListener('resize', run);
})();
JS;

		return 'window.bbLayoutDivEntryWrapSelector = ' . $selector . ';' . $js;
	}

	/**
	 * Content size from the active theme (theme.json / global settings).
	 *
	 * @return string Empty when unavailable.
	 */
	public static function get_wp_theme_content_size() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}

		$content = wp_get_global_settings( array( 'layout', 'contentSize' ) );
		if ( ! is_string( $content ) ) {
			return '';
		}

		$content = trim( $content );

		return '' !== $content ? self::sanitize_size( $content ) : '';
	}

	/**
	 * Wide size from the active theme (theme.json / global settings).
	 *
	 * @return string Empty when unavailable.
	 */
	public static function get_wp_theme_wide_size() {
		if ( ! function_exists( 'wp_get_global_settings' ) ) {
			return '';
		}

		$wide = wp_get_global_settings( array( 'layout', 'wideSize' ) );
		if ( ! is_string( $wide ) ) {
			return '';
		}

		$wide = trim( $wide );

		return '' !== $wide ? self::sanitize_size( $wide ) : '';
	}

	/**
	 * Resolved width for block setting Theme content width (none).
	 *
	 * @return string
	 */
	public static function resolve_theme_content_width() {
		if ( ! self::use_plugin_theme_widths() ) {
			$theme_size = self::get_wp_theme_content_size();
			if ( '' !== $theme_size ) {
				return $theme_size;
			}
		}

		return self::get( 'theme_content_width', '840px' );
	}

	/**
	 * Resolved width for block setting Theme wide width.
	 *
	 * @return string
	 */
	public static function resolve_theme_wide_width() {
		if ( ! self::use_plugin_theme_widths() ) {
			$theme_size = self::get_wp_theme_wide_size();
			if ( '' !== $theme_size ) {
				return $theme_size;
			}
		}

		return self::get( 'theme_wide_width', '1280px' );
	}

	/**
	 * Whether fixed CSS should override theme CSS variables for content width.
	 *
	 * @return bool
	 */
	public static function should_override_theme_content_width_css() {
		return self::use_plugin_theme_widths() || '' === self::get_wp_theme_content_size();
	}

	/**
	 * Whether fixed CSS should override theme CSS variables for wide width.
	 *
	 * @return bool
	 */
	public static function should_override_theme_wide_width_css() {
		return self::use_plugin_theme_widths() || '' === self::get_wp_theme_wide_size();
	}

	/**
	 * Build CSS that applies resolved theme/wide widths when the theme does not supply them
	 * or when the site opts to force plugin widths.
	 *
	 * @return string
	 */
	public static function build_theme_width_override_css() {
		$css = '';

		$pad_desktop = self::sanitize_root_pad_css_value( self::get_resolved_root_padding_desktop() );
		$pad_tablet  = self::sanitize_root_pad_css_value( self::get_resolved_root_padding_tablet() );
		$pad_mobile  = self::sanitize_root_pad_css_value( self::get_resolved_root_padding_mobile() );
		$tablet_bp   = self::sanitize_size( self::get( 'tablet_breakpoint', '782px' ) );
		$mobile_bp   = self::sanitize_size( self::get( 'mobile_breakpoint', '480px' ) );
		if ( '' === $tablet_bp ) {
			$tablet_bp = '782px';
		}
		if ( '' === $mobile_bp ) {
			$mobile_bp = '480px';
		}

		// Active compensation size switches at the same breakpoints as hide-on-device / min-height.
		$css .= ':root{--bb-layout-div-root-pad-desktop:' . esc_attr( $pad_desktop ) . ';';
		$css .= '--bb-layout-div-root-pad-tablet:' . esc_attr( $pad_tablet ) . ';';
		$css .= '--bb-layout-div-root-pad-mobile:' . esc_attr( $pad_mobile ) . ';';
		$css .= '--bb-layout-div-root-pad:' . esc_attr( $pad_desktop ) . ';}';
		$css .= '@media (max-width:' . esc_attr( $tablet_bp ) . '){:root{--bb-layout-div-root-pad:var(--bb-layout-div-root-pad-tablet);}}';
		$css .= '@media (max-width:' . esc_attr( $mobile_bp ) . '){:root{--bb-layout-div-root-pad:var(--bb-layout-div-root-pad-mobile);}}';

		$content = self::sanitize_size( self::resolve_theme_content_width() );
		$wide    = self::sanitize_size( self::resolve_theme_wide_width() );

		if ( self::should_override_theme_content_width_css() && '' !== $content ) {
			$css .= '.wp-block-bb-layout-div.bb-layout-div .bb-layout-div__inner--theme{max-width:' . esc_attr( $content ) . ';}';
		}

		if ( self::should_override_theme_wide_width_css() && '' !== $wide ) {
			$css .= '.wp-block-bb-layout-div.bb-layout-div .bb-layout-div__inner--wide{max-width:' . esc_attr( $wide ) . ';}';
			$css .= '.wp-block-bb-layout-div.bb-layout-div.alignwide{max-width:' . esc_attr( $wide ) . ';}';
		}

		return $css;
	}

	/**
	 * Enqueue resolved theme/wide width overrides for frontend and editor preview.
	 *
	 * Skipped on REST / admin-ajax so CSS builders never run during post save
	 * (avoids notices/fatals corrupting wp/v2 JSON responses).
	 *
	 * @return void
	 */
	public static function enqueue_theme_width_styles() {
		if ( self::is_rest_or_ajax_request() ) {
			return;
		}

		if ( ! self::content_has_layout_block() ) {
			return;
		}

		$css = self::build_theme_width_override_css();
		if ( '' === $css ) {
			return;
		}

		$css     = wp_strip_all_tags( $css );
		$handles = array( 'bb-layout-div-style' );

		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'bb/layout-div' ) ) {
			if ( function_exists( 'generate_block_asset_handle' ) ) {
				$block_style_handle = generate_block_asset_handle( 'bb/layout-div', 'style' );
				if ( $block_style_handle && ! in_array( $block_style_handle, $handles, true ) ) {
					$handles[] = $block_style_handle;
				}
			}
		}

		foreach ( $handles as $handle ) {
			if ( ! wp_style_is( $handle, 'registered' ) ) {
				if ( 'bb-layout-div-style' !== $handle ) {
					continue;
				}

				wp_register_style(
					$handle,
					BB_LAYOUT_DIV_URL . 'blocks/layout-div/style.css',
					array(),
					BB_LAYOUT_DIV_VERSION
				);
			}

			wp_enqueue_style( $handle );
			wp_add_inline_style( $handle, $css );
		}
	}

	/**
	 * Whether this view's content contains the layout section block.
	 *
	 * @return bool
	 */
	public static function content_has_layout_block() {
		if ( function_exists( 'has_block' ) && has_block( 'bb/layout-div' ) ) {
			return true;
		}

		if ( is_admin() && isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post id. Does not change state.
			$post_id = absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post id. Does not change state.
			if ( $post_id && function_exists( 'has_block' ) && has_block( 'bb/layout-div', $post_id ) ) {
				return true;
			}
		}

		global $wp_query;
		if ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $candidate ) {
				if ( $candidate instanceof WP_Post && has_block( 'bb/layout-div', $candidate ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the current request is REST or admin-ajax (must not emit CSS/HTML).
	 *
	 * @return bool
	 */
	public static function is_rest_or_ajax_request() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return true;
		}

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}

		return false;
	}

	/**
	 * Editor/REST payload for theme width resolution.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_theme_width_editor_state() {
		return array(
			'themeContentWidth'           => self::resolve_theme_content_width(),
			'themeWideWidth'              => self::resolve_theme_wide_width(),
			'usePluginThemeWidths'        => self::use_plugin_theme_widths(),
			'wpThemeContentSize'          => self::get_wp_theme_content_size(),
			'wpThemeWideSize'             => self::get_wp_theme_wide_size(),
			'overrideThemeContentWidthCss' => self::should_override_theme_content_width_css(),
			'overrideThemeWideWidthCss'   => self::should_override_theme_wide_width_css(),
		);
	}

	/**
	 * Render settings page.
	 */
	public static function render_page() {
		if ( ! self::can_view_page() ) {
			wp_die(
				esc_html__( 'You do not have permission to access these settings.', 'insight-flex-layout-section' ),
				esc_html__( 'Forbidden', 'insight-flex-layout-section' ),
				array( 'response' => 403 )
			);
		}

		$can_manage = self::can_manage_settings();
		$active_tab = self::get_active_tab();
		?>
		<div class="wrap iflxs-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php settings_errors( 'bb_layout_div' ); ?>

			<nav class="nav-tab-wrapper iflxs-settings__tabs" aria-label="<?php esc_attr_e( 'Insight Flex Layout Section settings sections', 'insight-flex-layout-section' ); ?>">
				<?php if ( $can_manage ) : ?>
					<a
						href="<?php echo esc_url( self::get_tab_url( 'settings' ) ); ?>"
						class="nav-tab<?php echo 'settings' === $active_tab ? ' nav-tab-active' : ''; ?>"
					>
						<?php esc_html_e( 'Settings', 'insight-flex-layout-section' ); ?>
					</a>
				<?php endif; ?>
				<a
					href="<?php echo esc_url( self::get_tab_url( 'guide' ) ); ?>"
					class="nav-tab<?php echo 'guide' === $active_tab ? ' nav-tab-active' : ''; ?>"
				>
					<?php esc_html_e( 'Guide', 'insight-flex-layout-section' ); ?>
				</a>
				<a
					href="<?php echo esc_url( self::get_tab_url( 'license' ) ); ?>"
					class="nav-tab<?php echo 'license' === $active_tab ? ' nav-tab-active' : ''; ?>"
				>
					<?php esc_html_e( 'License', 'insight-flex-layout-section' ); ?>
				</a>
			</nav>

			<?php
			if ( 'guide' === $active_tab ) {
				self::render_guide_tab();
			} elseif ( 'license' === $active_tab ) {
				self::render_license_tab();
			} elseif ( $can_manage ) {
				self::render_settings_tab();
			} else {
				self::render_guide_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * License tab. This free plugin has no license key.
	 *
	 * @return void
	 */
	private static function render_license_tab() {
		$support_url = defined( 'BB_LAYOUT_DIV_SUPPORT_URL' ) ? BB_LAYOUT_DIV_SUPPORT_URL : 'https://wpinsight.eu/support/';
		?>
		<div class="iflxs-settings__panel iflxs-settings__panel--license iflxs-license-page">
			<h2 class="iflxs-license-heading"><?php esc_html_e( 'License details', 'insight-flex-layout-section' ); ?></h2>
			<p class="iflxs-license-copy"><?php esc_html_e( 'This free plugin does not use a license key. It keeps working without one.', 'insight-flex-layout-section' ); ?></p>
			<p class="iflxs-license-copy iflxs-license-support">
				<a href="<?php echo esc_url( $support_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support', 'insight-flex-layout-section' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the Settings tab.
	 */
	private static function render_settings_tab() {
		if ( ! self::can_manage_settings() ) {
			return;
		}

		$defaults = self::get_defaults();
		$stored   = self::get_stored();
		?>
		<div class="iflxs-settings__panel iflxs-settings__panel--settings">
			<div class="notice notice-info inline">
				<p><?php esc_html_e( 'The settings of Insight Flex Layout Section are available only to administrators.', 'insight-flex-layout-section' ); ?></p>
			</div>
			<form method="post" action="options.php">
				<?php settings_fields( 'bb_layout_div_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bb_theme_content_width"><?php esc_html_e( 'Content width (none)', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[theme_content_width]" id="bb_theme_content_width" type="text" value="<?php echo esc_attr( $stored['theme_content_width'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['theme_content_width'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used for block setting Theme content width (none). Applies when the active theme does not expose a content size, or when “Always use these widths” is enabled below. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_theme_wide_width"><?php esc_html_e( 'Content width (wide)', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[theme_wide_width]" id="bb_theme_wide_width" type="text" value="<?php echo esc_attr( $stored['theme_wide_width'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['theme_wide_width'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used for block setting Theme wide width. Applies when the active theme does not expose a wide size, or when “Always use these widths” is enabled below.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Theme width source', 'insight-flex-layout-section' ); ?></th>
						<td>
							<label for="bb_use_plugin_theme_widths">
								<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[use_plugin_theme_widths]" id="bb_use_plugin_theme_widths" type="checkbox" value="1" <?php checked( self::use_plugin_theme_widths() ); ?> />
								<?php esc_html_e( 'Always use these widths (ignore theme content/wide sizes)', 'insight-flex-layout-section' ); ?>
							</label>
							<p class="description">
								<?php
								if ( self::use_plugin_theme_widths() ) {
									esc_html_e( 'Theme content width and Theme wide width blocks always use the values above.', 'insight-flex-layout-section' );
								} elseif ( '' !== self::get_wp_theme_content_size() || '' !== self::get_wp_theme_wide_size() ) {
									printf(
										/* translators: 1: theme content size or em dash, 2: theme wide size or em dash */
										esc_html__( 'Currently detected from the active theme: content %1$s, wide %2$s. Leave unchecked to use those values on block themes; the fields above still apply as fallback on classic themes.', 'insight-flex-layout-section' ),
										esc_html( self::get_wp_theme_content_size() ?: '—' ),
										esc_html( self::get_wp_theme_wide_size() ?: '—' )
									);
								} else {
									esc_html_e( 'No theme content/wide sizes were detected. The values above are used for Theme content width and Theme wide width blocks.', 'insight-flex-layout-section' );
								}
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_respect_entry_content_wrap"><?php esc_html_e( 'Respect theme wrapper', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[respect_entry_content_wrap]" id="bb_respect_entry_content_wrap" type="checkbox" value="1" <?php checked( self::respect_entry_content_wrap() ); ?> />
							<label for="bb_entry_content_wrap_selector"><?php esc_html_e( 'Theme wrapper', 'insight-flex-layout-section' ); ?></label>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[entry_content_wrap_selector]" id="bb_entry_content_wrap_selector" type="text" value="<?php echo esc_attr( self::get_entry_content_wrap_selector() ); ?>" class="regular-text" placeholder=".entry-content-wrap" />
							<p class="description"><?php esc_html_e( 'Only for themes that do not use WordPress root padding, such as Kadence in FSE mode. Paste one wrapper. Kadence: .entry-content-wrap. Astra: .ast-container. GeneratePress: .inside-article. Blocksy: .ct-container. Leave this off on a normal FSE theme.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_default_custom_width"><?php esc_html_e( 'Default custom max width', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_custom_width]" id="bb_default_custom_width" type="text" value="<?php echo esc_attr( $stored['default_custom_width'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['default_custom_width'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Used when Inner content width is set to Custom. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_default_padding"><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_padding]" id="bb_default_padding" type="text" value="<?php echo esc_attr( '' !== trim( $stored['default_padding'] ) ? $stored['default_padding'] : $defaults['default_padding'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['default_padding'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Auto padding when block padding is not set manually. Top-level sections use this for top and bottom always, and for left and right when the section has a background and outer align is not full — or when align is full, Compensate root padding is off, and a background is present. On align full with Compensate root padding on (default), left and right stay 0 (Root-padding compensation below is the horizontal inset). Without a background, top-level left/right stay 0 in block Spacing. Nested sections with a background get this value on all sides. Use Remove horizontal padding in Layout settings → Gap to force left and right to 0. Manual padding in the block Styles panel overrides auto rules. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Root-padding compensation', 'insight-flex-layout-section' ); ?></th>
						<td>
							<p>
								<label for="bb_root_padding_desktop"><?php esc_html_e( 'Desktop', 'insight-flex-layout-section' ); ?></label><br />
								<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[root_padding_desktop]" id="bb_root_padding_desktop" type="text" value="<?php echo esc_attr( '' !== trim( $stored['root_padding_desktop'] ) ? $stored['root_padding_desktop'] : $defaults['root_padding_desktop'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['root_padding_desktop'] ); ?>" />
							</p>
							<p>
								<label for="bb_root_padding_tablet"><?php esc_html_e( 'Tablet', 'insight-flex-layout-section' ); ?></label><br />
								<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[root_padding_tablet]" id="bb_root_padding_tablet" type="text" value="<?php echo esc_attr( '' !== trim( $stored['root_padding_tablet'] ) ? $stored['root_padding_tablet'] : $defaults['root_padding_tablet'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['root_padding_tablet'] ); ?>" />
							</p>
							<p>
								<label for="bb_root_padding_mobile"><?php esc_html_e( 'Mobile', 'insight-flex-layout-section' ); ?></label><br />
								<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[root_padding_mobile]" id="bb_root_padding_mobile" type="text" value="<?php echo esc_attr( '' !== trim( $stored['root_padding_mobile'] ) ? $stored['root_padding_mobile'] : $defaults['root_padding_mobile'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['root_padding_mobile'] ); ?>" />
							</p>
							<p class="description"><?php esc_html_e( 'For a full-width section with Compensate root padding on. Leave desktop, tablet, and mobile empty to keep the theme’s side space. A number in a field replaces that space.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_default_margin"><?php esc_html_e( 'Default margin', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_margin]" id="bb_default_margin" type="text" value="<?php echo esc_attr( '' !== trim( $stored['default_margin'] ) ? $stored['default_margin'] : $defaults['default_margin'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['default_margin'] ); ?>" />
							<p class="description"><?php esc_html_e( 'This margin is set for all new and existing sections, unless overruled by block settings. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_default_gap"><?php esc_html_e( 'Default gap', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_gap]" id="bb_default_gap" type="text" value="<?php echo esc_attr( '' !== trim( $stored['default_gap'] ) ? $stored['default_gap'] : $defaults['default_gap'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['default_gap'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Space between direct child blocks when a section uses flow, flex, or grid and the block gap fields are left empty. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_tablet_breakpoint"><?php esc_html_e( 'Tablet breakpoint', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[tablet_breakpoint]" id="bb_tablet_breakpoint" type="text" value="<?php echo esc_attr( $stored['tablet_breakpoint'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['tablet_breakpoint'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Max viewport width for tablet layout overrides. Leave empty to use the default shown in grey. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bb_mobile_breakpoint"><?php esc_html_e( 'Mobile breakpoint', 'insight-flex-layout-section' ); ?></label></th>
						<td>
							<input name="<?php echo esc_attr( self::OPTION_KEY ); ?>[mobile_breakpoint]" id="bb_mobile_breakpoint" type="text" value="<?php echo esc_attr( $stored['mobile_breakpoint'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( $defaults['mobile_breakpoint'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Max viewport width for mobile layout overrides. Leave empty to use the default shown in grey. Accepted: px, %, em, rem. Plain numbers become px.', 'insight-flex-layout-section' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the Guide tab.
	 */
	private static function render_guide_tab() {
		?>
		<div class="iflxs-settings__panel iflxs-settings__panel--guide">
			<p class="iflxs-settings__intro">
				<?php
				esc_html_e(
					'Insight Flex Layout Section is a nestable container block for page sections — full-width backgrounds with controlled inner content width, responsive layout types, and spacing that stays predictable when blocks are nested.',
					'insight-flex-layout-section'
				);
				?>
			</p>

			<section>
				<h2><?php esc_html_e( 'Layout types', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'Choose a direction / layout type in the block sidebar. Each type can have its own tablet and mobile overrides via the Desktop / Tablet / Mobile tabs.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Flow', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Default vertical stack — like a normal document flow. Best for hero sections, text blocks, and simple stacked content. Use Gap to control vertical spacing between child blocks.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Flex row', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Horizontal layout: children sit side by side. Use Horizontal alignment (Left, Center, Right, Stretch), Vertical alignment, Wrap, and Reverse order. Stretch makes nested Insight Flex Layout Sections equal height in one row. Child width controls how wide each nested section is per breakpoint (mobile defaults to full width). Use flex row when columns need unequal widths — for example 30% / 70%. See “Grid vs flex row — column proportions” below.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Flex column', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Vertical flex layout with alignment controls. Horizontal alignment positions items left, center, right, or full width; Vertical alignment controls distribution along the column (Top, Middle, Bottom, Stretch, Space between, and similar). Reverse order flips the visual order of children.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Grid', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'CSS grid with a configurable number of columns. All columns share the same width — 2 columns means 50% / 50%, 3 columns means equal thirds. Gap sets spacing between grid cells. On smaller viewports you can override columns per breakpoint so content reflows cleanly. For unequal splits such as 30% / 70%, use Flex row instead. See “Grid vs flex row — column proportions” below.', 'insight-flex-layout-section' ); ?></p>
			</section>

			<section>
				<h2><?php esc_html_e( 'Content distribution', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'Content distribution is only on an inner section, a section placed inside another section. A top-level section does not show this control.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'It sets how that section places its child blocks in the free space: Start, Center, End, or Between. Start keeps the children at the beginning. Center groups them in the middle. End puts them at the far end. Between puts the first child at the beginning and the last child at the far end, with the free space between them.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Flow and Flex column place children from top to bottom. Flex row and Grid place them from left to right.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'If you do not choose a value, the section stays as it was. No placement is added.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'The section’s placement wins for that direction. Content distribution is justify-content on the section. A child block’s Align setting, when it sets align-self, only moves that one block on the other axis: sideways in Flow and Flex column, or up and down in a Flex row. It does not cancel Start, Center, End, or Between. justify-self on a child does nothing in Flow, Flex row, or Flex column. In Grid it only moves that block inside its own cell. The section still places the row of cells.', 'insight-flex-layout-section' ); ?></p>
			</section>

			<section>
				<h2><?php esc_html_e( 'Grid vs flex row — column proportions', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'Grid and flex row both place nested sections side by side, but they handle column widths differently. Picking the right one avoids confusion when you want equal columns versus an uneven split such as 30% / 70%.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Grid = equal columns', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'When you set a parent section to Grid with 2 columns, each direct child gets the same width — a 50% / 50% split. With 3 columns, you get three equal tracks (33% / 33% / 33%), and so on. The plugin distributes space evenly; there is no per-child width control in grid layouts.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'That is intentional. Grid is best when you want a fixed number of equal columns and clean reflow on smaller screens (for example 3 columns on desktop, 2 on tablet, 1 on mobile). Nested sections inside a grid do not show Child width in the sidebar because grid column sizing is controlled by the parent’s column count, not by individual children.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Flex row = custom column widths', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'For unequal splits — 30% / 70%, 40% / 60%, a fixed sidebar width in px, and similar — use Flex row on the parent section instead of Grid. Select each nested Insight Flex Layout Section and set Child width on the Desktop (and optionally Tablet / Mobile) tab. Accepted units: px, %, em, rem.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Leave Child width empty on a sibling when you want that section to fill whatever space remains. For example, set the left section to 30% and leave the right section empty — the right column grows to fill the rest of the row.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Example: 30% / 70% layout', 'insight-flex-layout-section' ); ?></h3>
				<ol>
					<li><?php esc_html_e( 'Add a parent Insight Flex Layout Section and set Layout to Flex row (not Grid).', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Nest two Insight Flex Layout Sections inside it.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Select the first nested section → Child width → 30% (Desktop).', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Select the second nested section → Child width → 70%, or leave empty to fill the remaining space.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'On Mobile, set each child to 100% (or leave empty for the default full-width stack) so columns stack vertically.', 'insight-flex-layout-section' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'Optional: on the flex-row parent, set Vertical alignment to Stretch if both columns should share the same height.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Which layout should I use?', 'insight-flex-layout-section' ); ?></h3>
				<ul>
					<li><strong><?php esc_html_e( 'Equal columns (50/50, three-up, four-up)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'Grid. Set the column count on the parent and override it per breakpoint if needed.', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Unequal columns (30/70, fixed sidebar, mixed px and %)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'Flex row + Child width on each nested section.', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Stack on mobile', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'Grid: set columns to 1 on tablet or mobile. Flex row: use Child width 100% on mobile, or rely on the default full-width behavior when Child width is empty.', 'insight-flex-layout-section' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'A grid without inner sections stores blocks row by row (heading, heading, paragraph, paragraph, button, button). Stack on mobile makes one column in that order, so a heading does not stay with its own paragraph and button. Inner sections do not have this limit: each section is one column, so its heading, text, and button stay together on mobile.', 'insight-flex-layout-section' ); ?></p>
			</section>

			<section>
				<h2><?php esc_html_e( 'Supported units', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'For size fields (gap, custom width, child width, and site-wide defaults), a plain number is always treated as px — for example 24 becomes 24px.', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Gap — px, %, em, rem', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Custom inner content width — px, %, em, rem', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Child width (flex row) — px, %, em, rem', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Default padding, margin, and breakpoints (Settings tab) — px, %, em, rem', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Root-padding compensation (Settings tab) — px, rem, em', 'insight-flex-layout-section' ); ?></li>
				</ul>
			</section>

			<section>
				<h2><?php esc_html_e( 'Inner content width — explained simply', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'Each Insight Flex Layout Section has two layers:', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'The outer section — can run full width (background, padding, border).', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'The inner content area — where your blocks live. Inner content width controls how wide that inner area may grow.', 'insight-flex-layout-section' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Think of it like a slide in a frame: the frame can be edge-to-edge, while the slide inside can stay narrower and centered.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'The four block options', 'insight-flex-layout-section' ); ?></h3>
				<ul>
					<li><strong><?php esc_html_e( 'Theme content width (none)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'the normal content column — the same width as regular page text in your theme (often around 740–1000px on classic themes).', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Theme wide width', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'a wider column for layouts that need more horizontal space (often around 1200–1450px).', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Custom max width', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'you choose the exact max width, with separate values for desktop, tablet, and mobile.', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Full width (no constraint)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'inner content uses the full section width — useful when the section itself is already the size you want.', 'insight-flex-layout-section' ); ?></li>
				</ul>

				<h3><?php esc_html_e( 'Where do “theme” widths come from?', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Modern block themes (FSE) store layout sizes in theme.json. WordPress exposes them as standard “content size” and “wide size” values. When those are available, Theme content width (none) and Theme wide width follow your theme automatically.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Many classic themes do not expose those values in a way blocks can read. The section may then look wider or narrower than the rest of the page. That is normal — it is a WordPress limitation, not something unique to this plugin.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Site-wide width settings (Settings tab)', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Under Settings → Insight Flex Layout Section → Settings you can set fallback widths for the whole site:', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><strong><?php esc_html_e( 'Content width (none)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'used when a block is set to Theme content width (none) and the theme does not provide a content size (typical on classic themes). Default: 840px.', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Content width (wide)', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'used when a block is set to Theme wide width and the theme does not provide a wide size. Default: 1280px.', 'insight-flex-layout-section' ); ?></li>
					<li><strong><?php esc_html_e( 'Always use these widths', 'insight-flex-layout-section' ); ?></strong> — <?php esc_html_e( 'when checked, Theme content width (none) and Theme wide width always use the values above, even on block themes. Use this when you want every site to share the same widths regardless of theme.', 'insight-flex-layout-section' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'When “Always use these widths” is off and your theme does provide layout sizes, the theme wins. When the theme does not, or the checkbox is on, the plugin settings are used.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Which option should I pick?', 'insight-flex-layout-section' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Block theme and you want sections to match post content → Theme content width (none).', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Block theme and you want a wider inner area → Theme wide width.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Classic theme, or sections look too wide/narrow → set Content width (none) and Content width (wide) on the Settings tab to match your theme (for example 800px and 1280px), then use Theme content width (none) / Theme wide width on blocks.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'One section needs an exact width → Custom max width on that block.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Background is full width but content should span the whole section → Full width (no constraint).', 'insight-flex-layout-section' ); ?></li>
				</ul>

				<h3><?php esc_html_e( 'Custom max width vs theme widths', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Default custom max width (Settings tab) applies only when you choose Custom max width on a block — it is not the same as Theme content width (none). Use Custom when a single section needs its own width; use Theme options when you want consistency with (or a site-wide fallback for) normal and wide content columns.', 'insight-flex-layout-section' ); ?></p>

				<?php if ( '' !== self::get_wp_theme_content_size() || '' !== self::get_wp_theme_wide_size() ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: 1: detected content size, 2: detected wide size */
							esc_html__( 'On this site, WordPress currently reports theme layout sizes: content %1$s, wide %2$s.', 'insight-flex-layout-section' ),
							esc_html( self::get_wp_theme_content_size() ?: '—' ),
							esc_html( self::get_wp_theme_wide_size() ?: '—' )
						);
						?>
					</p>
				<?php else : ?>
					<p class="description">
						<?php esc_html_e( 'On this site, WordPress did not report theme content/wide sizes — Theme content width and Theme wide width blocks use the Content width (none) and Content width (wide) values from the Settings tab.', 'insight-flex-layout-section' ); ?>
					</p>
				<?php endif; ?>
			</section>

			<section>
				<h2><?php esc_html_e( 'Sections and padding', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'The Insight Flex Layout Section block applies padding in a simple, predictable way so content stays readable on every device — including mobile and tablet.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Unless you override padding in the block Styles panel, the plugin applies site-wide defaults automatically. Top-level sections get Default padding on top and bottom. Without a background, block Spacing left and right stay 0; Root-padding compensation is a separate CSS inset on top-level align-full shells (when the block toggle is on). With a background and outer align not full, left and right use Default padding — the same auto behaviour as nested sections. On align full, left and right stay 0 when Compensate root padding is on (compensation alone is the horizontal inset, including with a background — avoids double padding); when the toggle is off and a background is present, left and right use Default padding. Nested sections without a background get 0; nested sections with a background get Default padding on all sides.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Padding is applied to the outer section wrapper. Inner content width (Theme content width, Theme wide width, or Full width) controls how wide the content column is inside the section. Content: wide is the same whether the outer align is wide or full — the plugin owns that column for top-level sections. Root-padding compensation sits outside that column so full + constrained content can match wide + wide edges.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Root-padding compensation', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Compensate root padding is for a full-width section. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'On each block the toggle is on by default. It applies when:', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'the section is top-level,', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'outer align is full,', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'and content width is constrained (wide, theme, or custom).', 'insight-flex-layout-section' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'It does not apply when align is wide or none.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Respect theme wrapper', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Respect theme wrapper is only for themes that do not use WordPress root padding, such as Kadence in FSE mode. Paste one wrapper in Theme wrapper. Kadence: .entry-content-wrap. Astra: .ast-container. GeneratePress: .inside-article. Blocksy: .ct-container. Leave that toggle off on a normal FSE theme. The section must be full width, and Compensate root padding must be on. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Automatic padding when a section has a background', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Unless spacing is set manually in the block Styles panel, the plugin applies Default padding from settings as follows:', 'insight-flex-layout-section' ); ?></p>
				<table class="widefat striped" style="max-width: 960px; margin-top: 1em; margin-bottom: 1em;">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Situation', 'insight-flex-layout-section' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Top / bottom', 'insight-flex-layout-section' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Left / right', 'insight-flex-layout-section' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><?php esc_html_e( 'No background', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( '0 in Spacing (top-level)', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Background + align wide or none', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Background + align full + Compensate root padding on', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( '0 — root-padding compensation is the horizontal inset', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Background + align full + Compensate root padding off', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Default padding (inner padding so text clears the background edge)', 'insight-flex-layout-section' ); ?></td>
						</tr>
					</tbody>
				</table>
				<p><?php esc_html_e( 'Why full with Compensate on is different: on full width, horizontal Default padding would stack on top of root-padding compensation and make the content column too narrow. Vertical padding still applies so content doesn’t sit against the top/bottom of the background. Turn Compensate off when you want Default left/right padding on a full + background section instead of (or without) compensation.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'If the section already has a background and you change align or the compensate toggle:', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'full → wide or none → left/right Default padding is applied again', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'wide or none → full with Compensate on → left/right clear to 0 (compensation owns the inset)', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'full + Compensate on → off → left/right become Default padding when a background is present', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'full + Compensate off → on → left/right clear to 0 again', 'insight-flex-layout-section' ); ?></li>
				</ul>
				<p><?php esc_html_e( 'Manual padding in Styles always wins. Remove horizontal padding in Layout → Gap still forces left/right to 0 when needed.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Short checklist', 'insight-flex-layout-section' ); ?></h3>
				<ol>
					<li><?php esc_html_e( 'Set Root-padding compensation (desktop / tablet / mobile) for your theme.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Use full for full-bleed backgrounds; keep Compensate root padding on if content should match wide sections.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Expect Spacing L/R to stay 0 on full when Compensate is on; turn Compensate off + add a background to get Default L/R.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'On wide/none + background, expect Default padding on all sides (compensate toggle does not apply).', 'insight-flex-layout-section' ); ?></li>
				</ol>

				<h3><?php esc_html_e( 'Padding reference (all situations)', 'insight-flex-layout-section' ); ?></h3>
				<table class="widefat striped" style="max-width: 960px; margin-top: 1em; margin-bottom: 1em;">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Situation', 'insight-flex-layout-section' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Padding', 'insight-flex-layout-section' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<tr>
							<td><?php esc_html_e( 'Top-level section (not nested)', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Top and bottom = Default padding; left and right in Spacing = 0 without a background; with a background and align wide/none, left and right = Default padding; with a background and align full, left and right = 0 when Compensate root padding is on (Root-padding compensation is CSS-only), or Default padding when Compensate is off', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Container section (has nested Insight Flex Layout Sections)', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Same as top-level when the container is top-level; nested containers without a background stay at 0', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Leaf section (no nested sections, or inner column)', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'All sides (top, right, bottom, left) when the section has a background; otherwise 0 when nested', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Outer align wide vs full + Inner content width: Theme wide width', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Content column width matches in both cases (plugin-owned wide column); outer align only changes how wide the background shell is', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Align full + flex row or grid + inner columns without backgrounds', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Use Root-padding compensation (Settings + block toggle) or Remove horizontal padding as needed; stacked content should not rely on all-sides 20px auto L/R', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Inner content width: Theme content width (none)', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Inner column limited to theme content width, centered; root-padding compensation does not shrink that column below the theme size on large screens', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Inner content width: Theme wide width', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Inner column uses theme wide width, centered; same edges for outer wide and outer full', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Inner content width: Full width', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Inner content fills the space inside the outer section (root-padding compensation does not apply when content is full)', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Remove horizontal padding is on', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Left and right forced to 0; top and bottom stay as they are (auto or manual)', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Manual padding edited in Styles panel', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Your values — section switches to custom spacing', 'insight-flex-layout-section' ); ?></td>
						</tr>
						<tr>
							<td><?php esc_html_e( 'Background added or removed', 'insight-flex-layout-section' ); ?></td>
							<td><?php esc_html_e( 'Auto-managed sections sync padding: nested sections toggle all-sides Default padding with a background; top-level sections toggle left/right between 0 (no background, or align full with Compensate on) and Default padding (background + wide/none, or align full + background with Compensate off). Root-padding compensation stays a separate CSS layer on align full when the toggle is on. Manual/custom spacing is not overwritten', 'insight-flex-layout-section' ); ?></td>
						</tr>
					</tbody>
				</table>

				<h3><?php esc_html_e( 'Nested sections', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Each nested section (for example in a flex row 70/30 layout) has its own outer wrapper and its own default padding on all sides. Nested sections in flex row or grid default to full inner content width so columns fill their slot correctly.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Remove horizontal padding', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'In Layout settings → Gap (Desktop tab), below the gap fields, turn on Remove horizontal padding when content should run edge-to-edge within the section — for example inside a flex-row column when the parent already provides side inset. This only sets left and right to 0; top and bottom are unchanged, including when you add or remove a background. Turn it off again to restore left and right from auto or manual padding.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Examples', 'insight-flex-layout-section' ); ?></h3>
				<ul>
					<li><?php esc_html_e( 'Align full hero section, no background → default top/bottom padding; Spacing left/right stay 0; Root-padding compensation applies on the shell when the block toggle is on (often 0 until calibrated); content: wide matches align wide + content wide.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Colored band with align full → background spans full width; content: wide stays the theme wide column, same as an align wide shell.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Align full + background + Compensate root padding on → Default top/bottom; Spacing L/R stay 0; compensation is the horizontal inset (root-pad only). Turn Compensate off → Default L/R so text clears the background edge without stacking on compensation.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Flex row 70/30 → each nested section has its own padding when it has a background; use Remove horizontal padding on a column if you need less side inset.', 'insight-flex-layout-section' ); ?></li>
				</ul>
			</section>

			<section>
				<h2><?php esc_html_e( 'Block settings', 'insight-flex-layout-section' ); ?></h2>

				<h3><?php esc_html_e( 'Gap', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Spacing between direct children inside the inner content area. When a parent uses Gap, nested children automatically have their own block margins cleared so spacing is not doubled. Set vertical and horizontal gap separately. On the Desktop tab, Remove horizontal padding appears below the gap fields — use it to drop left and right section padding without changing top and bottom.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Inner content width (quick reference)', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Set this under Content max width in the block sidebar. See “Inner content width — explained simply” above for full details.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Child width (flex row only)', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'When this block is a direct child of a flex-row parent, you can set its width per device — for example 50% on desktop and 100% on mobile. Accepted units: px, %, em, rem.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Quick layout presets (empty sections)', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'When a section has no inner blocks yet, the Layout settings sidebar shows Quick layout. Row presets (flex row only) insert two nested sections and pre-fill Child width on desktop — for example 50/50, 50/flex, 70/30, 30/70, 30/flex, or 66/34. Percentage splits scale together with the row. 50/flex and 30/flex convert that share of the parent content width to px as a start value; you can then set your own fixed width (px, rem, or em — not %). Stacked sections switches the parent to Flex column and adds 2–6 nested sections for multiple topics under one background. Presets only set existing block attributes; the frontend markup is unchanged.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Order mobile', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Visible on the Mobile device tab only. Lower numbers appear first when flex items stack on mobile, without changing desktop order.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Compensate root padding', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'This toggle is for a full-width section. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Respect theme wrapper is only for themes that do not use WordPress root padding, such as Kadence in FSE mode. Paste one wrapper: Kadence .entry-content-wrap, Astra .ast-container, GeneratePress .inside-article, Blocksy .ct-container. Leave that toggle off on a normal FSE theme.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Margin, padding, background, border', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Standard Gutenberg controls on the outer section wrapper. Backgrounds and padding apply to the full aligned width; inner content width constrains the blocks inside.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'Auto padding: top-level sections use Default padding for top/bottom. Spacing left/right stay 0 without a background; on align full with Compensate root padding on, left/right stay 0 (Root-padding compensation is a separate CSS inset); with a background and align wide/none — or align full with Compensate off — left/right use Default padding. Same on/off idea as nested sections. See “Sections and padding” above. Use Remove horizontal padding in Layout settings → Gap when you need left and right at zero without changing top and bottom.', 'insight-flex-layout-section' ); ?></p>

				<h3><?php esc_html_e( 'Overlay link and visibility', 'insight-flex-layout-section' ); ?></h3>
				<p><?php esc_html_e( 'Overlay link makes the whole section clickable with a fixed URL, while inner links and buttons stay usable. Section Visibility hides the section on desktop, tablet, or mobile.', 'insight-flex-layout-section' ); ?></p>
			</section>

			<section>
				<h2><?php esc_html_e( 'Site-wide defaults (Settings tab)', 'insight-flex-layout-section' ); ?></h2>
				<p><?php esc_html_e( 'The Settings tab is available to Administrators only. The Guide tab is available to anyone who can edit posts.', 'insight-flex-layout-section' ); ?></p>
				<p><?php esc_html_e( 'These values apply across the site unless a block overrides them.', 'insight-flex-layout-section' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'Content width (none) and Content width (wide) — control Theme content width (none) and Theme wide width when the theme has no layout sizes, or when “Always use these widths” is enabled.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Default custom max width — pre-fills Custom max width when you choose that option on a block.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Default padding, Root-padding compensation (desktop / tablet / mobile), margin, and gap — applied unless overridden in the block. Root-padding compensation is CSS-only on top-level align-full shells with the block toggle on (not block Spacing); Default padding drives auto Spacing values (L/R with background when align is not full, or when align is full with Compensate off).', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Compensate root padding is for a full-width section. Leave desktop, tablet, and mobile empty to keep the theme’s side space. A number replaces that space. Respect theme wrapper and Theme wrapper are only for themes that do not use WordPress root padding, such as Kadence in FSE mode. Paste one wrapper: Kadence .entry-content-wrap, Astra .ast-container, GeneratePress .inside-article, Blocksy .ct-container. Leave that toggle off on a normal FSE theme.', 'insight-flex-layout-section' ); ?></li>
					<li><?php esc_html_e( 'Tablet and mobile breakpoints — control when responsive overrides and Order mobile take effect.', 'insight-flex-layout-section' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
	}
}
