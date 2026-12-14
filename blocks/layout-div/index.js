/**
 * Flex Layout Section block — editor script.
 */
( function ( blocks, blockEditor, components, element, i18n, data ) {
	const { registerBlockType, createBlock } = blocks;
	const {
		useBlockProps,
		useInnerBlocksProps,
		InspectorControls,
		InnerBlocks,
		BlockControls,
		__experimentalLinkControl: LinkControl,
		ColorPalette,
		__experimentalBorderRadiusControl: BorderRadiusControl,
	} = blockEditor;
	const {
		PanelBody,
		SelectControl,
		TextControl,
		ToggleControl,
		ToolbarGroup,
		ToolbarButton,
		Button,
		Popover,
		Modal,
		BorderBoxControl,
		__experimentalBorderBoxControl: ExperimentalBorderBoxControl,
	} = components;
	const BorderBoxControlComponent =
		BorderBoxControl || ExperimentalBorderBoxControl;
	const {
		createElement: el,
		Fragment,
		useEffect,
		useLayoutEffect,
		useMemo,
		useRef,
		useState,
	} = element;
	const { __, sprintf } = i18n;
	const { useSelect, useDispatch } = data;

	const PLUGIN_DEFAULTS = window.bbLayoutDivDefaults || {
		defaultCustomWidth: '1200px',
		defaultPadding: '20px',
		rootPaddingDesktop: '0',
		rootPaddingTablet: '0',
		rootPaddingMobile: '0',
		defaultMargin: '15px',
		defaultGap: '15px',
		tabletBreakpoint: '782px',
		mobileBreakpoint: '480px',
		themeWidths: {},
		respectEntryContentWrap: false,
		entryContentWrapSelector: '.entry-content-wrap',
	};

	const THEME_WIDTHS = PLUGIN_DEFAULTS.themeWidths || {};

	const entryWrapPadDocs =
		typeof WeakSet === 'function' ? new WeakSet() : null;

	function entryWrapSelector( raw ) {
		var value = String( raw || '' ).trim();
		if (
			! /^\.[_a-zA-Z-][_a-zA-Z0-9-]*$/.test( value ) &&
			! /^[a-zA-Z][a-zA-Z0-9]*$/.test( value )
		) {
			value = '.entry-content-wrap';
		}
		return value;
	}

	function readEntryWrapEdges( wrap, view, fromBox ) {
		var cs = view.getComputedStyle( wrap );
		function px( value ) {
			var n = parseFloat( value );
			return n > 0 ? n : 0;
		}
		var left = px( cs.paddingLeft ) + px( cs.borderLeftWidth );
		var right = px( cs.paddingRight ) + px( cs.borderRightWidth );
		if ( fromBox && wrap.getBoundingClientRect ) {
			var rect = wrap.getBoundingClientRect();
			var docEl =
				wrap.ownerDocument && wrap.ownerDocument.documentElement;
			var width =
				( docEl && docEl.clientWidth ) || view.innerWidth || 0;
			var edgeLeft = rect.left + left;
			var edgeRight = width - rect.right + right;
			if ( edgeLeft > left ) {
				left = edgeLeft;
			}
			if ( edgeRight > right ) {
				right = edgeRight;
			}
		}
		return {
			left: left > 0 ? left : 0,
			right: right > 0 ? right : 0,
		};
	}

	function editorCanvasElement( doc, section ) {
		var node = section && section.parentElement;
		var canvas = null;
		while ( node && node !== doc.documentElement ) {
			if ( node.classList ) {
				if ( node.classList.contains( 'is-root-container' ) && ! canvas ) {
					canvas = node;
				}
				if ( node.classList.contains( 'editor-styles-wrapper' ) ) {
					return node;
				}
			}
			node = node.parentElement;
		}
		return (
			canvas ||
			doc.querySelector( '.editor-styles-wrapper' ) ||
			doc.querySelector( '.is-root-container' ) ||
			doc.body
		);
	}

	function syncEntryContentWrapPadding( doc ) {
		if (
			! PLUGIN_DEFAULTS.respectEntryContentWrap ||
			! doc ||
			! doc.documentElement ||
			! doc.body
		) {
			return;
		}

		var selector = entryWrapSelector(
			PLUGIN_DEFAULTS.entryContentWrapSelector
		);
		var section = doc.querySelector(
			'.bb-layout-div--compensate-root-pad'
		);
		// Only an ancestor of the block. A document-wide match can be a
		// template part with a lopsided box and shifts the canvas left.
		var wrap =
			section && section.closest ? section.closest( selector ) : null;

		var view = doc.defaultView;
		if ( ! view || ! view.getComputedStyle ) {
			return;
		}

		var edges;
		if ( wrap ) {
			edges = readEntryWrapEdges( wrap, view, true );
		} else {
			var probe = null;
			if ( selector.charAt( 0 ) === '.' ) {
				probe = doc.createElement( 'div' );
				probe.className = selector.slice( 1 );
			} else {
				probe = doc.createElement( selector );
			}
			probe.setAttribute( 'aria-hidden', 'true' );
			probe.style.position = 'absolute';
			probe.style.visibility = 'hidden';
			probe.style.pointerEvents = 'none';
			doc.body.appendChild( probe );
			var own = readEntryWrapEdges( probe, view, false );
			if ( probe.parentNode ) {
				probe.parentNode.removeChild( probe );
			}
			var canvas = editorCanvasElement( doc, section );
			var canvasEdges = canvas
				? readEntryWrapEdges( canvas, view, true )
				: { left: 0, right: 0 };
			edges = {
				left: Math.max( own.left, canvasEdges.left ),
				right: Math.max( own.right, canvasEdges.right ),
			};
		}

		doc.documentElement.style.setProperty(
			'--bb-layout-div-entry-wrap-pad-left',
			edges.left + 'px'
		);
		doc.documentElement.style.setProperty(
			'--bb-layout-div-entry-wrap-pad-right',
			edges.right + 'px'
		);

		if ( entryWrapPadDocs && ! entryWrapPadDocs.has( doc ) ) {
			entryWrapPadDocs.add( doc );
			view.addEventListener( 'resize', function () {
				syncEntryContentWrapPadding( doc );
			} );
		}
	}

	const SIZE_UNIT_HINT = __(
		'Accepted: px, %, em, rem. Plain numbers become px.',
		'insight-flex-layout-section'
	);

	const SIZE_UNIT_HINT_WIDTH = __(
		'Accepted: px, %, em, rem. Plain numbers become px.',
		'insight-flex-layout-section'
	);

	const ALLOWED_BLOCKS = true;

	const LAYOUT_TYPES = [
		{ key: 'default', label: __( 'Flow', 'insight-flex-layout-section' ) },
		{ key: 'flex-row', label: __( 'Flex row', 'insight-flex-layout-section' ) },
		{ key: 'flex-column', label: __( 'Flex column', 'insight-flex-layout-section' ) },
		{ key: 'grid', label: __( 'Grid', 'insight-flex-layout-section' ) },
	];

	function distributionSvg( path, overflow ) {
		return el(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '0 0 18 18',
				width: '1em',
				height: '1em',
				fill: 'none',
				overflow: overflow || 'visible',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			el( 'path', {
				d: path,
				fill: 'none',
				stroke: 'currentColor',
				'stroke-width': '2.5',
				'stroke-linecap': 'round',
				'stroke-linejoin': 'round',
			} )
		);
	}

	function distributionStartIcon() {
		return distributionSvg(
			'M4 3.2h10M9 15.2V7.6M5.8 10.6 9 7.6l3.2 3'
		);
	}

	function distributionEndIcon() {
		return distributionSvg(
			'M4 14.8h10M9 2.8v7.6M5.8 7.4 9 10.4l3.2-3'
		);
	}

	function distributionCenterIcon() {
		return distributionSvg(
			'M9 -2V4.8M5.8 4 9 6.8l3.2-2.8M9 20V13.2M5.8 14 9 11.2l3.2 2.8',
			'hidden'
		);
	}

	function distributionBetweenIcon() {
		return distributionSvg(
			'M9 2.8v12.4M5.8 5.8 9 2.8l3.2 3M5.8 12.2 9 15.2l3.2-3'
		);
	}

	function distributionRowGlyph( glyph ) {
		return el(
			'span',
			{ className: 'bb-layout-div-layout-button__icon-row' },
			glyph
		);
	}

	function layoutGridIcon() {
		const origin = 1.15;
		const cell = 4.05;
		const step = 5.82;
		const cells = [ 0, 1, 2 ];
		const squares = [];

		cells.forEach( function ( row ) {
			cells.forEach( function ( column ) {
				squares.push(
					el( 'rect', {
						key: row + '-' + column,
						x: origin + column * step,
						y: origin + row * step,
						width: cell,
						height: cell,
						rx: '1',
					} )
				);
			} );
		} );

		return el(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '0 0 18 18',
				width: '1em',
				height: '1em',
				fill: 'currentColor',
				'aria-hidden': 'true',
				focusable: 'false',
			},
			squares
		);
	}

	function layoutTypeIcon( key ) {
		if ( key === 'flex-row' ) {
			return distributionRowGlyph( distributionBetweenIcon() );
		}

		if ( key === 'grid' ) {
			return layoutGridIcon();
		}

		return distributionBetweenIcon();
	}

	function getContentDistributionChoices( layoutKey ) {
		const row = layoutKey === 'flex-row' || layoutKey === 'grid';
		const orient = function ( icon ) {
			return row ? distributionRowGlyph( icon ) : icon;
		};

		return [
			{
				value: 'flex-start',
				label: __( 'Start', 'insight-flex-layout-section' ),
				icon: orient( distributionStartIcon() ),
			},
			{
				value: 'center',
				label: __( 'Center', 'insight-flex-layout-section' ),
				icon: orient( distributionCenterIcon() ),
			},
			{
				value: 'flex-end',
				label: __( 'End', 'insight-flex-layout-section' ),
				icon: orient( distributionEndIcon() ),
			},
			{
				value: 'space-between',
				label: __( 'Between', 'insight-flex-layout-section' ),
				icon: orient( distributionBetweenIcon() ),
			},
		];
	}

	const LAYOUT_TYPE_HELP = [
		{
			key: 'default',
			label: __( 'Flow', 'insight-flex-layout-section' ),
			text: __(
				'blocks follow each other down the page, like normal content. They are not placed in columns or sections.',
				'insight-flex-layout-section'
			),
		},
		{
			key: 'flex-row',
			label: __( 'Flex row', 'insight-flex-layout-section' ),
			text: __(
				'blocks sit next to each other in a row, in inner columns or sections. Each can have its own width.',
				'insight-flex-layout-section'
			),
		},
		{
			key: 'flex-column',
			label: __( 'Flex column', 'insight-flex-layout-section' ),
			text: __(
				'blocks stack from top to bottom, in inner columns or sections. Each uses the full width.',
				'insight-flex-layout-section'
			),
		},
		{
			key: 'grid',
			label: __( 'Grid', 'insight-flex-layout-section' ),
			text: __(
				'blocks line up in equal inner columns (even without placing inner sections). Every inner column (or section) is the same width.',
				'insight-flex-layout-section'
			),
		},
	];

	function LayoutTypeHelp() {
		const [ isOpen, setIsOpen ] = useState( false );

		return el(
			'span',
			{ className: 'bb-layout-div-layout-help' },
			el( Button, {
				className: 'bb-layout-div-layout-help__button',
				icon: 'editor-help',
				label: __( 'About layout types', 'insight-flex-layout-section' ),
				showTooltip: true,
				variant: 'tertiary',
				size: 'small',
				'aria-expanded': isOpen,
				onClick: function () {
					setIsOpen( function ( open ) {
						return ! open;
					} );
				},
			} ),
			isOpen
				? el(
						Popover,
						{
							className: 'bb-layout-div-layout-help-popover',
							placement: 'left-start',
							offset: 8,
							focusOnMount: true,
							onClose: function () {
								setIsOpen( false );
							},
						},
						el(
							'div',
							{ className: 'bb-layout-div-layout-help__content' },
							LAYOUT_TYPE_HELP.map( function ( item ) {
								return el(
									'p',
									{
										key: item.key,
										className:
											'bb-layout-div-layout-help__item',
									},
									el( 'strong', null, item.label ),
									item.text
								);
							} )
						)
				  )
				: null
		);
	}

	const ROW_LAYOUT_PRESETS = [
		{
			key: '50-50',
			label: '50 / 50',
			widths: [ '50%', '50%' ],
			bars: [ 50, 50 ],
		},
		{
			key: '50-flex',
			label: '50 / flex',
			needsFixedPx: true,
			fixedPercent: 50,
			widths: [ '350px', '' ],
			bars: [ 50, { flex: true, size: 50 } ],
		},
		{
			key: '70-30',
			label: '70 / 30',
			widths: [ '70%', '30%' ],
			bars: [ 70, 30 ],
		},
		{
			key: '30-70',
			label: '30 / 70',
			widths: [ '30%', '70%' ],
			bars: [ 30, 70 ],
		},
		{
			key: '30-flex',
			label: '30 / flex',
			needsFixedPx: true,
			fixedPercent: 30,
			widths: [ '350px', '' ],
			bars: [ 30, { flex: true, size: 70 } ],
		},
		{
			key: '66-34',
			label: '66 / 34',
			widths: [ '66%', '34%' ],
			bars: [ 66, 34 ],
		},
	];

	const STACKED_SECTION_COUNTS = [ 2, 3, 4, 5, 6 ];

	const DEVICES = [
		{ key: 'desktop', label: __( 'Desktop', 'insight-flex-layout-section' ), icon: 'desktop' },
		{ key: 'tablet', label: __( 'Tablet', 'insight-flex-layout-section' ), icon: 'tablet' },
		{ key: 'mobile', label: __( 'Mobile', 'insight-flex-layout-section' ), icon: 'smartphone' },
	];

	const LAYOUT_CLASS_PREFIXES = [
		'is-layout-',
		'is-content-justification-',
		'is-vertical',
		'is-nowrap',
		'wp-container-',
		'bb-layout-div--wrap',
	];

	function generateUniqueId() {
		return 'bb-' + Math.random().toString( 36 ).slice( 2, 10 );
	}

	function collectLayoutDivBlocks( blockList ) {
		let items = [];

		blockList.forEach( function ( block ) {
			if ( block.name === 'bb/layout-div' ) {
				items.push( {
					clientId: block.clientId,
					uniqueId: block.attributes.uniqueId,
				} );
			}

			if ( block.innerBlocks && block.innerBlocks.length ) {
				items = items.concat(
					collectLayoutDivBlocks( block.innerBlocks )
				);
			}
		} );

		return items;
	}

	/**
	 * Leaf bb/layout-div blocks under the given list (any depth).
	 * A leaf has no nested bb/layout-div among its descendants; intermediate
	 * wrappers that contain nested sections are skipped.
	 *
	 * @param {Array} blockList Block list (e.g. direct children of the opener).
	 * @return {Array} Full block objects (leaves only).
	 */
	function collectLeafLayoutDivBlocks( blockList ) {
		let items = [];

		( blockList || [] ).forEach( function ( block ) {
			if ( block.name === 'bb/layout-div' ) {
				const nestedLeaves = collectLeafLayoutDivBlocks(
					block.innerBlocks || []
				);

				if ( nestedLeaves.length === 0 ) {
					items.push( block );
				} else {
					items = items.concat( nestedLeaves );
				}

				return;
			}

			if ( block.innerBlocks && block.innerBlocks.length ) {
				items = items.concat(
					collectLeafLayoutDivBlocks( block.innerBlocks )
				);
			}
		} );

		return items;
	}

	function getParentLayoutKeyForBlock( clientId, blockEditor ) {
		if ( ! blockEditor || ! blockEditor.getBlockParents ) {
			return '';
		}

		const parents = blockEditor.getBlockParents( clientId, true );

		for ( let i = parents.length - 1; i >= 0; i-- ) {
			const parent = blockEditor.getBlock( parents[ i ] );
			if ( parent && parent.name === 'bb/layout-div' ) {
				return layoutKeyFromObject(
					getResolvedLayoutForDevice( parent.attributes, 'desktop' )
				);
			}
		}

		return '';
	}

	function refreshAutoSpacingForBlock( clientId, blockEditor, dispatch ) {
		const block = blockEditor.getBlock( clientId );

		if ( ! block || block.name !== 'bb/layout-div' ) {
			return;
		}

		if ( block.attributes.bbAutoSpacingRole === 'custom' ) {
			if ( ! shouldAutoManageSpacing( block.attributes ) ) {
				return;
			}
		}

		const childBlocks = blockEditor.getBlocks( clientId );
		const hasLayoutDivChild = childBlocks.some( function ( innerBlock ) {
			return innerBlock.name === 'bb/layout-div';
		} );
		const parentLayoutKey = getParentLayoutKeyForBlock(
			clientId,
			blockEditor
		);
		const target = computeTargetAutoSpacing(
			hasLayoutDivChild,
			parentLayoutKey,
			block.attributes,
			!! parentLayoutKey
		);
		const nextSpacing = applyTargetSpacingToBox(
			block.attributes.style?.spacing || {},
			target
		);

		dispatch.updateBlockAttributes( clientId, {
			bbAutoSpacingRole: hasLayoutDivChild ? 'container' : 'leaf',
			style: Object.assign( {}, block.attributes.style || {}, {
				spacing: nextSpacing,
			} ),
		} );
	}

	function marginSpacingUsesWpPreset( margin ) {
		if ( ! margin || typeof margin !== 'object' ) {
			return false;
		}

		return [ 'top', 'bottom' ].some( function ( side ) {
			const value = margin[ side ];

			if ( typeof value !== 'string' || ! value ) {
				return false;
			}

			return (
				value.indexOf( 'var:preset|spacing|' ) === 0 ||
				value.indexOf( 'var(--wp--preset--spacing--' ) !== -1
			);
		} );
	}

	function buildDuplicateBlockUpdates( duplicateClientId, blockEditor ) {
		const block = blockEditor.getBlock( duplicateClientId );

		if ( ! block || block.name !== 'bb/layout-div' ) {
			return null;
		}

		const updates = {
			uniqueId: generateUniqueId(),
		};

		const hasExplicitPadding = hasExplicitPaddingValues( block.attributes );
		const hasExplicitMargin = hasExplicitMarginValues( block.attributes );
		const isCustomRole = block.attributes.bbAutoSpacingRole === 'custom';
		const usesAutoSpacing = shouldAutoManageSpacing( block.attributes );

		// Keep Styles panel spacing copied from the source block.
		if (
			isCustomRole ||
			( ! usesAutoSpacing && ( hasExplicitPadding || hasExplicitMargin ) )
		) {
			if ( isCustomRole || hasExplicitMargin ) {
				updates.bbAutoSpacingRole = 'custom';
			}
			return updates;
		}

		const childBlocks = blockEditor.getBlocks( duplicateClientId );
		const hasLayoutDivChild = childBlocks.some( function ( innerBlock ) {
			return innerBlock.name === 'bb/layout-div';
		} );
		const parentLayoutKey = getParentLayoutKeyForBlock(
			duplicateClientId,
			blockEditor
		);
		const target = computeTargetAutoSpacing(
			hasLayoutDivChild,
			parentLayoutKey,
			block.attributes,
			!! parentLayoutKey
		);

		updates.bbAutoSpacingRole = hasLayoutDivChild ? 'container' : 'leaf';
		updates.style = Object.assign( {}, block.attributes.style || {}, {
			spacing: applyTargetSpacingToBox(
				block.attributes.style?.spacing || {},
				target
			),
		} );

		return updates;
	}

	function fixDuplicateUniqueIds( blockEditor ) {
		if ( ! blockEditor || ! blockEditor.getBlocks ) {
			return;
		}

		const duplicateClientIds = findDuplicateUniqueIdClientIds(
			blockEditor.getBlocks()
		);
		const dispatch = wp.data.dispatch( 'core/block-editor' );

		if ( ! dispatch || ! duplicateClientIds.length ) {
			return;
		}

		duplicateClientIds.forEach( function ( duplicateClientId ) {
			const updates = buildDuplicateBlockUpdates(
				duplicateClientId,
				blockEditor
			);

			if ( updates ) {
				dispatch.updateBlockAttributes( duplicateClientId, updates );
			}
		} );
	}

	function patchDuplicateBlocksAction() {
		if ( ! wp.data ) {
			return;
		}

		const dispatch = wp.data.dispatch( 'core/block-editor' );
		const select = wp.data.select( 'core/block-editor' );

		if (
			! dispatch ||
			! select ||
			typeof dispatch.duplicateBlocks !== 'function' ||
			dispatch.duplicateBlocks.__bbLayoutDivPatched
		) {
			return;
		}

		const originalDuplicateBlocks = dispatch.duplicateBlocks;

		dispatch.duplicateBlocks = function ( clientIds, updateSelection ) {
			const result = originalDuplicateBlocks.call(
				dispatch,
				clientIds,
				updateSelection
			);

			setTimeout( function () {
				fixDuplicateUniqueIds(
					wp.data.select( 'core/block-editor' )
				);
			}, 0 );

			return result;
		};

		dispatch.duplicateBlocks.__bbLayoutDivPatched = true;
	}

	function findDuplicateUniqueIdClientIds( blockList ) {
		const seen = new Map();
		const duplicates = [];

		collectLayoutDivBlocks( blockList ).forEach( function ( item ) {
			if ( ! item.uniqueId ) {
				return;
			}

			if ( seen.has( item.uniqueId ) ) {
				duplicates.push( item.clientId );
				return;
			}

			seen.set( item.uniqueId, item.clientId );
		} );

		return duplicates;
	}

	function isLayoutClass( className ) {
		return LAYOUT_CLASS_PREFIXES.some( function ( prefix ) {
			return className.indexOf( prefix ) === 0 || className === prefix;
		} );
	}

	function splitLayoutClasses( className ) {
		const outer = [];
		const layout = [];
		( className || '' ).split( /\s+/ ).filter( Boolean ).forEach( function ( cls ) {
			if ( isLayoutClass( cls ) ) {
				layout.push( cls );
			} else {
				outer.push( cls );
			}
		} );
		return { outer: outer.join( ' ' ), layout: layout.join( ' ' ) };
	}

	function sanitizeCssSize( value, fallback ) {
		const v = ( value || '' ).trim();
		if ( ! v ) {
			return fallback ? sanitizeCssSize( fallback, '' ) : '';
		}
		if ( /^\d+(\.\d+)?$/.test( v ) ) {
			return v + 'px';
		}
		if ( /^(\d+(\.\d+)?(px|em|rem|%)|0)$/.test( v ) ) {
			return v;
		}
		return fallback ? sanitizeCssSize( fallback, '' ) : '';
	}

	function getDefaultCustomWidth() {
		return sanitizeCssSize( PLUGIN_DEFAULTS.defaultCustomWidth, '1200px' );
	}

	function spacingShorthandToBox( value ) {
		const resolved = sanitizeCssSize( value );

		if ( ! resolved ) {
			return undefined;
		}

		return {
			top: resolved,
			right: resolved,
			bottom: resolved,
			left: resolved,
		};
	}

	function spacingShorthandToVerticalMargin( value ) {
		const resolved = sanitizeCssSize( value );

		if ( ! resolved ) {
			return undefined;
		}

		return {
			top: resolved,
			bottom: resolved,
		};
	}

	function spacingSideBoxIsEmpty( box ) {
		if ( ! box || typeof box !== 'object' ) {
			return true;
		}

		return ! Object.keys( box ).some( function ( side ) {
			const value = box[ side ];
			return value !== null && value !== undefined && value !== '';
		} );
	}

	function paddingEquals( a, b ) {
		if ( spacingSideBoxIsEmpty( a ) && spacingSideBoxIsEmpty( b ) ) {
			return true;
		}

		return [ 'top', 'right', 'bottom', 'left' ].every( function ( side ) {
			return (
				normalizePaddingSideValue( a?.[ side ] ) ===
				normalizePaddingSideValue( b?.[ side ] )
			);
		} );
	}

	function normalizePaddingSideValue( value ) {
		const resolved = resolveSpacingCSSValue( value || '' );

		if (
			! resolved ||
			resolved === '0' ||
			resolved === '0px' ||
			resolved === '0em' ||
			resolved === '0rem' ||
			resolved === '0%'
		) {
			return '0';
		}

		return resolved;
	}

	function paddingSideIsSet( value ) {
		return value !== null && value !== undefined && value !== '';
	}

	function marginEquals( a, b ) {
		if ( spacingSideBoxIsEmpty( a ) && spacingSideBoxIsEmpty( b ) ) {
			return true;
		}

		return (
			resolveSpacingCSSValue( a?.top || '' ) ===
				resolveSpacingCSSValue( b?.top || '' ) &&
			resolveSpacingCSSValue( a?.bottom || '' ) ===
				resolveSpacingCSSValue( b?.bottom || '' )
		);
	}

	function marginValuesAreEmpty( margin ) {
		if ( margin === null || margin === undefined ) {
			return true;
		}

		if ( typeof margin === 'string' ) {
			return margin.trim() === '';
		}

		if ( typeof margin !== 'object' ) {
			return true;
		}

		return (
			( ! margin.top || margin.top === '0' ) &&
			( ! margin.bottom || margin.bottom === '0' )
		);
	}

	function shouldAutoManageSpacing( attributes ) {
		return attributes.bbAutoSpacingRole !== 'custom';
	}

	function blockHasBackground( attributes ) {
		if ( ! attributes ) {
			return false;
		}

		if ( attributes.backgroundColor || attributes.gradient ) {
			return true;
		}

		const style = attributes.style || {};

		if ( style.color?.background ) {
			return true;
		}

		if ( style.background?.backgroundImage ) {
			return true;
		}

		return false;
	}

	function allDirectLayoutDivChildrenHaveBackground( childBlocks ) {
		const layoutChildren = ( childBlocks || [] ).filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		if ( ! layoutChildren.length ) {
			return false;
		}

		return layoutChildren.every( function ( block ) {
			return blockHasBackground( block.attributes || {} );
		} );
	}

	function layoutIsFlexRowOrGridAtAnyBreakpoint( attributes ) {
		return [ 'desktop', 'tablet', 'mobile' ].some( function ( device ) {
			const layoutKey = layoutKeyFromObject(
				getResolvedLayoutForDevice( attributes, device )
			);

			return layoutKey === 'flex-row' || layoutKey === 'grid';
		} );
	}

	function containerQualifiesForResponsiveHorizontalInset(
		attributes,
		childBlocks
	) {
		if ( ! attributes || attributes.removeHorizontalPadding ) {
			return false;
		}

		if ( attributes.align !== 'full' ) {
			return false;
		}

		if ( ! layoutIsFlexRowOrGridAtAnyBreakpoint( attributes ) ) {
			return false;
		}

		return ! allDirectLayoutDivChildrenHaveBackground( childBlocks );
	}

	function buildZeroPaddingBox() {
		return {
			top: '0',
			right: '0',
			bottom: '0',
			left: '0',
		};
	}

	function getLayoutDivOuterSelector( clientId, uniqueId ) {
		if ( uniqueId ) {
			return (
				'.bb-layout-div[data-bb-id="' + escapeCssAttr( uniqueId ) + '"]'
			);
		}

		return (
			'.wp-block-bb-layout-div.bb-layout-div[data-bb-editor-id="' +
			escapeCssAttr( clientId ) +
			'"]'
		);
	}

	function compensateRootPaddingEnabled( attributes ) {
		return ! attributes || attributes.compensateRootPadding !== false;
	}

	function shouldApplyRootPaddingCompensation(
		attributes,
		isNestedInLayoutDiv
	) {
		if ( isNestedInLayoutDiv ) {
			return false;
		}

		if ( ! compensateRootPaddingEnabled( attributes ) ) {
			return false;
		}

		if ( ! attributes || attributes.align !== 'full' ) {
			return false;
		}

		const mode = attributes.contentWidthMode || 'theme';

		return mode !== 'full';
	}

	/**
	 * Auto Default L/R: wide/none + bg always; full + bg only when compensate
	 * is off (or nested — compensation never applies to nested). Compensate on
	 * + full → L/R 0 so root-pad alone is the horizontal inset.
	 */
	function shouldApplyHorizontalDefaultPadding(
		attributes,
		isNestedInLayoutDiv
	) {
		if ( ! blockHasBackground( attributes ) ) {
			return false;
		}

		if ( ! attributes || attributes.align !== 'full' ) {
			return true;
		}

		if ( isNestedInLayoutDiv ) {
			return true;
		}

		return ! compensateRootPaddingEnabled( attributes );
	}

	function getCompensationHorizontalBase( attributes ) {
		if ( attributes && attributes.removeHorizontalPadding ) {
			return '';
		}

		// Auto-managed: compensation is always root-pad only (no Default stack).
		if ( shouldAutoManageSpacing( attributes ) ) {
			return '';
		}

		const padding = attributes && attributes.style && attributes.style.spacing
			? attributes.style.spacing.padding
			: null;

		function nonZeroSize( value ) {
			const resolved = resolveSizeForCss( value );
			if ( ! resolved ) {
				return '';
			}
			const lower = String( resolved ).toLowerCase();
			if (
				lower === '0' ||
				lower === '0px' ||
				lower === '0em' ||
				lower === '0rem' ||
				lower === '0%'
			) {
				return '';
			}
			return resolved;
		}

		if ( typeof padding === 'string' ) {
			const fromShorthand = nonZeroSize( padding );
			if ( fromShorthand ) {
				return fromShorthand;
			}
		}

		if ( padding && typeof padding === 'object' ) {
			const fromSide =
				nonZeroSize( padding.left ) || nonZeroSize( padding.right );
			if ( fromSide ) {
				return fromSide;
			}
		}

		return '';
	}

	function buildEditorRootPaddingCompensationCss(
		clientId,
		uniqueId,
		attributes,
		isNestedInLayoutDiv
	) {
		if (
			! shouldApplyRootPaddingCompensation(
				attributes,
				isNestedInLayoutDiv
			)
		) {
			return '';
		}

		const idSelector = uniqueId
			? '[data-bb-id="' + escapeCssAttr( uniqueId ) + '"]'
			: '[data-bb-editor-id="' + escapeCssAttr( clientId ) + '"]';
		const selector =
			'.wp-block-bb-layout-div.bb-layout-div.alignfull.bb-layout-div--compensate-root-pad' +
			idSelector;
		const base = getCompensationHorizontalBase( attributes );
		let left = 'var(--bb-layout-div-root-pad, 0px)';
		let right = left;

		var box = '';
		if ( PLUGIN_DEFAULTS.respectEntryContentWrap ) {
			left = 'var(--bb-layout-div-entry-wrap-pad-left, 0px)';
			right = 'var(--bb-layout-div-entry-wrap-pad-right, 0px)';
			box = 'box-sizing:border-box!important;';
		}

		if ( base ) {
			left = 'calc(' + left + ' + ' + base + ')';
			right = 'calc(' + right + ' + ' + base + ')';
		}

		return (
			selector +
			'{' +
			box +
			'padding-left:' +
			left +
			'!important;padding-right:' +
			right +
			'!important}'
		);
	}

	function formatRootPaddingHint() {
		const desktop = PLUGIN_DEFAULTS.rootPaddingDesktop || '0';
		const tablet = PLUGIN_DEFAULTS.rootPaddingTablet || '0';
		const mobile = PLUGIN_DEFAULTS.rootPaddingMobile || '0';

		return desktop + ' / ' + tablet + ' / ' + mobile;
	}

	function buildEditorTopLevelAlignBreakoutCss(
		clientId,
		uniqueId,
		attributes,
		isNestedInLayoutDiv
	) {
		if ( isNestedInLayoutDiv ) {
			return '';
		}

		const align = attributes && attributes.align ? attributes.align : '';

		if ( align !== 'wide' && align !== 'full' ) {
			return '';
		}

		const selector = getLayoutDivOuterSelector( clientId, uniqueId );
		const roots = [
			'body .is-layout-constrained > ',
			'.editor-styles-wrapper .is-layout-constrained > ',
			'.editor-styles-wrapper .is-root-container > ',
			'.block-editor-block-list__layout.is-root-container > ',
			'.editor-styles-wrapper ',
			'',
		];

		if ( align === 'wide' ) {
			const wideRule =
				'box-sizing:border-box!important;width:100%!important;max-width:var(--wp--style--global--wide-size, 1400px)!important;margin-left:auto!important;margin-right:auto!important';

			return roots
				.map( function ( root ) {
					return root + selector + '{' + wideRule + '}';
				} )
				.join( '' );
		}

		// Wrapper setting on: bleed by the measured wrapper inset, not 100vw
		// and not --wp--style--root--padding-left. 100vw in the editor is the
		// browser window, so it shifts a narrow canvas to the left.
		if (
			PLUGIN_DEFAULTS.respectEntryContentWrap &&
			shouldApplyRootPaddingCompensation(
				attributes,
				isNestedInLayoutDiv
			)
		) {
			const wrapRule =
				'box-sizing:border-box!important;width:auto!important;max-width:none!important;margin-left:calc(-1 * var(--bb-layout-div-entry-wrap-pad-left, 0px))!important;margin-right:calc(-1 * var(--bb-layout-div-entry-wrap-pad-right, 0px))!important';
			const wrapSelector =
				selector +
				'.alignfull.bb-layout-div--compensate-root-pad.bb-layout-div--respect-entry-wrap';
			const wrapRoots = [
				'body .is-layout-constrained > ',
				'.editor-styles-wrapper .is-layout-constrained > ',
				'.editor-styles-wrapper .is-root-container > ',
				'.block-editor-block-list__layout.is-root-container > ',
				'.editor-styles-wrapper .has-global-padding ',
				'.editor-styles-wrapper.has-global-padding ',
				'.has-global-padding ',
				'body .has-global-padding ',
				'.editor-styles-wrapper ',
				'',
			];

			return wrapRoots
				.map( function ( root ) {
					return root + wrapSelector + '{' + wrapRule + '}';
				} )
				.join( '' );
		}

		// Align full: classic vw breakout, then FSE root-pad when
		// .has-global-padding is present (matches style.css / editor.css).
		const classicRule =
			'box-sizing:border-box!important;width:var(--global-vw, 100vw)!important;max-width:100vw!important;margin-left:calc(50% - var(--global-vw, 100vw) / 2)!important;margin-right:calc(50% - var(--global-vw, 100vw) / 2)!important';
		const fseRule =
			'box-sizing:border-box!important;width:auto!important;max-width:none!important;margin-left:calc(-1 * var(--wp--style--root--padding-left, 0px))!important;margin-right:calc(-1 * var(--wp--style--root--padding-right, 0px))!important';
		const fseRoots = [
			'.has-global-padding ',
			'.editor-styles-wrapper .has-global-padding ',
			'.editor-styles-wrapper.has-global-padding ',
			'.block-editor-block-list__layout .has-global-padding ',
			'.block-editor-block-list__layout.has-global-padding ',
			'body .has-global-padding ',
		];

		return (
			roots
				.map( function ( root ) {
					return root + selector + '{' + classicRule + '}';
				} )
				.join( '' ) +
			fseRoots
				.map( function ( root ) {
					return root + selector + '{' + fseRule + '}';
				} )
				.join( '' )
		);
	}

	function buildEditorAutoPaddingCss(
		clientId,
		uniqueId,
		attributes,
		childBlocks,
		parentLayoutKey
	) {
		if (
			! shouldAutoManageSpacing( attributes ) ||
			hasExplicitPaddingValues( attributes )
		) {
			return '';
		}

		const defaultPaddingRaw = PLUGIN_DEFAULTS.defaultPadding || '20px';
		const defaultPadding = resolveSizeForCss( defaultPaddingRaw ) || '0';
		const selector = getLayoutDivOuterSelector( clientId, uniqueId );
		const hasBackground = blockHasBackground( attributes );
		const isNested = !! parentLayoutKey;
		const compensate = shouldApplyRootPaddingCompensation(
			attributes,
			isNested
		);
		// Full + compensate on → L/R 0 (compensation owns inset).
		// Full + compensate off + bg → Default L/R. Wide/none + bg → Default L/R.
		const applyHorizontalDefault = shouldApplyHorizontalDefaultPadding(
			attributes,
			isNested
		);

		// Top-level: vertical default always. With background and L/R Default
		// (and no compensation), apply all sides. When compensation is on it
		// owns L/R via scoped CSS (root-pad only for auto-managed).
		if ( ! isNested ) {
			if ( applyHorizontalDefault && ! compensate ) {
				return (
					selector +
					'{padding-top:' +
					defaultPadding +
					'!important;padding-bottom:' +
					defaultPadding +
					'!important;padding-left:' +
					defaultPadding +
					'!important;padding-right:' +
					defaultPadding +
					'!important}'
				);
			}

			return (
				selector +
				'{padding-top:' +
				defaultPadding +
				'!important;padding-bottom:' +
				defaultPadding +
				'!important}'
			);
		}

		// Inner sections: padding only with a background (matches frontend).
		if ( ! hasBackground ) {
			return selector + '{padding:0!important}';
		}

		return selector + '{padding:' + defaultPadding + '!important}';
	}

	function buildEditorRemoveHorizontalPaddingCss(
		clientId,
		uniqueId,
		attributes,
		isNestedInLayoutDiv
	) {
		if ( ! attributes || ! attributes.removeHorizontalPadding ) {
			return '';
		}

		// Compensation L/R is owned by buildEditorRootPaddingCompensationCss().
		if (
			shouldApplyRootPaddingCompensation(
				attributes,
				!! isNestedInLayoutDiv
			)
		) {
			return '';
		}

		const selector = getLayoutDivOuterSelector( clientId, uniqueId );

		return selector + '{padding-left:0!important;padding-right:0!important}';
	}

	function buildDefaultPaddingBox( attributes, paddingContext ) {
		const defaultPadding = PLUGIN_DEFAULTS.defaultPadding;
		const context = paddingContext || {};
		const hasBackground = blockHasBackground( attributes );
		const isNested = !! context.isNestedInLayoutDiv;
		const vertical =
			sanitizeCssSize( defaultPadding ) ||
			sanitizeCssSize( '20px' ) ||
			'0';
		// Full + compensate on → L/R 0; full + compensate off + bg (or
		// wide/none + bg) → Default L/R. Nested never uses compensation.
		const applyHorizontalDefault = shouldApplyHorizontalDefaultPadding(
			attributes,
			isNested
		);

		// Top-level: vertical default always.
		if ( ! isNested ) {
			const horizontal = applyHorizontalDefault ? vertical : '0';

			return {
				top: vertical,
				right: horizontal,
				bottom: vertical,
				left: horizontal,
			};
		}

		// Inner sections: default padding only when they have a background
		// (same on/off behaviour as horizontal padding with/without background).
		if ( ! hasBackground ) {
			return buildZeroPaddingBox();
		}

		return (
			spacingShorthandToBox( defaultPadding ) || buildZeroPaddingBox()
		);
	}

	function paddingLooksLikeLegacyHorizontalRemove( attributes ) {
		const padding = attributes.style?.spacing?.padding;
		const defaultPadding = sanitizeCssSize(
			PLUGIN_DEFAULTS.defaultPadding || '20px'
		);

		if ( ! padding || ! defaultPadding ) {
			return false;
		}

		return (
			normalizePaddingSideValue( padding.top ) === defaultPadding &&
			normalizePaddingSideValue( padding.bottom ) === defaultPadding &&
			normalizePaddingSideValue( padding.left ) === '0' &&
			normalizePaddingSideValue( padding.right ) === '0'
		);
	}

	function buildRemoveHorizontalPaddingUpdates(
		attributes,
		childBlocks,
		parentLayoutKey,
		enabled
	) {
		const updates = {
			removeHorizontalPadding: !! enabled,
		};

		// 2.4.3 and earlier wrote a vertical-only padding box and forced custom
		// spacing. Restore auto padding when turning the toggle off on that pattern.
		if (
			! enabled &&
			attributes.bbAutoSpacingRole === 'custom' &&
			! hasExplicitMarginValues( attributes ) &&
			paddingLooksLikeLegacyHorizontalRemove( attributes )
		) {
			const hasLayoutDivChild = childBlocks.some( function ( block ) {
				return block.name === 'bb/layout-div';
			} );
			const targetRole = hasLayoutDivChild ? 'container' : 'leaf';
			const paddingBox = buildDefaultPaddingBox( attributes, {
				isContainer: hasLayoutDivChild,
				isNestedInLayoutDiv: !! parentLayoutKey,
				parentLayoutKey: parentLayoutKey || '',
			} );

			updates.bbAutoSpacingRole = targetRole;
			updates.style = Object.assign( {}, attributes.style || {}, {
				spacing: Object.assign( {}, attributes.style?.spacing || {}, {
					padding: paddingBox,
				} ),
			} );
		}

		return updates;
	}

	function spacingSideBoxIsAutoEmpty( box ) {
		if ( spacingSideBoxIsEmpty( box ) ) {
			return true;
		}

		return ! Object.keys( box ).some( function ( side ) {
			const resolved = resolveSpacingCSSValue( box[ side ] );
			return (
				resolved &&
				resolved !== '0' &&
				resolved !== '0px' &&
				resolved !== '0em' &&
				resolved !== '0rem' &&
				resolved !== '0%'
			);
		} );
	}

	function hasExplicitPaddingValues( attributes ) {
		if ( shouldAutoManageSpacing( attributes ) ) {
			return false;
		}

		return ! spacingSideBoxIsEmpty( attributes.style?.spacing?.padding );
	}

	function getPaddingTargetKey( padding ) {
		return JSON.stringify( padding || {} );
	}

	function hasExplicitMarginValues( attributes ) {
		return ! marginValuesAreEmpty( attributes.style?.spacing?.margin );
	}

	function paddingBoxToStyle( padding ) {
		if ( ! padding || typeof padding !== 'object' ) {
			return {};
		}

		const style = {};

		if ( paddingSideIsSet( padding.top ) ) {
			style.paddingTop = resolveSpacingCSSValue( padding.top );
		}
		if ( paddingSideIsSet( padding.right ) ) {
			style.paddingRight = resolveSpacingCSSValue( padding.right );
		}
		if ( paddingSideIsSet( padding.bottom ) ) {
			style.paddingBottom = resolveSpacingCSSValue( padding.bottom );
		}
		if ( paddingSideIsSet( padding.left ) ) {
			style.paddingLeft = resolveSpacingCSSValue( padding.left );
		}

		return style;
	}

	function getResolvedWrapperPaddingStyle(
		attributes,
		childBlocks,
		parentLayoutKey
	) {
		if ( ! shouldAutoManageSpacing( attributes ) ) {
			return {};
		}

		const hasLayoutDivChild = childBlocks.some( function ( block ) {
			return block.name === 'bb/layout-div';
		} );
		const target = computeTargetAutoSpacing(
			hasLayoutDivChild,
			parentLayoutKey,
			attributes,
			!! parentLayoutKey
		);

		const style = paddingBoxToStyle( target.padding );

		// Do not paint attribute L/R over root-pad compensation CSS.
		// Without a background, omit L/R entirely. With background + compensation,
		// omit L/R so scoped !important CSS owns horizontal inset (root-pad only
		// for auto-managed; custom L/R may still stack via calc).
		if ( ! parentLayoutKey ) {
			const compensate = shouldApplyRootPaddingCompensation(
				attributes,
				false
			);

			if ( ! blockHasBackground( attributes ) || compensate ) {
				delete style.paddingLeft;
				delete style.paddingRight;
			}
		}

		return style;
	}

	function omitCompensatedHorizontalPadding( style, attributes, isNested ) {
		if (
			! style ||
			isNested ||
			! shouldApplyRootPaddingCompensation( attributes, isNested )
		) {
			return style;
		}

		const next = Object.assign( {}, style );
		delete next.paddingLeft;
		delete next.paddingRight;
		return next;
	}

	function getCustomWrapperMarginStyle( attributes ) {
		const margin = attributes.style?.spacing?.margin;

		if ( ! margin ) {
			return {};
		}

		const style = {};

		if ( typeof margin === 'string' ) {
			const resolved = resolveSpacingCSSValue( margin );

			if ( resolved ) {
				style.marginTop = resolved;
				style.marginBottom = resolved;
				style.marginBlockStart = resolved;
				style.marginBlockEnd = resolved;
			}

			return style;
		}

		if ( margin.top ) {
			style.marginTop = resolveSpacingCSSValue( margin.top );
			style.marginBlockStart = style.marginTop;
		}

		if ( margin.bottom ) {
			style.marginBottom = resolveSpacingCSSValue( margin.bottom );
			style.marginBlockEnd = style.marginBottom;
		}

		return style;
	}

	function getResolvedWrapperMarginStyle(
		attributes,
		childBlocks,
		parentLayoutKey
	) {
		if ( ! shouldAutoManageSpacing( attributes ) ) {
			return {};
		}

		const hasLayoutDivChild = childBlocks.some( function ( block ) {
			return block.name === 'bb/layout-div';
		} );
		const target = computeTargetAutoSpacing(
			hasLayoutDivChild,
			parentLayoutKey,
			attributes
		);
		const margin = target.margin || {};
		const style = {};

		if ( margin.top !== undefined && margin.top !== null && margin.top !== '' ) {
			style.marginTop = margin.top;
			style.marginBlockStart = margin.top;
		}
		if (
			margin.bottom !== undefined &&
			margin.bottom !== null &&
			margin.bottom !== ''
		) {
			style.marginBottom = margin.bottom;
			style.marginBlockEnd = margin.bottom;
		}

		return style;
	}

	function parentUsesGapForSpacing( parentLayoutKey ) {
		return !! parentLayoutKey;
	}

	function computeTargetAutoSpacing(
		hasLayoutDivChild,
		parentLayoutKey,
		attributes,
		isNestedInLayoutDiv
	) {
		if ( isNestedInLayoutDiv === undefined ) {
			isNestedInLayoutDiv = !! parentLayoutKey;
		}

		const padding = buildDefaultPaddingBox( attributes || {}, {
			isContainer: !! hasLayoutDivChild,
			isNestedInLayoutDiv: !! isNestedInLayoutDiv,
			parentLayoutKey: parentLayoutKey || '',
		} );

		if ( hasLayoutDivChild || parentUsesGapForSpacing( parentLayoutKey ) ) {
			return {
				padding: padding,
				margin: {
					top: '0',
					bottom: '0',
				},
			};
		}

		const margin = spacingShorthandToVerticalMargin(
			PLUGIN_DEFAULTS.defaultMargin
		);

		return {
			padding: padding,
			margin: margin,
		};
	}

	function applyTargetSpacingToBox( spacing, target ) {
		const nextSpacing = Object.assign( {}, spacing || {} );

		if ( target.padding ) {
			nextSpacing.padding = target.padding;
		} else {
			delete nextSpacing.padding;
		}

		if ( target.margin ) {
			nextSpacing.margin = target.margin;
		} else {
			delete nextSpacing.margin;
		}

		return nextSpacing;
	}

	function getInnerWidthStyle( attrs ) {
		if ( attrs.contentWidthMode === 'full' ) {
			return { width: '100%', maxWidth: 'none', boxSizing: 'border-box' };
		}

		// Custom max-widths (including tablet/mobile) come from buildEditorCustomWidthCss().
		// Theme/wide max-width comes from style.css class rules.
		return {
			width: '100%',
			marginLeft: 'auto',
			marginRight: 'auto',
			boxSizing: 'border-box',
		};
	}

	function getEditorCustomWidthSelector( clientId, uniqueId ) {
		const idAttr = uniqueId
			? '[data-bb-id="' + escapeCssAttr( uniqueId ) + '"]'
			: '[data-bb-editor-id="' + escapeCssAttr( clientId ) + '"]';

		return (
			'.wp-block-bb-layout-div.bb-layout-div' +
			idAttr +
			' > .bb-layout-div__inner.bb-layout-div__inner--custom'
		);
	}

	function buildEditorCustomWidthCss( clientId, uniqueId, attributes ) {
		if ( attributes.contentWidthMode !== 'custom' ) {
			return '';
		}

		const desktop =
			sanitizeCssSize( attributes.customContentWidthDesktop ) ||
			getDefaultCustomWidth();
		const tablet = sanitizeCssSize( attributes.customContentWidthTablet );
		const mobile = sanitizeCssSize( attributes.customContentWidthMobile );
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const selector = getEditorCustomWidthSelector( clientId, uniqueId );
		let css =
			selector +
			'{max-width:' +
			desktop +
			'!important;width:100%!important;margin-left:auto!important;margin-right:auto!important;box-sizing:border-box!important}';

		if ( tablet ) {
			css +=
				'@media (max-width:' +
				tabletBp +
				'){' +
				selector +
				'{max-width:' +
				tablet +
				'!important}}';
		}

		if ( mobile ) {
			css +=
				'@media (max-width:' +
				mobileBp +
				'){' +
				selector +
				'{max-width:' +
				mobile +
				'!important}}';
		}

		return css;
	}

	function resolveSpacingCSSValue( value ) {
		if ( value === null || value === undefined || value === '' ) {
			return value;
		}

		if ( typeof value !== 'string' ) {
			return value;
		}

		if ( value.indexOf( 'var:preset|spacing|' ) === 0 ) {
			return (
				'var(--wp--preset--spacing--' +
				value.split( '|' ).pop() +
				')'
			);
		}

		if ( value.indexOf( 'var:preset|' ) !== -1 && value.indexOf( ' ' ) !== -1 ) {
			return value
				.split( /\s+/ )
				.map( resolveSpacingCSSValue )
				.join( ' ' );
		}

		return value;
	}

	function isPresetGapValue( value ) {
		return (
			typeof value === 'string' &&
			value.indexOf( 'var:preset|spacing|' ) === 0
		);
	}

	function storeSizeInput( value ) {
		if ( value === null || value === undefined ) {
			return '';
		}

		return String( value );
	}

	function normalizeSizeInputOnBlur( value ) {
		const trimmed = storeSizeInput( value ).trim();

		if ( ! trimmed ) {
			return '';
		}

		if ( isPresetGapValue( trimmed ) ) {
			return trimmed;
		}

		if ( /^0(\.0+)?(px|em|rem|%)?$/.test( trimmed ) ) {
			return '0px';
		}

		if ( /^\d+(\.\d+)?$/.test( trimmed ) ) {
			return trimmed + 'px';
		}

		if ( /^(\d+(\.\d+)?(px|em|rem|%)|0)$/.test( trimmed ) ) {
			return trimmed;
		}

		return '';
	}

	/**
	 * Fixed + flex Quick layout: a % column still scales with the row.
	 * Accept px / rem / em, or a bare number (becomes px).
	 */
	function cssSizeToPxNumber( value ) {
		const trimmed = String( value || '' ).trim();
		const match = trimmed.match( /^(\d+(?:\.\d+)?)(px|em|rem)?$/i );

		if ( ! match ) {
			return 0;
		}

		const number = parseFloat( match[ 1 ] );
		const unit = ( match[ 2 ] || 'px' ).toLowerCase();

		if ( unit === 'rem' || unit === 'em' ) {
			return Math.round( number * 16 );
		}

		return Math.round( number );
	}

	function getParentContentWidthPx( attributes, clientId ) {
		const mode = attributes?.contentWidthMode || 'theme';
		let cssSize = '';

		if ( mode === 'custom' ) {
			cssSize =
				sanitizeCssSize( attributes.customContentWidthDesktop ) ||
				getDefaultCustomWidth();
		} else if ( mode === 'wide' ) {
			cssSize = THEME_WIDTHS.themeWideWidth || '';
		} else if ( mode === 'theme' ) {
			cssSize = THEME_WIDTHS.themeContentWidth || '';
		}

		const fromSetting = cssSizeToPxNumber( cssSize );

		if ( fromSetting ) {
			return fromSetting;
		}

		const inner = document.querySelector(
			'.wp-block-bb-layout-div.bb-layout-div[data-bb-editor-id="' +
				clientId +
				'"] > .bb-layout-div__inner'
		);

		if ( inner && inner.clientWidth ) {
			return Math.round( inner.clientWidth );
		}

		return cssSizeToPxNumber( getDefaultCustomWidth() ) || 1200;
	}

	function getSuggestedFixedColumnWidth( attributes, clientId, percent ) {
		const parentPx = getParentContentWidthPx( attributes, clientId );
		const share = Math.max( 1, Math.min( 99, parseFloat( percent ) || 50 ) );
		const px = Math.max( 80, Math.round( parentPx * ( share / 100 ) ) );

		return px + 'px';
	}

	function normalizeFixedColumnWidth( value, fallback ) {
		const fallbackPx = fallback || '350px';
		const trimmed = storeSizeInput( value ).trim() || fallbackPx;

		if ( /^\d+(\.\d+)?%$/.test( trimmed ) ) {
			return fallbackPx;
		}

		if ( /^\d+(\.\d+)?$/.test( trimmed ) ) {
			return trimmed + 'px';
		}

		const normalized = normalizeSizeInputOnBlur( trimmed );

		if ( ! normalized || /%$/.test( normalized ) ) {
			return fallbackPx;
		}

		return normalized;
	}

	function cleanEmptyObject( object ) {
		if ( ! object || typeof object !== 'object' || Array.isArray( object ) ) {
			return object;
		}

		const cleaned = {};

		Object.keys( object ).forEach( function ( key ) {
			const value = cleanEmptyObject( object[ key ] );

			if (
				value === undefined ||
				value === null ||
				value === '' ||
				( typeof value === 'object' &&
					! Array.isArray( value ) &&
					! Object.keys( value ).length )
			) {
				return;
			}

			cleaned[ key ] = value;
		} );

		return Object.keys( cleaned ).length ? cleaned : undefined;
	}

	function getBorderControlValue( style ) {
		const border = style?.border;

		if ( ! border || typeof border !== 'object' ) {
			return undefined;
		}

		if ( border.top || border.right || border.bottom || border.left ) {
			return {
				top: border.top,
				right: border.right,
				bottom: border.bottom,
				left: border.left,
			};
		}

		const flat = {};

		if ( border.color ) {
			flat.color = border.color;
		}

		if ( border.style ) {
			flat.style = border.style;
		}

		if ( border.width ) {
			flat.width = border.width;
		}

		return Object.keys( flat ).length ? flat : undefined;
	}

	/**
	 * Merge background / border / radius into a block style object.
	 *
	 * @param {Object|undefined} existingStyle Existing style attribute.
	 * @param {Object}           visuals       { background?, border?, radius? }
	 * @param {Object}           [options]
	 * @param {boolean}          [options.applyBackground=true] When false, leave
	 *                           color / gradient / background untouched (bulk
	 *                           apply when the user did not edit background).
	 * @return {Object|undefined} Cleaned style object.
	 */
	function mergeVisualStyle( existingStyle, visuals, options ) {
		const style = Object.assign( {}, existingStyle || {} );
		const applyBackground =
			! options || options.applyBackground !== false;

		if ( applyBackground ) {
			const color = Object.assign( {}, style.color || {} );

			delete color.gradient;

			if ( visuals.background ) {
				color.background = visuals.background;
			} else {
				delete color.background;
			}

			if ( Object.keys( color ).length ) {
				style.color = color;
			} else {
				delete style.color;
			}
		}

		const nextBorder = {};
		const border = visuals.border;

		if ( border && typeof border === 'object' ) {
			if (
				border.top ||
				border.right ||
				border.bottom ||
				border.left
			) {
				if ( border.top ) {
					nextBorder.top = border.top;
				}
				if ( border.right ) {
					nextBorder.right = border.right;
				}
				if ( border.bottom ) {
					nextBorder.bottom = border.bottom;
				}
				if ( border.left ) {
					nextBorder.left = border.left;
				}
			} else {
				if ( border.color ) {
					nextBorder.color = border.color;
				}
				if ( border.style ) {
					nextBorder.style = border.style;
				}
				if ( border.width ) {
					nextBorder.width = border.width;
				}
			}
		}

		if (
			visuals.radius !== undefined &&
			visuals.radius !== null &&
			visuals.radius !== ''
		) {
			nextBorder.radius = visuals.radius;
		}

		if ( Object.keys( nextBorder ).length ) {
			style.border = nextBorder;
		} else {
			delete style.border;
		}

		return cleanEmptyObject( style );
	}

	/**
	 * True when the Inner settings background draft has a color value.
	 * Empty / cleared palette = not filled (do not apply / do not wipe children).
	 *
	 * @param {*} value Color palette draft.
	 * @return {boolean}
	 */
	function hasFilledBackgroundDraft( value ) {
		return (
			value !== undefined &&
			value !== null &&
			String( value ).trim() !== ''
		);
	}

	/**
	 * True when the border draft has a meaningful color, width, or style
	 * (flat object or any side).
	 *
	 * @param {*} border BorderBoxControl draft.
	 * @return {boolean}
	 */
	function hasFilledBorderDraft( border ) {
		if ( ! border || typeof border !== 'object' ) {
			return false;
		}

		const sides = [ 'top', 'right', 'bottom', 'left' ];

		for ( let i = 0; i < sides.length; i++ ) {
			const side = border[ sides[ i ] ];

			if ( side && typeof side === 'object' ) {
				if ( side.color || side.width || side.style ) {
					return true;
				}
			}
		}

		return !!( border.color || border.width || border.style );
	}

	/**
	 * True when the radius draft has a string value or any corner set.
	 *
	 * @param {*} radius BorderRadiusControl draft.
	 * @return {boolean}
	 */
	function hasFilledRadiusDraft( radius ) {
		if ( radius === undefined || radius === null || radius === '' ) {
			return false;
		}

		if ( typeof radius === 'string' ) {
			return radius.trim() !== '';
		}

		if ( typeof radius === 'object' ) {
			const keys = Object.keys( radius );

			for ( let i = 0; i < keys.length; i++ ) {
				const value = radius[ keys[ i ] ];

				if (
					value !== undefined &&
					value !== null &&
					String( value ).trim() !== ''
				) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Apply only selected Inner section visual drafts onto a child style.
	 * Unselected parts stay exactly as on the child (nothing filled = nothing overwritten).
	 *
	 * @param {Object|undefined} existingStyle Child style attribute.
	 * @param {Object}           drafts        { background?, border?, radius? }
	 * @param {Object}           options       { applyBackground, applyBorder, applyRadius }
	 * @return {Object|undefined} Cleaned style object.
	 */
	function mergeInnerVisualStyle( existingStyle, drafts, options ) {
		const applyBackground = !!( options && options.applyBackground );
		const applyBorder = !!( options && options.applyBorder );
		const applyRadius = !!( options && options.applyRadius );
		const style = Object.assign( {}, existingStyle || {} );

		if ( applyBackground ) {
			const color = Object.assign( {}, style.color || {} );

			delete color.gradient;

			if ( drafts.background ) {
				color.background = drafts.background;
			} else {
				delete color.background;
			}

			if ( Object.keys( color ).length ) {
				style.color = color;
			} else {
				delete style.color;
			}
		}

		if ( applyBorder || applyRadius ) {
			const existingBorder =
				style.border && typeof style.border === 'object'
					? Object.assign( {}, style.border )
					: {};
			let nextBorder;

			if ( applyBorder ) {
				nextBorder = {};
				const border = drafts.border;

				if ( border && typeof border === 'object' ) {
					if (
						border.top ||
						border.right ||
						border.bottom ||
						border.left
					) {
						if ( border.top ) {
							nextBorder.top = border.top;
						}
						if ( border.right ) {
							nextBorder.right = border.right;
						}
						if ( border.bottom ) {
							nextBorder.bottom = border.bottom;
						}
						if ( border.left ) {
							nextBorder.left = border.left;
						}
					} else {
						if ( border.color ) {
							nextBorder.color = border.color;
						}
						if ( border.style ) {
							nextBorder.style = border.style;
						}
						if ( border.width ) {
							nextBorder.width = border.width;
						}
					}
				}

				// Preserve child radius unless radius is also being applied.
				if (
					! applyRadius &&
					existingBorder.radius !== undefined &&
					existingBorder.radius !== null &&
					existingBorder.radius !== ''
				) {
					nextBorder.radius = existingBorder.radius;
				}
			} else {
				// Radius only: keep child border sides / flat border.
				nextBorder = existingBorder;
			}

			if ( applyRadius ) {
				nextBorder.radius = drafts.radius;
			}

			if ( Object.keys( nextBorder ).length ) {
				style.border = nextBorder;
			} else {
				delete style.border;
			}
		}

		return cleanEmptyObject( style );
	}

	function updateStyleBorder( existingStyle, borderValue ) {
		return mergeVisualStyle( existingStyle, {
			background: existingStyle?.color?.background,
			border: borderValue,
			radius: existingStyle?.border?.radius,
		} );
	}

	function updateStyleRadius( existingStyle, radiusValue ) {
		return mergeVisualStyle( existingStyle, {
			background: existingStyle?.color?.background,
			border: getBorderControlValue( existingStyle ),
			radius: radiusValue,
		} );
	}

	function resolveSizeForCss( value ) {
		if ( isPresetGapValue( value ) ) {
			return resolveSpacingCSSValue( value );
		}

		return normalizeSizeInputOnBlur( value );
	}

	function setGapValue( setAttributes, attributes, axis, value, normalize ) {
		const key = axis === 'horizontal' ? 'gapHorizontal' : 'gapVertical';
		const trimmed = normalize
			? normalizeSizeInputOnBlur( value )
			: storeSizeInput( value );

		setAttributes( { [ key ]: trimmed } );
	}

	/**
	 * Step a typed size by 1 of its own unit. px stays px. Unparseable text is left alone.
	 *
	 * @param {string} value     Current field value.
	 * @param {number} direction 1 or -1.
	 * @return {string|null}
	 */
	function stepCssSizeByOne( value, direction ) {
		const trimmed = String( value ?? '' ).trim();
		const match = trimmed.match( /^(\d+(?:\.\d+)?)(px|em|rem|%)?$/i );

		if ( ! match ) {
			return null;
		}

		const current = parseFloat( match[ 1 ] );

		if ( ! isFinite( current ) ) {
			return null;
		}

		const unit = ( match[ 2 ] || 'px' ).toLowerCase();
		let next = Math.round( ( current + direction ) * 1000 ) / 1000;

		if ( next < 0 ) {
			next = 0;
		}

		if ( next === 0 ) {
			return '0' + unit;
		}

		return String( next ) + unit;
	}

	function renderGapField(
		setAttributes,
		attributes,
		label,
		help,
		axis,
		rawValue
	) {
		const defaultGap = resolveDefaultGapCSSValue();
		const displayValue =
			rawValue !== undefined && rawValue !== null && String( rawValue ).trim() !== ''
				? String( rawValue )
				: '';

		return el( TextControl, {
			label: label,
			help: help,
			value: displayValue,
			placeholder: defaultGap,
			onChange: function ( v ) {
				setGapValue( setAttributes, attributes, axis, v, false );
			},
			onBlur: function () {
				setGapValue( setAttributes, attributes, axis, rawValue, true );
			},
			onKeyDown: function ( event ) {
				if (
					event.altKey ||
					event.ctrlKey ||
					event.metaKey ||
					event.shiftKey
				) {
					return;
				}

				if ( event.key !== 'ArrowUp' && event.key !== 'ArrowDown' ) {
					return;
				}

				const next = stepCssSizeByOne(
					event.target && event.target.value !== undefined
						? event.target.value
						: displayValue,
					event.key === 'ArrowUp' ? 1 : -1
				);

				if ( next === null ) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();
				if ( event.target && event.target.value !== undefined ) {
					event.target.value = next;
				}
				setGapValue( setAttributes, attributes, axis, next, false );
			},
		} );
	}

	function resolveDefaultGapCSSValue() {
		const raw = String( PLUGIN_DEFAULTS.defaultGap || '15px' ).trim();
		if ( ! raw || raw === '0' ) {
			return '0';
		}
		return resolveSizeForCss( raw ) || '15px';
	}

	function buildGapCssRulesForLayout( attributes, layout ) {
		const gaps = getResolvedGapCSSValue(
			attributes.gapVertical,
			attributes.gapHorizontal,
			layout
		);
		const layoutKey = layoutKeyFromObject( layout );

		if ( layoutKey === 'default' || layoutKey === 'flex-column' ) {
			return (
				'gap:' +
				gaps.row +
				' 0!important;row-gap:' +
				gaps.row +
				'!important;column-gap:0!important'
			);
		}

		if ( layoutKey === 'flex-row' ) {
			return (
				'gap:' +
				gaps.row +
				' ' +
				gaps.column +
				'!important;column-gap:' +
				gaps.column +
				'!important;row-gap:' +
				gaps.row +
				'!important'
			);
		}

		if ( layoutKey === 'grid' ) {
			return (
				'gap:' +
				gaps.row +
				' ' +
				gaps.column +
				'!important;row-gap:' +
				gaps.row +
				'!important;column-gap:' +
				gaps.column +
				'!important'
			);
		}

		return (
			'gap:' +
			gaps.row +
			' 0!important;row-gap:' +
			gaps.row +
			'!important;column-gap:0!important'
		);
	}

	function buildEditorGapCss( clientId, uniqueId, attributes, previewLayout ) {
		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const rules = buildGapCssRulesForLayout(
			attributes,
			previewLayout
		);

		return rules ? inner + '{' + rules + '}' : '';
	}

	function getEditorGapInlineStyle( attributes, layout ) {
		const gaps = getResolvedGapCSSValue(
			attributes.gapVertical,
			attributes.gapHorizontal,
			layout
		);
		const layoutKey = layoutKeyFromObject( layout );
		const style = {};

		if ( layoutKey === 'default' || layoutKey === 'flex-column' ) {
			if ( gaps.row && gaps.row !== '0' ) {
				style.gap = gaps.row + ' 0';
				style.rowGap = gaps.row;
			}
			return style;
		}

		if ( layoutKey === 'flex-row' ) {
			if (
				( gaps.column && gaps.column !== '0' ) ||
				( gaps.row && gaps.row !== '0' )
			) {
				style.gap = gaps.row + ' ' + gaps.column;
			}
			if ( gaps.column && gaps.column !== '0' ) {
				style.columnGap = gaps.column;
			}
			if ( gaps.row && gaps.row !== '0' ) {
				style.rowGap = gaps.row;
			}
			return style;
		}

		if ( layoutKey === 'grid' ) {
			if (
				( gaps.row && gaps.row !== '0' ) ||
				( gaps.column && gaps.column !== '0' )
			) {
				style.gap = gaps.row + ' ' + gaps.column;
			}
			if ( gaps.row && gaps.row !== '0' ) {
				style.rowGap = gaps.row;
			}
			if ( gaps.column && gaps.column !== '0' ) {
				style.columnGap = gaps.column;
			}
		}

		return style;
	}

	function parentSupportsChildOrder( parentLayoutKey ) {
		return (
			parentLayoutKey === 'default' ||
			parentLayoutKey === 'grid' ||
			parentLayoutKey === 'flex-row' ||
			parentLayoutKey === 'flex-column'
		);
	}

	function parentSupportsChildWidth( parentLayoutKey ) {
		return (
			parentLayoutKey === 'flex-row' ||
			parentLayoutKey === 'grid' ||
			parentLayoutKey === 'flex-column'
		);
	}

	function parseChildOrder( value ) {
		const trimmed = String( value ?? '' ).trim();

		if ( trimmed === '' || ! /^-?\d+$/.test( trimmed ) ) {
			return null;
		}

		return parseInt( trimmed, 10 );
	}

	function normalizeChildOrderInput( value ) {
		const trimmed = String( value ?? '' ).trim();

		if ( trimmed === '' ) {
			return '';
		}

		return /^-?\d+$/.test( trimmed ) ? trimmed : '';
	}

	function getLayoutDivOuterSelector( clientId, uniqueId ) {
		const idAttr = uniqueId
			? '[data-bb-id="' + escapeCssAttr( uniqueId ) + '"]'
			: '[data-bb-editor-id="' + escapeCssAttr( clientId ) + '"]';

		return '.wp-block-bb-layout-div.bb-layout-div' + idAttr;
	}

	function buildEditorSelfOrderCss(
		clientId,
		uniqueId,
		childOrderMobile,
		previewDevice,
		mobileBp
	) {
		const order = parseChildOrder( childOrderMobile );

		if ( order === null ) {
			return '';
		}

		const rule =
			getLayoutDivOuterSelector( clientId, uniqueId ) +
			'{order:' +
			order +
			'!important}';

		if ( previewDevice === 'mobile' ) {
			return rule;
		}

		return '@media (max-width:' + mobileBp + '){' + rule + '}';
	}

	function renderChildOrderControls( childOrderMobile, setAttributes ) {
		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'bb-layout-div-field-label' },
				__( 'Order mobile', 'insight-flex-layout-section' )
			),
			el(
				'p',
				{ className: 'bb-layout-div-help' },
				__(
					'On desktop and tablet, order follows the block list in the editor. On mobile, lower numbers stack first. Leave empty to keep editor order.',
					'insight-flex-layout-section'
				)
			),
			el( TextControl, {
				label: __( 'Order mobile', 'insight-flex-layout-section' ),
				type: 'number',
				value:
					childOrderMobile !== undefined &&
					childOrderMobile !== null
						? String( childOrderMobile )
						: '',
				placeholder: '0',
				onChange: function ( value ) {
					setAttributes( { childOrderMobile: value } );
				},
				onBlur: function () {
					setAttributes( {
						childOrderMobile:
							normalizeChildOrderInput( childOrderMobile ),
					} );
				},
			} )
		);
	}

	function renderChildWidthControls(
		device,
		childWidthDesktop,
		childWidthTablet,
		childWidthMobile,
		setAttributes
	) {
		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'bb-layout-div-field-label' },
				__( 'Child width', 'insight-flex-layout-section' )
			),
			el(
				'p',
				{ className: 'bb-layout-div-help' },
				device === 'desktop'
					? __(
							'Width of this section inside a flex-row, flex-column, or grid parent. Leave empty to fill remaining space when siblings have a width.',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
					: device === 'tablet'
					? __(
							'Tablet width override for this child. In a grid, equal % widths set how many columns fit (e.g. 50% → 2 columns).',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
					: __(
							'Mobile width override. Leave empty to inherit desktop. In a grid, equal % widths set how many columns fit (50% → 2, 100% → stack).',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
			),
			el( TextControl, {
				label:
					device === 'desktop'
						? __( 'Desktop width', 'insight-flex-layout-section' )
						: device === 'tablet'
						? __( 'Tablet width', 'insight-flex-layout-section' )
						: __( 'Mobile width', 'insight-flex-layout-section' ),
				value:
					device === 'tablet'
						? childWidthTablet || ''
						: device === 'mobile'
						? childWidthMobile || ''
						: childWidthDesktop || '',
				placeholder:
					device === 'mobile' ? 'inherit desktop' : '400px or 50%',
				onChange: function ( value ) {
					setChildWidthForDevice(
						setAttributes,
						device,
						value,
						false
					);
				},
				onBlur: function () {
					const currentValue =
						device === 'tablet'
							? childWidthTablet
							: device === 'mobile'
							? childWidthMobile
							: childWidthDesktop;
					setChildWidthForDevice(
						setAttributes,
						device,
						currentValue,
						true
					);
				},
			} )
		);
	}

	function renderMinHeightControls(
		device,
		minHeightDesktop,
		minHeightTablet,
		minHeightMobile,
		setAttributes
	) {
		return el(
			Fragment,
			null,
			el(
				'p',
				{ className: 'bb-layout-div-help' },
				device === 'desktop'
					? __(
							'Minimum height of this section (outer area including background).',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
					: device === 'tablet'
					? __(
							'Tablet override. Leave empty to inherit desktop.',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
					: __(
							'Mobile override. Leave empty to inherit tablet/desktop.',
							'insight-flex-layout-section'
					  ) +
							' ' +
							SIZE_UNIT_HINT
			),
			el( TextControl, {
				label:
					device === 'desktop'
						? __( 'Desktop minimum height', 'insight-flex-layout-section' )
						: device === 'tablet'
						? __( 'Tablet minimum height', 'insight-flex-layout-section' )
						: __( 'Mobile minimum height', 'insight-flex-layout-section' ),
				value:
					device === 'tablet'
						? minHeightTablet || ''
						: device === 'mobile'
						? minHeightMobile || ''
						: minHeightDesktop || '',
				placeholder: '200px',
				onChange: function ( value ) {
					setMinHeightForDevice(
						setAttributes,
						device,
						value,
						false
					);
				},
				onBlur: function () {
					const currentValue =
						device === 'tablet'
							? minHeightTablet
							: device === 'mobile'
							? minHeightMobile
							: minHeightDesktop;
					setMinHeightForDevice(
						setAttributes,
						device,
						currentValue,
						true
					);
				},
			} )
		);
	}

	function setMinHeightForDevice( setAttributes, device, value, normalize ) {
		const key =
			device === 'tablet'
				? 'minHeightTablet'
				: device === 'mobile'
				? 'minHeightMobile'
				: 'minHeightDesktop';
		setAttributes( {
			[ key ]: normalize
				? normalizeSizeInputOnBlur( value )
				: storeSizeInput( value ),
		} );
	}

	function moveBlockGapToInner( outerStyle, innerStyle ) {
		if ( ! outerStyle ) {
			return { outerStyle: outerStyle, innerStyle: innerStyle };
		}
		const nextInner = Object.assign( {}, innerStyle );
		const nextOuter = Object.assign( {}, outerStyle );

		Object.keys( nextOuter ).forEach( function ( key ) {
			if (
				key === 'gap' ||
				key === 'rowGap' ||
				key === 'columnGap' ||
				key.indexOf( '--wp--style--block-gap' ) === 0
			) {
				nextInner[ key ] = resolveSpacingCSSValue( nextOuter[ key ] );
				delete nextOuter[ key ];
			}
		} );

		return { outerStyle: nextOuter, innerStyle: nextInner };
	}

	function isPushLastToBottomLayout( layout ) {
		return layout?.justifyContent === 'last-to-bottom';
	}

	function isGridPushLastInCellsLayout( layout ) {
		return layoutKeyFromObject( layout ) === 'grid' && !! layout?.pushLastInCells;
	}

	function getInnerEditorLayoutStyle( layout ) {
		const layoutKey = layoutKeyFromObject( layout );
		const style = {
			width: '100%',
			boxSizing: 'border-box',
		};

		if ( layoutKey === 'default' ) {
			style.display = 'flex';
			style.flexDirection = 'column';
			style.flexWrap = 'nowrap';
			style.alignItems = 'stretch';
			if ( layout?.justifyContent && ! isPushLastToBottomLayout( layout ) ) {
				style.justifyContent = layout.justifyContent;
			}
			return style;
		}

		if ( layoutKey === 'flex-row' ) {
			style.display = 'flex';
			style.flexDirection = getFlexDirectionStyle( layout, layoutKey );
			style.flexWrap = 'nowrap';
			applyVerticalAlignmentStyle( style, layout, layoutKey );
			if ( layout?.justifyContent && ! isPushLastToBottomLayout( layout ) ) {
				style.justifyContent = layout.justifyContent;
			}
			return style;
		}

		if ( layoutKey === 'flex-column' ) {
			style.display = 'flex';
			style.flexDirection = getFlexDirectionStyle( layout, layoutKey );
			style.flexWrap = 'nowrap';
			applyVerticalAlignmentStyle( style, layout, layoutKey );
			if ( isPushLastToBottomLayout( layout ) ) {
				style.flex = '1 1 auto';
				style.minHeight = '100%';
				style.height = '100%';
			} else if ( layout?.justifyContent ) {
				style.justifyContent = layout.justifyContent;
			}
			return style;
		}

		if ( layoutKey === 'grid' ) {
			const columns = layout?.columnCount || 2;
			style.display = 'grid';
			style.gridAutoFlow = 'row';
			style.width = '100%';
			style.gridTemplateColumns =
				'repeat(' + columns + ', minmax(0, 1fr))';
			if ( layout?.justifyContent && ! isPushLastToBottomLayout( layout ) ) {
				style.justifyContent = layout.justifyContent;
			}
			return style;
		}

		return style;
	}

	function getResolvedGapCSSValue( gapVertical, gapHorizontal, layout ) {
		const layoutKey = layoutKeyFromObject( layout );
		const defaultGap = resolveDefaultGapCSSValue();
		let verticalDefault = defaultGap;
		let horizontalDefault = defaultGap;

		// Flex-row also uses the Settings default for vertical/row-gap (needed when
		// children stack). Flow / flex-column keep horizontal at 0 unless set.
		if ( layoutKey === 'flex-column' || layoutKey === 'default' ) {
			horizontalDefault = '0';
		}

		const verticalRaw =
			gapVertical !== undefined &&
			gapVertical !== null &&
			String( gapVertical ).trim() !== ''
				? String( gapVertical ).trim()
				: verticalDefault;
		const horizontalRaw =
			gapHorizontal !== undefined &&
			gapHorizontal !== null &&
			String( gapHorizontal ).trim() !== ''
				? String( gapHorizontal ).trim()
				: horizontalDefault;
		const vertical = resolveSizeForCss( verticalRaw );
		const horizontal = resolveSizeForCss( horizontalRaw );

		if ( layoutKey === 'default' || layoutKey === 'flex-column' ) {
			return {
				flow: vertical || '0',
				row: vertical || '0',
				column: horizontal || '0',
			};
		}

		return {
			flow: vertical || '0',
			row: vertical || '0',
			column: horizontal || '0',
		};
	}

	function layoutClassesFromAttr( layout ) {
		const key = layoutKeyFromObject( layout );
		const layoutClass =
			key === 'default' ? 'bb-layout-div--layout-flow' : 'bb-layout-div--layout-' + key;
		const classes = [ layoutClass ];

		if ( key === 'default' ) {
			classes.push( 'is-layout-flex', 'is-vertical', 'is-nowrap' );
			classes.push( 'bb-layout-div--valign-stretch' );
			if ( layout?.justifyContent ) {
				classes.push(
					'bb-layout-div--justify-' + layout.justifyContent
				);
			}
		} else if ( key === 'flex-row' || key === 'flex-column' ) {
			classes.push(
				key === 'flex-column'
					? 'is-layout-flex is-vertical is-nowrap'
					: 'is-layout-flex is-horizontal is-nowrap'
			);

			if ( layout?.justifyContent ) {
				classes.push(
					'bb-layout-div--justify-' + layout.justifyContent
				);
			}

			classes.push(
				'bb-layout-div--valign-' + ( layout?.verticalAlignment || 'top' )
			);
		} else if ( key === 'grid' ) {
			classes.push( 'is-layout-grid' );
			if ( layout?.justifyContent ) {
				classes.push(
					'bb-layout-div--justify-' + layout.justifyContent
				);
			}
		}

		if ( key === 'grid' && layout?.pushLastInCells ) {
			classes.push( 'bb-layout-div--grid-push-last-in-cells' );
		}

		return classes.join( ' ' );
	}

	function layoutKeyFromObject( layout ) {
		const type = layout?.type || 'default';
		if ( type === 'grid' ) {
			return 'grid';
		}
		if ( type === 'flex' ) {
			return layout?.orientation === 'vertical' ? 'flex-column' : 'flex-row';
		}
		return 'default';
	}

	function getVerticalAlignmentValue( layout ) {
		return layout?.verticalAlignment || 'top';
	}

	function applyVerticalAlignmentStyle( style, layout, layoutKey ) {
		const value = getVerticalAlignmentValue( layout );

		if ( layoutKey === 'flex-row' ) {
			if (
				value === 'space-between' ||
				value === 'space-around' ||
				value === 'space-evenly'
			) {
				style.alignContent = value;
				style.alignItems = 'stretch';
				return;
			}

			const alignMap = {
				top: 'flex-start',
				middle: 'center',
				bottom: 'flex-end',
				stretch: 'stretch',
			};

			style.alignItems = alignMap[ value ] || 'flex-start';
			return;
		}

		if ( layoutKey === 'flex-column' ) {
			const alignMap = {
				top: 'flex-start',
				middle: 'center',
				bottom: 'flex-end',
				stretch: 'stretch',
				'space-between': 'space-between',
				'space-around': 'space-around',
				'space-evenly': 'space-evenly',
			};

			style.alignItems = alignMap[ value ] || 'flex-start';
		}
	}

	function getFlexDirectionStyle( layout, layoutKey ) {
		const reverse = !! layout?.reverse;

		if ( layoutKey === 'flex-row' ) {
			return reverse ? 'row-reverse' : 'row';
		}

		if ( layoutKey === 'flex-column' ) {
			return reverse ? 'column-reverse' : 'column';
		}

		return 'column';
	}

	function getCrossAxisAlignmentOptions( layoutKey ) {
		if ( layoutKey === 'flex-column' ) {
			return [
				{ label: __( 'Left', 'insight-flex-layout-section' ), value: 'top' },
				{ label: __( 'Center', 'insight-flex-layout-section' ), value: 'middle' },
				{ label: __( 'Right', 'insight-flex-layout-section' ), value: 'bottom' },
				{
					label: __( 'Stretch (full width)', 'insight-flex-layout-section' ),
					value: 'stretch',
				},
			];
		}

		return getVerticalAlignmentOptions( layoutKey );
	}

	function getVerticalAlignmentOptions( layoutKey ) {
		const base = [
			{ label: __( 'Top', 'insight-flex-layout-section' ), value: 'top' },
			{ label: __( 'Middle', 'insight-flex-layout-section' ), value: 'middle' },
			{ label: __( 'Bottom', 'insight-flex-layout-section' ), value: 'bottom' },
			{
				label: __( 'Stretch (equal height)', 'insight-flex-layout-section' ),
				value: 'stretch',
			},
		];

		if ( layoutKey === 'flex-row' ) {
			return base.concat( [
				{
					label: __( 'Space between', 'insight-flex-layout-section' ),
					value: 'space-between',
				},
				{
					label: __( 'Space around', 'insight-flex-layout-section' ),
					value: 'space-around',
				},
				{
					label: __( 'Space evenly', 'insight-flex-layout-section' ),
					value: 'space-evenly',
				},
			] );
		}

		return base;
	}

	function layoutFromKey( key, current ) {
		const base = Object.assign( {}, current || {} );
		if ( key === 'default' ) {
			return { type: 'default' };
		}
		if ( key === 'grid' ) {
			return {
				type: 'grid',
				columnCount: base.columnCount || 2,
				pushLastInCells: !! base.pushLastInCells,
			};
		}
		if ( key === 'flex-column' ) {
			return {
				type: 'flex',
				orientation: 'vertical',
				flexWrap: 'nowrap',
				reverse: !! base.reverse,
				justifyContent: base.justifyContent || 'flex-start',
				verticalAlignment: base.verticalAlignment || 'top',
			};
		}
		return {
			type: 'flex',
			orientation: 'horizontal',
			flexWrap: 'nowrap',
			reverse: !! base.reverse,
			justifyContent: base.justifyContent || 'flex-start',
			verticalAlignment: base.verticalAlignment || 'top',
		};
	}

	function mapEditorDeviceType( wpDeviceType ) {
		if ( wpDeviceType === 'Tablet' ) {
			return 'tablet';
		}
		if ( wpDeviceType === 'Mobile' ) {
			return 'mobile';
		}
		return 'desktop';
	}

	function normalizeLayoutObject( layout ) {
		const normalized = Object.assign( {}, layout || {} );
		const key = layoutKeyFromObject( normalized );

		if ( key !== 'flex-row' ) {
			normalized.flexWrap = 'nowrap';
		}

		return normalized;
	}

	function getResolvedLayoutForDevice( attrs, device ) {
		const desktop = normalizeLayoutObject(
			attrs.layout || { type: 'default' }
		);

		if ( device === 'desktop' ) {
			return desktop;
		}

		if ( device === 'tablet' ) {
			const tablet = attrs.layoutTablet || {};

			if ( Object.keys( tablet ).length ) {
				return normalizeLayoutObject(
					Object.assign( {}, desktop, tablet )
				);
			}

			return desktop;
		}

		const tabletLayout = getResolvedLayoutForDevice( attrs, 'tablet' );
		const mobile = attrs.layoutMobile || {};

		if ( Object.keys( mobile ).length ) {
			return normalizeLayoutObject(
				Object.assign( {}, tabletLayout, mobile )
			);
		}

		return tabletLayout;
	}

	function escapeCssAttr( value ) {
		return String( value || '' )
			.replace( /\\/g, '\\\\' )
			.replace( /"/g, '\\"' );
	}

	function getGridColumnCount( layout ) {
		const count = parseInt( layout?.columnCount, 10 );
		return count > 0 ? count : 2;
	}

	function getChildWidthForDevice( attrs, device ) {
		return resolveChildWidthForDevice( attrs, device );
	}

	/**
	 * Resolved child width per device. Mobile empty inherits tablet, then desktop.
	 */
	function resolveChildWidthForDevice( attrs, device ) {
		if ( device === 'mobile' ) {
			const mobile = storeSizeInput( attrs.childWidthMobile || '' ).trim();

			if ( mobile ) {
				return resolveSizeForCss( mobile );
			}

			const tablet = storeSizeInput( attrs.childWidthTablet || '' ).trim();

			if ( tablet ) {
				return resolveSizeForCss( tablet );
			}

			return resolveSizeForCss( attrs.childWidthDesktop || '' );
		}

		if ( device === 'tablet' ) {
			const tablet = storeSizeInput( attrs.childWidthTablet || '' ).trim();

			if ( tablet ) {
				return resolveSizeForCss( tablet );
			}

			return resolveSizeForCss( attrs.childWidthDesktop );
		}

		return resolveSizeForCss( attrs.childWidthDesktop );
	}

	function breakpointMinWidth( bp ) {
		const match = String( bp || '' ).match( /^(\d+(?:\.\d+)?)/ );

		if ( ! match ) {
			return bp;
		}

		const next = parseFloat( match[ 1 ] ) + 1;

		return String( bp ).replace( match[ 1 ], String( next ) );
	}

	function layoutUsesFlexRowAtDevice( attributes, device ) {
		return (
			layoutKeyFromObject(
				getResolvedLayoutForDevice( attributes, device )
			) === 'flex-row'
		);
	}

	function resolveFlexRowStackRowGap( attributes ) {
		const verticalRaw = storeSizeInput(
			attributes?.gapVertical || ''
		).trim();

		if ( verticalRaw ) {
			return resolveSizeForCss( verticalRaw );
		}

		return resolveDefaultGapCSSValue();
	}

	function buildFlexRowStackParentRule( parentSelector, attributes ) {
		const rowGap = resolveFlexRowStackRowGap( attributes || {} );
		let rule =
			parentSelector +
			'{flex-direction:column!important;flex-wrap:nowrap!important;align-items:stretch!important';

		if ( rowGap && rowGap !== '0' ) {
			rule += ';row-gap:' + rowGap + '!important';
		}

		rule += '}';
		return rule;
	}

	function isFullWidthChildValue( width ) {
		const value = String( width || '' ).trim();

		if ( ! value ) {
			return false;
		}

		const percentMatch = value.match( /^(\d+(?:\.\d+)?)%$/ );

		if ( percentMatch ) {
			return parseFloat( percentMatch[ 1 ] ) >= 100;
		}

		return false;
	}

	function flexRowChildrenShouldStack( children ) {
		if ( ! children || children.length < 2 ) {
			return false;
		}

		return children.every( function ( child ) {
			return isFullWidthChildValue( child.width );
		} );
	}

	function flexRowPercentagesUseGrowRatio( children ) {
		if ( ! children || ! children.length ) {
			return false;
		}

		return children.every( function ( child ) {
			const width = String( child.width || '' ).trim();

			if ( ! width ) {
				return false;
			}

			const percentMatch = width.match( /^(\d+(?:\.\d+)?)%$/ );

			if ( ! percentMatch ) {
				return false;
			}

			return parseFloat( percentMatch[ 1 ] ) < 100;
		} );
	}

	function childHasExplicitTabletWidthDiffFromDesktop( childBlocks ) {
		const layoutChildren = ( childBlocks || [] ).filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		return layoutChildren.some( function ( block ) {
			const attrs = block.attributes || {};
			const tabletExplicit = storeSizeInput(
				attrs.childWidthTablet || ''
			).trim();

			if ( ! tabletExplicit ) {
				return false;
			}

			const desktop = resolveSizeForCss( attrs.childWidthDesktop || '' );
			const tablet = resolveSizeForCss( tabletExplicit );

			return tablet !== desktop;
		} );
	}

	function childFlexWidthsDifferAcrossBreakpoints( childBlocks ) {
		const layoutChildren = ( childBlocks || [] ).filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		return layoutChildren.some( function ( block ) {
			const attrs = block.attributes || {};
			const desktop = resolveSizeForCss( attrs.childWidthDesktop || '' );
			const tabletExplicit = storeSizeInput(
				attrs.childWidthTablet || ''
			).trim();
			const mobileExplicit = storeSizeInput(
				attrs.childWidthMobile || ''
			).trim();

			if ( tabletExplicit ) {
				const tablet = resolveSizeForCss( tabletExplicit );

				if ( tablet !== desktop ) {
					return true;
				}
			}

			if ( mobileExplicit ) {
				const mobile = resolveSizeForCss( mobileExplicit );
				const tabletEffective = tabletExplicit
					? resolveSizeForCss( tabletExplicit )
					: desktop;

				if ( mobile !== tabletEffective ) {
					return true;
				}
			}

			return false;
		} );
	}

	function plainGridStacksOnMobile( attributes ) {
		const mobile = attributes?.layoutMobile || {};

		if (
			mobile.columnCount === undefined ||
			mobile.columnCount === null ||
			mobile.columnCount === ''
		) {
			return true;
		}

		return parseInt( mobile.columnCount, 10 ) <= 1;
	}

	function childrenStackOnMobile( childBlocks ) {
		const layoutChildren = ( childBlocks || [] ).filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		if ( ! layoutChildren.length ) {
			return false;
		}

		return layoutChildren.every( function ( block ) {
			return (
				storeSizeInput( block.attributes?.childWidthMobile || '' ).trim() ===
				'100%'
			);
		} );
	}

	function setChildrenStackOnMobile( childBlocks, stack, updateBlockAttributes ) {
		( childBlocks || [] )
			.filter( function ( block ) {
				return block.name === 'bb/layout-div';
			} )
			.forEach( function ( block ) {
				updateBlockAttributes( block.clientId, {
					childWidthMobile: stack ? '100%' : '',
				} );
			} );
	}

	function buildChildFlexWidthResetRules(
		parentSelector,
		childBlocks,
		attributes
	) {
		const layoutChildren = childBlocks.filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		let css = buildFlexRowStackParentRule( parentSelector, attributes );

		css += layoutChildren
			.map( function ( block ) {
				const childSelector = getLayoutDivEditorChildSelector(
					parentSelector,
					{
						id: block.attributes?.uniqueId || '',
						editorId: block.clientId || '',
					}
				);

				if ( ! childSelector ) {
					return '';
				}

				return (
					childSelector +
					'{flex:1 1 auto!important;width:100%!important;max-width:100%!important;min-width:0!important}'
				);
			} )
			.join( '' );

		return css;
	}

	function setChildWidthForDevice( setAttributes, device, value, normalize ) {
		const key =
			device === 'tablet'
				? 'childWidthTablet'
				: device === 'mobile'
				? 'childWidthMobile'
				: 'childWidthDesktop';
		setAttributes( {
			[ key ]: normalize
				? normalizeSizeInputOnBlur( value )
				: storeSizeInput( value ),
		} );
	}

	function getLayoutDivEditorChildWrapperSelector( parentInnerSelector, child ) {
		if ( ! child.editorId ) {
			return '';
		}

		return (
			parentInnerSelector +
			' > .block-editor-block-list__layout > .block-editor-block-list__block[data-block="' +
			escapeCssAttr( child.editorId ) +
			'"]'
		);
	}

	function getLayoutDivEditorChildSelector( parentInnerSelector, child ) {
		const wrapperSelector = getLayoutDivEditorChildWrapperSelector(
			parentInnerSelector,
			child
		);

		if ( wrapperSelector ) {
			return wrapperSelector;
		}

		const idAttr = child.id
			? '[data-bb-id="' + escapeCssAttr( child.id ) + '"]'
			: child.editorId
			? '[data-bb-editor-id="' + escapeCssAttr( child.editorId ) + '"]'
			: '';

		if ( ! idAttr ) {
			return '';
		}

		return (
			parentInnerSelector +
			' > .block-editor-block-list__layout > .wp-block-bb-layout-div.bb-layout-div' +
			idAttr
		);
	}

	function layoutDivHasInnerBlocks( blocks ) {
		return Array.isArray( blocks ) && blocks.length > 0;
	}

	function resolveMinHeightForDevice( attrs, device ) {
		if ( device === 'mobile' ) {
			const mobile = storeSizeInput( attrs.minHeightMobile || '' ).trim();

			if ( mobile ) {
				return resolveSizeForCss( mobile );
			}
		}

		if ( device === 'tablet' || device === 'mobile' ) {
			const tablet = storeSizeInput( attrs.minHeightTablet || '' ).trim();

			if ( tablet ) {
				return resolveSizeForCss( tablet );
			}
		}

		const desktop = storeSizeInput( attrs.minHeightDesktop || '' ).trim();

		if ( desktop ) {
			return resolveSizeForCss( desktop );
		}

		const legacy = storeSizeInput(
			attrs?.style?.dimensions?.minHeight || ''
		).trim();

		if ( legacy ) {
			return resolveSizeForCss( legacy );
		}

		return '';
	}

	function getEditorMinHeightValue( attributes, previewDevice ) {
		return resolveMinHeightForDevice(
			attributes,
			previewDevice || 'desktop'
		);
	}

	function getEditorMinHeightStyle( attributes, previewDevice ) {
		const minHeight = getEditorMinHeightValue( attributes, previewDevice );

		if ( ! minHeight ) {
			return {};
		}

		return {
			minHeight: minHeight,
		};
	}

	function getEditorInnerMinHeightStyle( attributes, previewDevice ) {
		const minHeight = getEditorMinHeightValue( attributes, previewDevice );

		if ( ! minHeight ) {
			return {};
		}

		return {
			minHeight: minHeight,
			height: '100%',
			boxSizing: 'border-box',
		};
	}

	function getEditorNestedPlaceholderMinHeight( attributes, previewDevice ) {
		return (
			getEditorMinHeightValue( attributes, previewDevice ) || '48px'
		);
	}

	function buildFlexChildWidthCss( width, usePercentGrowRatio ) {
		const common =
			'min-width:0!important;max-width:100%!important;overflow-wrap:break-word!important;word-break:break-word!important';
		const percentMatch = String( width || '' ).match( /^(\d+(?:\.\d+)?)%$/ );

		if ( percentMatch ) {
			const percent = parseFloat( percentMatch[ 1 ] );

			if ( percent >= 100 ) {
				return (
					'flex:0 0 100%!important;width:100%!important;min-width:0!important;' +
					common
				);
			}

			if ( usePercentGrowRatio !== false ) {
				const grow = Math.max( 1, Math.round( percent ) );

				return (
					'flex:' +
					grow +
					' 1 0!important;width:auto!important;' +
					common
				);
			}

			return (
				'flex:0 0 ' +
				width +
				'!important;width:' +
				width +
				'!important;' +
				common
			);
		}

		return (
			'flex:0 0 ' +
			width +
			'!important;width:' +
			width +
			'!important;' +
			common
		);
	}

	/**
	 * Editor-only styles on the Gutenberg block wrapper (the real flex/grid item).
	 */
	function buildEditorBlockWrapperCss(
		clientId,
		attributes,
		layoutParentContext,
		previewDevice,
		innerBlocks
	) {
		if ( ! layoutParentContext.isNestedInLayoutDiv ) {
			return '';
		}

		const wrapperSelector =
			'.block-editor-block-list__block[data-block="' +
			escapeCssAttr( clientId ) +
			'"]';
		const hasContent = layoutDivHasInnerBlocks( innerBlocks );
		const minHeight = getEditorNestedPlaceholderMinHeight(
			attributes,
			previewDevice
		);
		let rules =
			'outline:1px dashed rgba(0,124,186,0.38)!important;outline-offset:-1px!important;min-height:' +
			minHeight +
			'!important;box-sizing:border-box!important;align-self:stretch!important;max-width:100%!important';

		if ( layoutParentContext.parentPreviewLayoutKey === 'flex-row' ) {
			const width = resolveChildWidthForDevice(
				attributes,
				previewDevice
			);

			if ( width ) {
				rules +=
					';' +
					buildFlexChildWidthCss(
						width,
						layoutParentContext.flexRowPercentGrowRatio
					);
			} else if (
				! hasContent ||
				layoutParentContext.parentFlexRowHasChildWidth
			) {
				// Empty slot, or flex sibling next to a % column: fill remaining
				// space (matches frontend). Content-only rows without % stay auto.
				rules +=
					';flex:1 1 0!important;width:auto!important;min-width:0!important';
			} else {
				rules +=
					';flex:0 1 auto!important;width:auto!important;min-width:0!important';
			}
		} else if (
			layoutParentContext.parentPreviewLayoutKey === 'grid'
		) {
			rules += ';width:100%!important;min-width:0!important';
		}

		const innerFillRule =
			layoutParentContext.parentPreviewLayoutKey === 'grid' ||
			layoutParentContext.parentPreviewLayoutKey === 'flex-column'
				? 'width:100%!important;'
				: '';

		return (
			wrapperSelector +
			'{' +
			rules +
			'}' +
			wrapperSelector +
			' > .bb-layout-div.bb-layout-div--nested-section,' +
			wrapperSelector +
			' > .wp-block-bb-layout-div.bb-layout-div--nested-section{height:100%!important;min-height:' +
			minHeight +
			'!important;' +
			innerFillRule +
			'box-sizing:border-box!important}'
		);
	}

	function getLayoutDivInnerSelector( clientId, uniqueId ) {
		const idAttr = uniqueId
			? '[data-bb-id="' + escapeCssAttr( uniqueId ) + '"]'
			: '[data-bb-editor-id="' + escapeCssAttr( clientId ) + '"]';
		return '.bb-layout-div' + idAttr + ' > .bb-layout-div__inner';
	}

	/**
	 * Responsive grid columns in the editor (media queries match frontend breakpoints).
	 */
	function buildChildFlexWidthRules(
		parentSelector,
		childBlocks,
		device,
		attributes
	) {
		const children = childBlocks
			.filter( function ( block ) {
				return block.name === 'bb/layout-div';
			} )
			.map( function ( block ) {
				return {
					id: block.attributes?.uniqueId || '',
					editorId: block.clientId || '',
					block: block,
					width: resolveChildWidthForDevice(
						block.attributes || {},
						device
					),
					hasExplicitMobile: !! storeSizeInput(
						block.attributes?.childWidthMobile || ''
					).trim(),
				};
			} )
			.filter( function ( child ) {
				return child.id || child.editorId;
			} );

		if ( ! children.length ) {
			return '';
		}

		const hasAnyWidth = children.some( function ( child ) {
			return !! child.width;
		} );
		const hasAnyEmpty = children.some( function ( child ) {
			if ( child.width ) {
				return false;
			}
			return (
				! Array.isArray( child.block?.innerBlocks ) ||
				! child.block.innerBlocks.length
			);
		} );

		if ( ! hasAnyWidth && ! hasAnyEmpty ) {
			return '';
		}

		let css = '';

		if ( flexRowChildrenShouldStack( children ) ) {
			css += buildFlexRowStackParentRule( parentSelector, attributes );
			css += children
				.map( function ( child ) {
					const childSelector = getLayoutDivEditorChildSelector(
						parentSelector,
						child
					);

					if ( ! childSelector ) {
						return '';
					}

					return (
						childSelector +
						'{flex:1 1 auto!important;width:100%!important;max-width:100%!important;min-width:0!important}'
					);
				} )
				.join( '' );

			return css;
		}

		const usePercentGrowRatio =
			flexRowPercentagesUseGrowRatio( children );

		css += children
			.map( function ( child ) {
				const childSelector = getLayoutDivEditorChildSelector(
					parentSelector,
					child
				);

				if ( ! childSelector ) {
					return '';
				}

				if ( child.width ) {
					return (
						childSelector +
						'{' +
						buildFlexChildWidthCss(
							child.width,
							usePercentGrowRatio
						) +
						'}'
					);
				}

				const hasContent =
					Array.isArray( child.block?.innerBlocks ) &&
					child.block.innerBlocks.length > 0;

				// No % width: fill remaining space when a sibling has a width
				// (30% + flex) or when this slot is still empty. Matches frontend.
				if ( hasAnyWidth || ! hasContent ) {
					return (
						childSelector +
						'{flex:1 1 0!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow-wrap:break-word!important;word-break:break-word!important}'
					);
				}

				return (
					childSelector +
					'{flex:0 1 auto!important;width:auto!important;min-width:0!important;max-width:100%!important;overflow-wrap:break-word!important;word-break:break-word!important}'
				);
			} )
			.join( '' );

		return css;
	}

	/**
	 * Flex-row child widths in the editor.
	 *
	 * Uses the active preview device directly (no viewport media queries) so the
	 * canvas matches the device tab even when the browser window is wide/narrow.
	 */
	function buildEditorChildFlexWidthCss(
		clientId,
		uniqueId,
		childBlocks,
		attributes,
		previewDevice
	) {
		if ( ! childBlocks.length ) {
			return '';
		}

		const parentSelector =
			getLayoutDivInnerSelector( clientId, uniqueId ) +
			'.bb-layout-div--layout-flex-row';
		const device = previewDevice || 'desktop';

		if ( ! layoutUsesFlexRowAtDevice( attributes, device ) ) {
			if ( layoutUsesFlexRowAtDevice( attributes, 'desktop' ) ) {
				return buildChildFlexWidthResetRules(
					parentSelector,
					childBlocks,
					attributes
				);
			}

			return '';
		}

		return buildChildFlexWidthRules(
			parentSelector,
			childBlocks,
			device,
			attributes
		);
	}

	/**
	 * Editor-only equal slots + dashed outlines for nested sections in flex row / grid.
	 */
	function buildEditorNestedChildSlotCss(
		clientId,
		uniqueId,
		childBlocks,
		attributes,
		previewDevice
	) {
		const previewLayout = getResolvedLayoutForDevice(
			attributes,
			previewDevice
		);
		const layoutKey = layoutKeyFromObject( previewLayout );

		if ( layoutKey !== 'flex-row' && layoutKey !== 'grid' ) {
			return '';
		}

		const children = childBlocks.filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		if ( ! children.length ) {
			return '';
		}

		const parentSelector =
			getLayoutDivInnerSelector( clientId, uniqueId ) +
			'.bb-layout-div--layout-' +
			layoutKey;
		let css = '';

		children.forEach( function ( child ) {
			const childSelector = getLayoutDivEditorChildSelector(
				parentSelector,
				{
					id: child.attributes?.uniqueId || '',
					editorId: child.clientId || '',
				}
			);

			if ( ! childSelector ) {
				return;
			}

			css += childSelector + '{outline:1px dashed rgba(0,124,186,0.32)!important;outline-offset:-1px!important;align-self:stretch!important;box-sizing:border-box!important;';

			if ( layoutKey === 'grid' ) {
				css += 'min-width:0!important;width:100%!important;';
			}

			css += '}';
		} );

		return css;
	}

	function buildEditorChildMarginResetCss( clientId, uniqueId, layout ) {
		const layoutKey = layoutKeyFromObject( layout );

		if (
			layoutKey !== 'default' &&
			layoutKey !== 'flex-row' &&
			layoutKey !== 'flex-column' &&
			layoutKey !== 'grid'
		) {
			return '';
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const childBase =
			inner +
			' > .block-editor-block-list__layout > .block-editor-block-list__block';
		const horizontalRules =
			'margin-left:0!important;margin-right:0!important;margin-inline-start:0!important;margin-inline-end:0!important;max-width:none!important';
		let verticalRules =
			'margin-top:0!important;margin-bottom:0!important;margin-block-start:0!important;margin-block-end:0!important';
		const lastChildRules =
			'margin-bottom:0!important;margin-block-end:0!important;' +
			horizontalRules;

		if ( layoutKey === 'grid' ) {
			return (
				childBase +
				'{' +
				verticalRules +
				';' +
				horizontalRules +
				'}'
			);
		}

		// Leave margin-top on :last-child so flex-column / parent-grid
		// "push last to bottom" can use margin-top:auto.
		return (
			childBase +
			':not(:last-child){' +
			verticalRules +
			';' +
			horizontalRules +
			'}' +
			childBase +
			':last-child{' +
			lastChildRules +
			'}'
		);
	}

	function buildEditorPushLastToBottomCss( clientId, uniqueId, layout ) {
		if (
			layoutKeyFromObject( layout ) !== 'flex-column' ||
			! isPushLastToBottomLayout( layout )
		) {
			return '';
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const lastChild =
			inner +
			'.bb-layout-div--layout-flex-column > .block-editor-block-list__layout > .block-editor-block-list__block:last-child';

		return (
			inner +
			'.bb-layout-div--layout-flex-column{min-height:100%!important;flex:1 1 auto!important;height:100%!important}' +
			lastChild +
			'{margin-top:auto!important;margin-block-start:auto!important}'
		);
	}

	function buildEditorResponsivePushLastToBottomCss(
		clientId,
		uniqueId,
		attributes
	) {
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const desktopLayout = getResolvedLayoutForDevice(
			attributes,
			'desktop'
		);
		const tabletLayout = getResolvedLayoutForDevice(
			attributes,
			'tablet'
		);
		const mobileLayout = getResolvedLayoutForDevice(
			attributes,
			'mobile'
		);
		let css = '';

		if (
			( tabletLayout?.justifyContent || '' ) !==
			( desktopLayout?.justifyContent || '' )
		) {
			const tabletCss = buildEditorPushLastToBottomCss(
				clientId,
				uniqueId,
				tabletLayout
			);

			if ( tabletCss ) {
				css +=
					'@media (max-width:' + tabletBp + '){' + tabletCss + '}';
			}
		}

		if (
			( mobileLayout?.justifyContent || '' ) !==
			( tabletLayout?.justifyContent || '' )
		) {
			const mobileCss = buildEditorPushLastToBottomCss(
				clientId,
				uniqueId,
				mobileLayout
			);

			if ( mobileCss ) {
				css +=
					'@media (max-width:' + mobileBp + '){' + mobileCss + '}';
			}
		}

		return css;
	}

	function buildEditorGridPushLastInCellsCss( clientId, uniqueId, layout ) {
		if ( ! isGridPushLastInCellsLayout( layout ) ) {
			return '';
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const childWrapperBase =
			inner +
			'.bb-layout-div--layout-grid > .block-editor-block-list__layout > .block-editor-block-list__block:has(> .bb-layout-div.bb-layout-div--nested-section)';
		const childInner =
			childWrapperBase +
			' > .bb-layout-div.bb-layout-div--nested-section > .bb-layout-div__inner';
		const lastChild =
			childInner +
			' > .block-editor-block-list__layout > .block-editor-block-list__block:last-child';

		return (
			childWrapperBase +
			'{display:flex!important;flex-direction:column!important;min-height:100%!important;height:100%!important;box-sizing:border-box!important}' +
			childInner +
			'{flex:1 1 auto!important;display:flex!important;flex-direction:column!important;min-height:100%!important;height:100%!important;box-sizing:border-box!important}' +
			lastChild +
			'{margin-top:auto!important;margin-block-start:auto!important}'
		);
	}

	function buildEditorResponsiveGridPushLastInCellsCss(
		clientId,
		uniqueId,
		attributes
	) {
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const desktopLayout = getResolvedLayoutForDevice(
			attributes,
			'desktop'
		);
		const tabletLayout = getResolvedLayoutForDevice(
			attributes,
			'tablet'
		);
		const mobileLayout = getResolvedLayoutForDevice(
			attributes,
			'mobile'
		);
		let css = '';

		if (
			!! tabletLayout?.pushLastInCells !==
			!! desktopLayout?.pushLastInCells
		) {
			const tabletCss = buildEditorGridPushLastInCellsCss(
				clientId,
				uniqueId,
				tabletLayout
			);

			if ( tabletCss ) {
				css += '@media (max-width:' + tabletBp + '){' + tabletCss + '}';
			}
		}

		if (
			!! mobileLayout?.pushLastInCells !==
			!! tabletLayout?.pushLastInCells
		) {
			const mobileCss = buildEditorGridPushLastInCellsCss(
				clientId,
				uniqueId,
				mobileLayout
			);

			if ( mobileCss ) {
				css += '@media (max-width:' + mobileBp + '){' + mobileCss + '}';
			}
		}

		return css;
	}

	function buildEditorStretchChildCss( clientId, uniqueId, layout ) {
		const layoutKey = layoutKeyFromObject( layout );

		if ( getVerticalAlignmentValue( layout ) !== 'stretch' ) {
			return '';
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const childWrapperBase =
			inner +
			'.bb-layout-div--layout-' +
			layoutKey +
			' > .block-editor-block-list__layout > .block-editor-block-list__block:has(> .bb-layout-div.bb-layout-div--nested-section)';
		const childBase =
			inner +
			'.bb-layout-div--layout-' +
			layoutKey +
			' > .block-editor-block-list__layout > .block-editor-block-list__block:has(> .bb-layout-div.bb-layout-div--nested-section) > .bb-layout-div.bb-layout-div--nested-section';

		if ( layoutKey === 'flex-row' ) {
			return (
				childWrapperBase +
				'{align-self:stretch!important;display:flex!important;flex-direction:column!important;min-width:0!important;max-width:100%!important;box-sizing:border-box!important}' +
				childBase +
				' > .bb-layout-div__inner{flex:1 1 auto!important;min-height:100%!important;height:100%!important;width:100%!important;box-sizing:border-box!important;display:flex!important;flex-direction:column!important}'
			);
		}

		if ( layoutKey === 'flex-column' ) {
			return (
				childWrapperBase +
				'{align-self:stretch!important;width:100%!important;max-width:100%!important;min-width:0!important}' +
				childBase +
				' > .bb-layout-div__inner{width:100%!important;max-width:100%!important;box-sizing:border-box!important}'
			);
		}

		return '';
	}

	function buildEditorResponsiveStretchCss(
		clientId,
		uniqueId,
		attributes
	) {
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const desktopLayout = getResolvedLayoutForDevice(
			attributes,
			'desktop'
		);
		const tabletLayout = getResolvedLayoutForDevice(
			attributes,
			'tablet'
		);
		const mobileLayout = getResolvedLayoutForDevice(
			attributes,
			'mobile'
		);
		let css = '';

		if (
			layoutKeyFromObject( tabletLayout ) !==
				layoutKeyFromObject( desktopLayout ) ||
			getVerticalAlignmentValue( tabletLayout ) !==
				getVerticalAlignmentValue( desktopLayout )
		) {
			const tabletCss = buildEditorStretchChildCss(
				clientId,
				uniqueId,
				tabletLayout
			);

			if ( tabletCss ) {
				css +=
					'@media (max-width:' + tabletBp + '){' + tabletCss + '}';
			}
		}

		if (
			layoutKeyFromObject( mobileLayout ) !==
				layoutKeyFromObject( tabletLayout ) ||
			getVerticalAlignmentValue( mobileLayout ) !==
				getVerticalAlignmentValue( tabletLayout )
		) {
			const mobileCss = buildEditorStretchChildCss(
				clientId,
				uniqueId,
				mobileLayout
			);

			if ( mobileCss ) {
				css +=
					'@media (max-width:' + mobileBp + '){' + mobileCss + '}';
			}
		}

		return css;
	}

	function buildEditorFlexWrapCss( clientId, uniqueId, layout ) {
		if ( layoutKeyFromObject( layout ) !== 'flex-row' ) {
			return '';
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const rowInner = inner + '.bb-layout-div--layout-flex-row';
		const wrapValue =
			layout?.flexWrap === 'wrap' ? 'wrap' : 'nowrap';

		return (
			rowInner +
			'{flex-wrap:' +
			wrapValue +
			'!important}'
		);
	}

	/**
	 * Responsive grid columns in the editor (media queries match frontend breakpoints).
	 */
	function isHiddenAtDevice( attrs, device ) {
		if ( device === 'desktop' ) {
			return !! attrs.hideOnDesktop;
		}
		if ( device === 'tablet' ) {
			return !! attrs.hideOnTablet;
		}
		return !! attrs.hideOnMobile;
	}

	function countVisibleGridChildren( childBlocks, device ) {
		if ( ! Array.isArray( childBlocks ) || ! childBlocks.length ) {
			return 0;
		}

		return childBlocks.filter( function ( block ) {
			if ( block.name === 'bb/layout-div' ) {
				return ! isHiddenAtDevice( block.attributes || {}, device );
			}
			return true;
		} ).length;
	}

	function buildEditorGridVisibleColumnCss(
		clientId,
		uniqueId,
		attributes,
		childBlocks
	) {
		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const devices = [
			{
				device: 'desktop',
				query:
					'@media (min-width:' + breakpointMinWidth( tabletBp ) + ')',
			},
			{
				device: 'tablet',
				query:
					'@media (min-width:' +
					breakpointMinWidth( mobileBp ) +
					') and (max-width:' +
					tabletBp +
					')',
			},
			{
				device: 'mobile',
				query: '@media (max-width:' + mobileBp + ')',
			},
		];
		let css = '';

		devices.forEach( function ( config ) {
			const layout = getResolvedLayoutForDevice(
				attributes,
				config.device
			);

			if ( layout.type !== 'grid' ) {
				return;
			}

			const columns = getGridColumnCount( layout );

			if ( columns < 2 ) {
				return;
			}

			const visible = countVisibleGridChildren(
				childBlocks,
				config.device
			);

			if ( visible < 1 || visible >= columns ) {
				return;
			}

			css +=
				config.query +
				'{' +
				inner +
				'{grid-template-columns:repeat(' +
				visible +
				',minmax(0,1fr))!important}}';
		} );

		return css;
	}

	/**
	 * Derive grid columns from equal %-based child widths (50% → 2 cols, 100% → 1).
	 * Returns null when widths are empty, mixed, or not percentages.
	 */
	function resolveGridColumnCountFromChildWidths( childBlocks, device ) {
		const layoutChildren = ( childBlocks || [] ).filter( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		if ( ! layoutChildren.length ) {
			return null;
		}

		const percents = [];

		for ( let i = 0; i < layoutChildren.length; i++ ) {
			const width = String(
				resolveChildWidthForDevice(
					layoutChildren[ i ].attributes || {},
					device
				) || ''
			).trim();
			const match = width.match( /^(\d+(?:\.\d+)?)%$/ );

			if ( ! match ) {
				return null;
			}

			percents.push( parseFloat( match[ 1 ] ) );
		}

		const first = percents[ 0 ];

		for ( let i = 1; i < percents.length; i++ ) {
			if ( Math.abs( percents[ i ] - first ) > 0.05 ) {
				return null;
			}
		}

		if ( first <= 0 ) {
			return null;
		}

		if ( first >= 100 ) {
			return 1;
		}

		return Math.max( 1, Math.round( 100 / first ) );
	}

	function buildEditorGridColumnsCss(
		clientId,
		uniqueId,
		attributes,
		childBlocks
	) {
		const desktopLayout = attributes.layout || { type: 'default' };
		const tabletLayout = getResolvedLayoutForDevice(
			attributes,
			'tablet'
		);
		const mobileLayout = getResolvedLayoutForDevice(
			attributes,
			'mobile'
		);

		const isGrid =
			desktopLayout.type === 'grid' ||
			tabletLayout.type === 'grid' ||
			mobileLayout.type === 'grid';

		if ( ! isGrid ) {
			return '';
		}

		let desktopCols = getGridColumnCount(
			desktopLayout.type === 'grid' ? desktopLayout : tabletLayout
		);
		let tabletCols =
			tabletLayout.type === 'grid'
				? getGridColumnCount( tabletLayout )
				: desktopCols;
		let mobileCols =
			mobileLayout.type === 'grid'
				? getGridColumnCount( mobileLayout )
				: tabletCols;

		const fromDesktop = resolveGridColumnCountFromChildWidths(
			childBlocks,
			'desktop'
		);
		const fromTablet = resolveGridColumnCountFromChildWidths(
			childBlocks,
			'tablet'
		);
		const fromMobile = resolveGridColumnCountFromChildWidths(
			childBlocks,
			'mobile'
		);

		if ( fromDesktop != null ) {
			desktopCols = fromDesktop;
		}

		if ( fromTablet != null ) {
			tabletCols = fromTablet;
		}

		if ( fromMobile != null ) {
			mobileCols = fromMobile;
		}

		let stackPlainGridOnMobile = false;
		const hasLayoutChild = ( childBlocks || [] ).some( function ( block ) {
			return block.name === 'bb/layout-div';
		} );

		if (
			desktopLayout.type === 'grid' &&
			fromMobile == null &&
			! hasLayoutChild &&
			desktopCols > 1 &&
			( childBlocks || [] ).length
		) {
			const mobileRaw = attributes.layoutMobile || {};
			const explicit =
				mobileRaw.columnCount !== undefined &&
				mobileRaw.columnCount !== null &&
				mobileRaw.columnCount !== '';

			if ( ! explicit || parseInt( mobileRaw.columnCount, 10 ) <= 1 ) {
				mobileCols = 1;
				stackPlainGridOnMobile = true;
			}
		}

		const inner = getLayoutDivInnerSelector( clientId, uniqueId );
		const tabletBp = PLUGIN_DEFAULTS.tabletBreakpoint || '782px';
		const mobileBp = PLUGIN_DEFAULTS.mobileBreakpoint || '480px';
		const rules = [];

		if ( tabletCols !== desktopCols || mobileCols !== tabletCols ) {
			rules.push(
				'@media (min-width:' +
					breakpointMinWidth( tabletBp ) +
					'){' +
					inner +
					'{grid-template-columns:repeat(' +
					desktopCols +
					',minmax(0,1fr))!important}}'
			);
		}

		if ( tabletCols !== desktopCols ) {
			rules.push(
				'@media (max-width:' +
					tabletBp +
					'){' +
					inner +
					'{grid-template-columns:repeat(' +
					tabletCols +
					',minmax(0,1fr))!important}}'
			);
		}

		if ( mobileCols !== tabletCols ) {
			let mobileMq =
				tabletCols === desktopCols ? tabletBp : mobileBp;
			if ( stackPlainGridOnMobile ) {
				mobileMq = mobileBp;
			}
			rules.push(
				'@media (max-width:' +
					mobileMq +
					'){' +
					inner +
					'{grid-template-columns:repeat(' +
					mobileCols +
					',minmax(0,1fr))!important}}'
			);
		}

		return rules.join( '\n' );
	}

	function getLayoutForDevice( attrs, device ) {
		return getResolvedLayoutForDevice( attrs, device );
	}

	function getLayoutAttrName( device ) {
		if ( device === 'tablet' ) {
			return 'layoutTablet';
		}
		if ( device === 'mobile' ) {
			return 'layoutMobile';
		}
		return 'layout';
	}

	function DeviceTabs( { device, setDevice } ) {
		return el(
			'div',
			{ className: 'bb-layout-div-device-tabs' },
			DEVICES.map( function ( d ) {
				return el( Button, {
					key: d.key,
					icon: d.icon,
					label: d.label,
					showTooltip: true,
					variant: device === d.key ? 'primary' : 'secondary',
					onClick: function () {
						setDevice( d.key );
						const editorStore = data.dispatch( 'core/editor' );
						if (
							editorStore &&
							typeof editorStore.setDeviceType === 'function'
						) {
							const map = {
								desktop: 'Desktop',
								tablet: 'Tablet',
								mobile: 'Mobile',
							};
							editorStore.setDeviceType( map[ d.key ] );
						}
					},
				} );
			} )
		);
	}

	const DOT_XS = [ 5, 8.5, 12, 15.5, 19 ];

	function createBlockIcon() {
		var dots = [];
		var i;

		for ( i = 0; i < DOT_XS.length; i++ ) {
			dots.push(
				el( 'circle', {
					key: 'dot-top-' + i,
					cx: DOT_XS[ i ],
					cy: 5,
					r: 1.1,
					fill: 'currentColor',
				} )
			);
		}

		for ( i = 0; i < DOT_XS.length; i++ ) {
			dots.push(
				el( 'circle', {
					key: 'dot-bottom-' + i,
					cx: DOT_XS[ i ],
					cy: 19,
					r: 1.1,
					fill: 'currentColor',
				} )
			);
		}

		return el(
			'svg',
			{
				xmlns: 'http://www.w3.org/2000/svg',
				viewBox: '0 0 24 24',
				width: 24,
				height: 24,
				'aria-hidden': true,
				focusable: false,
			},
			dots,
			el( 'rect', {
				x: 4,
				y: 8.5,
				width: 16,
				height: 7,
				rx: 1.5,
				fill: 'none',
				stroke: 'currentColor',
				strokeWidth: 1.75,
			} ),
			el( 'path', {
				d: 'M12 8.5v7',
				fill: 'none',
				stroke: 'currentColor',
				strokeWidth: 1.75,
			} )
		);
	}

	function createLayoutDivInnerBlock(
		childWidthDesktop,
		parentLayoutKey,
		options
	) {
		const opts = options || {};
		const attrs = {
			uniqueId: generateUniqueId(),
			contentWidthMode: 'full',
			bbAutoSpacingRole: 'leaf',
		};

		if ( opts.layout ) {
			attrs.layout = opts.layout;
		}

		if ( childWidthDesktop ) {
			attrs.childWidthDesktop = childWidthDesktop;
		}

		if ( Object.prototype.hasOwnProperty.call( opts, 'childWidthMobile' ) ) {
			if ( opts.childWidthMobile ) {
				attrs.childWidthMobile = opts.childWidthMobile;
			}
		} else if (
			parentLayoutKey === 'flex-row' ||
			parentLayoutKey === 'flex-column' ||
			parentLayoutKey === 'grid'
		) {
			// Quick layout / grid columns: bake mobile 100% so columns stack on small screens.
			attrs.childWidthMobile = '100%';
		}

		const target = computeTargetAutoSpacing(
			false,
			parentLayoutKey || '',
			attrs,
			!! parentLayoutKey
		);

		attrs.style = {
			spacing: applyTargetSpacingToBox( {}, target ),
		};

		return createBlock( 'bb/layout-div', attrs );
	}

	function renderPresetBars( bars ) {
		return el(
			'span',
			{
				className: 'bb-layout-div-preset-chip__bars',
				'aria-hidden': true,
			},
			bars.map( function ( bar, index ) {
				const isFlex = bar && typeof bar === 'object' && bar.flex;
				const size = isFlex ? bar.size : bar;

				return el( 'span', {
					key: index,
					className:
						'bb-layout-div-preset-chip__bar' +
						( isFlex
							? ' bb-layout-div-preset-chip__bar--flex'
							: '' ),
					style: { flex: String( size ) + ' 1 0' },
				} );
			} )
		);
	}

	function renderLayoutPresetsPanel( options ) {
		const {
			showRowPresets,
			showStackedPresets,
			stackedSectionCount,
			setStackedSectionCount,
			onApplyRowPreset,
			onApplyStackedPreset,
		} = options;

		if ( ! showRowPresets && ! showStackedPresets ) {
			return null;
		}

		return el(
			'div',
			{ className: 'bb-layout-div-presets' },
			el(
				'p',
				{ className: 'bb-layout-div-field-label' },
				__( 'Quick layout', 'insight-flex-layout-section' )
			),
			showRowPresets
				? el(
						Fragment,
						null,
						el(
							'p',
							{ className: 'bb-layout-div-help' },
							__(
								'Adds nested sections with preset column widths. Percentage splits (50/50, 70/30) scale together. 50/flex and 30/flex start from that share of this section’s content width in px — then you can set your own fixed width (px, rem, or em, not %). Mobile 100% is filled so columns stack on small screens.',
								'insight-flex-layout-section'
							)
						),
						el(
							'div',
							{
								className: 'bb-layout-div-preset-chips',
								role: 'group',
								'aria-label': __(
									'Row layout presets',
									'insight-flex-layout-section'
								),
							},
							ROW_LAYOUT_PRESETS.map( function ( preset ) {
								return el(
									Button,
									{
										key: preset.key,
										className: 'bb-layout-div-preset-chip',
										variant: 'secondary',
										onClick: function () {
											onApplyRowPreset( preset );
										},
										'aria-label': preset.label,
									},
									renderPresetBars( preset.bars ),
									el(
										'span',
										{
											className:
												'bb-layout-div-preset-chip__label',
										},
										preset.label
									)
								);
							} )
						)
				  )
				: null,
			showStackedPresets
				? el(
						'div',
						{ className: 'bb-layout-div-presets-stacked' },
						el(
							'p',
							{
								className:
									'bb-layout-div-field-label bb-layout-div-field-label--sub',
							},
							__( 'Stacked sections', 'insight-flex-layout-section' )
						),
						el(
							'p',
							{ className: 'bb-layout-div-help' },
							__(
								'Edit multiple topics in one section with a shared background. Switches to Flex column and adds nested sections.',
								'insight-flex-layout-section'
							)
						),
						el(
							'div',
							{
								className:
									'bb-layout-div-presets-stacked__controls',
							},
							el( SelectControl, {
								label: __( 'Sections', 'insight-flex-layout-section' ),
								value: String( stackedSectionCount ),
								options: STACKED_SECTION_COUNTS.map( function (
									count
								) {
									return {
										label: String( count ),
										value: String( count ),
									};
								} ),
								onChange: function ( value ) {
									setStackedSectionCount(
										parseInt( value, 10 ) || 2
									);
								},
							} ),
							el(
								Button,
								{
									variant: 'secondary',
									className:
										'bb-layout-div-presets-stacked__button',
									onClick: onApplyStackedPreset,
								},
								__( 'Add stacked sections', 'insight-flex-layout-section' )
							)
						)
				  )
				: null
		);
	}

	if ( blocks.getCategories && blocks.setCategories ) {
		var registeredCategories = blocks.getCategories() || [];
		var hasWpinsightCategory = false;
		var categoryIndex;
		for ( categoryIndex = 0; categoryIndex < registeredCategories.length; categoryIndex++ ) {
			if (
				registeredCategories[ categoryIndex ] &&
				registeredCategories[ categoryIndex ].slug === 'wpinsight'
			) {
				hasWpinsightCategory = true;
				break;
			}
		}
		if ( ! hasWpinsightCategory ) {
			blocks.setCategories(
				[
					{
						slug: 'wpinsight',
						title: 'WPInsight',
					},
				].concat( registeredCategories )
			);
		}
	}

	registerBlockType( 'bb/layout-div', {
		title: __( 'Insight Flex Layout Section', 'insight-flex-layout-section' ),
		category: 'wpinsight',
		icon: createBlockIcon,
		edit: function Edit( {
			attributes,
			setAttributes,
			clientId,
			isSelected,
		} ) {
			const [ device, setDevice ] = useState( 'desktop' );
			const [ stackedSectionCount, setStackedSectionCount ] =
				useState( 2 );
			const [ gridStackOnMobile, setGridStackOnMobile ] = useState( true );
			const [ pendingFlexPreset, setPendingFlexPreset ] = useState( null );
			const [ flexPresetPx, setFlexPresetPx ] = useState( '350' );
			const [ innerStylesModalOpen, setInnerStylesModalOpen ] =
				useState( false );
			const [ innerDraftBg, setInnerDraftBg ] = useState( undefined );
			const [ innerDraftBorder, setInnerDraftBorder ] =
				useState( undefined );
			const [ innerDraftRadius, setInnerDraftRadius ] =
				useState( undefined );
			const autoPaddingTargetRef = useRef( '' );
			// Manual inserter children start without uniqueId; quick/grid helpers set it upfront.
			const isFreshManualInsertRef = useRef( ! attributes.uniqueId );

			const { insertBlocks, updateBlockAttributes, selectBlock } = useDispatch(
				'core/block-editor'
			);

			const { hasSelectedInnerBlock } = useSelect(
				function ( select ) {
					return {
						hasSelectedInnerBlock: select(
							'core/block-editor'
						).hasSelectedInnerBlock( clientId ),
					};
				},
				[ clientId ]
			);

			const {
				uniqueId,
				contentWidthMode,
				customContentWidthDesktop,
				customContentWidthTablet,
				customContentWidthMobile,
				layout,
				layoutTablet,
				layoutMobile,
				linkUrl,
				linkTarget,
				linkRel,
				hideOnDesktop,
				hideOnTablet,
				hideOnMobile,
				gapVertical,
				gapHorizontal,
				bbAutoSpacingRole,
				removeHorizontalPadding,
				compensateRootPadding,
				childWidthDesktop,
				childWidthTablet,
				childWidthMobile,
				childOrderMobile,
				minHeightDesktop,
				minHeightTablet,
				minHeightMobile,
			} = attributes;

			const childBlocks = useSelect(
				function ( select ) {
					return select( 'core/block-editor' ).getBlocks( clientId );
				},
				[ clientId ]
			);

			const editorColors = useSelect( function ( select ) {
				const settings = select( 'core/block-editor' ).getSettings();
				return settings?.colors || [];
			}, [] );

			const isEmpty = ! layoutDivHasInnerBlocks( childBlocks );
			// Empty sections always show the appender so List-view / canvas drops
			// have a hit target; with children keep the previous selected-only behaviour.
			const showAppender =
				isEmpty || ( isSelected && ! hasSelectedInnerBlock );

			const childBlockSignature = childBlocks
				.map( function ( block ) {
					const attrs = block.attributes || {};
					return (
						block.clientId +
						':' +
						block.name +
						':' +
						( attrs.childWidthDesktop || '' ) +
						':' +
						( attrs.childWidthTablet || '' ) +
						':' +
						( attrs.childWidthMobile || '' ) +
						':' +
						( attrs.hideOnDesktop ? '1' : '0' ) +
						':' +
						( attrs.hideOnTablet ? '1' : '0' ) +
						':' +
						( attrs.hideOnMobile ? '1' : '0' ) +
						':' +
						( blockHasBackground( attrs ) ? '1' : '0' )
					);
				} )
				.join( '|' );

			const wpEditorDevice = useSelect( function ( select ) {
				const editorSelect = select( 'core/editor' );
				if (
					editorSelect &&
					typeof editorSelect.getDeviceType === 'function'
				) {
					return editorSelect.getDeviceType();
				}
				return 'Desktop';
			}, [] );

			const previewDevice = mapEditorDeviceType( wpEditorDevice );

			const layoutParentContext = useSelect(
				function ( select ) {
					const parents = select( 'core/block-editor' ).getBlockParents(
						clientId,
						true
					);

					for ( let i = parents.length - 1; i >= 0; i-- ) {
						const parent = select( 'core/block-editor' ).getBlock(
							parents[ i ]
						);
						if ( parent && parent.name === 'bb/layout-div' ) {
							const parentLayout = getResolvedLayoutForDevice(
								parent.attributes,
								device
							);
							const parentPreviewLayout = getResolvedLayoutForDevice(
								parent.attributes,
								previewDevice
							);
							const parentPreviewLayoutKey =
								layoutKeyFromObject( parentPreviewLayout );
							const parentChildBlocks = select(
								'core/block-editor'
							).getBlocks( parents[ i ] );
							const flexRowChildren = parentChildBlocks
								.filter( function ( block ) {
									return block.name === 'bb/layout-div';
								} )
								.map( function ( block ) {
									return {
										width: resolveChildWidthForDevice(
											block.attributes || {},
											previewDevice
										),
									};
								} );
							return {
								isNestedInLayoutDiv: true,
								parentLayoutKey:
									layoutKeyFromObject( parentLayout ),
								parentPreviewLayoutKey: parentPreviewLayoutKey,
								parentFlexRowHasChildWidth:
									parentPreviewLayoutKey === 'flex-row' &&
									flexRowChildren.some( function ( child ) {
										return !! child.width;
									} ),
								flexRowPercentGrowRatio:
									parentPreviewLayoutKey === 'flex-row' &&
									flexRowPercentagesUseGrowRatio(
										flexRowChildren
									),
								isChildOfFlexRow:
									layoutKeyFromObject( parentLayout ) ===
									'flex-row',
								isChildOfFlexRowAtPreview:
									parentPreviewLayoutKey === 'flex-row',
								parentSupportsChildWidth:
									parentSupportsChildWidth(
										layoutKeyFromObject( parentLayout )
									),
								parentSupportsChildOrder:
									parentSupportsChildOrder(
										layoutKeyFromObject( parentLayout )
									),
								parentContentWidthMode:
									parent.attributes.contentWidthMode ||
									'theme',
							};
						}
					}

					return {
						isNestedInLayoutDiv: false,
						parentLayoutKey: '',
						parentPreviewLayoutKey: '',
						parentFlexRowHasChildWidth: false,
						flexRowPercentGrowRatio: false,
						isChildOfFlexRow: false,
						isChildOfFlexRowAtPreview: false,
						parentSupportsChildWidth: false,
						parentSupportsChildOrder: false,
						parentContentWidthMode: '',
					};
				},
				[ clientId, device, previewDevice ]
			);

			useEffect( function () {
				const updates = {};
				if ( ! uniqueId ) {
					updates.uniqueId = generateUniqueId();
				}
				if ( ! layout || ! layout.type ) {
					updates.layout = { type: 'default' };
				}
				if (
					! minHeightDesktop &&
					attributes.style?.dimensions?.minHeight
				) {
					updates.minHeightDesktop = normalizeSizeInputOnBlur(
						attributes.style.dimensions.minHeight
					);
				}

				if ( Object.keys( updates ).length ) {
					setAttributes( updates );
				}
			}, [] );

			useEffect(
				function () {
					const currentSpacing = attributes.style?.spacing || {};
					const hasLayoutDivChild = childBlocks.some( function ( block ) {
						return block.name === 'bb/layout-div';
					} );
					const targetRole = hasLayoutDivChild ? 'container' : 'leaf';
					const target = computeTargetAutoSpacing(
						hasLayoutDivChild,
						layoutParentContext.parentLayoutKey,
						attributes,
						layoutParentContext.isNestedInLayoutDiv
					);
					const marginDiffers = ! marginEquals(
						currentSpacing.margin,
						target.margin
					);
					const paddingDiffers = ! paddingEquals(
						currentSpacing.padding,
						target.padding
					);
					const usesAutoPadding = shouldAutoManageSpacing( attributes );
					const targetPaddingKey = getPaddingTargetKey( target.padding );
					const autoPaddingTargetChanged =
						autoPaddingTargetRef.current !== targetPaddingKey;
					autoPaddingTargetRef.current = targetPaddingKey;
					const updates = {};
					let nextSpacing = null;
					let effectiveSpacingRole = bbAutoSpacingRole;

					// Fix blocks incorrectly marked custom with no manual spacing.
					if (
						effectiveSpacingRole === 'custom' &&
						! hasExplicitMarginValues( attributes ) &&
						! hasExplicitPaddingValues( attributes )
					) {
						effectiveSpacingRole = targetRole;
						updates.bbAutoSpacingRole = targetRole;
					}

					const usesAutoMargin = effectiveSpacingRole !== 'custom';

					function ensureNextSpacing() {
						if ( ! nextSpacing ) {
							nextSpacing = Object.assign( {}, currentSpacing );
						}
					}

					if (
						hasExplicitMarginValues( attributes ) &&
						marginDiffers &&
						effectiveSpacingRole !== 'custom'
					) {
						updates.bbAutoSpacingRole = 'custom';
					}

					if (
						effectiveSpacingRole === 'custom' &&
						! marginDiffers &&
						! hasExplicitMarginValues( attributes ) &&
						! hasExplicitPaddingValues( attributes )
					) {
						updates.bbAutoSpacingRole = targetRole;
					}

					if (
						usesAutoMargin &&
						! marginDiffers &&
						effectiveSpacingRole !== targetRole
					) {
						updates.bbAutoSpacingRole = targetRole;
					}

					if (
						usesAutoPadding &&
						paddingDiffers &&
						effectiveSpacingRole !== 'custom'
					) {
						if ( autoPaddingTargetChanged ) {
							ensureNextSpacing();
							if ( target.padding ) {
								nextSpacing.padding = target.padding;
							} else {
								delete nextSpacing.padding;
							}
						} else {
							updates.bbAutoSpacingRole = 'custom';
						}
					}

					if (
						! usesAutoPadding &&
						autoPaddingTargetChanged &&
						paddingDiffers
					) {
						ensureNextSpacing();
						if ( target.padding ) {
							nextSpacing.padding = target.padding;
						} else {
							delete nextSpacing.padding;
						}
						updates.bbAutoSpacingRole = targetRole;
					}

					if (
						usesAutoMargin &&
						marginDiffers &&
						! hasExplicitMarginValues( attributes )
					) {
						ensureNextSpacing();
						if ( target.margin ) {
							nextSpacing.margin = target.margin;
						} else {
							delete nextSpacing.margin;
						}
					}

					if ( nextSpacing ) {
						updates.style = Object.assign( {}, attributes.style || {}, {
							spacing: nextSpacing,
						} );
					}

					if ( Object.keys( updates ).length ) {
						setAttributes( updates );
					}
				},
				[
					childBlockSignature,
					bbAutoSpacingRole,
					layoutParentContext.parentLayoutKey,
					layoutParentContext.isNestedInLayoutDiv,
					PLUGIN_DEFAULTS.defaultPadding,
					PLUGIN_DEFAULTS.defaultMargin,
					attributes.align,
					attributes.compensateRootPadding,
					attributes.backgroundColor,
					attributes.gradient,
					attributes.style?.color?.background,
					attributes.style?.background?.backgroundImage,
					attributes.style?.spacing?.margin?.top,
					attributes.style?.spacing?.margin?.bottom,
					attributes.style?.spacing?.padding?.top,
					attributes.style?.spacing?.padding?.right,
					attributes.style?.spacing?.padding?.bottom,
					attributes.style?.spacing?.padding?.left,
				]
			);

			useEffect(
				function () {
					if ( ! layoutParentContext.isNestedInLayoutDiv ) {
						return;
					}

					const parentKey = layoutParentContext.parentLayoutKey;

					if (
						contentWidthMode === 'theme' &&
						( parentKey === 'flex-row' || parentKey === 'grid' )
					) {
						setAttributes( { contentWidthMode: 'full' } );
					}
				},
				[
					layoutParentContext.isNestedInLayoutDiv,
					layoutParentContext.parentLayoutKey,
					contentWidthMode,
				]
			);

			// Manual child insert into flex-row/grid: bake mobile 100% (same as quick layout).
			// Skip blocks created by presets (they already have uniqueId) so Grid "Stack on mobile" off stays empty.
			useEffect(
				function () {
					if ( ! isFreshManualInsertRef.current ) {
						return;
					}

					if ( ! layoutParentContext.isNestedInLayoutDiv ) {
						isFreshManualInsertRef.current = false;
						return;
					}

					const parentKey = layoutParentContext.parentLayoutKey;

					if ( ! parentKey ) {
						return;
					}

					isFreshManualInsertRef.current = false;

					if ( parentKey !== 'flex-row' && parentKey !== 'grid' ) {
						return;
					}

					if (
						storeSizeInput( childWidthMobile || '' ).trim()
					) {
						return;
					}

					setAttributes( { childWidthMobile: '100%' } );
				},
				[
					layoutParentContext.isNestedInLayoutDiv,
					layoutParentContext.parentLayoutKey,
					childWidthMobile,
				]
			);

			const editingLayout = getResolvedLayoutForDevice(
				attributes,
				device
			);
			const previewLayout = getResolvedLayoutForDevice(
				attributes,
				previewDevice
			);
			const activeLayoutKey = layoutKeyFromObject( editingLayout );
			const previewLayoutKey = layoutKeyFromObject( previewLayout );
			const layoutAttr = getLayoutAttrName( device );
			const innerWidthStyle = getInnerWidthStyle( attributes );

			const innerLayoutStyle = useMemo(
				function () {
					return getInnerEditorLayoutStyle( previewLayout );
				},
				[
					previewLayoutKey,
					previewLayout?.type,
					previewLayout?.orientation,
					previewLayout?.flexWrap,
					previewLayout?.reverse,
					previewLayout?.justifyContent,
					previewLayout?.verticalAlignment,
					previewLayout?.columnCount,
				]
			);

			const innerGapStyle = useMemo(
				function () {
					return getEditorGapInlineStyle( attributes, previewLayout );
				},
				[
					gapVertical,
					gapHorizontal,
					previewLayoutKey,
					previewLayout?.type,
					previewLayout?.orientation,
					previewLayout?.flexWrap,
				]
			);

			const editorGridColumnsCss = useMemo(
				function () {
					return (
						buildEditorGridColumnsCss(
							clientId,
							uniqueId,
							attributes,
							childBlocks
						) +
						buildEditorGridVisibleColumnCss(
							clientId,
							uniqueId,
							attributes,
							childBlocks
						)
					);
				},
				[
					clientId,
					uniqueId,
					layout,
					layoutTablet,
					layoutMobile,
					childBlockSignature,
				]
			);

			const editorChildFlexWidthCss = useMemo(
				function () {
					return buildEditorChildFlexWidthCss(
						clientId,
						uniqueId,
						childBlocks,
						attributes,
						previewDevice
					);
				},
				[
					clientId,
					uniqueId,
					childBlockSignature,
					layout,
					layoutTablet,
					layoutMobile,
					attributes,
					previewDevice,
				]
			);

			const editorNestedChildSlotCss = useMemo(
				function () {
					return buildEditorNestedChildSlotCss(
						clientId,
						uniqueId,
						childBlocks,
						attributes,
						previewDevice
					);
				},
				[
					clientId,
					uniqueId,
					childBlockSignature,
					layout,
					layoutTablet,
					layoutMobile,
					previewDevice,
				]
			);

			const editorChildMarginResetCss = useMemo(
				function () {
					return buildEditorChildMarginResetCss(
						clientId,
						uniqueId,
						previewLayout
					);
				},
				[
					clientId,
					uniqueId,
					previewLayoutKey,
				]
			);

			const editorStretchChildCss = useMemo(
				function () {
					return (
						buildEditorStretchChildCss(
							clientId,
							uniqueId,
							previewLayout
						) +
						buildEditorResponsiveStretchCss(
							clientId,
							uniqueId,
							attributes
						)
					);
				},
				[
					clientId,
					uniqueId,
					previewLayoutKey,
					previewLayout?.verticalAlignment,
					layout,
					layoutTablet,
					layoutMobile,
				]
			);

			const editorPushLastToBottomCss = useMemo(
				function () {
					return (
						buildEditorPushLastToBottomCss(
							clientId,
							uniqueId,
							previewLayout
						) +
						buildEditorResponsivePushLastToBottomCss(
							clientId,
							uniqueId,
							attributes
						) +
						buildEditorGridPushLastInCellsCss(
							clientId,
							uniqueId,
							previewLayout
						) +
						buildEditorResponsiveGridPushLastInCellsCss(
							clientId,
							uniqueId,
							attributes
						)
					);
				},
				[
					clientId,
					uniqueId,
					previewLayoutKey,
					previewLayout?.justifyContent,
					previewLayout?.pushLastInCells,
					layout,
					layoutTablet,
					layoutMobile,
				]
			);

			const editorFlexWrapCss = useMemo(
				function () {
					return buildEditorFlexWrapCss(
						clientId,
						uniqueId,
						previewLayout
					);
				},
				[
					clientId,
					uniqueId,
					previewLayoutKey,
					previewLayout?.flexWrap,
				]
			);

			const editorGapCss = useMemo(
				function () {
					return buildEditorGapCss(
						clientId,
						uniqueId,
						attributes,
						previewLayout
					);
				},
				[
					clientId,
					uniqueId,
					gapVertical,
					gapHorizontal,
					previewLayoutKey,
					previewLayout?.type,
					previewLayout?.orientation,
					previewLayout?.flexWrap,
				]
			);

			const editorSelfOrderCss = useMemo(
				function () {
					if ( ! layoutParentContext.parentSupportsChildOrder ) {
						return '';
					}

					return buildEditorSelfOrderCss(
						clientId,
						uniqueId,
						childOrderMobile,
						previewDevice,
						PLUGIN_DEFAULTS.mobileBreakpoint || '480px'
					);
				},
				[
					clientId,
					uniqueId,
					childOrderMobile,
					previewDevice,
					layoutParentContext.parentSupportsChildOrder,
				]
			);

			const editorBlockWrapperCss = useMemo(
				function () {
					return buildEditorBlockWrapperCss(
						clientId,
						attributes,
						layoutParentContext,
						previewDevice,
						childBlocks
					);
				},
				[
					clientId,
					layoutParentContext.isNestedInLayoutDiv,
					layoutParentContext.parentPreviewLayoutKey,
					layoutParentContext.parentFlexRowHasChildWidth,
					layoutParentContext.flexRowPercentGrowRatio,
					childWidthDesktop,
					childWidthTablet,
					childWidthMobile,
					previewDevice,
					childBlockSignature,
					minHeightDesktop,
					minHeightTablet,
					minHeightMobile,
				]
			);

			const editorCustomWidthCss = useMemo(
				function () {
					return buildEditorCustomWidthCss(
						clientId,
						uniqueId,
						attributes
					);
				},
				[
					clientId,
					uniqueId,
					contentWidthMode,
					customContentWidthDesktop,
					customContentWidthTablet,
					customContentWidthMobile,
				]
			);

			const editorAutoPaddingCss = useMemo(
				function () {
					return (
						buildEditorAutoPaddingCss(
							clientId,
							uniqueId,
							attributes,
							childBlocks,
							layoutParentContext.parentLayoutKey
						) +
						buildEditorRootPaddingCompensationCss(
							clientId,
							uniqueId,
							attributes,
							layoutParentContext.isNestedInLayoutDiv
						) +
						buildEditorRemoveHorizontalPaddingCss(
							clientId,
							uniqueId,
							attributes,
							layoutParentContext.isNestedInLayoutDiv
						)
					);
				},
				[
					clientId,
					uniqueId,
					attributes,
					childBlockSignature,
					layoutParentContext.parentLayoutKey,
					layoutParentContext.isNestedInLayoutDiv,
				]
			);

			const editorAlignBreakoutCss = useMemo(
				function () {
					return buildEditorTopLevelAlignBreakoutCss(
						clientId,
						uniqueId,
						attributes,
						layoutParentContext.isNestedInLayoutDiv
					);
				},
				[
					clientId,
					uniqueId,
					attributes.align,
					attributes.compensateRootPadding,
					attributes.contentWidthMode,
					layoutParentContext.isNestedInLayoutDiv,
				]
			);

			const editorScopedCss =
				editorBlockWrapperCss +
				editorGridColumnsCss +
				editorNestedChildSlotCss +
				editorChildMarginResetCss +
				editorStretchChildCss +
				editorFlexWrapCss +
				editorGapCss +
				editorChildFlexWidthCss +
				editorSelfOrderCss +
				editorCustomWidthCss +
				editorPushLastToBottomCss +
				editorAutoPaddingCss +
				editorAlignBreakoutCss;

			const scopedStyleRef = useRef( null );

			useLayoutEffect(
				function () {
					if ( scopedStyleRef.current ) {
						scopedStyleRef.current.textContent =
							editorScopedCss || '';
						syncEntryContentWrapPadding(
							scopedStyleRef.current.ownerDocument
						);
					}
				},
				[ editorScopedCss ]
			);

			const rawBlockProps = useBlockProps( {
				className: [
					'bb-layout-div',
					isEmpty ? 'bb-layout-div--is-empty' : '',
					layoutParentContext.isNestedInLayoutDiv
						? 'bb-layout-div--nested-section'
						: '',
					layoutParentContext.isNestedInLayoutDiv && isEmpty
						? 'bb-layout-div--nested-empty'
						: '',
					linkUrl ? 'is-linked' : '',
					hideOnDesktop ? 'bb-layout-div--hide-desktop' : '',
					hideOnTablet ? 'bb-layout-div--hide-tablet' : '',
					hideOnMobile ? 'bb-layout-div--hide-mobile' : '',
					! layoutParentContext.isNestedInLayoutDiv &&
					compensateRootPadding !== false &&
					contentWidthMode !== 'full'
						? 'bb-layout-div--compensate-root-pad'
						: '',
					PLUGIN_DEFAULTS.respectEntryContentWrap &&
					! layoutParentContext.isNestedInLayoutDiv &&
					compensateRootPadding !== false &&
					contentWidthMode !== 'full'
						? 'bb-layout-div--respect-entry-wrap'
						: '',
				]
					.filter( Boolean )
					.join( ' ' ),
				'data-bb-editor-id': clientId,
				'data-bb-id': uniqueId || undefined,
				'data-bb-layout': previewLayoutKey,
				'data-bb-columns':
					previewLayoutKey === 'grid'
						? String( previewLayout?.columnCount || 2 )
						: undefined,
			} );

			const split = splitLayoutClasses( rawBlockProps.className );

			const outerStyle = Object.assign( {}, rawBlockProps.style || {} );
			const usesAutoMargin = shouldAutoManageSpacing( attributes );
			const usesAutoPadding = shouldAutoManageSpacing( attributes );

			if ( usesAutoMargin ) {
				delete outerStyle.margin;
				delete outerStyle.marginTop;
				delete outerStyle.marginBottom;
				delete outerStyle.marginBlockStart;
				delete outerStyle.marginBlockEnd;
				Object.assign(
					outerStyle,
					getResolvedWrapperMarginStyle(
						attributes,
						childBlocks,
						layoutParentContext.parentLayoutKey
					)
				);
			} else {
				Object.assign(
					outerStyle,
					getCustomWrapperMarginStyle( attributes )
				);
			}

			if ( usesAutoPadding ) {
				delete outerStyle.padding;
				delete outerStyle.paddingTop;
				delete outerStyle.paddingRight;
				delete outerStyle.paddingBottom;
				delete outerStyle.paddingLeft;
				Object.assign(
					outerStyle,
					getResolvedWrapperPaddingStyle(
						attributes,
						childBlocks,
						layoutParentContext.parentLayoutKey
					)
				);
			} else {
				Object.assign(
					outerStyle,
					omitCompensatedHorizontalPadding(
						paddingBoxToStyle( attributes.style?.spacing?.padding ),
						attributes,
						layoutParentContext.isNestedInLayoutDiv
					)
				);
			}

			if ( removeHorizontalPadding ) {
				if (
					shouldApplyRootPaddingCompensation(
						attributes,
						layoutParentContext.isNestedInLayoutDiv
					)
				) {
					// L/R owned by buildEditorRootPaddingCompensationCss().
					delete outerStyle.paddingLeft;
					delete outerStyle.paddingRight;
				} else {
					outerStyle.paddingLeft = '0';
					outerStyle.paddingRight = '0';
				}
			}

			const editorMinHeightStyle = getEditorMinHeightStyle(
				attributes,
				previewDevice
			);
			const editorInnerMinHeightStyle = getEditorInnerMinHeightStyle(
				attributes,
				previewDevice
			);

			Object.assign( outerStyle, editorMinHeightStyle );

			const outerProps = Object.assign( {}, rawBlockProps, {
				className: split.outer,
				style: outerStyle,
			} );

			const innerClassName = [
				'bb-layout-div__inner',
				'bb-layout-div__inner--' + contentWidthMode,
				layoutClassesFromAttr( previewLayout ),
			]
				.filter( Boolean )
				.join( ' ' );

			const innerBlocksProps = useInnerBlocksProps(
				{
					className: innerClassName,
					style: Object.assign(
						{},
						innerWidthStyle,
						innerLayoutStyle,
						innerGapStyle,
						editorInnerMinHeightStyle
					),
				},
				{
					allowedBlocks: ALLOWED_BLOCKS,
					templateLock: false,
					renderAppender: showAppender
						? InnerBlocks.ButtonBlockAppender
						: false,
				}
			);

			const hasLink = Boolean( linkUrl );

			function setDeviceLayout( partial ) {
				const current = getResolvedLayoutForDevice(
					attributes,
					device
				);
				const next = Object.assign( {}, current, partial );

				if (
					partial.columnCount != null &&
					( current.type === 'grid' || partial.columnCount )
				) {
					next.type = 'grid';
				}

				setAttributes( { [ layoutAttr ]: next } );
			}

			function setLayoutType( key ) {
				setAttributes( {
					[ layoutAttr ]: layoutFromKey( key, editingLayout ),
				} );
			}

			const canShowLayoutPresets =
				device === 'desktop' && childBlocks.length === 0;

			function suggestedFlexPresetWidth( preset ) {
				return getSuggestedFixedColumnWidth(
					attributes,
					clientId,
					preset?.fixedPercent || 50
				);
			}

			function applyRowLayoutPreset( preset, fixedWidth ) {
				if ( preset.needsFixedPx && ! fixedWidth ) {
					setFlexPresetPx( suggestedFlexPresetWidth( preset ) );
					setPendingFlexPreset( preset );
					return;
				}

				const widths = preset.needsFixedPx
					? [
							normalizeFixedColumnWidth(
								fixedWidth,
								suggestedFlexPresetWidth( preset )
							),
							'',
					  ]
					: preset.widths;
				const blocks = widths.map( function ( width ) {
					return createLayoutDivInnerBlock( width, 'flex-row' );
				} );
				const nextLayout = Object.assign(
					{},
					layoutFromKey( 'flex-row', editingLayout ),
					{ verticalAlignment: 'stretch' }
				);

				if (
					activeLayoutKey !== 'flex-row' ||
					editingLayout?.verticalAlignment !== 'stretch'
				) {
					setAttributes( { layout: nextLayout } );
				}

				insertBlocks( blocks, 0, clientId );
			}

			function applyStackedLayoutPreset() {
				const count = Math.min(
					6,
					Math.max(
						2,
						parseInt( stackedSectionCount, 10 ) || 2
					)
				);
				const blocks = [];

				for ( let i = 0; i < count; i++ ) {
					blocks.push(
						createLayoutDivInnerBlock( '', 'flex-column' )
					);
				}

				setAttributes( {
					layout: layoutFromKey( 'flex-column', editingLayout ),
				} );
				insertBlocks( blocks, 0, clientId );
			}

			function applyGridColumnSections() {
				const columns = Math.min(
					12,
					Math.max(
						1,
						parseInt( editingLayout?.columnCount, 10 ) || 2
					)
				);
				const blocks = [];

				for ( let i = 0; i < columns; i++ ) {
					blocks.push(
						createLayoutDivInnerBlock( '', 'grid', {
							layout: { type: 'default' },
							childWidthMobile: gridStackOnMobile ? '100%' : '',
						} )
					);
				}

				insertBlocks( blocks, childBlocks.length, clientId );
			}

			function openInnerStylesModal() {
				// Blank drafts: only values the user fills are applied on Apply.
				// Do not seed from the first child (that looked like overwriting everything).
				setInnerDraftBg( undefined );
				setInnerDraftBorder( undefined );
				setInnerDraftRadius( undefined );
				setInnerStylesModalOpen( true );
			}

			function applyInnerStylesToChildren() {
				// Pro only. Free keeps child style supports so a save does not wipe data.
				return;
				const applyBackground = hasFilledBackgroundDraft( innerDraftBg );
				const applyBorder = hasFilledBorderDraft( innerDraftBorder );
				const applyRadius = hasFilledRadiusDraft( innerDraftRadius );

				// Nothing filled = nothing applied = nothing overwritten.
				if ( ! applyBackground && ! applyBorder && ! applyRadius ) {
					setInnerStylesModalOpen( false );
					return;
				}

				const leafSections = collectLeafLayoutDivBlocks( childBlocks );

				leafSections.forEach( function ( block ) {
					const nextAttributes = {
						style: mergeInnerVisualStyle(
							block.attributes.style,
							{
								background: innerDraftBg,
								border: innerDraftBorder,
								radius: innerDraftRadius,
							},
							{
								applyBackground: applyBackground,
								applyBorder: applyBorder,
								applyRadius: applyRadius,
							}
						),
					};

					if ( applyBackground ) {
						nextAttributes.backgroundColor = undefined;
					}

					updateBlockAttributes( block.clientId, nextAttributes );
				} );

				setInnerStylesModalOpen( false );
			}

			return el(
				Fragment,
				null,
				pendingFlexPreset
					? el(
							Modal,
							{
								title: __(
									'Fixed column width',
									'insight-flex-layout-section'
								),
								onRequestClose: function () {
									setPendingFlexPreset( null );
								},
								className: 'bb-layout-div-flex-preset-modal',
								size: 'small',
							},
							el(
								'p',
								{ className: 'bb-layout-div-help' },
								sprintf(
									/* translators: 1: percentage (e.g. 50), 2: parent content width in px */
									__(
										'Start value is %1$s%% of this section’s content width (%2$spx). Set your own fixed width in px, rem, or em — not %%. The second section fills the rest. Both stack on mobile.',
										'insight-flex-layout-section'
									),
									String(
										pendingFlexPreset.fixedPercent || 50
									),
									String(
										getParentContentWidthPx(
											attributes,
											clientId
										)
									)
								)
							),
							el( TextControl, {
								label: __(
									'Width of the first section',
									'insight-flex-layout-section'
								),
								value: flexPresetPx,
								placeholder: suggestedFlexPresetWidth(
									pendingFlexPreset
								),
								onChange: setFlexPresetPx,
								onKeyDown: function ( event ) {
									if ( event.key === 'Enter' ) {
										event.preventDefault();
										applyRowLayoutPreset(
											pendingFlexPreset,
											flexPresetPx
										);
										setPendingFlexPreset( null );
									}
								},
							} ),
							el(
								'div',
								{
									className:
										'bb-layout-div-flex-preset-modal__actions',
								},
								el(
									Button,
									{
										variant: 'tertiary',
										onClick: function () {
											setPendingFlexPreset( null );
										},
									},
									__( 'Cancel', 'insight-flex-layout-section' )
								),
								el(
									Button,
									{
										variant: 'primary',
										onClick: function () {
											applyRowLayoutPreset(
												pendingFlexPreset,
												flexPresetPx
											);
											setPendingFlexPreset( null );
										},
									},
									__( 'Apply', 'insight-flex-layout-section' )
								)
							)
					  )
					: null,
				el(
					BlockControls,
					null,
					hasLink
						? el(
								ToolbarGroup,
								null,
								el( ToolbarButton, {
									icon: 'admin-links',
									title: __( 'Edit link', 'insight-flex-layout-section' ),
									isPressed: true,
									onClick: function () {},
								} )
						  )
						: null
				),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Layout settings', 'insight-flex-layout-section' ), initialOpen: true },
						el( DeviceTabs, { device: device, setDevice: setDevice } ),
						device !== 'desktop'
							? el(
									'p',
									{ className: 'bb-layout-div-help' },
									device === 'tablet'
										? __(
												'Tablet overrides desktop. Leave Flow to inherit desktop layout.',
												'insight-flex-layout-section'
										  )
										: __(
												'Mobile overrides tablet/desktop. Set Flex column to stack items.',
												'insight-flex-layout-section'
										  )
							  )
							: null,
						el(
							'div',
							{
								className:
									'bb-layout-div-field-label bb-layout-div-field-label--with-help',
							},
							el(
								'span',
								null,
								__(
									'Flex-direction / layout type',
									'insight-flex-layout-section'
								)
							),
							el( LayoutTypeHelp )
						),
						el(
							'div',
							{ className: 'bb-layout-div-layout-buttons' },
							LAYOUT_TYPES.map( function ( choice ) {
								return el(
									Button,
									{
										key: choice.key,
										className: 'bb-layout-div-layout-button',
										variant:
											activeLayoutKey === choice.key
												? 'primary'
												: 'secondary',
										onClick: function () {
											setLayoutType( choice.key );
										},
									},
									el(
										'span',
										{
											className:
												'bb-layout-div-layout-button__content',
										},
										el(
											'span',
											{
												className:
													'bb-layout-div-layout-button__icon',
												'aria-hidden': true,
											},
											layoutTypeIcon( choice.key )
										),
										el(
											'span',
											{
												className:
													'bb-layout-div-layout-button__label',
											},
											choice.label
										)
									)
								);
							} )
						),
						layoutParentContext.isNestedInLayoutDiv
							? el(
									Fragment,
									null,
									el(
										'div',
										{ className: 'bb-layout-div-field-label' },
										__(
											'Content distribution',
											'insight-flex-layout-section'
										)
									),
									el(
										'div',
										{
											className:
												'bb-layout-div-layout-buttons bb-layout-div-layout-buttons--distribution',
										},
										getContentDistributionChoices(
											activeLayoutKey
										).map( function ( choice ) {
											return el(
												Button,
												{
													key: choice.value,
													className:
														'bb-layout-div-layout-button',
													variant:
														editingLayout?.justifyContent ===
														choice.value
															? 'primary'
															: 'secondary',
													onClick: function () {
														setDeviceLayout( {
															justifyContent:
																choice.value,
														} );
													},
												},
												el(
													'span',
													{
														className:
															'bb-layout-div-layout-button__content',
													},
													el(
														'span',
														{
															className:
																'bb-layout-div-layout-button__icon',
															'aria-hidden': true,
														},
														choice.icon
													),
													el(
														'span',
														{
															className:
																'bb-layout-div-layout-button__label',
														},
														choice.label
													)
												)
											);
										} )
									)
							  )
							: null,
						activeLayoutKey === 'flex-row'
							? el(
									'p',
									{ className: 'bb-layout-div-help' },
									__(
										'Flex-row sections size to their content by default. Set Child width on each nested section to fix column sizes (for example 50% / 50%).',
										'insight-flex-layout-section'
									)
							  )
							: null,
						canShowLayoutPresets
							? renderLayoutPresetsPanel( {
									showRowPresets:
										activeLayoutKey === 'flex-row',
									showStackedPresets:
										activeLayoutKey !== 'grid',
									stackedSectionCount: stackedSectionCount,
									setStackedSectionCount:
										setStackedSectionCount,
									onApplyRowPreset: applyRowLayoutPreset,
									onApplyStackedPreset:
										applyStackedLayoutPreset,
							  } )
							: null,
						layoutParentContext.parentSupportsChildWidth
							? renderChildWidthControls(
									device,
									childWidthDesktop,
									childWidthTablet,
									childWidthMobile,
									setAttributes
							  )
							: null,
						layoutParentContext.parentSupportsChildOrder &&
						device === 'mobile'
							? renderChildOrderControls(
									childOrderMobile,
									setAttributes
							  )
							: null,
						activeLayoutKey === 'flex-row' ||
						activeLayoutKey === 'flex-column'
							? el( SelectControl, {
									label:
										activeLayoutKey === 'flex-row'
											? __(
													'Vertical alignment',
													'insight-flex-layout-section'
											  )
											: __(
													'Horizontal alignment',
													'insight-flex-layout-section'
											  ),
									value: getVerticalAlignmentValue(
										editingLayout
									),
									options: getCrossAxisAlignmentOptions(
										activeLayoutKey
									),
									help:
										activeLayoutKey === 'flex-row'
											? __(
													'Stretch makes nested sections equal height in one row.',
													'insight-flex-layout-section'
											  )
											: __(
													'Aligns items left, center, or right within the column.',
													'insight-flex-layout-section'
											  ),
									onChange: function ( value ) {
										setDeviceLayout( {
											verticalAlignment: value,
										} );
									},
							  } )
							: null,
						activeLayoutKey === 'flex-row'
							? el(
									Fragment,
									null,
									el( SelectControl, {
										label: __(
											'Horizontal alignment',
											'insight-flex-layout-section'
										),
										value:
											editingLayout?.justifyContent ||
											'flex-start',
										options: [
											{
												label: __( 'Left', 'insight-flex-layout-section' ),
												value: 'flex-start',
											},
											{
												label: __( 'Center', 'insight-flex-layout-section' ),
												value: 'center',
											},
											{
												label: __( 'Right', 'insight-flex-layout-section' ),
												value: 'flex-end',
											},
											{
												label: __(
													'Between',
													'insight-flex-layout-section'
												),
												value: 'space-between',
											},
											{
												label: __(
													'Space around',
													'insight-flex-layout-section'
												),
												value: 'space-around',
											},
											{
												label: __(
													'Space evenly',
													'insight-flex-layout-section'
												),
												value: 'space-evenly',
											},
										],
										onChange: function ( value ) {
											setDeviceLayout( {
												justifyContent: value,
											} );
										},
									} ),
									device === 'mobile'
										? el( ToggleControl, {
												label: __(
													'Stack children on mobile',
													'insight-flex-layout-section'
												),
												help: __(
													'Sets each child\'s mobile width to 100% so they stack vertically. Turn off to keep desktop widths on mobile.',
													'insight-flex-layout-section'
												),
												checked:
													childrenStackOnMobile(
														childBlocks
													),
												onChange: function ( stack ) {
													setChildrenStackOnMobile(
														childBlocks,
														stack,
														updateBlockAttributes
													);
												},
										  } )
										: null,
									el( ToggleControl, {
										label: __(
											'Reverse order',
											'insight-flex-layout-section'
										),
										help: __(
											'Places blocks from right to left instead of left to right.',
											'insight-flex-layout-section'
										),
										checked: !! editingLayout?.reverse,
										onChange: function ( reverse ) {
											setDeviceLayout( {
												reverse: !! reverse,
											} );
										},
									} )
							  )
							: null,
						activeLayoutKey === 'flex-column'
							? el(
									Fragment,
									null,
									el( SelectControl, {
										label: __(
											'Vertical alignment',
											'insight-flex-layout-section'
										),
										help: __(
											'Top, middle, and bottom move the whole group. Push last to bottom keeps normal spacing and sends only the last block down — use on nested column sections inside a flex row (Stretch) or grid with equal-height cells.',
											'insight-flex-layout-section'
										),
										value:
											editingLayout?.justifyContent ||
											'flex-start',
										options: [
											{
												label: __( 'Top', 'insight-flex-layout-section' ),
												value: 'flex-start',
											},
											{
												label: __( 'Middle', 'insight-flex-layout-section' ),
												value: 'center',
											},
											{
												label: __( 'Bottom', 'insight-flex-layout-section' ),
												value: 'flex-end',
											},
											{
												label: __(
													'Push last to bottom',
													'insight-flex-layout-section'
												),
												value: 'last-to-bottom',
											},
											{
												label: __(
													'Space between',
													'insight-flex-layout-section'
												),
												value: 'space-between',
											},
											{
												label: __(
													'Space around',
													'insight-flex-layout-section'
												),
												value: 'space-around',
											},
											{
												label: __(
													'Space evenly',
													'insight-flex-layout-section'
												),
												value: 'space-evenly',
											},
										],
										onChange: function ( value ) {
											setDeviceLayout( {
												justifyContent: value,
											} );
										},
									} ),
									el( ToggleControl, {
										label: __(
											'Reverse order',
											'insight-flex-layout-section'
										),
										help: __(
											'Stacks blocks from bottom to top instead of top to bottom.',
											'insight-flex-layout-section'
										),
										checked: !! editingLayout?.reverse,
										onChange: function ( reverse ) {
											setDeviceLayout( {
												reverse: !! reverse,
											} );
										},
									} )
							  )
							: null,
						activeLayoutKey === 'grid'
							? el(
									Fragment,
									null,
									el( TextControl, {
										label: __( 'Columns', 'insight-flex-layout-section' ),
										type: 'number',
										value: String(
											editingLayout?.columnCount || 2
										),
										onChange: function ( v ) {
											setDeviceLayout( {
												columnCount:
													parseInt( v, 10 ) || 2,
											} );
										},
									} ),
									el(
										'p',
										{ className: 'bb-layout-div-help' },
										__(
											'Grid fills columns left to right and automatically starts a new row when a row is full — separate wrap control is not needed.',
											'insight-flex-layout-section'
										)
									),
									el(
										Button,
										{
											variant: 'secondary',
											className:
												'bb-layout-div-grid-fill-button',
											onClick: applyGridColumnSections,
										},
										__(
											'Section in all columns',
											'insight-flex-layout-section'
										)
									),
									el(
										'p',
										{ className: 'bb-layout-div-help' },
										__(
											'Adds one Flow section per column. Turn on Stack on mobile to set each child’s mobile width to 100%.',
											'insight-flex-layout-section'
										)
									),
									el( ToggleControl, {
										label: __(
											'Stack on mobile',
											'insight-flex-layout-section'
										),
										help: __(
											'Sets each child’s mobile width to 100% so the grid stacks on small screens. Also used when adding sections with the button above.',
											'insight-flex-layout-section'
										),
										checked: childBlocks.some( function (
											block
										) {
											return block.name === 'bb/layout-div';
										} )
											? childrenStackOnMobile( childBlocks )
											: plainGridStacksOnMobile(
													attributes
											  ),
										onChange: function ( enabled ) {
											const stack = !! enabled;
											setGridStackOnMobile( stack );
											setChildrenStackOnMobile(
												childBlocks,
												stack,
												updateBlockAttributes
											);
											const desktopCols = getGridColumnCount(
												attributes.layout || {}
											);
											const mobile = Object.assign(
												{},
												attributes.layoutMobile || {}
											);
											mobile.type = mobile.type || 'grid';
											mobile.columnCount = stack
												? 1
												: desktopCols;
											setAttributes( {
												layoutMobile: mobile,
											} );
										},
									} ),
									el( ToggleControl, {
										label: __(
											'Push last block to bottom in each cell',
											'insight-flex-layout-section'
										),
										help: __(
											'Keeps normal spacing inside each grid cell and sends only the last block down. Grid rows are equal height by default — useful for aligned buttons across columns.',
											'insight-flex-layout-section'
										),
										checked: !! editingLayout?.pushLastInCells,
										onChange: function ( enabled ) {
											setDeviceLayout( {
												pushLastInCells: !! enabled,
											} );
										},
									} )
							  )
							: null,
						device === 'desktop'
							? el(
									Fragment,
									null,
									el(
										'p',
										{ className: 'bb-layout-div-field-label' },
										__( 'Gap', 'insight-flex-layout-section' )
									),
									el(
										'p',
										{ className: 'bb-layout-div-help' },
										__(
											'Space between direct child blocks in this container. Use 0 for none.',
											'insight-flex-layout-section'
										) +
											' ' +
											SIZE_UNIT_HINT
									),
									activeLayoutKey === 'default' ||
									activeLayoutKey === 'flex-column'
										? renderGapField(
												setAttributes,
												attributes,
												__(
													'Vertical gap',
													'insight-flex-layout-section'
												),
												__(
													'Space between stacked blocks.',
													'insight-flex-layout-section'
												),
												'vertical',
												gapVertical
										  )
										: null,
									activeLayoutKey === 'flex-row' ||
									activeLayoutKey === 'grid'
										? el(
												Fragment,
												null,
												renderGapField(
													setAttributes,
													attributes,
													__(
														'Horizontal gap',
														'insight-flex-layout-section'
													),
													__(
														'Space between items in a row.',
														'insight-flex-layout-section'
													),
													'horizontal',
													gapHorizontal
												),
												renderGapField(
													setAttributes,
													attributes,
													__(
														'Vertical gap',
														'insight-flex-layout-section'
													),
													activeLayoutKey === 'flex-row'
														? __(
																'Space between wrapped rows, or between stacked blocks when layout becomes a column on smaller screens.',
																'insight-flex-layout-section'
														  )
														: __(
																'Space between grid rows.',
																'insight-flex-layout-section'
														  ),
													'vertical',
													gapVertical
												)
										  )
										: null,
									el( ToggleControl, {
										label: __(
											'Remove horizontal padding',
											'insight-flex-layout-section'
										),
										checked: !! removeHorizontalPadding,
										onChange: function ( enabled ) {
											setAttributes(
												buildRemoveHorizontalPaddingUpdates(
													attributes,
													childBlocks,
													layoutParentContext.parentLayoutKey,
													enabled
												)
											);
										},
										help: __(
											'Sets left and right padding to 0. Top and bottom padding stay as they are. Turn off to restore left and right from auto or manual padding.',
											'insight-flex-layout-section'
										),
									} )
							  )
							: null
					),
					el(
						PanelBody,
						{ title: __( 'Content max width', 'insight-flex-layout-section' ), initialOpen: true },
						el( SelectControl, {
							label: __( 'Inner content width', 'insight-flex-layout-section' ),
							value: contentWidthMode,
							options: [
								{
									label: __(
										'Theme content width (none)',
										'insight-flex-layout-section'
									),
									value: 'theme',
								},
								{
									label: __(
										'Theme wide width',
										'insight-flex-layout-section'
									),
									value: 'wide',
								},
								{
									label: __(
										'Custom max width',
										'insight-flex-layout-section'
									),
									value: 'custom',
								},
								{
									label: __(
										'Full width (no constraint)',
										'insight-flex-layout-section'
									),
									value: 'full',
								},
							],
							onChange: function ( value ) {
								const updates = { contentWidthMode: value };
								if (
									value === 'custom' &&
									! customContentWidthDesktop
								) {
									updates.customContentWidthDesktop =
										getDefaultCustomWidth();
								}
								setAttributes( updates );
							},
							help: ( function () {
								const content = THEME_WIDTHS.themeContentWidth || '';
								const wide = THEME_WIDTHS.themeWideWidth || '';
								const forced = THEME_WIDTHS.usePluginThemeWidths === true;
								const wpContent = THEME_WIDTHS.wpThemeContentSize || '';
								const wpWide = THEME_WIDTHS.wpThemeWideSize || '';

								let message = __(
									'Theme content width (none) = normal column. Theme wide width = wider column. Full = edge-to-edge inner content. Outer align/background stays full/wide.',
									'insight-flex-layout-section'
								);

								if ( content || wide ) {
									message +=
										' ' +
										__(
											'Resolved widths on this site:',
											'insight-flex-layout-section'
										) +
										' ' +
										__( 'content (none)', 'insight-flex-layout-section' ) +
										' ' +
										content +
										', ' +
										__( 'wide', 'insight-flex-layout-section' ) +
										' ' +
										wide +
										'.';
								}

								if ( forced ) {
									message +=
										' ' +
										__(
											'Plugin Settings → Always use these widths is enabled.',
											'insight-flex-layout-section'
										);
								} else if ( wpContent || wpWide ) {
									message +=
										' ' +
										__(
											'Theme layout sizes detected; those are used unless missing.',
											'insight-flex-layout-section'
										);
								}

								return message;
							} )(),
						} ),
						el( ToggleControl, {
							label: __(
								'Compensate root padding',
								'insight-flex-layout-section'
							),
							checked: compensateRootPadding !== false,
							disabled:
								attributes.align !== 'full' ||
								layoutParentContext.isNestedInLayoutDiv ||
								contentWidthMode === 'full',
							onChange: function ( enabled ) {
								setAttributes( {
									compensateRootPadding: !! enabled,
								} );
							},
							help: ( function () {
								const siteValues = formatRootPaddingHint();
								if ( layoutParentContext.isNestedInLayoutDiv ) {
									return __(
										'For a top-level full-width section. It does not apply inside another section.',
										'insight-flex-layout-section'
									);
								}
								if ( attributes.align !== 'full' ) {
									return (
										__(
											'For a full-width section. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space. Site values: ',
											'insight-flex-layout-section'
										) +
										siteValues +
										'. ' +
										__(
											'Set in Settings → Insight Flex Layout Section.',
											'insight-flex-layout-section'
										)
									);
								}
								if ( contentWidthMode === 'full' ) {
									return __(
										'For a full-width section whose content is not full width.',
										'insight-flex-layout-section'
									);
								}
								return (
									__(
										'For a full-width section. Leave the desktop, tablet, and mobile padding fields empty to keep the theme’s side space. A number in those fields replaces that space. Site values: ',
										'insight-flex-layout-section'
									) +
									siteValues +
									'. ' +
									__(
										'Set in Settings → Insight Flex Layout Section.',
										'insight-flex-layout-section'
									)
								);
							} )(),
						} ),
						contentWidthMode === 'custom'
							? el(
									Fragment,
									null,
									el( TextControl, {
										label: __(
											'Desktop max width',
											'insight-flex-layout-section'
										),
										value:
											customContentWidthDesktop ||
											getDefaultCustomWidth(),
										onChange: function ( v ) {
											setAttributes( {
												customContentWidthDesktop: v,
											} );
										},
										help:
											SIZE_UNIT_HINT_WIDTH +
											' ' +
											__(
												'Default from Settings → Insight Flex Layout Section.',
												'insight-flex-layout-section'
											),
									} ),
el( TextControl, {
												label: __(
													'Tablet max width',
													'insight-flex-layout-section'
												),
												value: customContentWidthTablet,
												onChange: function ( v ) {
													setAttributes( {
														customContentWidthTablet: v,
													} );
												},
												placeholder: '768px',
												help:
													SIZE_UNIT_HINT_WIDTH +
													' ' +
													__(
														'Leave empty to keep desktop width.',
														'insight-flex-layout-section'
													),
										  } ),
el( TextControl, {
												label: __(
													'Mobile max width',
													'insight-flex-layout-section'
												),
												value: customContentWidthMobile,
												onChange: function ( v ) {
													setAttributes( {
														customContentWidthMobile: v,
													} );
												},
												placeholder: '100%',
												help:
													SIZE_UNIT_HINT_WIDTH +
													' ' +
													__(
														'Leave empty to keep tablet/desktop width.',
														'insight-flex-layout-section'
													),
										  } )
							  )
							: null
					),
					el(
						PanelBody,
						{ title: __( 'Overlay link', 'insight-flex-layout-section' ), initialOpen: false },
						LinkControl
							? el(
									'div',
									{ className: 'bb-layout-div-overlay-link' },
									el( LinkControl, {
									key: clientId,
									value: {
										url: linkUrl,
										opensInNewTab: linkTarget === '_blank',
									},
									onChange: function ( value ) {
										setAttributes( {
											linkUrl: value?.url || '',
											linkTarget: value?.opensInNewTab ? '_blank' : '',
											linkRel: value?.opensInNewTab
												? 'noopener noreferrer'
												: '',
											linkDynamicPreset: '',
											linkMetaKey: '',
										} );
									},
									onRemove: function () {
										setAttributes( {
											linkUrl: '',
											linkTarget: '',
											linkRel: '',
											linkDynamicPreset: '',
											linkMetaKey: '',
										} );
									},
									settings: [
										{
											id: 'opensInNewTab',
											title: __( 'Open in new tab', 'insight-flex-layout-section' ),
										},
									],
							  } )
							  )
							: null,
						el(
							'p',
							{ className: 'bb-layout-div-help' },
							__(
								'Makes the whole section clickable. Links and buttons inside the section stay usable.',
								'insight-flex-layout-section'
							)
						)
					),
					el(
						PanelBody,
						{ title: __( 'Section Visibility', 'insight-flex-layout-section' ), initialOpen: false },
						el( ToggleControl, {
							label: __( 'Hide on desktop', 'insight-flex-layout-section' ),
							checked: hideOnDesktop,
							onChange: function ( v ) {
								setAttributes( { hideOnDesktop: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Hide on tablet', 'insight-flex-layout-section' ),
							checked: hideOnTablet,
							onChange: function ( v ) {
								setAttributes( { hideOnTablet: v } );
							},
						} ),
						el( ToggleControl, {
							label: __( 'Hide on mobile', 'insight-flex-layout-section' ),
							checked: hideOnMobile,
							onChange: function ( v ) {
								setAttributes( { hideOnMobile: v } );
							},
						} )
					),
				),
				el(
					InspectorControls,
					{ group: 'styles' },
					el(
						PanelBody,
						{
							title: __( 'Minimum height', 'insight-flex-layout-section' ),
							initialOpen: true,
						},
						el( DeviceTabs, {
							device: device,
							setDevice: setDevice,
						} ),
						device !== 'desktop'
							? el(
									'p',
									{ className: 'bb-layout-div-help' },
									device === 'tablet'
										? __(
												'Tablet overrides desktop. Leave empty to inherit desktop minimum height.',
												'insight-flex-layout-section'
										  )
										: __(
												'Mobile overrides tablet/desktop. Leave empty to inherit.',
												'insight-flex-layout-section'
										  )
							  )
							: null,
						renderMinHeightControls(
							device,
							minHeightDesktop,
							minHeightTablet,
							minHeightMobile,
							setAttributes
						),
					)
				),
				el(
					'div',
					outerProps,
					el( 'style', {
						ref: scopedStyleRef,
						'data-bb-layout-div-grid': clientId,
					} ),
					layoutParentContext.isNestedInLayoutDiv
						? el(
								'button',
								{
									type: 'button',
									className: 'bb-layout-div__select',
									'aria-label': __(
										'Select section',
										'insight-flex-layout-section'
									),
									onMouseDown: function ( event ) {
										event.preventDefault();
										event.stopPropagation();
									},
									onClick: function ( event ) {
										event.preventDefault();
										event.stopPropagation();
										selectBlock( clientId );
									},
								}
						  )
						: null,
					hasLink
						? el( 'span', {
								className: 'bb-layout-div__link-indicator',
								'aria-hidden': true,
						  } )
						: null,
					el( 'div', innerBlocksProps )
				)
			);
		},

		save: function Save() {
			return el( InnerBlocks.Content );
		},
	} );

	if ( wp.data && wp.data.subscribe ) {
		patchDuplicateBlocksAction();

		let isFixingDuplicateIds = false;

		wp.data.subscribe( function () {
			if ( isFixingDuplicateIds ) {
				return;
			}

			const blockEditor = wp.data.select( 'core/block-editor' );
			if ( ! blockEditor || ! blockEditor.getBlocks ) {
				return;
			}

			const duplicateClientIds = findDuplicateUniqueIdClientIds(
				blockEditor.getBlocks()
			);

			if ( ! duplicateClientIds.length ) {
				return;
			}

			isFixingDuplicateIds = true;

			fixDuplicateUniqueIds( blockEditor );

			isFixingDuplicateIds = false;
		} );
	}
} )(
	window.wp.blocks,
	window.wp.blockEditor,
	window.wp.components,
	window.wp.element,
	window.wp.i18n,
	window.wp.data
);
