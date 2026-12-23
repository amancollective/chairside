<?php
/**
 * Removes Chairside's settings. Member records stay unless CHAIRSIDE_DELETE_DATA is true in wp-config.php,
 * because a practice usually has to keep them. Nothing changes at Stripe.
 *
 * @package Chairside
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'chairside_settings' );
delete_option( 'chairside_last_event' );
wp_clear_scheduled_hook( 'chairside_daily' );

if ( defined( 'CHAIRSIDE_DELETE_DATA' ) && CHAIRSIDE_DELETE_DATA ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'chairside_members' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'chairside_events' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'chairside_plans' );
	delete_option( 'chairside_db' );
}
