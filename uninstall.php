<?php
/**
 * Removes Dale Enterprise for WooCommerce settings on uninstall.
 *
 * @package Dale_Connect_For_WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions(
		'dale_connect_for_woocommerce_deliver_order',
		array(),
		'dale-enterprise-connect'
	);
}

if ( function_exists( 'wp_unschedule_hook' ) ) {
	wp_unschedule_hook( 'dale_connect_for_woocommerce_deliver_order' );
}

delete_option( 'dale_connect_for_woocommerce' );
