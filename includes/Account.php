<?php
/**
 * [chairside_account]: patients get a one-hour link by email, then see their plan, benefits used and
 * a printable member card, and can open Stripe's page to change their card or cancel.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Account {

	/** Hooks. */
	public static function init() {
		add_shortcode( 'chairside_account', array( __CLASS__, 'render' ) );
		foreach ( array( 'chairside_link', 'chairside_portal' ) as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, $action ) );
			add_action( 'admin_post_nopriv_' . $action, array( __CLASS__, $action ) );
		}
	}

	/**
	 * Makes a one-hour link for an email address.
	 *
	 * @param string $email Address.
	 * @param string $page  Account page.
	 */
	public static function make_link( $email, $page ) {
		$key = wp_generate_password( 32, false );
		set_transient( 'chairside_key_' . hash( 'sha256', $key ), strtolower( $email ), HOUR_IN_SECONDS );
		return add_query_arg( 'chairside_key', $key, $page );
	}

	/**
	 * The email a link belongs to.
	 *
	 * @param string $key Key from the link.
	 */
	public static function email_for( $key ) {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', (string) $key ) ) {
			return '';
		}
		$email = get_transient( 'chairside_key_' . hash( 'sha256', $key ) );
		return is_string( $email ) ? $email : '';
	}

	/** Sends a link. Says the same thing whether or not the address has a membership. */
	public static function chairside_link() {
		check_admin_referer( 'chairside_link', '_chairside' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$back  = isset( $_POST['back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ) ), home_url( '/' ) ) : home_url( '/' );
		self::send_link( $email, $back );
		self::go( add_query_arg( 'chairside_sent', '1', $back ) );
	}

	/**
	 * Emails a link when the address has a membership, at most 3 an hour.
	 *
	 * @param string $email Address.
	 * @param string $back  Account page.
	 */
	public static function send_link( $email, $back ) {
		$email = strtolower( $email );
		if ( ! is_email( $email ) || ! Store::by_email( $email ) ) {
			return false;
		}
		$rate = 'chairside_links_' . md5( strtolower( $email ) );
		$sent = (int) get_transient( $rate );
		if ( $sent >= 3 ) {
			return false;
		}
		set_transient( $rate, $sent + 1, HOUR_IN_SECONDS );
		Mail::link( $email, self::make_link( $email, remove_query_arg( array( 'chairside_sent', 'chairside_key' ), $back ) ) );
		return true;
	}

	/** Opens Stripe's page for the member's card. */
	public static function chairside_portal() {
		check_admin_referer( 'chairside_portal', '_chairside' );
		$key    = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$id     = isset( $_POST['member'] ) ? absint( $_POST['member'] ) : 0;
		$back   = isset( $_POST['back'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['back'] ) ), home_url( '/' ) ) : home_url( '/' );
		$result = self::portal( $key, $id, $back );
		self::go( is_wp_error( $result ) ? add_query_arg( 'chairside_problem', '1', $back ) : $result );
	}

	/**
	 * The Stripe page for a member, if the link owns that membership.
	 *
	 * @param string $key  Link key.
	 * @param int    $id   Member id.
	 * @param string $back Page to return to.
	 * @return string|\WP_Error
	 */
	public static function portal( $key, $id, $back ) {
		$email  = self::email_for( $key );
		$member = Store::get( $id );
		if ( '' === $email || ! $member || $member['email'] !== $email ) {
			return new \WP_Error( 'chairside_link', __( 'That link has run out. Ask for a new one.', 'chairside' ) );
		}
		return Stripe::portal( $member, $back );
	}

	/**
	 * Redirects, unless tests turn that off.
	 *
	 * @param string $url Where.
	 */
	private static function go( $url ) {
		if ( apply_filters( 'chairside_redirect', true, $url ) ) {
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe's page is on another host.
			exit;
		}
	}

	/** The page. */
	public static function render() {
		wp_enqueue_style( 'chairside', plugins_url( 'assets/chairside.css', CHAIRSIDE_FILE ), array(), CHAIRSIDE_VERSION );
		$here = get_permalink() ? get_permalink() : home_url( '/' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the key is the check.
		$key = isset( $_GET['chairside_key'] ) ? sanitize_text_field( wp_unslash( $_GET['chairside_key'] ) ) : '';
		$out = '';
		if ( isset( $_GET['chairside_problem'] ) ) {
			$out .= '<p class="chairside-note chairside-error">' . esc_html__( 'We couldn’t open the card page. Please try again, or call us.', 'chairside' ) . '</p>';
		}
		if ( isset( $_GET['chairside_sent'] ) ) {
			return $out . '<p class="chairside-note chairside-ok">' . esc_html__( 'If that email has a membership with us, a link is on its way. It works for one hour.', 'chairside' ) . '</p>';
		}
		// phpcs:enable
		$email = self::email_for( $key );
		if ( '' === $email ) {
			if ( '' !== $key ) {
				$out .= '<p class="chairside-note">' . esc_html__( 'That link has run out. Ask for a new one below.', 'chairside' ) . '</p>';
			}
			$out .= '<form class="chairside-join" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'chairside_link', '_chairside', true, false );
			$out .= '<input type="hidden" name="action" value="chairside_link"><input type="hidden" name="back" value="' . esc_attr( $here ) . '">';
			$out .= '<p class="chairside-field"><label for="chairside-account-email">' . esc_html__( 'Email you joined with', 'chairside' ) . '</label><input id="chairside-account-email" type="email" name="email" required autocomplete="email"></p>';
			return $out . '<p><button class="wp-element-button chairside-button" type="submit">' . esc_html__( 'Email me a link', 'chairside' ) . '</button></p></form>';
		}
		$statuses = Store::statuses();
		foreach ( Store::by_email( $email ) as $m ) {
			$plan = Settings::plan( $m['plan'] );
			$out .= '<section class="chairside-card"><div class="chairside-card-head"><strong>' . esc_html( Settings::get( 'practice' ) ) . '</strong><span>' . esc_html( $plan ? $plan['name'] : $m['plan'] ) . '</span></div>';
			/* translators: %s: member number. */
			$out .= '<p class="chairside-number">' . esc_html( sprintf( __( 'Member no. %s', 'chairside' ), self::number( $m ) ) ) . '</p>';
			$out .= '<p>' . esc_html( implode( ', ', Members::people( $m ) ) ) . '</p>';
			$out .= '<p><span class="chairside-status chairside-' . esc_attr( $m['status'] ) . '">' . esc_html( isset( $statuses[ $m['status'] ] ) ? $statuses[ $m['status'] ] : $m['status'] ) . '</span> ';
			if ( $m['ends'] && 'cancelled' !== $m['status'] ) {
				/* translators: %s: date. */
				$out .= esc_html( sprintf( __( 'Ends on %s', 'chairside' ), Members::date( $m['ends'] ) ) );
			} elseif ( in_array( $m['status'], array( 'active', 'past_due' ), true ) ) {
				/* translators: %s: date. */
				$out .= esc_html( sprintf( 'stripe' === $m['method'] ? __( 'Renews on %s', 'chairside' ) : __( 'Paid until %s', 'chairside' ), Members::date( $m['paid_through'] ) ) );
			}
			$out .= '</p></section>';
			$benefits = Members::benefits( $m );
			if ( $benefits && in_array( $m['status'], array( 'active', 'past_due' ), true ) ) {
				$out .= '<h3>' . esc_html__( 'This membership year', 'chairside' ) . '</h3><ul class="chairside-benefits">';
				foreach ( $benefits as $b ) {
					/* translators: 1: benefit, 2: used, 3: allowed. */
					$out .= '<li>' . esc_html( $b['limit'] ? sprintf( __( '%1$s: %2$d of %3$d used', 'chairside' ), $b['text'], $b['used'], $b['limit'] ) : $b['text'] ) . '</li>';
				}
				$out .= '</ul>';
			}
			$out .= '<p class="chairside-actions"><button type="button" class="wp-element-button chairside-button chairside-print" onclick="window.print()">' . esc_html__( 'Print my card', 'chairside' ) . '</button>';
			if ( 'stripe' === $m['method'] && '' !== $m['stripe_customer'] && 'cancelled' !== $m['status'] ) {
				$out .= ' <form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="chairside-inline">' . wp_nonce_field( 'chairside_portal', '_chairside', true, false ) . '<input type="hidden" name="action" value="chairside_portal"><input type="hidden" name="key" value="' . esc_attr( $key ) . '"><input type="hidden" name="member" value="' . esc_attr( $m['id'] ) . '"><input type="hidden" name="back" value="' . esc_attr( add_query_arg( 'chairside_key', $key, $here ) ) . '"><button class="wp-element-button chairside-button" type="submit">' . esc_html__( 'Change card or cancel', 'chairside' ) . '</button></form>';
			}
			$out .= '</p>';
		}
		return $out;
	}

	/**
	 * A member number to show at the desk.
	 *
	 * @param array $member Member.
	 */
	public static function number( array $member ) {
		return 'CS' . str_pad( (string) $member['id'], 5, '0', STR_PAD_LEFT );
	}
}
