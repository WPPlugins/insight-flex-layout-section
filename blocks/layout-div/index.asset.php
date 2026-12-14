<?php
/**
 * Editor script dependencies. Without these, index.js runs before wp.blocks
 * and registerBlockType never runs.
 *
 * @package BbLayoutDiv
 */

return array(
	'dependencies' => array(
		'wp-blocks',
		'wp-block-editor',
		'wp-components',
		'wp-data',
		'wp-element',
		'wp-i18n',
	),
	'version'      => '2.4.45',
);
