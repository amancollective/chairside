<?php
/**
 * Starts Chairside.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/** Hooks everything up. */
	public static function boot() {
		Store::maybe_install();
		Join::init();
		Account::init();
		Webhook::init();
		Renewals::init();
		if ( is_admin() ) {
			Admin::init();
		}
	}

	/** On activation. */
	public static function activate() {
		Store::install();
		Renewals::schedule();
	}

	/** On deactivation. */
	public static function deactivate() {
		wp_clear_scheduled_hook( Renewals::HOOK );
	}
}
