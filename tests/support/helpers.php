<?php
/**
 * Test helpers: a pretend Stripe, plans and members.
 *
 * @package Chairside
 */

abstract class Chairside_TestCase extends WP_UnitTestCase {

	/** Requests sent to Stripe. */
	protected $sent = array();

	/** Canned Stripe answers by path start. */
	protected $answers = array();

	public function set_up() {
		parent::set_up();
		delete_option( Chairside\Settings::OPTION );
		delete_option( Chairside\Settings::PLANS );
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Chairside\Store::table( 'members' ) ); // phpcs:ignore
		$wpdb->query( 'DELETE FROM ' . Chairside\Store::table( 'events' ) ); // phpcs:ignore
		$this->sent    = array();
		$this->answers = array();
		add_filter( 'chairside_redirect', '__return_false' );
		add_filter( 'pre_http_request', array( $this, 'fake' ), 10, 3 );
		reset_phpmailer_instance();
		$_POST = array();
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	/** Pretend Stripe. */
	public function fake( $pre, $args, $url ) {
		if ( 0 !== strpos( $url, 'https://api.stripe.com/v1/' ) ) {
			return $pre;
		}
		$path = substr( strtok( $url, '?' ), strlen( 'https://api.stripe.com/v1/' ) );
		$body = array();
		if ( isset( $args['body'] ) && is_string( $args['body'] ) ) {
			parse_str( $args['body'], $body );
		}
		$this->sent[] = array(
			'method'  => $args['method'],
			'path'    => $path,
			'url'     => $url,
			'body'    => $body,
			'headers' => $args['headers'],
		);
		foreach ( $this->answers as $start => $answer ) {
			if ( 0 === strpos( $path, $start ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $answer[1] ),
					'response' => array(
						'code'    => $answer[0],
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		}
		return new WP_Error( 'http_request_failed', 'No canned answer for ' . $path );
	}

	/** Two plans and a Stripe key. */
	protected function setup_practice( $stripe = true ) {
		Chairside\Settings::save_plans(
			array(
				array(
					'name'     => 'Adult plan',
					'price'    => '299',
					'interval' => 'year',
					'extra'    => '199',
					'includes' => "2x Checkup and clean\n1x Set of X-rays\n15% off other treatment",
					'active'   => 1,
				),
				array(
					'name'     => 'Monthly plan',
					'price'    => '29.50',
					'interval' => 'month',
					'extra'    => '0',
					'includes' => '2x Checkup',
					'active'   => 1,
				),
			)
		);
		Chairside\Settings::save(
			array(
				'practice'       => 'Bright Smile Dental',
				'notify'         => 'desk@example.com',
				'stripe_key'     => $stripe ? 'sk_test_abc1234' : '',
				'webhook_secret' => 'whsec_test',
				'ask_dob'        => 1,
				'max_family'     => 4,
			)
		);
	}

	/** A valid sign-up form. */
	protected function form( array $more = array() ) {
		return array_merge(
			array(
				'plan'    => 'adult-plan',
				'name'    => 'Jo Bloggs',
				'email'   => 'Jo@Example.com',
				'phone'   => '555 0100',
				'dob'     => '1985-04-02',
				'started' => time() - 60,
				'family'  => array(
					array(
						'name' => 'Sam Bloggs',
						'dob'  => '2015-06-01',
					),
					array(
						'name' => '',
						'dob'  => '',
					),
				),
			),
			$more
		);
	}

	/** A member who joined by card. */
	protected function stripe_member( $status = 'active', $plan = 'adult-plan' ) {
		$id = Chairside\Store::add(
			array(
				'plan'                => $plan,
				'name'                => 'Jo Bloggs',
				'email'               => 'jo@example.com',
				'phone'               => '555 0100',
				'status'              => $status,
				'amount'              => 498,
				'stripe_customer'     => 'cus_1',
				'stripe_subscription' => 'sub_1',
				'joined'              => gmdate( 'Y-m-d H:i:s', strtotime( '-300 days' ) ),
				'paid_through'        => gmdate( 'Y-m-d H:i:s', strtotime( '+65 days' ) ),
			)
		);
		return Chairside\Store::get( $id );
	}

	/** Signs a webhook body the way Stripe does. */
	protected function signed( array $event, $secret = 'whsec_test', $time = null ) {
		$body    = wp_json_encode( $event );
		$time    = $time ? $time : time();
		$request = new WP_REST_Request( 'POST', '/chairside/v1/stripe' );
		$request->set_body( $body );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_header( 'stripe-signature', 't=' . $time . ',v1=' . hash_hmac( 'sha256', $time . '.' . $body, $secret ) );
		return rest_get_server()->dispatch( $request );
	}

	/** Mail sent, by recipient. */
	protected function mails() {
		$out    = array();
		$mailer = tests_retrieve_phpmailer_instance();
		foreach ( $mailer->mock_sent as $m ) {
			$out[] = array(
				'to'      => $m['to'][0][0],
				'subject' => $m['subject'],
				'body'    => $m['body'],
			);
		}
		return $out;
	}
}
