<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Server-side block rendering.
 *
 * @package BbLayoutDiv
 */

/**
 * Render callback for bb/layout-div.
 */
class Bb_Layout_Div_Render {

	/**
	 * Track unique IDs already rendered on this request.
	 *
	 * @var array<string,int>
	 */
	private static $seen_unique_ids = array();

	/**
	 * Track scoped CSS already enqueued on this request.
	 *
	 * @var array<string,bool>
	 */
	private static $added_css_hashes = array();

	/**
	 * Whether responsive visibility CSS was enqueued for this request.
	 *
	 * @var bool
	 */
	private static $visibility_styles_enqueued = false;

	/**
	 * Layout-related class prefixes on the inner container.
	 *
	 * @var string[]
	 */
	private static $layout_class_prefixes = array(
		'is-layout-',
		'is-content-justification-',
		'is-vertical',
		'is-nowrap',
		'wp-container-',
	);

	/**
	 * Render the block.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Inner blocks HTML.
	 * @param WP_Block $block      Block instance.
	 * @return string
	 */
	public static function render( $attributes, $content, $block ) {
		$defaults = Bb_Layout_Div_Settings::get_all();

		$attrs = wp_parse_args(
			$attributes,
			array(
				'contentWidthMode'          => 'theme',
				'customContentWidthDesktop' => '',
				'customContentWidthTablet'  => '',
				'customContentWidthMobile'  => '',
				'linkUrl'                   => '',
				'linkDynamicPreset'         => '',
				'linkMetaKey'               => '',
				'linkTarget'                => '',
				'linkRel'                   => '',
				'hideOnDesktop'             => false,
				'hideOnTablet'              => false,
				'hideOnMobile'              => false,
				'uniqueId'                  => '',
				'bgImageDynamicType'        => '',
				'bgImageDynamicValue'       => '',
				'layoutTablet'              => array(),
				'layoutMobile'              => array(),
				'minHeightDesktop'          => '',
				'minHeightTablet'           => '',
				'minHeightMobile'           => '',
				'compensateRootPadding'     => true,
			)
		);

		$link_url  = self::resolve_link_url( $attrs );
		$unique_id = self::resolve_unique_id( $attrs );

		$extra_classes = array( 'bb-layout-div' );

		if ( $link_url ) {
			$extra_classes[] = 'is-linked';
		}
		if ( $attrs['hideOnDesktop'] ) {
			$extra_classes[] = 'bb-layout-div--hide-desktop';
		}
		if ( $attrs['hideOnTablet'] ) {
			$extra_classes[] = 'bb-layout-div--hide-tablet';
		}
		if ( $attrs['hideOnMobile'] ) {
			$extra_classes[] = 'bb-layout-div--hide-mobile';
		}
		if ( self::should_add_compensate_root_pad_class( $attributes, $block ) ) {
			$extra_classes[] = 'bb-layout-div--compensate-root-pad';
		}
		if (
			class_exists( 'Bb_Layout_Div_Settings' )
			&& Bb_Layout_Div_Settings::respect_entry_content_wrap()
			&& ! self::is_nested_in_gap_managed_parent( $block )
			&& 'full' === self::resolve_block_align( $attributes )
		) {
			$extra_classes[] = 'bb-layout-div--respect-entry-wrap';
		}

		$wrapper_attrs = get_block_wrapper_attributes(
			array(
				'class'      => implode( ' ', $extra_classes ),
				'data-bb-id' => $unique_id,
			),
			$block
		);

		list( $wrapper_attrs, $layout_classes ) = self::extract_layout_from_wrapper(
			$wrapper_attrs,
			self::should_auto_manage_spacing( $attributes ),
			self::should_apply_root_padding_compensation( $attributes, $block )
		);

		$wrapper_margin_style = self::build_wrapper_margin_style( $attributes, $content, $defaults, $block );
		if ( $wrapper_margin_style ) {
			$wrapper_attrs = self::append_style( $wrapper_attrs, $wrapper_margin_style );
		}

		$overlay = self::build_overlay_link( $link_url, $attrs );

		$desktop_layout = $attributes['layout'] ?? array( 'type' => 'default' );

		$inline_css  = self::build_responsive_width_styles( $unique_id, $attrs, $defaults );
		$inline_css .= self::build_desktop_layout_styles( $unique_id, $desktop_layout );
		$inline_css .= self::build_responsive_gap_styles( $unique_id, $attributes, $defaults );
		$inline_css .= self::build_responsive_layout_styles( $unique_id, $attributes, $defaults );
		$inline_css .= self::build_responsive_grid_column_styles( $unique_id, $attributes, $defaults, $block );
		$inline_css .= self::build_grid_visible_column_styles( $unique_id, $block, $attributes, $defaults );
		$inline_css .= self::build_default_spacing_styles( $unique_id, $content, $attributes, $defaults, $block );
		// Always after default spacing: beats saved/inline L/R (auto or custom).
		$inline_css .= self::build_root_padding_compensation_styles( $unique_id, $attributes, $defaults, $block, $content );
		$inline_css .= self::build_child_flex_width_styles( $unique_id, $block, $attributes, $defaults, $content );
		$inline_css .= self::build_child_order_styles( $unique_id, $block, $content, $defaults );
		$inline_css .= self::build_stretch_child_styles( $unique_id, $attributes, $defaults );
		$inline_css .= self::build_push_last_to_bottom_styles( $unique_id, $attributes, $defaults );
		$inline_css .= self::build_responsive_min_height_styles( $unique_id, $attrs, $defaults );
		self::add_inline_css( $inline_css, $unique_id );

		$inner_classes = array_merge(
			array(
				'bb-layout-div__inner',
				'bb-layout-div__inner--' . sanitize_html_class( $attrs['contentWidthMode'] ),
			),
			self::get_layout_classes_from_attr( $desktop_layout )
		);

		$inner_classes = array_unique( array_filter( $inner_classes ) );
		$tablet_layout  = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout  = self::get_resolved_layout_for_device( $attributes, 'mobile' );
		$tablet_differs = self::layout_differs_from( $tablet_layout, $desktop_layout );
		$mobile_differs = self::layout_differs_from( $mobile_layout, $tablet_layout );
		$use_inline_gap = ! $tablet_differs && ! $mobile_differs;

		$inner_style   = self::join_inline_styles(
			self::get_inner_width_inline_style( $attrs, $defaults ),
			self::get_layout_inline_style( $desktop_layout ),
			$use_inline_gap
				? self::get_gap_inline_style( $attributes, $desktop_layout, $defaults )
				: ''
		);

		$inner_attr = sprintf(
			'class="%s"%s',
			esc_attr( implode( ' ', $inner_classes ) ),
			$inner_style ? ' style="' . esc_attr( $inner_style ) . '"' : ''
		);

		return sprintf(
			'<div %s>%s<div %s>%s</div></div>',
			$wrapper_attrs,
			$overlay,
			$inner_attr,
			$content
		);
	}

	/**
	 * Join CSS declaration fragments into one inline style string.
	 *
	 * @param string ...$parts Style fragments.
	 * @return string
	 */
	private static function join_inline_styles( ...$parts ) {
		$rules = array();

		foreach ( $parts as $part ) {
			$part = trim( (string) $part, " \t\n\r\0\x0B;" );
			if ( '' !== $part ) {
				$rules[] = $part;
			}
		}

		return implode( ';', $rules );
	}

	/**
	 * Resolve a page-unique data-bb-id even when saved attributes collide.
	 *
	 * Duplicate/copy in the editor can reuse the same uniqueId attribute on
	 * multiple blocks — scoped CSS would then affect every matching element.
	 *
	 * @param array $attrs Parsed block attributes.
	 * @return string
	 */
	private static function resolve_unique_id( $attrs ) {
		$base = ! empty( $attrs['uniqueId'] )
			? sanitize_html_class( $attrs['uniqueId'] )
			: wp_unique_id( 'bb-layout-div-' );

		if ( ! isset( self::$seen_unique_ids[ $base ] ) ) {
			self::$seen_unique_ids[ $base ] = 0;
			return $base;
		}

		self::$seen_unique_ids[ $base ]++;

		return $base . '-instance-' . self::$seen_unique_ids[ $base ];
	}

	/**
	 * Enqueue visibility hide rules using plugin breakpoint settings.
	 */
	public static function enqueue_visibility_styles() {
		if ( self::$visibility_styles_enqueued || is_admin() ) {
			return;
		}

		if ( class_exists( 'Bb_Layout_Div_Settings' ) && Bb_Layout_Div_Settings::is_rest_or_ajax_request() ) {
			return;
		}

		if ( ! Bb_Layout_Div_Settings::content_has_layout_block() ) {
			return;
		}

		self::$visibility_styles_enqueued = true;

		$defaults  = Bb_Layout_Div_Settings::get_all();
		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$tablet_min = self::breakpoint_min_width( $tablet_bp );
		$mobile_min = self::breakpoint_min_width( $mobile_bp );
		$selector   = '.wp-block-bb-layout-div.bb-layout-div';

		$css  = '@media (min-width:' . $tablet_min . '){' . $selector . '.bb-layout-div--hide-desktop{display:none!important}}';
		$css .= '@media (min-width:' . $mobile_min . ') and (max-width:' . $tablet_bp . '){' . $selector . '.bb-layout-div--hide-tablet{display:none!important}}';
		$css .= '@media (max-width:' . $mobile_bp . '){' . $selector . '.bb-layout-div--hide-mobile{display:none!important}}';

		$handle = 'bb-layout-div-style';

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style(
				$handle,
				BB_LAYOUT_DIV_URL . 'blocks/layout-div/style.css',
				array(),
				BB_LAYOUT_DIV_VERSION
			);
		}

		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, wp_strip_all_tags( $css ) );
	}

	/**
	 * Attach scoped per-block CSS to a late style handle.
	 *
	 * The handle is registered only while rendering, after head styles have
	 * printed, so WordPress outputs it with the footer styles.
	 *
	 * @param string $css      CSS rules already built from allowlisted values.
	 * @param string $scope_id Resolved data-bb-id for deduplication.
	 */
	private static function add_inline_css( $css, $scope_id = '' ) {
		$css = trim( (string) $css );
		if ( '' === $css ) {
			return;
		}

		// Scoped layout/gap CSS uses !important and is generated from saved attributes.
		// In the block editor it overrides live preview (index.js inline styles).
		if ( self::is_block_editor_context() ) {
			return;
		}

		$hash = md5( $scope_id . '|' . $css );
		if ( isset( self::$added_css_hashes[ $hash ] ) ) {
			return;
		}
		self::$added_css_hashes[ $hash ] = true;

		$css    = wp_strip_all_tags( $css );
		$handle = 'bb-layout-div-scoped';
		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style(
				$handle,
				false,
				array(),
				defined( 'BB_LAYOUT_DIV_VERSION' ) ? BB_LAYOUT_DIV_VERSION : null
			);
		}

		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}

	/**
	 * Whether scoped CSS should be skipped (block editor live preview uses JS instead).
	 * Also skip all REST / admin-ajax so footer CSS hooks never touch save responses.
	 *
	 * @return bool
	 */
	private static function is_block_editor_context() {
		if ( is_admin() ) {
			return true;
		}

		if ( class_exists( 'Bb_Layout_Div_Settings' ) && Bb_Layout_Div_Settings::is_rest_or_ajax_request() ) {
			return true;
		}

		if ( wp_is_json_request() ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the block has a direct nested Layout Div child in saved content.
	 *
	 * @param string $content Inner blocks HTML.
	 * @return bool
	 */
	private static function has_direct_layout_div_child( $content, $block = null ) {
		if ( $block instanceof WP_Block && ! empty( $block->inner_blocks ) ) {
			foreach ( $block->inner_blocks as $inner_block ) {
				if ( 'bb/layout-div' === $inner_block->name ) {
					return true;
				}
			}
		}

		$content = trim( (string) $content );
		if ( '' === $content ) {
			return false;
		}

		if ( class_exists( 'DOMDocument' ) ) {
			$previous = libxml_use_internal_errors( true );
			$dom      = new DOMDocument();
			// Avoid <?xml prologue warnings that can leak into REST JSON when
			// display_errors is on. Wrap in a single root element instead.
			$html = '<div id="bb-layout-div-root">' . $content . '</div>';
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- libxml warnings corrupt REST JSON.
			$loaded = @$dom->loadHTML(
				'<!DOCTYPE html><html><body>' . $html . '</body></html>'
			);
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );

			if ( $loaded ) {
				$root = $dom->getElementById( 'bb-layout-div-root' );
				if ( $root ) {
					foreach ( $root->childNodes as $node ) {
						if ( XML_ELEMENT_NODE !== $node->nodeType ) {
							continue;
						}
						$class = $node->attributes ? $node->attributes->getNamedItem( 'class' ) : null;
						if ( ! $class ) {
							continue;
						}
						$class_value = $class->nodeValue;
						if (
							false !== strpos( $class_value, 'flex-layout-section' ) ||
							false !== strpos( $class_value, 'wp-block-bb-layout-div' )
						) {
							return true;
						}
					}
				}
			}
		}

		return (bool) preg_match(
			'/class="[^"]*(?:wp-block-bb-layout-div|\bbb-layout-div\b)[^"]*"/',
			$content
		);
	}

	/**
	 * Whether spacing was explicitly customised in the block editor.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function spacing_is_custom( $attributes ) {
		return ! self::should_auto_manage_spacing( $attributes )
			&& ! empty( $attributes['bbAutoSpacingRole'] )
			&& 'custom' === $attributes['bbAutoSpacingRole'];
	}

	/**
	 * Whether a spacing property exists on the block.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $property   padding|margin.
	 * @return bool
	 */
	private static function has_explicit_spacing( $attributes, $property ) {
		$spacing = $attributes['style']['spacing'] ?? array();
		if ( empty( $spacing[ $property ] ) || ! is_array( $spacing[ $property ] ) ) {
			return false;
		}

		foreach ( $spacing[ $property ] as $value ) {
			if ( null !== $value && '' !== $value ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether margin-top/bottom were explicitly set on the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function get_block_margin_spacing( $attributes ) {
		$margin = $attributes['style']['spacing']['margin'] ?? null;

		if ( is_string( $margin ) && '' !== trim( $margin ) ) {
			$resolved = self::resolve_spacing_value( $margin );

			return array(
				'top'    => $resolved,
				'bottom' => $resolved,
			);
		}

		if ( is_array( $margin ) ) {
			return $margin;
		}

		return array();
	}

	private static function has_explicit_margin_values( $attributes ) {
		$spacing = self::get_block_margin_spacing( $attributes );

		foreach ( array( 'top', 'bottom' ) as $side ) {
			if ( isset( $spacing[ $side ] ) && null !== $spacing[ $side ] && '' !== $spacing[ $side ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether padding was explicitly set on the block.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function has_explicit_padding_values( $attributes ) {
		if ( self::should_auto_manage_spacing( $attributes ) ) {
			return false;
		}

		return self::has_explicit_spacing( $attributes, 'padding' );
	}

	/**
	 * Whether a spacing box is empty or only zero placeholders from auto spacing.
	 *
	 * @param mixed $box Padding or margin side box.
	 * @return bool
	 */
	private static function spacing_side_box_is_auto_empty( $box ) {
		if ( ! is_array( $box ) || empty( $box ) ) {
			return true;
		}

		foreach ( $box as $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}

			$resolved = strtolower( trim( self::resolve_spacing_value( (string) $value ) ) );
			if ( ! in_array( $resolved, array( '0', '0px', '0em', '0rem', '0%' ), true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Inline margin on the outer wrapper (per rendered block instance).
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner HTML.
	 * @param array  $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_wrapper_margin_style( $attributes, $content, $defaults, $block = null ) {
		$margin = self::resolve_effective_margin( $attributes, $content, $defaults, $block );
		$rules  = array();

		if ( null !== $margin['top'] && self::margin_value_is_non_zero( $margin['top'] ) ) {
			$rules[] = 'margin-top:' . $margin['top'] . '!important';
			$rules[] = 'margin-block-start:' . $margin['top'] . '!important';
		}
		if ( null !== $margin['bottom'] && self::margin_value_is_non_zero( $margin['bottom'] ) ) {
			$rules[] = 'margin-bottom:' . $margin['bottom'] . '!important';
			$rules[] = 'margin-block-end:' . $margin['bottom'] . '!important';
		}

		return implode( ';', $rules );
	}

	/**
	 * Whether a resolved margin value adds visible outer spacing.
	 *
	 * @param string $value CSS margin value.
	 * @return bool
	 */
	private static function margin_value_is_non_zero( $value ) {
		$value = strtolower( trim( (string) $value ) );

		return '' !== $value && ! in_array( $value, array( '0', '0px', '0em', '0rem', '0%' ), true );
	}

	/**
	 * Whether auto padding treats this block as a container (nested sections).
	 *
	 * @param array         $attributes Block attributes.
	 * @param string        $content    Inner HTML.
	 * @param WP_Block|null $block      Block instance.
	 * @return bool
	 */
	private static function is_spacing_container( $attributes, $content, $block = null ) {
		$role = isset( $attributes['bbAutoSpacingRole'] ) ? (string) $attributes['bbAutoSpacingRole'] : '';

		if ( 'leaf' === $role ) {
			return false;
		}

		if ( 'container' === $role ) {
			return true;
		}

		return self::has_direct_layout_div_child( $content, $block );
	}

	/**
	 * Whether a block has a visible background (color, gradient, or dynamic image).
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function block_has_background( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		if ( ! empty( $attributes['backgroundColor'] ) || ! empty( $attributes['gradient'] ) ) {
			return true;
		}

		$style = $attributes['style'] ?? array();

		if ( ! empty( $style['color']['background'] ) ) {
			return true;
		}

		if ( ! empty( $style['background']['backgroundImage'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether every direct nested Layout Div child has its own background.
	 *
	 * @param WP_Block|null $block Block instance.
	 * @return bool
	 */
	private static function all_direct_layout_div_children_have_background( $block ) {
		if ( ! $block instanceof WP_Block || empty( $block->inner_blocks ) ) {
			return false;
		}

		$found = false;

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$found = true;

			if ( ! self::block_has_background( $inner_block->attributes ?? array() ) ) {
				return false;
			}
		}

		return $found;
	}

	/**
	 * Whether flex-row or grid is active at any responsive breakpoint.
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function layout_is_flex_row_or_grid_at_any_breakpoint( $attributes ) {
		foreach ( array( 'desktop', 'tablet', 'mobile' ) as $device ) {
			$layout = self::get_resolved_layout_for_device( $attributes, $device );

			if ( self::is_flex_row_layout( $layout ) || 'grid' === ( $layout['type'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Align-full containers with flex-row/grid get horizontal inset on smaller screens.
	 *
	 * @param array         $attributes Block attributes.
	 * @param WP_Block|null $block      Block instance.
	 * @return bool
	 */
	private static function container_qualifies_for_responsive_horizontal_inset( $attributes, $block ) {
		if ( ! empty( $attributes['removeHorizontalPadding'] ) ) {
			return false;
		}

		if ( empty( $attributes['align'] ) || 'full' !== $attributes['align'] ) {
			return false;
		}

		if ( ! self::layout_is_flex_row_or_grid_at_any_breakpoint( $attributes ) ) {
			return false;
		}

		return ! self::all_direct_layout_div_children_have_background( $block );
	}

	/**
	 * Whether the compensate-root-pad class should be on the wrapper.
	 *
	 * Toggle defaults on; only applies for top-level constrained content (align
	 * full is required in CSS). Nested sections never get the class.
	 *
	 * @param array         $attributes Block attributes.
	 * @param WP_Block|null $block      Block instance.
	 * @return bool
	 */
	private static function should_add_compensate_root_pad_class( $attributes, $block = null ) {
		if ( self::is_nested_in_gap_managed_parent( $block ) ) {
			return false;
		}

		if ( ! self::compensate_root_padding_enabled( $attributes ) ) {
			return false;
		}

		$mode = isset( $attributes['contentWidthMode'] ) ? (string) $attributes['contentWidthMode'] : 'theme';

		return 'full' !== $mode;
	}

	/**
	 * Block attribute: compensate root padding (default true).
	 *
	 * @param array $attributes Block attributes.
	 * @return bool
	 */
	private static function compensate_root_padding_enabled( $attributes ) {
		if ( ! array_key_exists( 'compensateRootPadding', $attributes ) ) {
			return true;
		}

		return (bool) $attributes['compensateRootPadding'];
	}

	/**
	 * Whether root-padding compensation should be combined into spacing CSS.
	 *
	 * @param array         $attributes Block attributes.
	 * @param WP_Block|null $block      Block instance.
	 * @return bool
	 */
	private static function should_apply_root_padding_compensation( $attributes, $block = null ) {
		if ( ! self::should_add_compensate_root_pad_class( $attributes, $block ) ) {
			return false;
		}

		return 'full' === self::resolve_block_align( $attributes );
	}

	/**
	 * Resolve outer align from attributes (supports.align).
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function resolve_block_align( $attributes ) {
		if ( ! empty( $attributes['align'] ) ) {
			return (string) $attributes['align'];
		}

		// Fallback: className may still carry alignfull from older saves.
		$class_name = isset( $attributes['className'] ) ? (string) $attributes['className'] : '';
		if ( preg_match( '/\balign(full|wide)\b/', $class_name, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Whether auto Default padding applies on left/right.
	 *
	 * Wide/none + background: yes. Align full + background: only when
	 * compensate root padding is off (or nested — compensation never applies).
	 * Compensate on + full: no (root-pad alone is the horizontal inset).
	 *
	 * @param array $attributes         Block attributes.
	 * @param bool  $is_nested_in_layout Whether this section is nested.
	 * @return bool
	 */
	private static function should_apply_horizontal_default_padding( $attributes, $is_nested_in_layout = false ) {
		if ( ! self::block_has_background( $attributes ) ) {
			return false;
		}

		$align_full = ! empty( $attributes['align'] ) && 'full' === $attributes['align'];
		if ( ! $align_full ) {
			return true;
		}

		if ( $is_nested_in_layout ) {
			return true;
		}

		return ! self::compensate_root_padding_enabled( $attributes );
	}

	/**
	 * Horizontal padding base to add on top of root-pad compensation.
	 *
	 * Auto-managed sections keep compensation as root-pad only (no Default
	 * stack). Custom spacing may stack saved L/R via calc.
	 *
	 * @param array         $attributes Block attributes.
	 * @param array         $defaults   Plugin defaults (unused for auto-managed).
	 * @param WP_Block|null $block      Block instance (unused; kept for callers).
	 * @param string        $content    Inner HTML (unused; kept for callers).
	 * @return string CSS length or empty when only root-pad should apply.
	 */
	private static function get_compensation_horizontal_base( $attributes, $defaults, $block = null, $content = '' ) {
		if ( ! empty( $attributes['removeHorizontalPadding'] ) ) {
			return '';
		}

		// Auto-managed: compensation is always root-pad only (no Default stack).
		if ( self::should_auto_manage_spacing( $attributes ) ) {
			return '';
		}

		$padding = $attributes['style']['spacing']['padding'] ?? null;

		if ( is_string( $padding ) && '' !== trim( $padding ) ) {
			$resolved = self::resolve_spacing_value( $padding );
			if ( '' !== $resolved && ! in_array( strtolower( $resolved ), array( '0', '0px', '0em', '0rem', '0%' ), true ) ) {
				return $resolved;
			}
		}

		if ( is_array( $padding ) ) {
			$left  = isset( $padding['left'] ) ? self::resolve_spacing_value( (string) $padding['left'] ) : '';
			$right = isset( $padding['right'] ) ? self::resolve_spacing_value( (string) $padding['right'] ) : '';
			$side  = '' !== $left ? $left : $right;
			if ( '' !== $side && ! in_array( strtolower( $side ), array( '0', '0px', '0em', '0rem', '0%' ), true ) ) {
				return $side;
			}
		}

		return '';
	}

	/**
	 * Force left/right padding for root-pad compensation (!important).
	 *
	 * Must run for auto AND custom spacing: saved/inline padding otherwise wins
	 * over the stylesheet rule and compensation appears to do nothing.
	 *
	 * @param string        $unique_id  Block ID.
	 * @param array         $attributes Block attributes.
	 * @param array         $defaults   Plugin defaults.
	 * @param WP_Block|null $block      Block instance.
	 * @param string        $content    Inner HTML.
	 * @return string
	 */
	private static function build_root_padding_compensation_styles( $unique_id, $attributes, $defaults, $block = null, $content = '' ) {
		if ( ! self::should_apply_root_padding_compensation( $attributes, $block ) ) {
			return '';
		}

		$selector = '.wp-block-bb-layout-div.bb-layout-div.alignfull.bb-layout-div--compensate-root-pad[data-bb-id="' . esc_attr( $unique_id ) . '"]';
		$base     = self::get_compensation_horizontal_base( $attributes, $defaults, $block, $content );

		if ( class_exists( 'Bb_Layout_Div_Settings' ) && Bb_Layout_Div_Settings::respect_entry_content_wrap() ) {
			$inset       = 'var(--bb-layout-div-entry-wrap-pad-left, 0px)';
			$right_inset = 'var(--bb-layout-div-entry-wrap-pad-right, 0px)';
			$left        = $inset;
			$right       = $right_inset;
			if ( '' !== $base ) {
				$left  = 'calc(' . $inset . ' + ' . $base . ')';
				$right = 'calc(' . $right_inset . ' + ' . $base . ')';
			}

			// Bleed by the measured wrapper content edge. Width is the layout
			// width of that edge, not 100vw, so the shell is not wider than the
			// column. Padding (plus any saved horizontal base) puts content back
			// on the wrapper's content edge.
			return $selector . '{box-sizing:border-box!important;width:auto!important;max-width:none!important;margin-left:calc(-1 * ' . $inset . ')!important;margin-right:calc(-1 * ' . $right_inset . ')!important;padding-left:' . $left . '!important;padding-right:' . $right . '!important}';
		}

		if ( '' !== $base ) {
			$horizontal = 'calc(var(--bb-layout-div-root-pad, 0px) + ' . $base . ')';
		} else {
			$horizontal = 'var(--bb-layout-div-root-pad, 0px)';
		}

		return $selector . '{padding-left:' . $horizontal . '!important;padding-right:' . $horizontal . '!important}';
	}

	/**
	 * Force left/right padding to 0 without changing top/bottom.
	 * When root-padding compensation applies, keep the compensation inset.
	 *
	 * @param string        $unique_id  Block ID.
	 * @param array         $attributes Block attributes.
	 * @param WP_Block|null $block      Block instance.
	 * @return string
	 */
	private static function build_remove_horizontal_padding_styles( $unique_id, $attributes, $block = null ) {
		if ( empty( $attributes['removeHorizontalPadding'] ) ) {
			return '';
		}

		// Compensation L/R is owned by build_root_padding_compensation_styles().
		if ( self::should_apply_root_padding_compensation( $attributes, $block ) ) {
			return '';
		}

		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"]';

		return $selector . '{padding-left:0!important;padding-right:0!important}';
	}

	/**
	 * Scoped padding defaults (margin uses inline wrapper styles).
	 *
	 * @param string        $unique_id  Block ID.
	 * @param string        $content    Inner HTML.
	 * @param array         $attributes Block attributes.
	 * @param array         $defaults   Plugin defaults.
	 * @param WP_Block|null $block      Block instance.
	 * @return string
	 */
	private static function build_default_spacing_styles( $unique_id, $content, $attributes, $defaults, $block = null ) {
		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"]';
		$css      = '';

		if ( ! self::has_explicit_padding_values( $attributes ) ) {
			$default_pad = trim( (string) ( $defaults['default_padding'] ?? '' ) );
			if ( '' === $default_pad ) {
				$default_pad = Bb_Layout_Div_Settings::get_resolved_default_padding();
			}
			$resolved = self::sanitize_css_size( $default_pad );
			if ( '' === $resolved && '0' === $default_pad ) {
				$resolved = '0';
			}

			$has_background           = self::block_has_background( $attributes );
			$is_nested                = self::is_nested_in_gap_managed_parent( $block );
			$compensate               = self::should_apply_root_padding_compensation( $attributes, $block );
			// Full + compensate on → L/R 0; full + compensate off + bg (or
			// wide/none + bg) → Default L/R.
			$apply_horizontal_default = self::should_apply_horizontal_default_padding( $attributes, $is_nested );

			// Top-level: vertical default padding always. With background and
			// Default L/R (and no compensation), apply all sides. Compensation
			// owns L/R when enabled (root-pad only for auto-managed).
			if ( ! $is_nested ) {
				$vertical = '' !== $resolved ? $resolved : '0';
				if ( $apply_horizontal_default && ! $compensate ) {
					$css = $selector . '{padding-top:' . $vertical . '!important;padding-bottom:' . $vertical . '!important;padding-left:' . $vertical . '!important;padding-right:' . $vertical . '!important}';
				} else {
					$css = $selector . '{padding-top:' . $vertical . '!important;padding-bottom:' . $vertical . '!important}';
				}
			} elseif ( '' !== $resolved ) {
				if ( ! $has_background ) {
					// Inner sections: no default padding without a background (avoids double
					// vertical padding with the parent).
					$css = $selector . '{padding:0!important}';
				} else {
					$css = $selector . '{padding:' . $resolved . '!important}';
				}
			}
		}

		return $css . self::build_remove_horizontal_padding_styles( $unique_id, $attributes, $block );
	}

	/**
	 * Resolve margin-top/bottom for frontend output.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $content    Inner HTML.
	 * @param array  $defaults   Plugin defaults.
	 * @return array{top:?string,bottom:?string}
	 */
	private static function margin_side_is_set( $spacing, $side ) {
		return isset( $spacing[ $side ] ) && null !== $spacing[ $side ] && '' !== $spacing[ $side ];
	}

	/**
	 * Settings default for vertical block margin.
	 *
	 * @param array $defaults Plugin defaults.
	 * @return string
	 */
	private static function get_default_margin_value( $defaults ) {
		$default_mar = trim( (string) ( $defaults['default_margin'] ?? '' ) );
		if ( ! $default_mar ) {
			$default_mar = Bb_Layout_Div_Settings::get_resolved_default_margin();
		}
		if ( ! $default_mar || '0' === $default_mar ) {
			return '';
		}

		return self::sanitize_css_size( $default_mar );
	}

	private static function margin_spacing_uses_wp_preset( $spacing ) {
		if ( ! is_array( $spacing ) ) {
			return false;
		}

		foreach ( array( 'top', 'bottom' ) as $side ) {
			if ( empty( $spacing[ $side ] ) || ! is_string( $spacing[ $side ] ) ) {
				continue;
			}

			$value = $spacing[ $side ];

			if (
				false !== strpos( $value, 'var:preset|spacing|' ) ||
				false !== strpos( $value, 'var(--wp--preset--spacing--' )
			) {
				return true;
			}
		}

		return false;
	}

	private static function is_nested_in_gap_managed_parent( $block ) {
		if ( ! $block instanceof WP_Block ) {
			return false;
		}

		return array_key_exists( 'bb-layout-div/layout', $block->context );
	}

	private static function should_auto_manage_spacing( $attributes ) {
		$role = isset( $attributes['bbAutoSpacingRole'] ) ? (string) $attributes['bbAutoSpacingRole'] : '';

		return 'custom' !== $role;
	}

	private static function resolve_effective_margin( $attributes, $content, $defaults, $block = null ) {
		$role = isset( $attributes['bbAutoSpacingRole'] ) ? (string) $attributes['bbAutoSpacingRole'] : '';

		if ( 'custom' === $role && ! self::should_auto_manage_spacing( $attributes ) ) {
			$spacing = self::get_block_margin_spacing( $attributes );
			$top     = self::margin_side_is_set( $spacing, 'top' )
				? self::resolve_margin_side( $spacing['top'] )
				: null;
			$bottom  = self::margin_side_is_set( $spacing, 'bottom' )
				? self::resolve_margin_side( $spacing['bottom'] )
				: null;

			return array(
				'top'    => $top,
				'bottom' => $bottom,
			);
		}

		if ( self::is_nested_in_gap_managed_parent( $block ) ) {
			return array(
				'top'    => '0',
				'bottom' => '0',
			);
		}

		if ( self::has_explicit_margin_values( $attributes ) ) {
			$spacing = self::get_block_margin_spacing( $attributes );

			if ( ! self::margin_spacing_uses_wp_preset( $spacing ) ) {
				$top    = self::margin_side_is_set( $spacing, 'top' )
					? self::resolve_margin_side( $spacing['top'] )
					: null;
				$bottom = self::margin_side_is_set( $spacing, 'bottom' )
					? self::resolve_margin_side( $spacing['bottom'] )
					: null;

				if ( 'container' !== $role && ! self::has_direct_layout_div_child( $content ) ) {
					$default_margin = self::get_default_margin_value( $defaults );

					if ( $default_margin ) {
						if ( ! self::margin_side_is_set( $spacing, 'top' ) ) {
							$top = $default_margin;
						}
						if ( ! self::margin_side_is_set( $spacing, 'bottom' ) ) {
							$bottom = $default_margin;
						}
					}
				}

				return array(
					'top'    => $top,
					'bottom' => $bottom,
				);
			}
		}

		if ( 'container' === $role || ( '' === $role && self::has_direct_layout_div_child( $content ) ) ) {
			return array(
				'top'    => '0',
				'bottom' => '0',
			);
		}

		$resolved = self::get_default_margin_value( $defaults );
		if ( $resolved ) {
			return array(
				'top'    => $resolved,
				'bottom' => $resolved,
			);
		}

		return array(
			'top'    => null,
			'bottom' => null,
		);
	}

	/**
	 * Resolve one margin side for CSS output.
	 *
	 * @param mixed $value Raw margin value.
	 * @return string|null
	 */
	private static function resolve_margin_side( $value ) {
		if ( null === $value || '' === $value ) {
			return null;
		}

		$resolved = self::resolve_spacing_value( (string) $value );

		return '' !== $resolved ? $resolved : null;
	}

	/**
	 * Move layout classes and gap styles from outer wrapper to inner.
	 *
	 * @param string $wrapper_attrs              Wrapper attributes string.
	 * @param bool   $strip_auto_padding         Remove saved padding when auto-managed.
	 * @param bool   $strip_compensate_horizontal Remove L/R padding when root-pad compensation applies.
	 * @return array{0:string,1:string[]}
	 */
	private static function extract_layout_from_wrapper( $wrapper_attrs, $strip_auto_padding = false, $strip_compensate_horizontal = false ) {
		$layout_classes = array();

		if ( preg_match( '/class="([^"]*)"/', $wrapper_attrs, $matches ) ) {
			$outer = array();
			foreach ( preg_split( '/\s+/', $matches[1] ) as $class ) {
				if ( self::is_layout_class( $class ) ) {
					$layout_classes[] = $class;
				} else {
					$outer[] = $class;
				}
			}
			$wrapper_attrs = preg_replace(
				'/class="[^"]*"/',
				'class="' . esc_attr( implode( ' ', $outer ) ) . '"',
				$wrapper_attrs,
				1
			);
		}

		if ( preg_match( '/style="([^"]*)"/', $wrapper_attrs, $style_match ) ) {
			$styles       = array_filter( array_map( 'trim', explode( ';', $style_match[1] ) ) );
			$outer_styles = array();

			foreach ( $styles as $rule ) {
				if ( preg_match( '/^(gap|row-gap|column-gap|--wp--style--block-gap)/i', $rule ) ) {
					continue;
				}
				if ( preg_match( '/^margin(-top|-bottom|-block-start|-block-end)?\s*:/i', $rule ) ) {
					continue;
				}
				if ( $strip_auto_padding && preg_match( '/^padding(-top|-right|-bottom|-left|-block-start|-block-end|-inline-start|-inline-end)?\s*:/i', $rule ) ) {
					continue;
				}
				if (
					$strip_compensate_horizontal
					&& preg_match( '/^padding(-right|-left|-inline-start|-inline-end)\s*:/i', $rule )
				) {
					continue;
				}
				$outer_styles[] = $rule;
			}

			if ( $outer_styles ) {
				$wrapper_attrs = preg_replace(
					'/style="[^"]*"/',
					'style="' . esc_attr( implode( ';', $outer_styles ) ) . '"',
					$wrapper_attrs,
					1
				);
			} else {
				$wrapper_attrs = preg_replace( '/\sstyle="[^"]*"/', '', $wrapper_attrs, 1 );
			}
		}

		return array( $wrapper_attrs, $layout_classes );
	}

	/**
	 * Append inline style to a wrapper attributes string.
	 *
	 * @param string $wrapper_attrs Attributes string.
	 * @param string $style         CSS rules.
	 * @return string
	 */
	private static function append_style( $wrapper_attrs, $style ) {
		if ( preg_match( '/style="([^"]*)"/', $wrapper_attrs, $matches ) ) {
			$merged = trim( $matches[1] . ';' . $style, ';' );
			return preg_replace( '/style="[^"]*"/', 'style="' . esc_attr( $merged ) . '"', $wrapper_attrs, 1 );
		}
		return $wrapper_attrs . ' style="' . esc_attr( $style ) . '"';
	}


	/**
	 * Check whether a class belongs to the layout container.
	 *
	 * @param string $class CSS class.
	 * @return bool
	 */
	private static function is_layout_class( $class ) {
		foreach ( self::$layout_class_prefixes as $prefix ) {
			if ( 0 === strpos( $class, $prefix ) || $class === $prefix ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build layout classes from the layout attribute.
	 *
	 * @param array $layout Layout attribute.
	 * @return string[]
	 */
	private static function get_layout_classes_from_attr( $layout ) {
		$type = $layout['type'] ?? 'default';

		if ( empty( $type ) || 'default' === $type ) {
			$classes = array( 'bb-layout-div--layout-flow' );
			if ( ! empty( $layout['justifyContent'] ) ) {
				$classes[] = 'bb-layout-div--justify-' . sanitize_html_class( $layout['justifyContent'] );
			}
			return $classes;
		}

		if ( 'grid' === $type ) {
			$classes = array( 'bb-layout-div--layout-grid' );
			if ( ! empty( $layout['pushLastInCells'] ) ) {
				$classes[] = 'bb-layout-div--grid-push-last-in-cells';
			}
			if ( ! empty( $layout['justifyContent'] ) ) {
				$classes[] = 'bb-layout-div--justify-' . sanitize_html_class( $layout['justifyContent'] );
			}
			return $classes;
		}

		if ( 'flex' === $type ) {
			$classes = array(
				! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation']
					? 'bb-layout-div--layout-flex-column'
					: 'bb-layout-div--layout-flex-row',
			);

			if ( ! empty( $layout['justifyContent'] ) ) {
				$classes[] = 'bb-layout-div--justify-' . sanitize_html_class( $layout['justifyContent'] );
			}
			// Wrapping is no longer a layout toggle — stacking comes from child widths (100%).
			if ( ! empty( $layout['verticalAlignment'] ) ) {
				$classes[] = 'bb-layout-div--valign-' . sanitize_html_class( $layout['verticalAlignment'] );
			}

			return $classes;
		}

		return array( 'bb-layout-div--layout-flow' );
	}

	/**
	 * Layout-specific inline CSS variables on the inner wrapper.
	 *
	 * @param array $layout Layout config.
	 * @return string
	 */
	/**
	 * Flex direction CSS value for a layout config.
	 *
	 * @param array $layout Layout config.
	 * @param bool  $important Append !important.
	 * @return string
	 */
	private static function get_flex_direction_rule( $layout, $important = false ) {
		$suffix    = $important ? '!important' : '';
		$is_column = ! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation'];
		$reverse   = ! empty( $layout['reverse'] );

		if ( $is_column ) {
			return 'flex-direction:' . ( $reverse ? 'column-reverse' : 'column' ) . $suffix;
		}

		return 'flex-direction:' . ( $reverse ? 'row-reverse' : 'row' ) . $suffix;
	}

	private static function get_layout_inline_style( $layout ) {
		$type = $layout['type'] ?? 'default';

		if ( empty( $type ) || 'default' === $type ) {
			$style = 'display:flex;flex-direction:column;align-items:stretch;flex-wrap:nowrap';
			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
				$style .= ';justify-content:' . sanitize_key( $layout['justifyContent'] );
			}
			return $style;
		}

		if ( 'flex' === $type ) {
			$rules   = array( 'display:flex' );
			$rules[] = self::get_flex_direction_rule( $layout );
			$rules[] = 'flex-wrap:nowrap';

			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
				$rules[] = 'justify-content:' . sanitize_key( $layout['justifyContent'] );
			}

			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' === $layout['justifyContent']
				&& ! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation'] ) {
				$rules[] = 'min-height:100%';
			}

			$rules = array_merge( $rules, self::get_vertical_alignment_rules( $layout ) );

			return implode( ';', $rules );
		}

		if ( 'grid' !== $type ) {
			return '';
		}

		$count = ! empty( $layout['columnCount'] ) ? (int) $layout['columnCount'] : 2;
		$style = 'display:grid;grid-template-columns:repeat(' . max( 1, $count ) . ', minmax(0, 1fr))';
		if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
			$style .= ';justify-content:' . sanitize_key( $layout['justifyContent'] );
		}

		return $style;
	}

	/**
	 * Flex cross-axis alignment rules from verticalAlignment.
	 *
	 * @param array $layout    Layout config.
	 * @param bool  $important Append !important.
	 * @return string[]
	 */
	private static function get_vertical_alignment_rules( $layout, $important = false ) {
		$value   = $layout['verticalAlignment'] ?? 'top';
		$suffix  = $important ? '!important' : '';
		$is_row  = empty( $layout['orientation'] ) || 'vertical' !== $layout['orientation'];
		$rules   = array();

		if ( $is_row ) {
			if ( in_array( $value, array( 'space-between', 'space-around', 'space-evenly' ), true ) ) {
				$rules[] = 'align-content:' . sanitize_key( $value ) . $suffix;
				$rules[] = 'align-items:stretch' . $suffix;
				return $rules;
			}

			$map = array(
				'top'     => 'flex-start',
				'middle'  => 'center',
				'bottom'  => 'flex-end',
				'stretch' => 'stretch',
			);

			$align = $map[ $value ] ?? 'flex-start';
			$rules[] = 'align-items:' . $align . $suffix;
			return $rules;
		}

		$map = array(
			'top'             => 'flex-start',
			'middle'          => 'center',
			'bottom'          => 'flex-end',
			'stretch'         => 'stretch',
			'space-between'   => 'space-between',
			'space-around'    => 'space-around',
			'space-evenly'    => 'space-evenly',
		);

		$align = $map[ $value ] ?? 'flex-start';
		$rules[] = 'align-items:' . sanitize_key( $align ) . $suffix;

		return $rules;
	}

	/**
	 * Equal-height / full-width nested Layout Div children.
	 *
	 * @param string $unique_id  Block unique ID.
	 * @param array  $attributes Block attributes.
	 * @param array  $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_stretch_child_styles( $unique_id, $attributes, $defaults ) {
		$tablet_bp       = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp       = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$desktop_layout  = $attributes['layout'] ?? array( 'type' => 'default' );
		$tablet_layout   = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout   = self::get_resolved_layout_for_device( $attributes, 'mobile' );
		$css             = self::build_stretch_child_styles_for_layout( $unique_id, $desktop_layout );

		if ( self::layout_differs_from( $tablet_layout, $desktop_layout )
			|| ( $tablet_layout['verticalAlignment'] ?? 'top' ) !== ( $desktop_layout['verticalAlignment'] ?? 'top' ) ) {
			$tablet_css = self::build_stretch_child_styles_for_layout( $unique_id, $tablet_layout );
			if ( $tablet_css ) {
				$css .= '@media (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
			}
		}

		if ( self::layout_differs_from( $mobile_layout, $tablet_layout )
			|| ( $mobile_layout['verticalAlignment'] ?? 'top' ) !== ( $tablet_layout['verticalAlignment'] ?? 'top' ) ) {
			$mobile_css = self::build_stretch_child_styles_for_layout( $unique_id, $mobile_layout );
			if ( $mobile_css ) {
				$css .= '@media (max-width:' . $mobile_bp . '){' . $mobile_css . '}';
			}
		}

		return $css;
	}

	/**
	 * Stretch rules for one layout configuration.
	 *
	 * @param string $unique_id Block unique ID.
	 * @param array  $layout    Layout config.
	 * @return string
	 */
	private static function build_stretch_child_styles_for_layout( $unique_id, $layout ) {
		if ( ( $layout['verticalAlignment'] ?? 'top' ) !== 'stretch' ) {
			return '';
		}

		if ( self::is_flex_row_layout( $layout ) ) {
			$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner.bb-layout-div--layout-flex-row';

			return $selector . ' > .bb-layout-div{align-self:stretch!important;display:flex!important;flex-direction:column!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important}' .
				$selector . ' > .bb-layout-div > .bb-layout-div__inner{flex:1 1 auto!important;min-height:100%!important;width:100%!important;box-sizing:border-box!important;display:flex!important;flex-direction:column!important}';
		}

		if ( 'flex' === ( $layout['type'] ?? '' ) && ! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation'] ) {
			$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner.bb-layout-div--layout-flex-column';

			return $selector . ' > .bb-layout-div{align-self:stretch!important;width:100%!important;max-width:100%!important;min-width:0!important}' .
				$selector . ' > .bb-layout-div > .bb-layout-div__inner{width:100%!important;max-width:100%!important;box-sizing:border-box!important}';
		}

		return '';
	}

	/**
	 * Push the last direct child to the bottom of a flex column (margin-top: auto).
	 *
	 * @param string $unique_id  Block unique ID.
	 * @param array  $attributes Block attributes.
	 * @param array  $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_push_last_to_bottom_styles( $unique_id, $attributes, $defaults ) {
		$tablet_bp      = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp      = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$desktop_layout = $attributes['layout'] ?? array( 'type' => 'default' );
		$tablet_layout  = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout  = self::get_resolved_layout_for_device( $attributes, 'mobile' );
		$css            = self::build_push_last_to_bottom_styles_for_layout( $unique_id, $desktop_layout );
		$css           .= self::build_grid_push_last_in_cells_styles_for_layout( $unique_id, $desktop_layout );

		if ( ( $tablet_layout['justifyContent'] ?? '' ) !== ( $desktop_layout['justifyContent'] ?? '' )
			|| ! empty( $tablet_layout['pushLastInCells'] ) !== ! empty( $desktop_layout['pushLastInCells'] ) ) {
			$tablet_css = self::build_push_last_to_bottom_styles_for_layout( $unique_id, $tablet_layout );
			$tablet_css .= self::build_grid_push_last_in_cells_styles_for_layout( $unique_id, $tablet_layout );
			if ( $tablet_css ) {
				$css .= '@media (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
			}
		}

		if ( ( $mobile_layout['justifyContent'] ?? '' ) !== ( $tablet_layout['justifyContent'] ?? '' )
			|| ! empty( $mobile_layout['pushLastInCells'] ) !== ! empty( $tablet_layout['pushLastInCells'] ) ) {
			$mobile_css = self::build_push_last_to_bottom_styles_for_layout( $unique_id, $mobile_layout );
			$mobile_css .= self::build_grid_push_last_in_cells_styles_for_layout( $unique_id, $mobile_layout );
			if ( $mobile_css ) {
				$css .= '@media (max-width:' . $mobile_bp . '){' . $mobile_css . '}';
			}
		}

		return $css;
	}

	/**
	 * Push-last rules for one layout configuration.
	 *
	 * @param string $unique_id Block unique ID.
	 * @param array  $layout    Layout config.
	 * @return string
	 */
	private static function build_push_last_to_bottom_styles_for_layout( $unique_id, $layout ) {
		if ( ! self::layout_uses_push_last_to_bottom( $layout ) ) {
			return '';
		}

		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner.bb-layout-div--layout-flex-column';

		return $selector . '{min-height:100%!important;flex:1 1 auto!important;height:100%!important}' .
			$selector . ' > *:last-child{margin-top:auto!important;margin-block-start:auto!important}';
	}

	/**
	 * Push the last block down inside each direct grid cell.
	 *
	 * @param string $unique_id Block unique ID.
	 * @param array  $layout    Layout config.
	 * @return string
	 */
	private static function build_grid_push_last_in_cells_styles_for_layout( $unique_id, $layout ) {
		if ( 'grid' !== ( $layout['type'] ?? '' ) || empty( $layout['pushLastInCells'] ) ) {
			return '';
		}

		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner.bb-layout-div--layout-grid';

		return $selector . ' > .bb-layout-div{display:flex!important;flex-direction:column!important;min-height:100%!important;height:100%!important;box-sizing:border-box!important}' .
			$selector . ' > .bb-layout-div > .bb-layout-div__inner{flex:1 1 auto!important;display:flex!important;flex-direction:column!important;min-height:100%!important;height:100%!important;box-sizing:border-box!important}' .
			$selector . ' > .bb-layout-div > .bb-layout-div__inner > *:last-child{margin-top:auto!important;margin-block-start:auto!important}';
	}

	private static function breakpoint_min_width( $breakpoint ) {
		if ( preg_match( '/^(\d+(?:\.\d+)?)/', (string) $breakpoint, $matches ) ) {
			return ( (float) $matches[1] + 1 ) . substr( (string) $breakpoint, strlen( $matches[1] ) );
		}

		return $breakpoint;
	}

	/**
	 * Whether a nested section is hidden at a device breakpoint.
	 *
	 * @param array  $attrs  Block attributes.
	 * @param string $device desktop|tablet|mobile.
	 * @return bool
	 */
	private static function is_hidden_at_device( $attrs, $device ) {
		$attrs = is_array( $attrs ) ? $attrs : array();

		if ( 'desktop' === $device ) {
			return ! empty( $attrs['hideOnDesktop'] );
		}

		if ( 'tablet' === $device ) {
			return ! empty( $attrs['hideOnTablet'] );
		}

		return ! empty( $attrs['hideOnMobile'] );
	}

	/**
	 * Whether a nested section is hidden from layout (device or conditional).
	 *
	 * @param array $attrs   Block attributes.
	 * @param string $device desktop|tablet|mobile.
	 * @param int   $post_id Post ID for conditional rules.
	 * @return bool
	 */
	private static function is_layout_hidden( $attrs, $device, $post_id = 0 ) {
		unset( $post_id );

		return self::is_hidden_at_device( $attrs, $device );
	}

	/**
	 * Count direct grid children that remain visible at a device breakpoint.
	 *
	 * @param WP_Block $block  Parent block instance.
	 * @param string   $device desktop|tablet|mobile.
	 * @return int
	 */
	private static function count_visible_grid_children_at_device( $block, $device, $post_id = 0 ) {
		if ( empty( $block->inner_blocks ) ) {
			return 0;
		}

		$count = 0;

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' === $inner_block->name ) {
				if ( ! self::is_layout_hidden( $inner_block->attributes ?? array(), $device, $post_id ) ) {
					$count++;
				}
				continue;
			}

			$count++;
		}

		return $count;
	}

	/**
	 * Grid column count from a layout config.
	 *
	 * @param array $layout Layout config.
	 * @return int
	 */
	private static function get_grid_column_count_for_layout( $layout ) {
		if ( 'grid' !== ( $layout['type'] ?? '' ) ) {
			return 0;
		}

		return max( 1, ! empty( $layout['columnCount'] ) ? (int) $layout['columnCount'] : 2 );
	}

	/**
	 * Reduce grid columns when hidden children leave empty tracks on the frontend.
	 *
	 * @param string   $unique_id  Parent unique ID.
	 * @param WP_Block $block      Block instance.
	 * @param array    $attributes Parent attributes.
	 * @param array    $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_grid_visible_column_styles( $unique_id, $block, $attributes, $defaults, $post_id = 0 ) {
		if ( empty( $block->inner_blocks ) ) {
			return '';
		}

		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$selector  = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner';
		$css       = '';

		$devices = array(
			array(
				'device' => 'desktop',
				'query'  => '@media (min-width:' . self::breakpoint_min_width( $tablet_bp ) . ')',
			),
			array(
				'device' => 'tablet',
				'query'  => '@media (min-width:' . self::breakpoint_min_width( $mobile_bp ) . ') and (max-width:' . $tablet_bp . ')',
			),
			array(
				'device' => 'mobile',
				'query'  => '@media (max-width:' . $mobile_bp . ')',
			),
		);

		foreach ( $devices as $device_config ) {
			$layout  = self::get_resolved_layout_for_device( $attributes, $device_config['device'] );
			$columns = self::get_grid_column_count_for_layout( $layout );

			if ( $columns < 2 ) {
				continue;
			}

			$visible = self::count_visible_grid_children_at_device( $block, $device_config['device'], $post_id );

			if ( $visible < 1 || $visible >= $columns ) {
				continue;
			}

			$css .= $device_config['query'] . '{' . $selector . '{grid-template-columns:repeat(' . $visible . ', minmax(0, 1fr))!important}}';
		}

		return $css;
	}

	private static function layout_uses_flex_row_at_device( $attributes, $device ) {
		$layout = self::get_resolved_layout_for_device( $attributes, $device );

		return self::is_flex_row_layout( $layout );
	}

	private static function normalize_layout_object( $layout ) {
		$normalized = is_array( $layout ) ? $layout : array();
		$type       = $normalized['type'] ?? 'default';

		if ( 'flex' !== $type || ( ! empty( $normalized['orientation'] ) && 'vertical' === $normalized['orientation'] ) ) {
			$normalized['flexWrap'] = 'nowrap';
		}

		return $normalized;
	}

	/**
	 * Build desktop layout CSS (grid columns, flex direction) on the inner wrapper.
	 *
	 * @param string $unique_id Block unique ID.
	 * @param array  $layout    Desktop layout config.
	 * @return string
	 */
	private static function build_desktop_layout_styles( $unique_id, $layout ) {
		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner';
		$rules    = self::layout_rules( $layout );

		return $rules ? $selector . '{' . $rules . '}' : '';
	}

	private static function get_gap_axis_values( $attributes, $defaults = array(), $layout = null ) {
		if ( null === $layout ) {
			$layout = $attributes['layout'] ?? array( 'type' => 'default' );
		}

		$default_gap = trim( (string) ( $defaults['default_gap'] ?? '' ) );
		if ( '' === $default_gap ) {
			$default_gap = Bb_Layout_Div_Settings::get_resolved_default_gap();
		}
		$vertical   = array_key_exists( 'gapVertical', $attributes ) ? trim( (string) $attributes['gapVertical'] ) : '';
		$horizontal = array_key_exists( 'gapHorizontal', $attributes ) ? trim( (string) $attributes['gapHorizontal'] ) : '';
		$is_flex_row = self::is_flex_row_layout( $layout );
		$layout_type = $layout['type'] ?? 'default';

		// Empty gap fields use the Settings default (incl. flex-row vertical / row-gap).
		// Flex-row used to force vertical=0, but that was baked as inline row-gap:0!important
		// and overrode the stack media-query row-gap when columns stack on small screens.
		if ( '' === $vertical && '' !== $default_gap && '0' !== $default_gap ) {
			$vertical = $default_gap;
		}

		if ( '' === $horizontal && '' !== $default_gap && '0' !== $default_gap && ( $is_flex_row || 'grid' === $layout_type ) ) {
			$horizontal = $default_gap;
		}

		return array(
			'vertical'   => self::resolve_spacing_value( $vertical ),
			'horizontal' => self::resolve_spacing_value( $horizontal ),
		);
	}

	/**
	 * Resolved gap axis value or 0.
	 *
	 * @param array  $gap_values Gap values.
	 * @param string $axis       vertical|horizontal.
	 * @return string
	 */
	private static function get_gap_axis_or_zero( $gap_values, $axis ) {
		$key   = 'horizontal' === $axis ? 'horizontal' : 'vertical';
		$value = $gap_values[ $key ] ?? '';

		return '' !== $value ? $value : '0';
	}

	private static function layout_uses_push_last_to_bottom( $layout ) {
		return 'flex' === ( $layout['type'] ?? '' )
			&& ! empty( $layout['orientation'] )
			&& 'vertical' === $layout['orientation']
			&& 'last-to-bottom' === ( $layout['justifyContent'] ?? '' );
	}

	private static function build_child_margin_reset( $selector, $layout ) {
		$type = $layout['type'] ?? 'default';

		if ( empty( $type ) || 'default' === $type || 'flex' === $type || 'grid' === $type ) {
			$rules = 'margin-top:0!important;margin-bottom:0!important;margin-block-start:0!important;margin-block-end:0!important';

			if ( 'grid' === $type ) {
				$rules .= ';margin-left:0!important;margin-right:0!important';
				// Grid cell wrappers — reset every direct child.
				return $selector . ' > *{' . $rules . '}';
			}

			// Leave margin-top on :last-child so flex-column / parent-grid
			// "push last to bottom" can use margin-top:auto.
			return $selector . ' > *:not(:last-child){' . $rules . '}' .
				$selector . ' > *:last-child{margin-bottom:0!important;margin-block-end:0!important}';
		}

		return '';
	}

	/**
	 * Build scoped gap CSS for all responsive layout contexts.
	 *
	 * @param string $unique_id  Block unique ID.
	 * @param array  $attributes Block attributes.
	 * @param array  $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_responsive_gap_styles( $unique_id, $attributes, $defaults ) {
		$tablet_bp      = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp      = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$desktop_layout = $attributes['layout'] ?? array( 'type' => 'default' );
		$tablet_layout  = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout  = self::get_resolved_layout_for_device( $attributes, 'mobile' );

		$tablet_differs = self::layout_differs_from( $tablet_layout, $desktop_layout );
		$mobile_differs = self::layout_differs_from( $mobile_layout, $tablet_layout );

		if ( ! $tablet_differs && ! $mobile_differs ) {
			return self::build_gap_styles_for_layout( $unique_id, $attributes, $desktop_layout, $defaults );
		}

		$css = self::build_gap_styles_for_layout( $unique_id, $attributes, $desktop_layout, $defaults );

		if ( $tablet_differs ) {
			$tablet_css = self::build_gap_styles_for_layout( $unique_id, $attributes, $tablet_layout, $defaults );
			if ( $tablet_css ) {
				if ( $mobile_differs ) {
					$css .= '@media (min-width:' . self::breakpoint_min_width( $mobile_bp ) . ') and (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
				} else {
					$css .= '@media (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
				}
			}
		}

		if ( $mobile_differs ) {
			$mobile_css = self::build_gap_styles_for_layout( $unique_id, $attributes, $mobile_layout, $defaults );
			if ( $mobile_css ) {
				$css .= '@media (max-width:' . $mobile_bp . '){' . $mobile_css . '}';
			}
		}

		return $css;
	}

	/**
	 * Gap declarations for the inner wrapper inline style (mirrors editor preview).
	 *
	 * @param array $attributes Block attributes.
	 * @param array $layout     Layout config.
	 * @param array $defaults   Plugin defaults.
	 * @return string
	 */
	private static function get_gap_inline_style( $attributes, $layout, $defaults = array() ) {
		$rules = self::get_block_gap_rules( $attributes, $layout, true, $defaults );

		if ( empty( $rules ) ) {
			return '';
		}

		return implode( ';', $rules );
	}

	/**
	 * Scoped inner selector for gap and child margin rules.
	 *
	 * @param string $unique_id Block unique ID.
	 * @return string
	 */
	private static function get_scoped_block_selector( $unique_id ) {
		return '.wp-block-bb-layout-div.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"]';
	}

	private static function get_inner_gap_selector( $unique_id ) {
		return self::get_scoped_block_selector( $unique_id ) . ' > .bb-layout-div__inner';
	}

	private static function get_inner_flex_row_selector( $unique_id ) {
		return self::get_scoped_block_selector( $unique_id ) . ' > .bb-layout-div__inner.bb-layout-div--layout-flex-row';
	}

	private static function get_scoped_child_selector( $child_id ) {
		return '.wp-block-bb-layout-div.bb-layout-div[data-bb-id="' . esc_attr( $child_id ) . '"]';
	}

	/**
	 * Build scoped frontend gap CSS so theme/core layout rules cannot override values.
	 *
	 * @param string $unique_id  Block unique ID.
	 * @param array  $attributes Block attributes.
	 * @param array  $layout     Layout config.
	 * @return string
	 */
	private static function build_gap_styles_for_layout( $unique_id, $attributes, $layout, $defaults = array() ) {
		$selector  = self::get_inner_gap_selector( $unique_id );
		$child_css = self::build_child_margin_reset( $selector, $layout );
		$rules     = self::get_block_gap_rules( $attributes, $layout, true, $defaults );

		if ( empty( $rules ) ) {
			$gap_values = self::get_gap_axis_values( $attributes, $defaults, $layout );
			$vertical   = self::get_gap_axis_or_zero( $gap_values, 'vertical' );
			$rules      = array(
				'gap:' . $vertical . ' 0!important',
				'row-gap:' . $vertical . '!important',
				'column-gap:0!important',
			);
		}

		return $child_css . $selector . '{' . implode( ';', $rules ) . '}';
	}

	/**
	 * Whether a layout config is a horizontal flex row.
	 *
	 * @param array $layout Layout config.
	 * @return bool
	 */
	private static function is_flex_row_layout( $layout ) {
		return 'flex' === ( $layout['type'] ?? '' )
			&& ( empty( $layout['orientation'] ) || 'vertical' !== $layout['orientation'] );
	}

	/**
	 * Sanitize child width (px, %, em, rem).
	 *
	 * @param string $value Raw width.
	 * @return string
	 */
	private static function sanitize_child_width( $value ) {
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
	 * Flex-grow ratios for % widths only when every sibling has a sub-100% width.
	 * Mixed % + flex (empty width) or % + px must use fixed flex-basis instead.
	 *
	 * @param array $children Child rows with width keys.
	 * @return bool
	 */
	private static function flex_row_percentages_use_grow_ratio( array $children ) {
		if ( empty( $children ) ) {
			return false;
		}

		foreach ( $children as $child ) {
			$width = $child['width'] ?? '';

			if ( '' === $width ) {
				return false;
			}

			if ( ! preg_match( '/^(\d+(?:\.\d+)?)%$/', $width, $matches ) ) {
				return false;
			}

			if ( (float) $matches[1] >= 100 ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Flex-row child sizing. When all siblings use sub-100% percentages (70/30),
	 * flex-grow ratios absorb horizontal gap. Otherwise percentages use flex-basis.
	 *
	 * @param string $width                  Child width value.
	 * @param bool   $use_percent_grow_ratio Whether % widths map to flex-grow.
	 * @return string CSS declaration fragment.
	 */
	private static function build_flex_child_width_css( $width, $use_percent_grow_ratio = true ) {
		$common = 'min-width:0!important;max-width:100%!important;overflow-wrap:break-word!important;word-break:break-word!important';

		if ( preg_match( '/^(\d+(?:\.\d+)?)%$/', $width, $matches ) ) {
			$percent = (float) $matches[1];

			// 100% means full row width (wrap/stack), not an equal flex-grow share.
			if ( $percent >= 100 ) {
				return 'flex:0 0 100%!important;width:100%!important;min-width:0!important;' . $common;
			}

			if ( $use_percent_grow_ratio ) {
				$grow = max( 1, (int) round( $percent ) );

				return 'flex:' . $grow . ' 1 0!important;width:auto!important;' . $common;
			}

			return 'flex:0 0 ' . $width . '!important;width:' . $width . '!important;' . $common;
		}

		return 'flex:0 0 ' . $width . '!important;width:' . $width . '!important;' . $common;
	}

	/**
	 * Child width attribute for a device (mobile empty inherits tablet, then desktop).
	 *
	 * @param array  $attributes Child block attributes.
	 * @param string $device     desktop|tablet|mobile.
	 * @return string
	 */
	private static function resolve_child_width_for_device( $attributes, $device ) {
		if ( 'mobile' === $device ) {
			$mobile = trim( (string) ( $attributes['childWidthMobile'] ?? '' ) );

			if ( '' !== $mobile ) {
				return self::sanitize_child_width( $mobile );
			}

			$tablet = trim( (string) ( $attributes['childWidthTablet'] ?? '' ) );

			if ( '' !== $tablet ) {
				return self::sanitize_child_width( $tablet );
			}

			return self::sanitize_child_width( $attributes['childWidthDesktop'] ?? '' );
		}

		if ( 'tablet' === $device ) {
			$tablet = trim( (string) ( $attributes['childWidthTablet'] ?? '' ) );

			if ( '' !== $tablet ) {
				return self::sanitize_child_width( $tablet );
			}

			return self::sanitize_child_width( $attributes['childWidthDesktop'] ?? '' );
		}

		return self::sanitize_child_width( $attributes['childWidthDesktop'] ?? '' );
	}

	/**
	 * Effective inner content max-width for wrap reference (px value when possible).
	 *
	 * @param array  $attrs     Parent attributes.
	 * @param array  $defaults  Plugin defaults.
	 * @param string $device    desktop|tablet|mobile.
	 * @return string CSS size or empty for full-width parents.
	 */
	private static function get_effective_content_max_width( $attrs, $defaults, $device ) {
		$mode = $attrs['contentWidthMode'] ?? 'theme';

		if ( 'full' === $mode ) {
			return '';
		}

		if ( 'custom' === $mode ) {
			$key = 'customContentWidthDesktop';
			if ( 'tablet' === $device ) {
				$key = 'customContentWidthTablet';
			} elseif ( 'mobile' === $device ) {
				$key = 'customContentWidthMobile';
			}

			$width = self::sanitize_css_size( $attrs[ $key ] ?? '' );
			if ( $width ) {
				return $width;
			}

			if ( 'desktop' !== $device ) {
				return self::get_effective_content_max_width( $attrs, $defaults, 'desktop' );
			}

			return self::sanitize_css_size( $defaults['default_custom_width'] ?? '1200px' );
		}

		if ( 'wide' === $mode ) {
			return Bb_Layout_Div_Settings::resolve_theme_wide_width();
		}

		return Bb_Layout_Div_Settings::resolve_theme_content_width();
	}

	/**
	 * Layout Div data-bb-id values from rendered inner HTML (resolved IDs).
	 *
	 * @param string $content Rendered inner blocks HTML.
	 * @return string[]
	 */
	private static function extract_layout_div_bb_ids_from_content( $content ) {
		$ids = array();

		if (
			! preg_match_all(
				'/class="[^"]*(?:wp-block-bb-layout-div|\bbb-layout-div\b)[^"]*"[^>]*data-bb-id="([^"]+)"/',
				(string) $content,
				$matches
			)
		) {
			return $ids;
		}

		foreach ( $matches[1] as $id ) {
			$sanitized = sanitize_html_class( $id );
			if ( $sanitized ) {
				$ids[] = $sanitized;
			}
		}

		return $ids;
	}

	/**
	 * Scoped flex-row child width CSS from direct inner Layout Div blocks.
	 *
	 * @param string   $parent_unique_id Parent unique ID.
	 * @param WP_Block $block            Block instance.
	 * @param array    $parent_attrs     Parent attributes.
	 * @param array    $defaults         Plugin defaults.
	 * @param string   $content          Rendered inner blocks HTML.
	 * @return string
	 */
	private static function build_child_flex_width_styles( $parent_unique_id, $block, $parent_attrs, $defaults, $content = '' ) {
		if ( empty( $block->inner_blocks ) ) {
			return '';
		}

		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$css       = '';

		$desktop_flex_row = self::layout_uses_flex_row_at_device( $parent_attrs, 'desktop' );
		$tablet_flex_row  = self::layout_uses_flex_row_at_device( $parent_attrs, 'tablet' );
		$mobile_flex_row  = self::layout_uses_flex_row_at_device( $parent_attrs, 'mobile' );
		$widths_differ         = self::child_flex_widths_differ_across_breakpoints( $block );
		$layout_responsive     = ! $desktop_flex_row || ! $tablet_flex_row || ! $mobile_flex_row;
		$responsive            = $layout_responsive || $widths_differ;
		$width_only_responsive = $widths_differ && ! $layout_responsive;
		$has_tablet_width_tier = self::child_has_explicit_tablet_width_diff_from_desktop( $block );

		if ( $desktop_flex_row ) {
			$desktop_css = self::build_child_flex_width_styles_for_device(
				$parent_unique_id,
				$block,
				$parent_attrs,
				$defaults,
				'desktop',
				$content
			);

			if ( $desktop_css ) {
				if ( $responsive ) {
					$css .= '@media (min-width:' . self::breakpoint_min_width( $tablet_bp ) . '){' . $desktop_css . '}';
				} else {
					$css .= $desktop_css;
				}
			}
		}

		if ( $desktop_flex_row && ! $tablet_flex_row ) {
			$reset_css = self::build_child_flex_width_reset_styles( $parent_unique_id, $block, $content, $defaults );
			if ( $reset_css ) {
				$css .= '@media (max-width:' . $tablet_bp . '){' . $reset_css . '}';
			}
		} elseif ( $tablet_flex_row && ! $width_only_responsive ) {
			$tablet_css = self::build_child_flex_width_styles_for_device(
				$parent_unique_id,
				$block,
				$parent_attrs,
				$defaults,
				'tablet',
				$content
			);
			if ( $tablet_css ) {
				$css .= '@media (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
			}
		} elseif ( $width_only_responsive && $has_tablet_width_tier ) {
			$tablet_css = self::build_child_flex_width_styles_for_device(
				$parent_unique_id,
				$block,
				$parent_attrs,
				$defaults,
				'tablet',
				$content
			);
			if ( $tablet_css ) {
				$css .= '@media (max-width:' . $tablet_bp . '){' . $tablet_css . '}';
			}
		}

		if ( ( $desktop_flex_row || $tablet_flex_row ) && ! $mobile_flex_row ) {
			$reset_css = self::build_child_flex_width_reset_styles( $parent_unique_id, $block, $content, $defaults );
			if ( $reset_css ) {
				$css .= '@media (max-width:' . $mobile_bp . '){' . $reset_css . '}';
			}
		} elseif ( $mobile_flex_row ) {
			$mobile_mq  = ( $width_only_responsive && ! $has_tablet_width_tier ) ? $tablet_bp : $mobile_bp;
			$mobile_css = self::build_child_flex_width_styles_for_device(
				$parent_unique_id,
				$block,
				$parent_attrs,
				$defaults,
				'mobile',
				$content
			);
			if ( $mobile_css ) {
				$css .= '@media (max-width:' . $mobile_mq . '){' . $mobile_css . '}';
			}
		}

		return $css;
	}

	/**
	 * Row gap when a flex-row stacks to a column (explicit vertical gap or site default).
	 *
	 * Desktop flex-row keeps vertical gap at 0 unless set; when children stack, row-gap
	 * must use the Settings default so stacked sections match the gap field placeholder.
	 *
	 * @param array $attributes Parent block attributes.
	 * @param array $defaults   Plugin defaults.
	 * @return string Resolved CSS length or empty.
	 */
	private static function resolve_flex_row_stack_row_gap( $attributes, $defaults = array() ) {
		$vertical = array_key_exists( 'gapVertical', $attributes ) ? trim( (string) $attributes['gapVertical'] ) : '';

		if ( '' !== $vertical ) {
			return self::resolve_spacing_value( $vertical );
		}

		$default_gap = trim( (string) ( $defaults['default_gap'] ?? '' ) );
		if ( '' === $default_gap ) {
			$default_gap = Bb_Layout_Div_Settings::get_resolved_default_gap();
		}

		if ( '' === $default_gap || '0' === $default_gap ) {
			return '';
		}

		return self::resolve_spacing_value( $default_gap );
	}

	/**
	 * Stack a flex-row inner container (column direction) for small screens.
	 *
	 * @param string $parent_unique_id Parent unique ID.
	 * @param array  $attributes       Parent block attributes.
	 * @param array  $defaults         Plugin defaults.
	 * @return string
	 */
	private static function build_flex_row_stack_parent_rule( $parent_unique_id, $attributes = array(), $defaults = array() ) {
		$selector = self::get_inner_flex_row_selector( $parent_unique_id );
		$rules    = 'flex-direction:column!important;flex-wrap:nowrap!important;align-items:stretch!important';
		$row_gap  = self::resolve_flex_row_stack_row_gap( $attributes, $defaults );

		if ( '' !== $row_gap ) {
			$rules .= ';row-gap:' . $row_gap . '!important';
		}

		return $selector . '{' . $rules . '}';
	}

	/**
	 * Whether any child has an explicit tablet width that differs from desktop.
	 *
	 * @param WP_Block $block Block instance.
	 * @return bool
	 */
	private static function child_has_explicit_tablet_width_diff_from_desktop( $block ) {
		if ( empty( $block->inner_blocks ) ) {
			return false;
		}

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$attrs           = $inner_block->attributes ?? array();
			$tablet_explicit = trim( (string) ( $attrs['childWidthTablet'] ?? '' ) );

			if ( '' === $tablet_explicit ) {
				continue;
			}

			$desktop          = self::sanitize_child_width( $attrs['childWidthDesktop'] ?? '' );
			$tablet_sanitized = self::sanitize_child_width( $tablet_explicit );

			if ( $tablet_sanitized !== $desktop ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether explicit child width overrides differ between breakpoints.
	 *
	 * Resolved defaults (e.g. mobile 100% when empty) do not count as differing.
	 *
	 * @param WP_Block $block Block instance.
	 * @return bool
	 */
	private static function child_flex_widths_differ_across_breakpoints( $block ) {
		if ( empty( $block->inner_blocks ) ) {
			return false;
		}

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$attrs            = $inner_block->attributes ?? array();
			$desktop          = self::sanitize_child_width( $attrs['childWidthDesktop'] ?? '' );
			$tablet_explicit  = trim( (string) ( $attrs['childWidthTablet'] ?? '' ) );
			$mobile_explicit  = trim( (string) ( $attrs['childWidthMobile'] ?? '' ) );

			if ( '' !== $tablet_explicit ) {
				$tablet_sanitized = self::sanitize_child_width( $tablet_explicit );

				if ( $tablet_sanitized !== $desktop ) {
					return true;
				}
			}

			if ( '' !== $mobile_explicit ) {
				$mobile_sanitized = self::sanitize_child_width( $mobile_explicit );
				$tablet_effective = '' !== $tablet_explicit
					? self::sanitize_child_width( $tablet_explicit )
					: $desktop;

				if ( $mobile_sanitized !== $tablet_effective ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether a child width means full row width (stack/wrap).
	 *
	 * @param string $width Child width value.
	 * @return bool
	 */
	private static function is_full_width_child_value( $width ) {
		$width = trim( (string) $width );

		if ( '' === $width ) {
			return false;
		}

		if ( preg_match( '/^(\d+(?:\.\d+)?)%$/', $width, $matches ) ) {
			return (float) $matches[1] >= 100;
		}

		return false;
	}

	/**
	 * Whether flex-row children should stack vertically (e.g. mobile defaults to 100% each).
	 *
	 * @param array<int,array{id:string,width:string}> $children Child width rows.
	 * @return bool
	 */
	private static function flex_row_children_should_stack( array $children ) {
		if ( count( $children ) < 2 ) {
			return false;
		}

		foreach ( $children as $child ) {
			if ( ! self::is_full_width_child_value( $child['width'] ?? '' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Reset flex-row child widths when parent stacks on smaller screens.
	 *
	 * @param string   $parent_unique_id Parent unique ID.
	 * @param WP_Block $block            Block instance.
	 * @param string   $content          Rendered inner HTML.
	 * @return string
	 */
	private static function build_child_flex_width_reset_styles( $parent_unique_id, $block, $content = '', $defaults = array() ) {
		$parent_selector    = self::get_inner_flex_row_selector( $parent_unique_id );
		$parent_attrs       = $block->attributes ?? array();
		$resolved_child_ids = self::extract_layout_div_bb_ids_from_content( $content );
		$rules              = array( self::build_flex_row_stack_parent_rule( $parent_unique_id, $parent_attrs, $defaults ) );
		$child_index        = 0;

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$child_id = $resolved_child_ids[ $child_index ] ?? '';
			$child_index++;

			if ( ! $child_id ) {
				continue;
			}

			$child_selector = $parent_selector . ' > ' . self::get_scoped_child_selector( $child_id );
			$rules[]        = $child_selector . '{flex:1 1 auto!important;width:100%!important;max-width:100%!important;min-width:0!important}';
		}

		return implode( '', $rules );
	}

	/**
	 * Sanitize CSS order value for a child block.
	 *
	 * @param string $value Raw order.
	 * @return int|null
	 */
	private static function sanitize_child_order( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value || ! preg_match( '/^-?\d+$/', $value ) ) {
			return null;
		}

		return (int) $value;
	}

	/**
	 * Scoped mobile-only order CSS for direct Layout Div children.
	 *
	 * @param string   $parent_unique_id Parent unique ID.
	 * @param WP_Block $block            Block instance.
	 * @param string   $content          Rendered inner HTML.
	 * @param array    $defaults         Plugin defaults.
	 * @return string
	 */
	private static function build_child_order_styles( $parent_unique_id, $block, $content, $defaults ) {
		if ( empty( $block->inner_blocks ) ) {
			return '';
		}

		$mobile_bp          = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$parent_selector    = '.bb-layout-div[data-bb-id="' . esc_attr( $parent_unique_id ) . '"] > .bb-layout-div__inner';
		$resolved_child_ids = self::extract_layout_div_bb_ids_from_content( $content );
		$rules              = '';
		$child_index        = 0;

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$child_attrs = $inner_block->attributes ?? array();
			$order       = self::sanitize_child_order(
				$child_attrs['childOrderMobile'] ?? $child_attrs['childOrder'] ?? ''
			);
			$child_id    = $resolved_child_ids[ $child_index ] ?? '';
			$child_index++;

			if ( null === $order || ! $child_id ) {
				continue;
			}

			$child_selector = $parent_selector . ' > .bb-layout-div[data-bb-id="' . esc_attr( $child_id ) . '"]';
			$rules         .= $child_selector . '{order:' . $order . '!important}';
		}

		if ( '' === $rules ) {
			return '';
		}

		return '@media (max-width:' . $mobile_bp . '){' . $rules . '}';
	}

	/**
	 * Child width CSS for one responsive device context.
	 *
	 * @param string   $parent_unique_id Parent unique ID.
	 * @param WP_Block $block            Block instance.
	 * @param array    $parent_attrs     Parent attributes.
	 * @param array    $defaults         Plugin defaults.
	 * @param string   $device           desktop|tablet|mobile.
	 * @return string
	 */
	private static function build_child_flex_width_styles_for_device( $parent_unique_id, $block, $parent_attrs, $defaults, $device, $content = '' ) {
		$parent_layout = self::get_resolved_layout_for_device( $parent_attrs, $device );

		if ( ! self::is_flex_row_layout( $parent_layout ) ) {
			return '';
		}

		$parent_selector    = self::get_inner_flex_row_selector( $parent_unique_id );
		$resolved_child_ids = self::extract_layout_div_bb_ids_from_content( $content );
		$children           = array();
		$child_index        = 0;

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$child_attrs = $inner_block->attributes ?? array();
			$child_id    = $resolved_child_ids[ $child_index ] ?? '';

			if ( ! $child_id && ! empty( $child_attrs['uniqueId'] ) ) {
				$child_id = sanitize_html_class( $child_attrs['uniqueId'] );
			}

			$child_index++;

			if ( ! $child_id ) {
				continue;
			}

			$children[] = array(
				'id'    => $child_id,
				'width' => self::resolve_child_width_for_device( $child_attrs, $device ),
			);
		}

		if ( empty( $children ) ) {
			return '';
		}

		$has_any_width = false;
		foreach ( $children as $child ) {
			if ( $child['width'] ) {
				$has_any_width = true;
				break;
			}
		}

		if ( ! $has_any_width ) {
			return '';
		}

		$rules = array();

		if ( self::flex_row_children_should_stack( $children ) ) {
			$rules[] = self::build_flex_row_stack_parent_rule( $parent_unique_id, $parent_attrs, $defaults );

			foreach ( $children as $child ) {
				$child_selector = $parent_selector . ' > ' . self::get_scoped_child_selector( $child['id'] );
				$rules[]        = $child_selector . '{flex:1 1 auto!important;width:100%!important;max-width:100%!important;min-width:0!important}';
			}

			return implode( '', $rules );
		}

		$use_percent_grow_ratio = self::flex_row_percentages_use_grow_ratio( $children );

		foreach ( $children as $child ) {
			$child_selector = $parent_selector . ' > ' . self::get_scoped_child_selector( $child['id'] );

			if ( $child['width'] ) {
				$rules[] = $child_selector . '{' . self::build_flex_child_width_css( $child['width'], $use_percent_grow_ratio ) . '}';
				continue;
			}

			$rules[] = $child_selector . '{flex:1 1 0!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow-wrap:break-word!important;word-break:break-word!important}';
		}

		return implode( '', $rules );
	}

	/**
	 * Resolve gap values into CSS declarations.
	 *
	 * @param array $attributes Block attributes.
	 * @param array $layout     Layout config.
	 * @param bool  $important  Append !important for scoped frontend CSS.
	 * @return string[]
	 */
	private static function get_block_gap_rules( $attributes, $layout, $important = false, $defaults = array() ) {
		$gap_values = self::get_gap_axis_values( $attributes, $defaults, $layout );
		$suffix     = $important ? '!important' : '';
		$type       = $layout['type'] ?? 'default';
		$vertical   = self::get_gap_axis_or_zero( $gap_values, 'vertical' );
		$horizontal = self::get_gap_axis_or_zero( $gap_values, 'horizontal' );

		if ( empty( $type ) || 'default' === $type ) {
			return array(
				'gap:' . $vertical . ' 0' . $suffix,
				'row-gap:' . $vertical . $suffix,
				'column-gap:0' . $suffix,
			);
		}

		if ( 'flex' === $type && ! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation'] ) {
			return array(
				'gap:' . $vertical . ' 0' . $suffix,
				'row-gap:' . $vertical . $suffix,
				'column-gap:0' . $suffix,
			);
		}

		if ( 'flex' === $type ) {
			return array(
				'gap:' . $vertical . ' ' . $horizontal . $suffix,
				'column-gap:' . $horizontal . $suffix,
				'row-gap:' . $vertical . $suffix,
			);
		}

		if ( 'grid' === $type ) {
			return array(
				'gap:' . $vertical . ' ' . $horizontal . $suffix,
				'row-gap:' . $vertical . $suffix,
				'column-gap:' . $horizontal . $suffix,
			);
		}

		return array(
			'gap:' . $vertical . ' 0' . $suffix,
			'row-gap:' . $vertical . $suffix,
			'column-gap:0' . $suffix,
		);
	}

	/**
	 * Resolve a spacing preset or raw size for inline CSS.
	 *
	 * @param string $value Raw spacing value.
	 * @return string
	 */
	private static function resolve_spacing_value( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		if ( 0 === strpos( $value, 'var:preset|spacing|' ) ) {
			$slug = sanitize_key( substr( $value, strlen( 'var:preset|spacing|' ) ) );
			return 'var(--wp--preset--spacing--' . $slug . ')';
		}

		return self::sanitize_css_size( $value );
	}

	/**
	 * Build responsive layout CSS for tablet/mobile overrides.
	 *
	 * @param string $unique_id  Block unique ID.
	 * @param array  $attributes All attributes.
	 * @param array  $defaults   Plugin defaults.
	 * @return string
	 */
	private static function build_responsive_layout_styles( $unique_id, $attributes, $defaults ) {
		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$selector  = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner';
		$css       = '';

		$tablet_layout = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout = self::get_resolved_layout_for_device( $attributes, 'mobile' );
		$desktop_layout = $attributes['layout'] ?? array( 'type' => 'default' );

		if ( self::layout_differs_from( $tablet_layout, $desktop_layout ) ) {
			$css .= '@media (max-width:' . $tablet_bp . '){' . $selector . '{' . self::layout_rules( $tablet_layout ) . '}}';
		}
		if ( self::layout_differs_from( $mobile_layout, $tablet_layout ) ) {
			$css .= '@media (max-width:' . $mobile_bp . '){' . $selector . '{' . self::layout_rules( $mobile_layout ) . '}}';
		}

		return $css;
	}

	/**
	 * Derive grid column count from equal %-based child widths at a device.
	 *
	 * Example: every child tablet width 50% → 2 columns (third item wraps).
	 * Every child 100% → 1 column. Mixed or non-% widths → null (use layout columns).
	 *
	 * @param WP_Block $block  Block instance.
	 * @param string   $device desktop|tablet|mobile.
	 * @return int|null
	 */
	private static function resolve_grid_column_count_from_child_widths( $block, $device ) {
		if ( empty( $block->inner_blocks ) ) {
			return null;
		}

		$percents = array();

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' !== $inner_block->name ) {
				continue;
			}

			$width = self::resolve_child_width_for_device( $inner_block->attributes ?? array(), $device );

			if ( ! preg_match( '/^(\d+(?:\.\d+)?)%$/', (string) $width, $matches ) ) {
				return null;
			}

			$percents[] = (float) $matches[1];
		}

		if ( empty( $percents ) ) {
			return null;
		}

		$first = $percents[0];

		foreach ( $percents as $percent ) {
			if ( abs( $percent - $first ) > 0.05 ) {
				return null;
			}
		}

		if ( $first <= 0 ) {
			return null;
		}

		if ( $first >= 100 ) {
			return 1;
		}

		return max( 1, (int) round( 100 / $first ) );
	}

	/**
	 * Whether a grid of ordinary blocks (not inner sections) should become one column on mobile.
	 *
	 * Stack on mobile is on unless layoutMobile.columnCount is set above 1.
	 * Nested sections keep the child-width path and are left unchanged.
	 *
	 * @param array         $attributes    Block attributes.
	 * @param WP_Block|null $block         Block instance.
	 * @param array         $desktop_layout Resolved desktop layout.
	 * @param int           $desktop_cols  Desktop column count.
	 * @param int|null      $from_mobile   Column count derived from child widths.
	 * @return bool
	 */
	private static function plain_grid_should_stack_on_mobile( $attributes, $block, $desktop_layout, $desktop_cols, $from_mobile ) {
		if ( 'grid' !== ( $desktop_layout['type'] ?? '' ) || $desktop_cols < 2 || null !== $from_mobile ) {
			return false;
		}

		if ( ! $block instanceof WP_Block || empty( $block->inner_blocks ) ) {
			return false;
		}

		foreach ( $block->inner_blocks as $inner_block ) {
			if ( 'bb/layout-div' === $inner_block->name ) {
				return false;
			}
		}

		$mobile_raw = isset( $attributes['layoutMobile'] ) && is_array( $attributes['layoutMobile'] )
			? $attributes['layoutMobile']
			: array();

		if ( ! array_key_exists( 'columnCount', $mobile_raw ) || '' === $mobile_raw['columnCount'] || null === $mobile_raw['columnCount'] ) {
			return true;
		}

		return (int) $mobile_raw['columnCount'] <= 1;
	}

	/**
	 * Responsive grid column counts (mirrors editor buildEditorGridColumnsCss).
	 *
	 * @param string        $unique_id  Block unique ID.
	 * @param array         $attributes Block attributes.
	 * @param array         $defaults   Plugin defaults.
	 * @param WP_Block|null $block      Block instance (for child-width column detection).
	 * @return string
	 */
	private static function build_responsive_grid_column_styles( $unique_id, $attributes, $defaults, $block = null ) {
		$desktop_layout = self::get_resolved_layout_for_device( $attributes, 'desktop' );
		$tablet_layout  = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile_layout  = self::get_resolved_layout_for_device( $attributes, 'mobile' );

		if ( 'grid' !== ( $desktop_layout['type'] ?? '' )
			&& 'grid' !== ( $tablet_layout['type'] ?? '' )
			&& 'grid' !== ( $mobile_layout['type'] ?? '' ) ) {
			return '';
		}

		$desktop_cols = self::get_grid_column_count_for_layout(
			'grid' === ( $desktop_layout['type'] ?? '' ) ? $desktop_layout : $tablet_layout
		);
		$tablet_cols  = 'grid' === ( $tablet_layout['type'] ?? '' )
			? self::get_grid_column_count_for_layout( $tablet_layout )
			: $desktop_cols;
		$mobile_cols  = 'grid' === ( $mobile_layout['type'] ?? '' )
			? self::get_grid_column_count_for_layout( $mobile_layout )
			: $tablet_cols;

		$from_mobile = null;

		if ( $block instanceof WP_Block ) {
			$from_desktop = self::resolve_grid_column_count_from_child_widths( $block, 'desktop' );
			$from_tablet  = self::resolve_grid_column_count_from_child_widths( $block, 'tablet' );
			$from_mobile  = self::resolve_grid_column_count_from_child_widths( $block, 'mobile' );

			if ( null !== $from_desktop ) {
				$desktop_cols = $from_desktop;
			}

			if ( null !== $from_tablet ) {
				$tablet_cols = $from_tablet;
			}

			if ( null !== $from_mobile ) {
				$mobile_cols = $from_mobile;
			}
		}

		// Stack on mobile defaults on. It only writes childWidthMobile on nested
		// sections, so a grid of headings and paragraphs never changed columns.
		$stack_plain_grid_on_mobile = self::plain_grid_should_stack_on_mobile(
			$attributes,
			$block,
			$desktop_layout,
			$desktop_cols,
			$from_mobile
		);

		if ( $stack_plain_grid_on_mobile ) {
			$mobile_cols = 1;
		}

		if ( $tablet_cols === $desktop_cols && $mobile_cols === $tablet_cols ) {
			return '';
		}

		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$selector  = self::get_scoped_block_selector( $unique_id ) . ' > .bb-layout-div__inner';
		$css       = '';

		$css .= '@media (min-width:' . self::breakpoint_min_width( $tablet_bp ) . '){'
			. $selector . '{grid-template-columns:repeat(' . $desktop_cols . ', minmax(0, 1fr))!important}}';

		if ( $tablet_cols !== $desktop_cols ) {
			$css .= '@media (max-width:' . $tablet_bp . '){'
				. $selector . '{grid-template-columns:repeat(' . $tablet_cols . ', minmax(0, 1fr))!important}}';
		}

		if ( $mobile_cols !== $tablet_cols ) {
			// Mobile-only column changes apply from the tablet breakpoint down when
			// tablet still matches desktop — otherwise phones at 481–782px keep 3 columns.
			// Stack on mobile for a grid without inner sections uses the mobile breakpoint.
			$mobile_mq = ( $tablet_cols === $desktop_cols ) ? $tablet_bp : $mobile_bp;
			if ( $stack_plain_grid_on_mobile ) {
				$mobile_mq = $mobile_bp;
			}
			$css .= '@media (max-width:' . $mobile_mq . '){'
				. $selector . '{grid-template-columns:repeat(' . $mobile_cols . ', minmax(0, 1fr))!important}}';
		}

		return $css;
	}

	/**
	 * Resolve effective layout for a device (mirrors editor JS).
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $device     desktop|tablet|mobile.
	 * @return array
	 */
	private static function get_resolved_layout_for_device( $attributes, $device ) {
		$desktop = self::normalize_layout_object( $attributes['layout'] ?? array( 'type' => 'default' ) );

		if ( 'desktop' === $device ) {
			return $desktop;
		}

		if ( 'tablet' === $device ) {
			$tablet = $attributes['layoutTablet'] ?? array();

			if ( ! empty( $tablet ) ) {
				return self::normalize_layout_object( array_merge( $desktop, $tablet ) );
			}

			return $desktop;
		}

		$tablet_layout = self::get_resolved_layout_for_device( $attributes, 'tablet' );
		$mobile        = $attributes['layoutMobile'] ?? array();

		if ( ! empty( $mobile ) ) {
			return self::normalize_layout_object( array_merge( $tablet_layout, $mobile ) );
		}

		return $tablet_layout;
	}

	/**
	 * Whether responsive layout rules should be emitted for an override.
	 *
	 * @param array $layout  Override layout.
	 * @param array $base    Base layout to compare.
	 * @return bool
	 */
	private static function layout_differs_from( $layout, $base ) {
		if ( empty( $layout['type'] ) ) {
			return false;
		}

		$base_type = $base['type'] ?? 'default';
		$layout_type = $layout['type'];

		if ( $layout_type !== $base_type ) {
			return true;
		}

		if ( 'grid' === $layout_type ) {
			$base_cols = ! empty( $base['columnCount'] ) ? (int) $base['columnCount'] : 2;
			$layout_cols = ! empty( $layout['columnCount'] ) ? (int) $layout['columnCount'] : 2;
			return $layout_cols !== $base_cols
				|| ( $layout['justifyContent'] ?? '' ) !== ( $base['justifyContent'] ?? '' );
		}

		if ( 'default' === $layout_type ) {
			return ( $layout['justifyContent'] ?? '' ) !== ( $base['justifyContent'] ?? '' );
		}

		if ( 'flex' === $layout_type ) {
			return ( $layout['orientation'] ?? '' ) !== ( $base['orientation'] ?? '' )
				|| ! empty( $layout['reverse'] ) !== ! empty( $base['reverse'] )
				|| ( $layout['flexWrap'] ?? '' ) !== ( $base['flexWrap'] ?? '' )
				|| ( $layout['justifyContent'] ?? '' ) !== ( $base['justifyContent'] ?? '' )
				|| ( $layout['verticalAlignment'] ?? 'top' ) !== ( $base['verticalAlignment'] ?? 'top' );
		}

		return false;
	}

	/**
	 * Convert layout attribute to CSS rules.
	 *
	 * @param array $layout Layout config.
	 * @return string
	 */
	private static function layout_rules( $layout ) {
		$rules = array();

		if ( empty( $layout['type'] ) || 'default' === $layout['type'] ) {
			$flow = 'display:flex!important;flex-direction:column!important;align-items:stretch!important;flex-wrap:nowrap!important;grid-template-columns:unset!important';
			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
				$flow .= ';justify-content:' . sanitize_key( $layout['justifyContent'] ) . '!important';
			}
			return $flow;
		}

		if ( 'flex' === $layout['type'] ) {
			$rules[] = 'display:flex!important';
			$rules[] = self::get_flex_direction_rule( $layout, true );
			$rules[] = 'flex-wrap:nowrap!important';

			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
				$rules[] = 'justify-content:' . sanitize_key( $layout['justifyContent'] ) . '!important';
			}

			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' === $layout['justifyContent']
				&& ! empty( $layout['orientation'] ) && 'vertical' === $layout['orientation'] ) {
				$rules[] = 'min-height:100%!important';
			}

			$rules = array_merge( $rules, self::get_vertical_alignment_rules( $layout, true ) );
		}

		if ( 'grid' === $layout['type'] ) {
			$rules[] = 'display:grid!important';
			$count   = ! empty( $layout['columnCount'] ) ? (int) $layout['columnCount'] : 2;
			$rules[] = 'grid-template-columns:repeat(' . $count . ', minmax(0, 1fr))!important';
			if ( ! empty( $layout['justifyContent'] ) && 'last-to-bottom' !== $layout['justifyContent'] ) {
				$rules[] = 'justify-content:' . sanitize_key( $layout['justifyContent'] ) . '!important';
			}
		}

		return implode( ';', $rules );
	}

	/**
	 * Inline width style for inner container.
	 *
	 * @param array $attrs    Attributes.
	 * @param array $defaults Plugin defaults.
	 * @return string
	 */
	private static function get_inner_width_inline_style( $attrs, $defaults ) {
		if ( 'full' === $attrs['contentWidthMode'] ) {
			return 'box-sizing:border-box;width:100%;max-width:none';
		}

		// Custom max-widths (including tablet/mobile) are scoped in build_responsive_width_styles().
		// Theme/wide use class rules in style.css — do not set max-width inline or !important
		// would block responsive overrides.
		return 'box-sizing:border-box;width:100%;margin-left:auto;margin-right:auto';
	}

	/**
	 * Responsive custom width CSS.
	 *
	 * @param string $unique_id Unique ID.
	 * @param array  $attrs     Attributes.
	 * @param array  $defaults  Defaults.
	 * @return string
	 */
	private static function build_responsive_width_styles( $unique_id, $attrs, $defaults ) {
		if ( 'custom' !== $attrs['contentWidthMode'] ) {
			return '';
		}

		$desktop = self::sanitize_css_size( $attrs['customContentWidthDesktop'] );
		if ( ! $desktop ) {
			$desktop = self::sanitize_css_size( $defaults['default_custom_width'] ?? '1200px' );
		}

		$tablet = self::sanitize_css_size( $attrs['customContentWidthTablet'] );
		$mobile = self::sanitize_css_size( $attrs['customContentWidthMobile'] );
		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );

		$selector = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"] > .bb-layout-div__inner--custom';
		$css      = sprintf(
			'%1$s{max-width:%2$s!important;width:100%%;margin-left:auto;margin-right:auto;box-sizing:border-box;}',
			$selector,
			$desktop
		);

		if ( $tablet ) {
			$css .= sprintf( '@media (max-width:%3$s){%1$s{max-width:%2$s!important;}}', $selector, $tablet, $tablet_bp );
		}
		if ( $mobile ) {
			$css .= sprintf( '@media (max-width:%3$s){%1$s{max-width:%2$s!important;}}', $selector, $mobile, $mobile_bp );
		}

		return $css;
	}

	/**
	 * Responsive minimum height on outer section + inner content area.
	 *
	 * @param string $unique_id Unique ID.
	 * @param array  $attrs     Attributes.
	 * @param array  $defaults  Defaults.
	 * @return string
	 */
	private static function build_responsive_min_height_styles( $unique_id, $attrs, $defaults ) {
		$desktop = self::sanitize_css_size( $attrs['minHeightDesktop'] ?? '' );
		$tablet  = self::sanitize_css_size( $attrs['minHeightTablet'] ?? '' );
		$mobile  = self::sanitize_css_size( $attrs['minHeightMobile'] ?? '' );

		if ( ! $desktop && ! $tablet && ! $mobile ) {
			$legacy = self::sanitize_css_size( $attrs['style']['dimensions']['minHeight'] ?? '' );
			if ( ! $legacy ) {
				return '';
			}
			$desktop = $legacy;
		}

		$tablet_bp = self::sanitize_css_size( $defaults['tablet_breakpoint'] ?? '782px' );
		$mobile_bp = self::sanitize_css_size( $defaults['mobile_breakpoint'] ?? '480px' );
		$outer     = '.bb-layout-div[data-bb-id="' . esc_attr( $unique_id ) . '"]';
		$inner     = $outer . ' > .bb-layout-div__inner';
		$css       = '';

		if ( $desktop ) {
			$css .= $outer . '{min-height:' . $desktop . '!important}';
			$css .= $inner . '{min-height:' . $desktop . '!important;height:100%;box-sizing:border-box}';
		}

		if ( $tablet ) {
			$css .= '@media (max-width:' . $tablet_bp . '){' . $outer . '{min-height:' . $tablet . '!important}' . $inner . '{min-height:' . $tablet . '!important;height:100%;box-sizing:border-box}}';
		}

		if ( $mobile ) {
			$css .= '@media (max-width:' . $mobile_bp . '){' . $outer . '{min-height:' . $mobile . '!important}' . $inner . '{min-height:' . $mobile . '!important;height:100%;box-sizing:border-box}}';
		}

		return $css;
	}

	/**
	 * Build overlay link markup.
	 *
	 * @param string $link_url Resolved URL.
	 * @param array  $attrs    Attributes.
	 * @return string
	 */
	private static function build_overlay_link( $link_url, $attrs ) {
		if ( empty( $link_url ) ) {
			return '';
		}

		$link_attrs = array(
			'href'        => esc_url( $link_url ),
			'class'       => 'bb-layout-div__link',
			'aria-hidden' => 'true',
			'tabindex'    => '-1',
		);

		if ( ! empty( $attrs['linkTarget'] ) ) {
			$link_attrs['target'] = esc_attr( $attrs['linkTarget'] );
		}
		if ( ! empty( $attrs['linkRel'] ) ) {
			$link_attrs['rel'] = esc_attr( $attrs['linkRel'] );
		} elseif ( '_blank' === $attrs['linkTarget'] ) {
			$link_attrs['rel'] = 'noopener noreferrer';
		}

		$html = '<a';
		foreach ( $link_attrs as $key => $value ) {
			$html .= sprintf( ' %s="%s"', $key, $value );
		}
		$html .= '></a>';

		return $html;
	}

	/**
	 * Resolve link URL.
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	private static function resolve_link_url( $attrs ) {
		if ( ! empty( $attrs['linkDynamicPreset'] ) ) {
			return '';
		}

		$url = isset( $attrs['linkUrl'] ) ? trim( (string) $attrs['linkUrl'] ) : '';
		if ( '' === $url || false !== strpos( $url, '{' ) ) {
			return '';
		}

		return esc_url( $url );
	}

	/**
	 * Sanitize CSS size.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_css_size( $value ) {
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
}
