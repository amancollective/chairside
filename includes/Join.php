<?php
/**
 * [chairside_plans] and [chairside_join]: plan cards and the sign-up form that hands over to Stripe Checkout.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Join {

	/** Hooks. */
	public static function init() {
		add_shortcode( 'chairside_plans', array( __CLASS__, 'plans' ) );
		add_shortcode( 'chairside_join', array( __CLASS__, 'form' ) );
		add_action( 'admin_post_chairside_join', array( __CLASS__, 'submit' ) );
		add_action( 'admin_post_nopriv_chairside_join', array( __CLASS__, 'submit' ) );
		add_action( 'init', array( __CLASS__, 'blocks' ) );
	}

	/** Server-rendered blocks for the editor. */
	public static function blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'chairside-blocks', plugins_url( 'blocks/editor.js', CHAIRSIDE_FILE ), array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), CHAIRSIDE_VERSION, true );
		register_block_type(
			'chairside/plans',
			array(
				'api_version'     => 3,
				'editor_script'   => 'chairside-blocks',
				'render_callback' => array( __CLASS__, 'plans' ),
			)
		);
		register_block_type(
			'chairside/join',
			array(
				'api_version'     => 3,
				'editor_script'   => 'chairside-blocks',
				'render_callback' => array( __CLASS__, 'form' ),
			)
		);
	}

	/** Styles. */
	private static function style() {
		wp_enqueue_style( 'chairside', plugins_url( 'assets/chairside.css', CHAIRSIDE_FILE ), array(), CHAIRSIDE_VERSION );
	}

	/**
	 * Plan cards.
	 *
	 * @param array|string $atts Attributes: button text.
	 */
	public static function plans( $atts = array() ) {
		$a     = shortcode_atts( array( 'button' => __( 'Join', 'chairside' ) ), is_array( $atts ) ? $atts : array(), 'chairside_plans' );
		$plans = Settings::active_plans();
		self::style();
		if ( ! $plans ) {
			return current_user_can( 'manage_options' ) ? '<p class="chairside-note">' . esc_html__( 'Add a plan in Chairside > Plans and it will show here.', 'chairside' ) . '</p>' : '';
		}
		$join = (int) Settings::get( 'join_page' );
		$base = $join && get_permalink( $join ) ? get_permalink( $join ) : '';
		$html = '<div class="chairside-plans">';
		foreach ( $plans as $plan ) {
			$html .= '<div class="chairside-plan"><h3>' . esc_html( $plan['name'] ) . '</h3><p class="chairside-price">' . esc_html( Settings::price_text( $plan['price'], $plan['interval'] ) ) . '</p>';
			if ( $plan['extra'] > 0 ) {
				/* translators: %s: price. */
				$html .= '<p class="chairside-extra">' . esc_html( sprintf( __( 'Add family for %s each', 'chairside' ), Settings::price_text( $plan['extra'], $plan['interval'] ) ) ) . '</p>';
			}
			$html .= '<ul>';
			foreach ( Settings::benefits( $plan ) as $b ) {
				$html .= '<li>' . esc_html( $b['limit'] ? $b['limit'] . ' × ' . $b['text'] : $b['text'] ) . '</li>';
			}
			$html .= '</ul>';
			if ( $base ) {
				$html .= '<a class="wp-element-button chairside-button" href="' . esc_url( add_query_arg( 'plan', $plan['id'], $base ) ) . '">' . esc_html( $a['button'] ) . '</a>';
			}
			$html .= '</div>';
		}
		$html .= '</div>';
		if ( Settings::get( 'disclaimer' ) ) {
			$html .= '<p class="chairside-disclaimer">' . esc_html( Settings::get( 'disclaimer' ) ) . '</p>';
		}
		return $html;
	}

	/**
	 * The sign-up form, or the result of a payment.
	 *
	 * @param array|string $atts Attributes: plan.
	 */
	public static function form( $atts = array() ) {
		self::style();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only choose which message to show.
		if ( isset( $_GET['chairside_session'] ) ) {
			return self::returned( sanitize_text_field( wp_unslash( $_GET['chairside_session'] ) ) );
		}
		$notice = '';
		if ( isset( $_GET['chairside_cancelled'] ) ) {
			$notice = '<p class="chairside-note">' . esc_html__( 'You didn’t finish paying, so you haven’t joined yet. You can try again below.', 'chairside' ) . '</p>';
		}
		if ( isset( $_GET['chairside_desk'] ) ) {
			return '<p class="chairside-note chairside-ok">' . esc_html__( 'Thanks. We’ve got your details and will call you to take the first payment and start your membership.', 'chairside' ) . '</p>';
		}
		$values = array();
		if ( isset( $_GET['chairside_form'] ) ) {
			$saved  = get_transient( 'chairside_form_' . sanitize_key( $_GET['chairside_form'] ) );
			$values = is_array( $saved ) ? $saved : array();
			if ( ! empty( $values['error'] ) ) {
				$notice = '<p class="chairside-note chairside-error" role="alert">' . esc_html( $values['error'] ) . '</p>';
			}
		}
		$a      = shortcode_atts( array( 'plan' => '' ), is_array( $atts ) ? $atts : array(), 'chairside_join' );
		$chosen = isset( $values['plan'] ) ? $values['plan'] : ( isset( $_GET['plan'] ) ? sanitize_key( $_GET['plan'] ) : sanitize_key( $a['plan'] ) );
		// phpcs:enable
		$plans = Settings::active_plans();
		if ( ! $plans ) {
			return current_user_can( 'manage_options' ) ? '<p class="chairside-note">' . esc_html__( 'Add a plan in Chairside > Plans first.', 'chairside' ) . '</p>' : '';
		}
		$v    = static function ( $key ) use ( $values ) {
			return isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
		};
		$html = $notice . '<form class="chairside-join" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= wp_nonce_field( 'chairside_join', '_chairside', true, false );
		$html .= '<input type="hidden" name="action" value="chairside_join"><input type="hidden" name="back" value="' . esc_attr( get_permalink() ? get_permalink() : home_url( '/' ) ) . '"><input type="hidden" name="started" value="' . esc_attr( time() ) . '">';
		$html .= '<p class="chairside-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'chairside' ) . ' <input name="website" tabindex="-1" autocomplete="off"></label></p>';
		$html .= '<fieldset><legend>' . esc_html__( 'Plan', 'chairside' ) . '</legend>';
		$first = true;
		foreach ( $plans as $plan ) {
			$checked = $chosen ? $chosen === $plan['id'] : $first;
			$extra   = $plan['extra'] > 0 ? ' · ' . sprintf( /* translators: %s: price. */ __( '%s per extra person', 'chairside' ), Settings::price_text( $plan['extra'] ) ) : '';
			$html   .= '<label class="chairside-choice"><input type="radio" name="plan" value="' . esc_attr( $plan['id'] ) . '"' . checked( $checked, true, false ) . ' required> <strong>' . esc_html( $plan['name'] ) . '</strong> ' . esc_html( Settings::price_text( $plan['price'], $plan['interval'] ) . $extra ) . '</label>';
			$first   = false;
		}
		$html .= '</fieldset><fieldset><legend>' . esc_html__( 'Main member', 'chairside' ) . '</legend>';
		$html .= self::field( 'name', __( 'Full name', 'chairside' ), $v( 'name' ), 'text', true, 'name' );
		$html .= self::field( 'email', __( 'Email', 'chairside' ), $v( 'email' ), 'email', true, 'email' );
		$html .= self::field( 'phone', __( 'Phone', 'chairside' ), $v( 'phone' ), 'tel', true, 'tel' );
		if ( Settings::get( 'ask_dob' ) ) {
			$html .= self::field( 'dob', __( 'Date of birth', 'chairside' ), $v( 'dob' ), 'date', true, 'bday' );
		}
		$html .= '</fieldset>';
		$max   = (int) Settings::get( 'max_family' );
		if ( $max > 0 && array_filter( wp_list_pluck( $plans, 'extra' ) ) ) {
			$html .= '<fieldset><legend>' . esc_html__( 'Family on the same plan (optional)', 'chairside' ) . '</legend>';
			for ( $i = 0; $i < $max; $i++ ) {
				$html .= '<div class="chairside-row">' . self::field( 'family[' . $i . '][name]', __( 'Name', 'chairside' ), $v( 'family_' . $i . '_name' ), 'text', false, 'off' );
				if ( Settings::get( 'ask_dob' ) ) {
					$html .= self::field( 'family[' . $i . '][dob]', __( 'Date of birth', 'chairside' ), $v( 'family_' . $i . '_dob' ), 'date', false, 'off' );
				}
				$html .= '</div>';
			}
			$html .= '</fieldset>';
		}
		$terms = (int) Settings::get( 'terms_page' );
		if ( $terms && get_permalink( $terms ) ) {
			$html .= '<p><label><input type="checkbox" name="terms" value="1" required> ' . sprintf(
				/* translators: %s: link to the terms. */
				esc_html__( 'I’ve read and agree to the %s.', 'chairside' ),
				'<a href="' . esc_url( get_permalink( $terms ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'membership terms', 'chairside' ) . '</a>'
			) . '</label></p>';
		}
		if ( Settings::get( 'disclaimer' ) ) {
			$html .= '<p class="chairside-disclaimer">' . esc_html( Settings::get( 'disclaimer' ) ) . '</p>';
		}
		$label = Stripe::ready() ? __( 'Continue to payment', 'chairside' ) : __( 'Send my details', 'chairside' );
		$html .= '<p><button type="submit" class="wp-element-button chairside-button">' . esc_html( $label ) . '</button></p></form>';
		return $html;
	}

	/**
	 * One form field.
	 *
	 * @param string $name         Field name.
	 * @param string $label        Label.
	 * @param string $value        Value.
	 * @param string $type         Input type.
	 * @param bool   $required     Required.
	 * @param string $autocomplete Autocomplete hint.
	 */
	private static function field( $name, $label, $value, $type, $required, $autocomplete ) {
		$id = 'chairside-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', $name ) );
		return '<p class="chairside-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $id ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" autocomplete="' . esc_attr( $autocomplete ) . '"' . ( $required ? ' required' : '' ) . '></p>';
	}

	/** Handles the form. */
	public static function submit() {
		$in   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked just below.
		$back = isset( $in['back'] ) ? wp_validate_redirect( esc_url_raw( $in['back'] ), home_url( '/' ) ) : home_url( '/' );
		if ( ! isset( $in['_chairside'] ) || ! wp_verify_nonce( sanitize_key( $in['_chairside'] ), 'chairside_join' ) ) {
			return self::go( self::again( $back, array(), __( 'The form timed out. Please try again.', 'chairside' ) ) );
		}
		$result = self::handle( $in, $back );
		self::go( $result );
	}

	/**
	 * Checks the form, saves the member and starts payment.
	 *
	 * @param array  $in   Form input.
	 * @param string $back Page with the form.
	 * @return string Where to send the browser.
	 */
	public static function handle( array $in, $back ) {
		$plan   = Settings::plan( isset( $in['plan'] ) ? sanitize_key( $in['plan'] ) : '' );
		$keep   = array(
			'plan'  => $plan ? $plan['id'] : '',
			'name'  => isset( $in['name'] ) ? sanitize_text_field( $in['name'] ) : '',
			'email' => isset( $in['email'] ) ? sanitize_email( $in['email'] ) : '',
			'phone' => isset( $in['phone'] ) ? sanitize_text_field( $in['phone'] ) : '',
			'dob'   => isset( $in['dob'] ) ? self::date( $in['dob'] ) : '',
		);
		$family = array();
		$max    = (int) Settings::get( 'max_family' );
		foreach ( isset( $in['family'] ) && is_array( $in['family'] ) ? array_slice( $in['family'], 0, $max ) : array() as $i => $person ) {
			$name = isset( $person['name'] ) ? sanitize_text_field( $person['name'] ) : '';
			$dob  = isset( $person['dob'] ) ? self::date( $person['dob'] ) : '';
			$keep[ 'family_' . $i . '_name' ] = $name;
			$keep[ 'family_' . $i . '_dob' ]  = $dob;
			if ( '' !== $name ) {
				$family[] = array(
					'name' => $name,
					'dob'  => $dob,
				);
			}
		}
		if ( ! empty( $in['website'] ) || ( isset( $in['started'] ) && time() - (int) $in['started'] < 3 ) ) {
			return add_query_arg( 'chairside_desk', '1', $back );
		}
		$error = '';
		if ( ! $plan || empty( $plan['active'] ) ) {
			$error = __( 'Please choose a plan.', 'chairside' );
		} elseif ( '' === $keep['name'] || ! is_email( $keep['email'] ) || '' === $keep['phone'] ) {
			$error = __( 'Please fill in your name, a working email address and a phone number.', 'chairside' );
		} elseif ( Settings::get( 'ask_dob' ) && '' === $keep['dob'] ) {
			$error = __( 'Please add your date of birth.', 'chairside' );
		} elseif ( $family && $plan['extra'] <= 0 ) {
			$error = __( 'This plan covers one person. Choose a family plan, or leave the family names empty.', 'chairside' );
		} elseif ( (int) Settings::get( 'terms_page' ) && empty( $in['terms'] ) ) {
			$error = __( 'Please tick the box to agree to the membership terms.', 'chairside' );
		} elseif ( ! self::allowed() ) {
			$error = __( 'Too many sign-ups from here in the last hour. Please call us instead.', 'chairside' );
		}
		if ( '' !== $error ) {
			return self::again( $back, $keep, $error );
		}
		$amount = $plan['price'] + count( $family ) * $plan['extra'];
		$id     = Store::add(
			array(
				'plan'   => $plan['id'],
				'name'   => $keep['name'],
				'email'  => strtolower( $keep['email'] ),
				'phone'  => $keep['phone'],
				'dob'    => $keep['dob'],
				'family' => $family,
				'amount' => $amount,
				'method' => Stripe::ready() ? 'stripe' : 'desk',
			)
		);
		$member = Store::get( $id );
		if ( ! Stripe::ready() ) {
			Store::update( $id, array( 'status' => 'pending' ) );
			Store::log( $id, 'note', __( 'Signed up online. Take the first payment at the desk.', 'chairside' ) );
			Mail::practice( $member, 'desk' );
			return add_query_arg( 'chairside_desk', '1', $back );
		}
		$url = Stripe::checkout( $member, $plan, $back );
		if ( is_wp_error( $url ) ) {
			Store::log( $id, 'note', 'Stripe: ' . $url->get_error_message() );
			return self::again( $back, $keep, __( 'We couldn’t open the payment page just now. Please try again in a minute, or call us.', 'chairside' ) );
		}
		return $url;
	}

	/**
	 * Back to the form with what was typed and a message.
	 *
	 * @param string $back  Form page.
	 * @param array  $keep  Values.
	 * @param string $error Message.
	 */
	private static function again( $back, array $keep, $error ) {
		$key           = strtolower( wp_generate_password( 16, false ) );
		$keep['error'] = $error;
		set_transient( 'chairside_form_' . $key, $keep, 15 * MINUTE_IN_SECONDS );
		return add_query_arg( 'chairside_form', $key, remove_query_arg( array( 'chairside_form', 'chairside_cancelled' ), $back ) );
	}

	/**
	 * Redirects, unless tests turn that off.
	 *
	 * @param string $url Where.
	 */
	private static function go( $url ) {
		if ( apply_filters( 'chairside_redirect', true, $url ) ) {
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe's checkout page is on another host.
			exit;
		}
		return $url;
	}

	/** Up to 5 sign-ups an hour from one address. */
	private static function allowed() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'chairside_rate_' . substr( hash_hmac( 'sha256', $ip, wp_salt() ), 0, 20 );
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * A Y-m-d date in the past, or ''.
	 *
	 * @param string $value Input.
	 */
	private static function date( $value ) {
		$value = sanitize_text_field( (string) $value );
		$d     = \DateTime::createFromFormat( '!Y-m-d', $value );
		return $d && $d->format( 'Y-m-d' ) === $value && $d->getTimestamp() < time() && (int) $d->format( 'Y' ) > 1900 ? $value : '';
	}

	/**
	 * After Stripe Checkout: confirms with Stripe so the membership starts even before the webhook arrives.
	 *
	 * @param string $session Checkout Session id.
	 */
	public static function returned( $session ) {
		$ok = '<p class="chairside-note chairside-ok">' . esc_html__( 'Welcome! Your membership is active. We’ve emailed you the details.', 'chairside' ) . '</p>';
		if ( ! preg_match( '/^cs_[A-Za-z0-9_]+$/', $session ) ) {
			return '';
		}
		$data = Stripe::call(
			'GET',
			'checkout/sessions/' . $session,
			array( 'expand' => array( 'subscription' ) )
		);
		if ( is_wp_error( $data ) ) {
			return '<p class="chairside-note">' . esc_html__( 'Thanks. We’re confirming your payment and will email you as soon as your membership starts.', 'chairside' ) . '</p>';
		}
		$member = Store::get( isset( $data['client_reference_id'] ) ? (int) $data['client_reference_id'] : 0 );
		if ( ! $member ) {
			return '';
		}
		if ( 'pending' !== $member['status'] ) {
			return $ok;
		}
		if ( isset( $data['status'] ) && 'complete' === $data['status'] && isset( $data['payment_status'] ) && in_array( $data['payment_status'], array( 'paid', 'no_payment_required' ), true ) ) {
			Webhook::from_session( $data );
			return $ok;
		}
		return '<p class="chairside-note">' . esc_html__( 'Thanks. We’re confirming your payment and will email you as soon as your membership starts.', 'chairside' ) . '</p>';
	}
}
