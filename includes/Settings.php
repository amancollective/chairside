<?php
/**
 * Settings and plans.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Settings {

	const OPTION = 'chairside_settings';
	const PLANS  = 'chairside_plans';

	/** Defaults. */
	public static function defaults() {
		return array(
			'practice'       => get_bloginfo( 'name' ),
			'notify'         => get_option( 'admin_email' ),
			'currency'       => 'usd',
			'stripe_key'     => '',
			'webhook_secret' => '',
			'terms_page'     => 0,
			'plans_page'     => 0,
			'join_page'      => 0,
			'account_page'   => 0,
			'ask_dob'        => 1,
			'max_family'     => 4,
			'remind_days'    => 14,
			'disclaimer'     => __( 'This is a membership plan with the practice, not dental insurance.', 'chairside' ),
		);
	}

	/** All settings. */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** The Stripe secret key: the CHAIRSIDE_STRIPE_KEY constant wins. */
	public static function stripe_key() {
		if ( defined( 'CHAIRSIDE_STRIPE_KEY' ) && CHAIRSIDE_STRIPE_KEY ) {
			return (string) CHAIRSIDE_STRIPE_KEY;
		}
		return (string) self::get( 'stripe_key' );
	}

	/** The webhook signing secret: the CHAIRSIDE_WEBHOOK_SECRET constant wins. */
	public static function webhook_secret() {
		if ( defined( 'CHAIRSIDE_WEBHOOK_SECRET' ) && CHAIRSIDE_WEBHOOK_SECRET ) {
			return (string) CHAIRSIDE_WEBHOOK_SECRET;
		}
		return (string) self::get( 'webhook_secret' );
	}

	/**
	 * Saves settings. Secrets stay as they were when left empty.
	 *
	 * @param array $in Raw input.
	 */
	public static function save( array $in ) {
		$old = self::all();
		$new = array(
			'practice'       => sanitize_text_field( isset( $in['practice'] ) ? $in['practice'] : $old['practice'] ),
			'notify'         => sanitize_email( isset( $in['notify'] ) ? $in['notify'] : $old['notify'] ),
			'currency'       => isset( $in['currency'] ) && preg_match( '/^[a-z]{3}$/', strtolower( $in['currency'] ) ) ? strtolower( $in['currency'] ) : $old['currency'],
			'stripe_key'     => $old['stripe_key'],
			'webhook_secret' => $old['webhook_secret'],
			'terms_page'     => isset( $in['terms_page'] ) ? absint( $in['terms_page'] ) : $old['terms_page'],
			'plans_page'     => isset( $in['plans_page'] ) ? absint( $in['plans_page'] ) : $old['plans_page'],
			'join_page'      => isset( $in['join_page'] ) ? absint( $in['join_page'] ) : $old['join_page'],
			'account_page'   => isset( $in['account_page'] ) ? absint( $in['account_page'] ) : $old['account_page'],
			'ask_dob'        => empty( $in['ask_dob'] ) ? 0 : 1,
			'max_family'     => isset( $in['max_family'] ) ? min( 8, absint( $in['max_family'] ) ) : $old['max_family'],
			'remind_days'    => isset( $in['remind_days'] ) ? min( 60, max( 1, absint( $in['remind_days'] ) ) ) : $old['remind_days'],
			'disclaimer'     => sanitize_text_field( isset( $in['disclaimer'] ) ? $in['disclaimer'] : $old['disclaimer'] ),
		);
		foreach ( array( 'stripe_key', 'webhook_secret' ) as $secret ) {
			if ( ! empty( $in[ 'forget_' . $secret ] ) ) {
				$new[ $secret ] = '';
			} elseif ( isset( $in[ $secret ] ) && '' !== trim( $in[ $secret ] ) ) {
				$new[ $secret ] = trim( sanitize_text_field( $in[ $secret ] ) );
			}
		}
		update_option( self::OPTION, $new, false );
		return $new;
	}

	/** Plans, keyed by id. */
	public static function plans() {
		$plans = get_option( self::PLANS, array() );
		return is_array( $plans ) ? $plans : array();
	}

	/** Plans patients can join. */
	public static function active_plans() {
		return array_filter(
			self::plans(),
			static function ( $p ) {
				return ! empty( $p['active'] );
			}
		);
	}

	/**
	 * One plan.
	 *
	 * @param string $id Plan id.
	 */
	public static function plan( $id ) {
		$plans = self::plans();
		return isset( $plans[ $id ] ) ? $plans[ $id ] : null;
	}

	/**
	 * Saves plans from the editor rows. Rows with no name are dropped.
	 *
	 * @param array $rows Rows of name, price, interval, extra, includes, active, id.
	 */
	public static function save_plans( array $rows ) {
		$old   = self::plans();
		$plans = array();
		foreach ( $rows as $row ) {
			$name = isset( $row['name'] ) ? sanitize_text_field( $row['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			$id = isset( $row['id'] ) ? sanitize_key( $row['id'] ) : '';
			if ( '' === $id || isset( $plans[ $id ] ) ) {
				$base = sanitize_key( sanitize_title( $name ) );
				$base = '' === $base ? 'plan' : $base;
				$id   = $base;
				for ( $i = 2; isset( $plans[ $id ] ) || isset( $old[ $id ] ); $i++ ) {
					$id = $base . '-' . $i;
				}
			}
			$plans[ $id ] = array(
				'id'       => $id,
				'name'     => $name,
				'price'    => self::money( isset( $row['price'] ) ? $row['price'] : 0 ),
				'interval' => isset( $row['interval'] ) && 'month' === $row['interval'] ? 'month' : 'year',
				'extra'    => self::money( isset( $row['extra'] ) ? $row['extra'] : 0 ),
				'includes' => isset( $row['includes'] ) ? sanitize_textarea_field( $row['includes'] ) : '',
				'active'   => empty( $row['active'] ) ? 0 : 1,
			);
		}
		update_option( self::PLANS, $plans, false );
		return $plans;
	}

	/**
	 * A money amount from text, like "29", "29.50" or "1,299.00".
	 *
	 * @param mixed $value Text.
	 */
	public static function money( $value ) {
		$value = preg_replace( '/[^0-9.]/', '', str_replace( ',', '', (string) $value ) );
		return round( max( 0, (float) $value ), 2 );
	}

	/**
	 * What a plan includes, one benefit a line. "2x Checkup" counts uses per membership year.
	 *
	 * @param array $plan Plan.
	 * @return array[] Each with text and limit (0 for no count).
	 */
	public static function benefits( array $plan ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $plan['includes'] ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(\d+)\s*[x×]\s+(.+)$/iu', $line, $m ) ) {
				$out[] = array(
					'text'  => trim( $m[2] ),
					'limit' => (int) $m[1],
				);
			} else {
				$out[] = array(
					'text'  => $line,
					'limit' => 0,
				);
			}
		}
		return $out;
	}

	/**
	 * A price for people to read.
	 *
	 * @param float  $amount   Amount.
	 * @param string $interval month, year or ''.
	 */
	public static function price_text( $amount, $interval = '' ) {
		$currency = strtoupper( self::get( 'currency' ) );
		$symbols  = array(
			'USD' => '$',
			'CAD' => 'CA$',
			'AUD' => 'A$',
			'NZD' => 'NZ$',
			'GBP' => '£',
			'EUR' => '€',
			'INR' => '₹',
		);
		$decimals = Stripe::zero_decimal( $currency ) ? 0 : 2;
		$num      = number_format_i18n( $amount, floor( $amount ) == $amount ? 0 : $decimals ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- whole amounts.
		$text     = isset( $symbols[ $currency ] ) ? $symbols[ $currency ] . $num : $num . ' ' . $currency;
		if ( 'month' === $interval ) {
			/* translators: %s: price. */
			return sprintf( __( '%s a month', 'chairside' ), $text );
		}
		if ( 'year' === $interval ) {
			/* translators: %s: price. */
			return sprintf( __( '%s a year', 'chairside' ), $text );
		}
		return $text;
	}
}
