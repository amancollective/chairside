<?php
/**
 * Receives Stripe events at /wp-json/chairside/v1/stripe and keeps memberships in step.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Webhook {

	/** Hooks. */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'route' ) );
	}

	/** The address to give Stripe. */
	public static function url() {
		return rest_url( 'chairside/v1/stripe' );
	}

	/** Route. */
	public static function route() {
		register_rest_route(
			'chairside/v1',
			'/stripe',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true', // Checked by the Stripe signature below.
			)
		);
	}

	/**
	 * One event.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function receive( \WP_REST_Request $request ) {
		$body = $request->get_body();
		if ( ! Stripe::verify( $body, (string) $request->get_header( 'stripe_signature' ), Settings::webhook_secret() ) ) {
			return new \WP_REST_Response( array( 'received' => false ), 400 );
		}
		$event = json_decode( $body, true );
		if ( ! is_array( $event ) || empty( $event['type'] ) || ! isset( $event['data']['object'] ) ) {
			return new \WP_REST_Response( array( 'received' => false ), 400 );
		}
		update_option( 'chairside_last_event', array( 'type' => sanitize_text_field( $event['type'] ), 'at' => time() ), false );
		self::handle( $event['type'], $event['data']['object'] );
		return new \WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Acts on an event.
	 *
	 * @param string $type   Event type.
	 * @param array  $object The Stripe object.
	 */
	public static function handle( $type, array $object ) {
		switch ( $type ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				if ( isset( $object['payment_status'] ) && in_array( $object['payment_status'], array( 'paid', 'no_payment_required' ), true ) ) {
					self::from_session( $object );
				}
				break;
			case 'invoice.paid':
				$member = Store::by_subscription( self::invoice_subscription( $object ) );
				if ( $member ) {
					if ( 'pending' === $member['status'] ) {
						Members::activate( $member, isset( $object['customer'] ) ? $object['customer'] : '', self::invoice_subscription( $object ), self::invoice_end( $object ) );
						$member = Store::get( $member['id'] );
					}
					$currency = isset( $object['currency'] ) ? $object['currency'] : Settings::get( 'currency' );
					Members::paid( $member, self::invoice_end( $object ), Stripe::major( isset( $object['amount_paid'] ) ? (int) $object['amount_paid'] : 0, $currency ), isset( $object['id'] ) ? (string) $object['id'] : '' );
				}
				break;
			case 'invoice.payment_failed':
				$member = Store::by_subscription( self::invoice_subscription( $object ) );
				if ( $member && 'pending' !== $member['status'] ) {
					Members::failed( $member, isset( $object['id'] ) ? (string) $object['id'] : '' );
				}
				break;
			case 'customer.subscription.updated':
				$member = Store::by_subscription( isset( $object['id'] ) ? $object['id'] : '' );
				if ( $member ) {
					$ends = ! empty( $object['cancel_at'] ) ? gmdate( 'Y-m-d H:i:s', (int) $object['cancel_at'] ) : null;
					Store::update( $member['id'], array( 'ends' => $ends ) );
					if ( $ends && ! $member['ends'] ) {
						/* translators: %s: date. */
						Store::log( $member['id'], 'note', sprintf( __( 'Set to end on %s', 'chairside' ), Members::date( $ends ) ) );
					}
				}
				break;
			case 'customer.subscription.deleted':
				$member = Store::by_subscription( isset( $object['id'] ) ? $object['id'] : '' );
				if ( $member ) {
					Members::cancelled( $member, isset( $object['ended_at'] ) ? (int) $object['ended_at'] : null );
				}
				break;
		}
		do_action( 'chairside_stripe_event', $type, $object );
	}

	/**
	 * Starts a membership from a completed Checkout Session.
	 *
	 * @param array $session Session, possibly with the subscription expanded.
	 */
	public static function from_session( array $session ) {
		$member = Store::get( isset( $session['client_reference_id'] ) ? (int) $session['client_reference_id'] : 0 );
		if ( ! $member ) {
			return false;
		}
		$sub   = isset( $session['subscription'] ) ? $session['subscription'] : '';
		$until = null;
		if ( is_array( $sub ) ) {
			if ( ! empty( $sub['current_period_end'] ) ) {
				$until = (int) $sub['current_period_end'];
			} elseif ( ! empty( $sub['items']['data'][0]['current_period_end'] ) ) {
				$until = (int) $sub['items']['data'][0]['current_period_end'];
			}
			$sub = isset( $sub['id'] ) ? $sub['id'] : '';
		}
		$customer = isset( $session['customer'] ) ? $session['customer'] : '';
		$customer = is_array( $customer ) ? ( isset( $customer['id'] ) ? $customer['id'] : '' ) : $customer;
		return Members::activate( $member, (string) $customer, (string) $sub, $until );
	}

	/**
	 * The subscription an invoice belongs to, in old and new Stripe API versions.
	 *
	 * @param array $invoice Invoice.
	 */
	private static function invoice_subscription( array $invoice ) {
		if ( ! empty( $invoice['subscription'] ) ) {
			return is_array( $invoice['subscription'] ) ? $invoice['subscription']['id'] : (string) $invoice['subscription'];
		}
		if ( ! empty( $invoice['parent']['subscription_details']['subscription'] ) ) {
			return (string) $invoice['parent']['subscription_details']['subscription'];
		}
		return '';
	}

	/**
	 * When an invoice's paid period ends.
	 *
	 * @param array $invoice Invoice.
	 */
	private static function invoice_end( array $invoice ) {
		$end = 0;
		foreach ( isset( $invoice['lines']['data'] ) ? (array) $invoice['lines']['data'] : array() as $line ) {
			if ( ! empty( $line['period']['end'] ) ) {
				$end = max( $end, (int) $line['period']['end'] );
			}
		}
		return $end ? $end : ( ! empty( $invoice['period_end'] ) ? (int) $invoice['period_end'] : null );
	}
}
