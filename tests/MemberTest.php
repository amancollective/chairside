<?php
/**
 * The member page, reminders and the admin.
 *
 * @package Chairside
 */

use Chairside\Account;
use Chairside\Admin;
use Chairside\Members;
use Chairside\Renewals;
use Chairside\Store;

class MemberTest extends Chairside_TestCase {

	public function test_member_links_and_page() {
		$this->setup_practice();
		$m = $this->stripe_member();
		$this->assertFalse( Account::send_link( 'nobody@example.com', 'https://clinic.example/me/' ) );
		$this->assertTrue( Account::send_link( 'JO@example.com', 'https://clinic.example/me/' ) );
		$mail = $this->mails()[0];
		$this->assertSame( 'jo@example.com', $mail['to'] );
		$this->assertMatchesRegularExpression( '/chairside_key=([A-Za-z0-9]{32})/', $mail['body'] );
		preg_match( '/chairside_key=([A-Za-z0-9]{32})/', $mail['body'], $k );
		Account::send_link( 'jo@example.com', 'x' );
		Account::send_link( 'jo@example.com', 'x' );
		$this->assertFalse( Account::send_link( 'jo@example.com', 'x' ), 'Three links an hour at most.' );

		Store::log( $m['id'], 'visit', 'Checkup and clean' );
		$_GET['chairside_key'] = $k[1];
		$html = do_shortcode( '[chairside_account]' );
		unset( $_GET['chairside_key'] );
		$this->assertStringContainsString( 'Member no. CS' . str_pad( $m['id'], 5, '0', STR_PAD_LEFT ), $html );
		$this->assertStringContainsString( 'Checkup and clean: 1 of 2 used', $html );
		$this->assertStringContainsString( 'Change card or cancel', $html );

		$this->answers['billing_portal/sessions'] = array( 200, array( 'url' => 'https://billing.stripe.com/p/session/x' ) );
		$this->assertSame( 'https://billing.stripe.com/p/session/x', Account::portal( $k[1], $m['id'], 'https://clinic.example/me/' ) );
		$this->assertSame( 'cus_1', end( $this->sent )['body']['customer'] );
		$other = Store::add( array( 'plan' => 'adult-plan', 'name' => 'Other', 'email' => 'other@example.com', 'status' => 'active', 'stripe_customer' => 'cus_2' ) );
		$this->assertWPError( Account::portal( $k[1], $other, 'x' ), 'A link only opens its own memberships.' );
		$this->assertWPError( Account::portal( 'X' . substr( $k[1], 1 ), $m['id'], 'x' ) );
	}

	public function test_reminders_and_lapsing() {
		$this->setup_practice();
		$yearly = $this->stripe_member();
		Store::update( $yearly['id'], array( 'paid_through' => gmdate( 'Y-m-d H:i:s', strtotime( '+10 days' ) ) ) );
		$monthly = $this->stripe_member( 'active', 'monthly-plan' );
		Store::update( $monthly['id'], array( 'paid_through' => gmdate( 'Y-m-d H:i:s', strtotime( '+10 days' ) ), 'stripe_subscription' => 'sub_2' ) );
		$desk = Store::add( array( 'plan' => 'adult-plan', 'name' => 'Ann Desk', 'email' => 'ann@example.com', 'status' => 'active', 'method' => 'desk', 'paid_through' => gmdate( 'Y-m-d H:i:s', strtotime( '-1 day' ) ) ) );
		$this->assertSame( array( 'reminded' => 1, 'lapsed' => 1 ), Renewals::run() );
		$this->assertStringContainsString( 'renews on', $this->mails()[0]['subject'] );
		$this->assertStringContainsString( 'from the card on file', $this->mails()[0]['body'] );
		$this->assertSame( 'lapsed', Store::get( $desk )['status'] );
		$this->assertSame( array( 'reminded' => 0, 'lapsed' => 0 ), Renewals::run(), 'One reminder per renewal.' );
	}

	public function test_desk_member_visits_renewal_and_cancel() {
		$this->setup_practice( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = Admin::do_add(
			array(
				'plan'    => 'adult-plan',
				'name'    => 'Ann Desk',
				'email'   => 'ann@example.com',
				'family'  => "Ben Desk, 2016-02-03\n\n",
				'welcome' => 1,
			)
		);
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $q );
		$m = Store::get( (int) $q['member'] );
		$this->assertSame( 'active', $m['status'] );
		$this->assertEquals( 498, $m['amount'] );
		$this->assertSame( '2016-02-03', $m['family'][0]['dob'] );
		$this->assertStringContainsString( 'Welcome', $this->mails()[0]['subject'] );

		Admin::do_visit( array( 'member' => $m['id'], 'benefit' => 'Checkup and clean' ) );
		Admin::do_visit( array( 'member' => $m['id'], 'benefit' => 'Made-up benefit' ) );
		$this->assertSame( 1, Members::benefits( $m )[0]['used'] );

		$before = strtotime( $m['paid_through'] . ' UTC' );
		Admin::do_renew( array( 'member' => $m['id'], 'amount' => '450' ) );
		$after = Store::get( $m['id'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', strtotime( '+1 year', $before ) ), $after['paid_through'] );

		Admin::do_cancel( array( 'member' => $m['id'] ) );
		$this->assertSame( 'cancelled', Store::get( $m['id'] )['status'] );
		$this->assertSame( 0, Store::summary()['active'] );
		Admin::do_erase( array( 'member' => $m['id'] ) );
		$this->assertNull( Store::get( $m['id'] ) );
		$this->assertSame( array(), Store::history( $m['id'] ) );
	}

	public function test_cancelling_a_card_member_asks_stripe_to_stop() {
		$this->setup_practice();
		$m = $this->stripe_member();
		$end = strtotime( '+65 days' );
		$this->answers['subscriptions/sub_1'] = array( 200, array( 'id' => 'sub_1', 'cancel_at' => $end ) );
		Admin::do_cancel( array( 'member' => $m['id'] ) );
		$this->assertSame( 'true', $this->sent[0]['body']['cancel_at_period_end'] );
		$after = Store::get( $m['id'] );
		$this->assertSame( 'active', $after['status'], 'Still covered until the paid time ends.' );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $end ), $after['ends'] );
		$url = Admin::do_erase( array( 'member' => $m['id'] ) );
		$this->assertNull( Store::get( $m['id'] ), 'Can be erased once renewals are stopped.' );
	}

	public function test_admin_screens_settings_and_csv() {
		$this->setup_practice();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$m = $this->stripe_member();
		Store::update( $m['id'], array( 'name' => '=HYPERLINK("x")' ) );
		$csv = Admin::csv( Store::find()['rows'] );
		$this->assertStringContainsString( "\"'=HYPERLINK(\"\"x\"\")\"", $csv );

		ob_start();
		Admin::members();
		Admin::settings_screen();
		Admin::plans_screen();
		$_GET['member'] = $m['id'];
		Admin::members();
		unset( $_GET['member'] );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'active members', $html );
		$this->assertStringContainsString( 'chairside/v1/stripe', $html );
		$this->assertStringContainsString( 'Ends in 1234', $html );
		$this->assertStringNotContainsString( 'sk_test_abc1234', $html );
		$this->assertStringContainsString( 'Stop renewing at Stripe', $html );
		$this->assertStringContainsString( 'Record visit', $html );

		Admin::do_settings( array( 'stripe_key' => '', 'currency' => 'EUR' ) );
		$this->assertSame( 'sk_test_abc1234', Chairside\Settings::stripe_key(), 'An empty box keeps the saved key.' );
		$this->assertSame( 'eur', Chairside\Settings::get( 'currency' ) );
		Admin::do_settings( array( 'forget_stripe_key' => 1 ) );
		$this->assertSame( '', Chairside\Settings::stripe_key() );

		Admin::do_pages( array() );
		$s = Chairside\Settings::all();
		$this->assertSame( 'draft', get_post_status( $s['join_page'] ) );
		$this->assertStringContainsString( 'chairside_account', get_post( $s['account_page'] )->post_content );
		$this->assertNotEmpty( $s['plans_page'] );
	}

	public function test_only_staff_can_act() {
		$this->setup_practice();
		$m = $this->stripe_member();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_REQUEST['action']   = 'chairside_cancel';
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'chairside_cancel' );
		$_POST                = array( 'member' => $m['id'] );
		try {
			Admin::dispatch();
			$this->fail( 'Should stop.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'You can not do that.', $e->getMessage() );
		}
		$this->assertEmpty( $this->sent );
	}
}
