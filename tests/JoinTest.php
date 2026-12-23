<?php
/**
 * Plans, the sign-up form and Stripe Checkout.
 *
 * @package Chairside
 */

use Chairside\Join;
use Chairside\Settings;
use Chairside\Store;

class JoinTest extends Chairside_TestCase {

	public function test_plans_and_benefits() {
		$this->setup_practice();
		$plans = Settings::plans();
		$this->assertSame( array( 'adult-plan', 'monthly-plan' ), array_keys( $plans ) );
		$this->assertSame( 29.5, $plans['monthly-plan']['price'] );
		$this->assertSame( 'month', $plans['monthly-plan']['interval'] );
		$b = Settings::benefits( $plans['adult-plan'] );
		$this->assertSame( array( 'text' => 'Checkup and clean', 'limit' => 2 ), $b[0] );
		$this->assertSame( 0, $b[2]['limit'] );
		$this->assertSame( '$299 a year', Settings::price_text( 299, 'year' ) );
		$this->assertSame( '$29.50 a month', Settings::price_text( 29.5, 'month' ) );

		// Renaming keeps the id, and a second plan with the same name gets its own.
		Settings::save_plans(
			array(
				array( 'id' => 'adult-plan', 'name' => 'Adult', 'price' => '1,299.00', 'active' => 1 ),
				array( 'name' => 'Adult plan', 'price' => '5' ),
				array( 'name' => '' ),
			)
		);
		$this->assertSame( array( 'adult-plan', 'adult-plan-2' ), array_keys( Settings::plans() ) );
		$this->assertSame( 1299.0, Settings::plan( 'adult-plan' )['price'] );
		$this->assertCount( 1, Settings::active_plans() );
	}

	public function test_plan_cards_and_form_render() {
		$this->setup_practice();
		$join = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$s    = Settings::all();
		$s['join_page']  = $join;
		$s['terms_page'] = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( Settings::OPTION, $s );
		$cards = do_shortcode( '[chairside_plans]' );
		$this->assertStringContainsString( '$299 a year', $cards );
		$this->assertStringContainsString( 'Add family for $199 a year each', $cards );
		$this->assertStringContainsString( '2 × Checkup and clean', $cards );
		$this->assertStringContainsString( 'plan=monthly-plan', $cards );
		$this->assertStringContainsString( 'not dental insurance', $cards );
		$form = do_shortcode( '[chairside_join plan="monthly-plan"]' );
		$this->assertMatchesRegularExpression( '/value="monthly-plan" checked/', $form );
		$this->assertStringContainsString( 'name="family[3][name]"', $form );
		$this->assertStringContainsString( 'name="terms"', $form );
		$this->assertStringContainsString( 'Continue to payment', $form );
	}

	public function test_sign_up_opens_stripe_checkout() {
		$this->setup_practice();
		$this->answers['checkout/sessions'] = array( 200, array( 'id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1' ) );
		$url = Join::handle( $this->form(), 'https://clinic.example/join/' );
		$this->assertSame( 'https://checkout.stripe.com/c/pay/cs_test_1', $url );

		$member = Store::find( array( 'status' => '' ) )['rows'];
		$this->assertCount( 0, $member, 'Pending sign-ups stay out of the member list.' );
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT * FROM ' . Store::table( 'members' ), ARRAY_A ); // phpcs:ignore
		$this->assertSame( 'pending', $row['status'] );
		$this->assertSame( 'jo@example.com', $row['email'] );
		$this->assertEquals( 498, $row['amount'] );

		$req = $this->sent[0];
		$this->assertSame( 'POST', $req['method'] );
		$this->assertSame( 'Bearer sk_test_abc1234', $req['headers']['Authorization'] );
		$this->assertSame( 'chairside-checkout-' . $row['id'], $req['headers']['Idempotency-Key'] );
		$this->assertSame( 'subscription', $req['body']['mode'] );
		$this->assertSame( '29900', $req['body']['line_items'][0]['price_data']['unit_amount'] );
		$this->assertSame( 'year', $req['body']['line_items'][0]['price_data']['recurring']['interval'] );
		$this->assertSame( '1', $req['body']['line_items'][1]['quantity'] );
		$this->assertSame( '19900', $req['body']['line_items'][1]['price_data']['unit_amount'] );
		$this->assertSame( $row['id'], $req['body']['client_reference_id'] );
		$this->assertSame( $row['id'], $req['body']['subscription_data']['metadata']['chairside_member'] );
		$this->assertStringContainsString( 'chairside_session={CHECKOUT_SESSION_ID}', $req['body']['success_url'] );
	}

	public function test_form_problems_send_people_back_with_their_answers() {
		$this->setup_practice();
		$url = Join::handle( $this->form( array( 'email' => 'not-an-email' ) ), 'https://clinic.example/join/' );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$saved = get_transient( 'chairside_form_' . $q['chairside_form'] );
		$this->assertSame( 'Jo Bloggs', $saved['name'] );
		$this->assertSame( 'Sam Bloggs', $saved['family_0_name'] );
		$this->assertStringContainsString( 'working email', $saved['error'] );
		$_GET['chairside_form'] = $q['chairside_form'];
		$html = do_shortcode( '[chairside_join]' );
		unset( $_GET['chairside_form'] );
		$this->assertStringContainsString( 'value="Jo Bloggs"', $html );
		$this->assertStringContainsString( 'role="alert"', $html );

		$url = Join::handle( $this->form( array( 'plan' => 'monthly-plan' ) ), 'https://clinic.example/join/' );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertStringContainsString( 'covers one person', get_transient( 'chairside_form_' . $q['chairside_form'] )['error'] );

		$url = Join::handle( $this->form( array( 'dob' => '2999-01-01' ) ), 'https://clinic.example/join/' );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertStringContainsString( 'date of birth', get_transient( 'chairside_form_' . $q['chairside_form'] )['error'] );
		$this->assertEmpty( $this->sent );
	}

	public function test_bots_get_nowhere() {
		$this->setup_practice();
		$url = Join::handle( $this->form( array( 'website' => 'spam.example' ) ), 'https://clinic.example/join/' );
		$this->assertStringContainsString( 'chairside_desk=1', $url );
		$url = Join::handle( $this->form( array( 'started' => time() ) ), 'https://clinic.example/join/' );
		$this->assertStringContainsString( 'chairside_desk=1', $url );
		$this->assertEmpty( $this->sent );
	}

	public function test_without_stripe_the_desk_hears_about_it() {
		$this->setup_practice( false );
		$url = Join::handle( $this->form(), 'https://clinic.example/join/' );
		$this->assertStringContainsString( 'chairside_desk=1', $url );
		$mails = $this->mails();
		$this->assertSame( 'desk@example.com', $mails[0]['to'] );
		$this->assertStringContainsString( 'take payment for: Jo Bloggs', $mails[0]['subject'] );
	}

	public function test_stripe_trouble_keeps_the_form() {
		$this->setup_practice();
		$this->answers['checkout/sessions'] = array( 400, array( 'error' => array( 'message' => 'Invalid API Key provided' ) ) );
		$url = Join::handle( $this->form(), 'https://clinic.example/join/' );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$this->assertStringContainsString( 'couldn’t open the payment page', get_transient( 'chairside_form_' . $q['chairside_form'] )['error'] );
	}

	public function test_coming_back_from_checkout_starts_the_membership() {
		$this->setup_practice();
		$this->answers['checkout/sessions/cs_test_9'] = array( 200, array() );
		$this->answers['checkout/sessions']           = array( 200, array( 'id' => 'cs_test_9', 'url' => 'https://checkout.stripe.com/x' ) );
		Join::handle( $this->form(), 'https://clinic.example/join/' );
		global $wpdb;
		$id = (int) $wpdb->get_var( 'SELECT id FROM ' . Store::table( 'members' ) ); // phpcs:ignore
		$end = strtotime( '+1 year' );
		$this->answers = array(
			'checkout/sessions/cs_test_9' => array(
				200,
				array(
					'id'                  => 'cs_test_9',
					'status'              => 'complete',
					'payment_status'      => 'paid',
					'client_reference_id' => (string) $id,
					'customer'            => 'cus_9',
					'subscription'        => array(
						'id'    => 'sub_9',
						'items' => array( 'data' => array( array( 'current_period_end' => $end ) ) ),
					),
				),
			),
		);
		$this->assertStringContainsString( 'Welcome! Your membership is active', Join::returned( 'cs_test_9' ) );
		$this->assertStringContainsString( 'expand%5B0%5D=subscription', end( $this->sent )['url'] );
		$m = Store::get( $id );
		$this->assertSame( 'active', $m['status'] );
		$this->assertSame( 'sub_9', $m['stripe_subscription'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $end ), $m['paid_through'] );
		$subjects = wp_list_pluck( $this->mails(), 'subject' );
		$this->assertContains( 'Welcome to your membership at Bright Smile Dental', $subjects );
		$this->assertContains( 'New member: Jo Bloggs joined the Adult plan', $subjects );
		// A second visit to the same page changes nothing.
		Join::returned( 'cs_test_9' );
		$this->assertCount( 2, $this->mails() );
		$this->assertSame( '', Join::returned( 'not a session' ) );
	}
}
