<?php
/**
 * Removes plugin data only when the site owner opted in.
 *
 * @package ASpeedy_Multilingual
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$aspeedy_ml_settings = get_option( 'aspeedy_ml_settings' );
if ( is_array( $aspeedy_ml_settings ) && ! empty( $aspeedy_ml_settings['delete_on_removal'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}aspeedy_ml_translations" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( array( 'settings', 'db_version', 'string_index', 'strings', 'string_sources', 'string_maps' ) as $aspeedy_ml_option ) {
		delete_option( 'aspeedy_ml_' . $aspeedy_ml_option );
	}
	delete_post_meta_by_key( '_aspeedy_ml_seo' );
	delete_post_meta_by_key( '_aspeedy_ml_noindex' );
	delete_post_meta_by_key( '_aspeedy_ml_media' );
}
