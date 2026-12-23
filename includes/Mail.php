<?php
/**
 * Emails to members and to the practice.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Mail {

	/**
	 * Sends one email.
	 *
	 * @param string   $to      Address.
	 * @param string   $subject Subject.
	 * @param string[] $lines   Paragraphs (plain text).
	 * @param array    $button  Optional label and url.
	 */
	public static function send( $to, $subject, array $lines, array $button = array() ) {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$practice = Settings::get( 'practice' );
		$html     = '<div style="font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;color:#073746;font-size:16px;line-height:1.5">';
		$html    .= '<p style="font-size:20px;font-weight:700;color:#0F6E8C;margin:0 0 16px">' . esc_html( $practice ) . '</p>';
		foreach ( $lines as $line ) {
			$html .= '<p>' . nl2br( esc_html( $line ) ) . '</p>';
		}
		if ( $button ) {
			$html .= '<p><a href="' . esc_url( $button['url'] ) . '" style="display:inline-block;background:#0F6E8C;color:#fff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600">' . esc_html( $button['label'] ) . '</a></p>';
		}
		$html   .= '</div>';
		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'X-Chairside: 1' );
		$reply   = Settings::get( 'notify' );
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		return wp_mail( $to, $subject, $html, $headers );
	}

	/**
	 * Welcome to a new member.
	 *
	 * @param array $member Member.
	 */
	public static function welcome( array $member ) {
		$plan  = Settings::plan( $member['plan'] );
		$lines = array(
			/* translators: %s: first name. */
			sprintf( __( 'Hi %s,', 'chairside' ), self::first( $member['name'] ) ),
			/* translators: 1: plan name, 2: practice name. */
			sprintf( __( 'Welcome to the %1$s at %2$s. Your membership is active now.', 'chairside' ), $plan ? $plan['name'] : $member['plan'], Settings::get( 'practice' ) ),
			/* translators: %s: names. */
			sprintf( __( 'Covered: %s', 'chairside' ), implode( ', ', Members::people( $member ) ) ),
		);
		if ( $plan ) {
			$included = wp_list_pluck( Settings::benefits( $plan ), 'text' );
			if ( $included ) {
				$lines[] = __( 'Your plan includes:', 'chairside' ) . "\n- " . implode( "\n- ", $included );
			}
			/* translators: 1: price, 2: date. */
			$lines[] = sprintf( __( 'You pay %1$s, and it renews on its own. Next payment: %2$s.', 'chairside' ), Settings::price_text( $member['amount'], $plan['interval'] ), Members::date( $member['paid_through'] ) );
		}
		$lines[] = __( 'Call us to book your first visit and mention your membership.', 'chairside' );
		/* translators: %s: practice name. */
		self::send( $member['email'], sprintf( __( 'Welcome to your membership at %s', 'chairside' ), Settings::get( 'practice' ) ), $lines, self::account_button() );
	}

	/**
	 * A renewal card payment failed.
	 *
	 * @param array $member Member.
	 */
	public static function failed( array $member ) {
		self::send(
			$member['email'],
			__( 'Your membership payment didn’t go through', 'chairside' ),
			array(
				/* translators: %s: first name. */
				sprintf( __( 'Hi %s,', 'chairside' ), self::first( $member['name'] ) ),
				__( 'We couldn’t take this period’s payment for your dental membership. Your card company will try again over the next few days.', 'chairside' ),
				__( 'You can update your card on your membership page so your plan carries on without a break.', 'chairside' ),
			),
			self::account_button( __( 'Update my card', 'chairside' ) )
		);
	}

	/**
	 * Renewal reminder.
	 *
	 * @param array $member Member.
	 */
	public static function reminder( array $member ) {
		$plan  = Settings::plan( $member['plan'] );
		$lines = array(
			/* translators: %s: first name. */
			sprintf( __( 'Hi %s,', 'chairside' ), self::first( $member['name'] ) ),
		);
		if ( 'stripe' === $member['method'] && '' !== $member['stripe_subscription'] ) {
			/* translators: 1: plan name, 2: date, 3: price. */
			$lines[] = sprintf( __( 'Your %1$s renews on %2$s, and we’ll take %3$s from the card on file.', 'chairside' ), $plan ? $plan['name'] : $member['plan'], Members::date( $member['paid_through'] ), Settings::price_text( $member['amount'] ) );
			$lines[] = __( 'Nothing to do if you’d like to carry on. You can change your card or cancel on your membership page.', 'chairside' );
		} else {
			/* translators: 1: plan name, 2: date. */
			$lines[] = sprintf( __( 'Your %1$s ends on %2$s.', 'chairside' ), $plan ? $plan['name'] : $member['plan'], Members::date( $member['paid_through'] ) );
			$lines[] = __( 'To renew, call us or pay at the front desk on your next visit.', 'chairside' );
		}
		/* translators: %s: date. */
		self::send( $member['email'], sprintf( __( 'Your dental membership renews on %s', 'chairside' ), Members::date( $member['paid_through'] ) ), $lines, 'stripe' === $member['method'] ? self::account_button() : array() );
	}

	/**
	 * A one-hour link to the member page.
	 *
	 * @param string $email Address.
	 * @param string $url   Link.
	 */
	public static function link( $email, $url ) {
		self::send(
			$email,
			/* translators: %s: practice name. */
			sprintf( __( 'Your membership page at %s', 'chairside' ), Settings::get( 'practice' ) ),
			array( __( 'Here’s your link to see your membership, update your card or cancel. It works for one hour.', 'chairside' ), __( 'If you didn’t ask for this, you can ignore this email.', 'chairside' ) ),
			array(
				'label' => __( 'Open my membership', 'chairside' ),
				'url'   => $url,
			)
		);
	}

	/**
	 * A note to the practice.
	 *
	 * @param array  $member Member.
	 * @param string $what   joined, failed, cancelled, desk.
	 */
	public static function practice( array $member, $what ) {
		$plan     = Settings::plan( $member['plan'] );
		$name     = $plan ? $plan['name'] : $member['plan'];
		$subjects = array(
			/* translators: 1: member name, 2: plan. */
			'joined'    => __( 'New member: %1$s joined the %2$s', 'chairside' ),
			/* translators: 1: member name, 2: plan. */
			'failed'    => __( 'Payment failed: %1$s, %2$s', 'chairside' ),
			/* translators: 1: member name, 2: plan. */
			'cancelled' => __( 'Membership ended: %1$s, %2$s', 'chairside' ),
			/* translators: 1: member name, 2: plan. */
			'desk'      => __( 'New sign-up to take payment for: %1$s, %2$s', 'chairside' ),
		);
		if ( ! isset( $subjects[ $what ] ) ) {
			return;
		}
		self::send(
			Settings::get( 'notify' ),
			sprintf( $subjects[ $what ], $member['name'], $name ),
			array(
				/* translators: %s: names. */
				sprintf( __( 'People: %s', 'chairside' ), implode( ', ', Members::people( $member ) ) ),
				/* translators: 1: email, 2: phone. */
				sprintf( __( 'Email: %1$s  Phone: %2$s', 'chairside' ), $member['email'], $member['phone'] ),
			),
			array(
				'label' => __( 'Open in Chairside', 'chairside' ),
				'url'   => admin_url( 'admin.php?page=chairside&member=' . $member['id'] ),
			)
		);
	}

	/**
	 * Button to the member page, when there is one.
	 *
	 * @param string $label Button text.
	 */
	private static function account_button( $label = '' ) {
		$page = (int) Settings::get( 'account_page' );
		if ( ! $page || ! get_permalink( $page ) ) {
			return array();
		}
		return array(
			'label' => '' !== $label ? $label : __( 'My membership', 'chairside' ),
			'url'   => get_permalink( $page ),
		);
	}

	/**
	 * First name.
	 *
	 * @param string $name Full name.
	 */
	private static function first( $name ) {
		$parts = preg_split( '/\s+/', trim( $name ) );
		return $parts[0];
	}
}
