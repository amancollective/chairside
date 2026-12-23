<?php
/**
 * What happens to a membership: joining, paying, failing, renewing, ending.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Members {

	/**
	 * Starts a membership once Stripe has taken the first payment.
	 *
	 * @param array      $member       Member.
	 * @param string     $customer     Stripe customer.
	 * @param string     $subscription Stripe subscription.
	 * @param int|null   $until        Paid until, as a timestamp.
	 */
	public static function activate( array $member, $customer, $subscription, $until = null ) {
		if ( 'pending' !== $member['status'] ) {
			return false;
		}
		$plan = Settings::plan( $member['plan'] );
		$now  = time();
		if ( ! $until ) {
			$until = strtotime( '+1 ' . ( $plan && 'month' === $plan['interval'] ? 'month' : 'year' ), $now );
		}
		Store::update(
			$member['id'],
			array(
				'status'              => 'active',
				'stripe_customer'     => (string) $customer,
				'stripe_subscription' => (string) $subscription,
				'joined'              => gmdate( 'Y-m-d H:i:s', $now ),
				'paid_through'        => gmdate( 'Y-m-d H:i:s', (int) $until ),
			)
		);
		Store::log( $member['id'], 'joined', $plan ? $plan['name'] : $member['plan'], $member['amount'] );
		$member = Store::get( $member['id'] );
		Mail::welcome( $member );
		Mail::practice( $member, 'joined' );
		do_action( 'chairside_member_joined', $member );
		return true;
	}

	/**
	 * Records a renewal payment.
	 *
	 * @param array  $member Member.
	 * @param int    $until  Paid until, as a timestamp.
	 * @param float  $amount Amount paid.
	 * @param string $ref    Invoice id.
	 */
	public static function paid( array $member, $until, $amount, $ref ) {
		if ( '' !== $ref && Store::seen( $ref ) ) {
			return false;
		}
		$data = array( 'status' => 'active' );
		if ( $until && ( ! $member['paid_through'] || $until > strtotime( $member['paid_through'] . ' UTC' ) ) ) {
			$data['paid_through'] = gmdate( 'Y-m-d H:i:s', (int) $until );
		}
		if ( in_array( $member['status'], array( 'cancelled', 'lapsed' ), true ) ) {
			unset( $data['status'] );
		}
		Store::update( $member['id'], $data );
		Store::log( $member['id'], 'payment', __( 'Paid by card', 'chairside' ), $amount, $ref );
		return true;
	}

	/**
	 * A renewal payment failed. Stripe keeps trying on its own schedule.
	 *
	 * @param array  $member Member.
	 * @param string $ref    Invoice id.
	 */
	public static function failed( array $member, $ref ) {
		if ( '' !== $ref && Store::seen( $ref . ':failed' ) ) {
			return false;
		}
		if ( 'active' === $member['status'] ) {
			Store::update( $member['id'], array( 'status' => 'past_due' ) );
		}
		Store::log( $member['id'], 'failed', __( 'Card payment failed', 'chairside' ), 0, $ref . ':failed' );
		$member = Store::get( $member['id'] );
		Mail::failed( $member );
		Mail::practice( $member, 'failed' );
		return true;
	}

	/**
	 * Ends a membership.
	 *
	 * @param array    $member Member.
	 * @param int|null $when   When it ended.
	 * @param string   $why    Short reason.
	 */
	public static function cancelled( array $member, $when = null, $why = '' ) {
		if ( 'cancelled' === $member['status'] ) {
			return false;
		}
		Store::update(
			$member['id'],
			array(
				'status' => 'cancelled',
				'ends'   => gmdate( 'Y-m-d H:i:s', $when ? (int) $when : time() ),
			)
		);
		Store::log( $member['id'], 'cancelled', '' !== $why ? $why : __( 'Membership ended', 'chairside' ) );
		Mail::practice( Store::get( $member['id'] ), 'cancelled' );
		return true;
	}

	/**
	 * Benefits with how many are used this membership year.
	 *
	 * @param array $member Member.
	 */
	public static function benefits( array $member ) {
		$plan = Settings::plan( $member['plan'] );
		if ( ! $plan ) {
			return array();
		}
		$since = Store::year_start( $member );
		$out   = array();
		foreach ( Settings::benefits( $plan ) as $b ) {
			$b['used'] = $b['limit'] ? Store::uses( $member['id'], $b['text'], $since ) : 0;
			$out[]     = $b;
		}
		return $out;
	}

	/**
	 * A date for people to read.
	 *
	 * @param string|null $gmt GMT datetime.
	 */
	public static function date( $gmt ) {
		return $gmt ? wp_date( get_option( 'date_format' ), strtotime( $gmt . ' UTC' ) ) : '';
	}

	/**
	 * Everyone on the membership.
	 *
	 * @param array $member Member.
	 */
	public static function people( array $member ) {
		return array_merge( array( $member['name'] ), wp_list_pluck( $member['family'], 'name' ) );
	}
}
