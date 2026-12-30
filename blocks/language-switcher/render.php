<?php
/**
 * Language switcher block output.
 *
 * @package ASpeedy_Multilingual
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$aspeedy_ml_html = \ASpeedy\Multilingual\Switcher::render(
	array(
		'display'      => $attributes['display'] ?? 'default',
		'flags'        => array( 'yes' => '1', 'no' => '0' )[ $attributes['flags'] ?? '' ] ?? 'default',
		'show_current' => array( 'yes' => '1', 'no' => '0' )[ $attributes['showCurrent'] ?? '' ] ?? 'default',
	)
);
if ( '' !== $aspeedy_ml_html ) {
	printf( '<div %s>%s</div>', get_block_wrapper_attributes(), $aspeedy_ml_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
}
