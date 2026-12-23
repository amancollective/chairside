<?php
/**
 * Stripe events.
 *
 * @package Chairside
 */

use Chairside\Store;
use Chairside\Stripe;

class WebhookTest extends Chairside_TestCase {

	public function test_signature_checks() {
		$this->assertTrue( Stripe::verify( 'body', 't=' . time() . ',v1=' . hash_hmac( 'sha256', time() . '.body', 's' ), 's' ) );
		$this->assertTrue( Stripe::verify( 'body', 't=' . time() . ',v1=bad,v1=' . hash_hmac( 'sha256', time() . '.body', 's' ), 's' ), 'Any of several v1 signatures.' );
		$this->assertFalse( Stripe::verify( 'body', 't=' . time() . ',v1=' . hash_hmac( 'sha256', time() . '.body', 'other' ), 's' ) );
		$old = time() - 600;
		$this->assertFalse( Stripe::verify( 'body', 't=' . $old . ',v1=' . hash_hmac( 'sha256', $old . '.body', 's' ), 's' ), 'Too old.' );
		$this->assertFalse( Stripe::verify( 'body', '', 's' ) );
		$this->assertFalse( Stripe::verify( 'body', 't=1,v1=x', '' ), 'No secret, no trust.' );
	}

	public function test_unsigned_events_are_refused() {
		$this->setup_practice();
		$m        = $this->stripe_member( 'active' );
		$event    = array( 'type' => 'customer.subscription.deleted', 'data' => array( 'object' => array( 'id' => 'sub_1' ) ) );
		$response = $this->signed( $event, 'whsec_wrong' );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'active', Store::get( $m['id'] )['status'] );
	}

	public function test_checkout_completed_starts_a_pending_member() {
		$this->setup_practice();
		$id = Store::add( array( 'plan' => 'adult-plan', 'name' => 'Jo Bloggs', 'email' => 'jo@example.com', 'amount' => 299 ) );
		$response = $this->signed(
			array(
				'type' => 'checkout.session.completed',
				'data' => array(
					'object' => array(
						'client_reference_id' => (string) $id,
						'payment_status'      => 'paid',
						'customer'            => 'cus_5',
						'subscription'        => 'sub_5',
					),
				),
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$m = Store::get( $id );
		$this->assertSame( 'active', $m['status'] );
		$this->assertSame( 'cus_5', $m['stripe_customer'] );
		$this->assertNotEmpty( $m['paid_through'] );
		$this->assertSame( 'checkout.session.completed', get_option( 'chairside_last_event' )['type'] );
	}

	public function test_renewal_payment_extends_once() {
		$this->setup_practice();
		$m       = $this->stripe_member( 'past_due' );
		$end     = strtotime( '+1 year +65 days' );
		$invoice = array(
			'id'          => 'in_1',
			'amount_paid' => 49800,
			'currency'    => 'usd',
			'parent'      => array( 'subscription_details' => array( 'subscription' => 'sub_1' ) ),
			'lines'       => array( 'data' => array( array( 'period' => array( 'end' => $end ) ) ) ),
		);
		$this->signed( array( 'type' => 'invoice.paid', 'data' => array( 'object' => $invoice ) ) );
		$this->signed( array( 'type' => 'invoice.paid', 'data' => array( 'object' => $invoice ) ) );
		$after = Store::get( $m['id'] );
		$this->assertSame( 'active', $after['status'] );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $end ), $after['paid_through'] );
		$payments = array_filter(
			Store::history( $m['id'] ),
			function ( $e ) {
				return 'payment' === $e['kind'];
			}
		);
		$this->assertCount( 1, $payments, 'Stripe resends events; we record a payment once.' );
		$this->assertEquals( 498, reset( $payments )['amount'] );
	}

	public function test_failed_payment_and_cancellation() {
		$this->setup_practice();
		$m = $this->stripe_member( 'active' );
		$this->signed( array( 'type' => 'invoice.payment_failed', 'data' => array( 'object' => array( 'id' => 'in_2', 'subscription' => 'sub_1' ) ) ) );
		$this->assertSame( 'past_due', Store::get( $m['id'] )['status'] );
		$to = wp_list_pluck( $this->mails(), 'to' );
		$this->assertSame( array( 'jo@example.com', 'desk@example.com' ), $to );
		$this->assertStringContainsString( 'didn’t go through', $this->mails()[0]['subject'] );

		$cancel_at = strtotime( '+65 days' );
		$this->signed( array( 'type' => 'customer.subscription.updated', 'data' => array( 'object' => array( 'id' => 'sub_1', 'cancel_at' => $cancel_at ) ) ) );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $cancel_at ), Store::get( $m['id'] )['ends'] );
		$this->signed( array( 'type' => 'customer.subscription.updated', 'data' => array( 'object' => array( 'id' => 'sub_1', 'cancel_at' => null ) ) ) );
		$this->assertNull( Store::get( $m['id'] )['ends'], 'Changing their mind clears the end date.' );

		$this->signed( array( 'type' => 'customer.subscription.deleted', 'data' => array( 'object' => array( 'id' => 'sub_1', 'ended_at' => time() ) ) ) );
		$this->assertSame( 'cancelled', Store::get( $m['id'] )['status'] );
		$mails = $this->mails();
		$this->assertStringContainsString( 'Membership ended: Jo Bloggs', end( $mails )['subject'] );
	}
}
