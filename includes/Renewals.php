<?php
/**
 * Daily: renewal reminders, and lapsing memberships paid at the desk once their time is up.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Renewals {

	const HOOK = 'chairside_daily';

	/** Hooks. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/** Schedules the daily run. */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/** The daily run. Returns what it did, for tests and the admin. */
	public static function run() {
		$now      = time();
		$days     = (int) Settings::get( 'remind_days' );
		$reminded = 0;
		$lapsed   = 0;
		foreach ( Store::ending( gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + $days * DAY_IN_SECONDS ) ) as $m ) {
			$plan = Settings::plan( $m['plan'] );
			if ( $m['ends'] || ( 'stripe' === $m['method'] && $plan && 'month' === $plan['interval'] ) ) {
				continue; // Monthly card payments and memberships already set to end get no reminder.
			}
			if ( $m['reminded'] && strtotime( $m['reminded'] . ' UTC' ) > strtotime( $m['paid_through'] . ' UTC' ) - 60 * DAY_IN_SECONDS ) {
				continue;
			}
			Mail::reminder( $m );
			Store::update( $m['id'], array( 'reminded' => gmdate( 'Y-m-d H:i:s', $now ) ) );
			Store::log( $m['id'], 'note', __( 'Renewal reminder emailed', 'chairside' ) );
			++$reminded;
		}
		foreach ( Store::ending( '1970-01-01 00:00:00', gmdate( 'Y-m-d H:i:s', $now ) ) as $m ) {
			if ( 'desk' === $m['method'] ) {
				Store::update( $m['id'], array( 'status' => 'lapsed' ) );
				Store::log( $m['id'], 'note', __( 'Paid time ended', 'chairside' ) );
				++$lapsed;
			}
		}
		return compact( 'reminded', 'lapsed' );
	}
}
