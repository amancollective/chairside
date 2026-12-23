<?php
/**
 * Talks to Stripe with the practice's own secret key. No Stripe library is needed.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Stripe {

	const API = 'https://api.stripe.com/v1/';

	/**
	 * Currencies Stripe counts in whole units.
	 *
	 * @param string $currency Currency code.
	 */
	public static function zero_decimal( $currency ) {
		return in_array( strtolower( $currency ), array( 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ), true );
	}

	/**
	 * An amount in Stripe's smallest unit.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 */
	public static function minor( $amount, $currency ) {
		return (int) round( self::zero_decimal( $currency ) ? $amount : $amount * 100 );
	}

	/**
	 * An amount from Stripe's smallest unit.
	 *
	 * @param int    $minor    Amount.
	 * @param string $currency Currency code.
	 */
	public static function major( $minor, $currency ) {
		return self::zero_decimal( $currency ) ? (float) $minor : round( $minor / 100, 2 );
	}

	/** Is a key set? */
	public static function ready() {
		return '' !== Settings::stripe_key();
	}

	/**
	 * Calls Stripe.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Like checkout/sessions.
	 * @param array  $params Parameters.
	 * @param string $key    Idempotency key for POSTs.
	 * @return array|\WP_Error Decoded object.
	 */
	public static function call( $method, $path, array $params = array(), $key = '' ) {
		$secret = Settings::stripe_key();
		if ( '' === $secret ) {
			return new \WP_Error( 'chairside_no_key', __( 'Add your Stripe secret key in Chairside > Settings first.', 'chairside' ) );
		}
		$args = array(
			'method'  => $method,
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $secret,
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
		);
		$url  = self::API . $path;
		if ( 'GET' === $method ) {
			$url = $params ? $url . '?' . http_build_query( $params ) : $url;
		} else {
			$args['body'] = http_build_query( $params );
			if ( '' !== $key ) {
				$args['headers']['Idempotency-Key'] = $key;
			}
		}
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code >= 300 || ! is_array( $data ) ) {
			$message = is_array( $data ) && isset( $data['error']['message'] ) ? $data['error']['message'] : sprintf( 'HTTP %d', $code );
			return new \WP_Error( 'chairside_stripe', $message, array( 'status' => $code ) );
		}
		return $data;
	}

	/**
	 * Starts a Stripe Checkout page for a new member.
	 *
	 * @param array  $member  Member.
	 * @param array  $plan    Plan.
	 * @param string $back    Page to return to.
	 * @return string|\WP_Error Checkout address.
	 */
	public static function checkout( array $member, array $plan, $back ) {
		$currency = Settings::get( 'currency' );
		$items    = array(
			array(
				'quantity'   => 1,
				'price_data' => array(
					'currency'     => $currency,
					'unit_amount'  => self::minor( $plan['price'], $currency ),
					'recurring'    => array( 'interval' => $plan['interval'] ),
					'product_data' => array( 'name' => $plan['name'] ),
				),
			),
		);
		$extra    = count( $member['family'] );
		if ( $extra && $plan['extra'] > 0 ) {
			$items[] = array(
				'quantity'   => $extra,
				'price_data' => array(
					'currency'     => $currency,
					'unit_amount'  => self::minor( $plan['extra'], $currency ),
					'recurring'    => array( 'interval' => $plan['interval'] ),
					/* translators: %s: plan name. */
					'product_data' => array( 'name' => sprintf( __( '%s: extra person', 'chairside' ), $plan['name'] ) ),
				),
			);
		}
		$meta    = array(
			'chairside_member' => (string) $member['id'],
			'chairside_plan'   => $plan['id'],
		);
		$session = self::call(
			'POST',
			'checkout/sessions',
			array(
				'mode'                => 'subscription',
				'line_items'          => $items,
				'customer_email'      => $member['email'],
				'client_reference_id' => (string) $member['id'],
				'metadata'            => $meta,
				'subscription_data'   => array( 'metadata' => $meta ),
				'success_url'         => add_query_arg( 'chairside_session', '{CHECKOUT_SESSION_ID}', $back ),
				'cancel_url'          => add_query_arg( 'chairside_cancelled', '1', $back ),
			),
			'chairside-checkout-' . $member['id']
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		return isset( $session['url'] ) ? (string) $session['url'] : new \WP_Error( 'chairside_stripe', __( 'Stripe did not return a payment page.', 'chairside' ) );
	}

	/**
	 * A Stripe page where a member updates their card or cancels.
	 *
	 * @param array  $member Member.
	 * @param string $back   Page to return to.
	 * @return string|\WP_Error
	 */
	public static function portal( array $member, $back ) {
		if ( '' === $member['stripe_customer'] ) {
			return new \WP_Error( 'chairside_no_customer', __( 'This membership is not paid by card online. Please call the practice.', 'chairside' ) );
		}
		$session = self::call(
			'POST',
			'billing_portal/sessions',
			array(
				'customer'   => $member['stripe_customer'],
				'return_url' => $back,
			)
		);
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		return isset( $session['url'] ) ? (string) $session['url'] : new \WP_Error( 'chairside_stripe', __( 'Stripe did not return a page.', 'chairside' ) );
	}

	/**
	 * Checks a webhook's Stripe-Signature header.
	 *
	 * @param string $payload   Raw body.
	 * @param string $header    Stripe-Signature header.
	 * @param string $secret    Signing secret.
	 * @param int    $tolerance Seconds.
	 */
	public static function verify( $payload, $header, $secret, $tolerance = 300 ) {
		if ( '' === $secret || '' === (string) $header ) {
			return false;
		}
		$time = 0;
		$sigs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$time = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$sigs[] = $pair[1];
			}
		}
		if ( ! $time || abs( time() - $time ) > $tolerance ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $sigs as $sig ) {
			if ( hash_equals( $expected, $sig ) ) {
				return true;
			}
		}
		return false;
	}
}
