<?php
/**
 * Members, payments and the visit log.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Store {

	const DB_VERSION = '1';

	/** Table names. */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'chairside_' . $name;
	}

	/** Creates tables on first run or after an update. */
	public static function maybe_install() {
		if ( get_option( 'chairside_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/** Creates tables. */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$members = self::table( 'members' );
		$events  = self::table( 'events' );
		dbDelta(
			"CREATE TABLE {$members} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				plan varchar(64) NOT NULL DEFAULT '',
				name varchar(190) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				phone varchar(40) NOT NULL DEFAULT '',
				dob varchar(10) NOT NULL DEFAULT '',
				family longtext NULL,
				status varchar(20) NOT NULL DEFAULT 'pending',
				method varchar(20) NOT NULL DEFAULT 'stripe',
				amount decimal(10,2) NOT NULL DEFAULT 0,
				stripe_customer varchar(64) NOT NULL DEFAULT '',
				stripe_subscription varchar(64) NOT NULL DEFAULT '',
				joined datetime NULL,
				paid_through datetime NULL,
				ends datetime NULL,
				reminded datetime NULL,
				notes longtext NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY email (email),
				KEY status (status),
				KEY stripe_subscription (stripe_subscription)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$events} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				member_id bigint(20) unsigned NOT NULL DEFAULT 0,
				kind varchar(20) NOT NULL DEFAULT '',
				detail varchar(190) NOT NULL DEFAULT '',
				amount decimal(10,2) NOT NULL DEFAULT 0,
				ref varchar(64) NOT NULL DEFAULT '',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY member_id (member_id),
				KEY ref (ref)
			) {$charset};"
		);
		update_option( 'chairside_db', self::DB_VERSION );
	}

	/**
	 * Adds a member.
	 *
	 * @param array $data Fields.
	 * @return int Member id.
	 */
	public static function add( array $data ) {
		global $wpdb;
		$row = array_merge(
			array(
				'plan'    => '',
				'name'    => '',
				'email'   => '',
				'phone'   => '',
				'dob'     => '',
				'family'  => array(),
				'status'  => 'pending',
				'method'  => 'stripe',
				'amount'  => 0,
				'created' => current_time( 'mysql', true ),
			),
			$data
		);
		$row['family'] = wp_json_encode( array_values( (array) $row['family'] ) );
		$wpdb->insert( self::table( 'members' ), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		return (int) $wpdb->insert_id;
	}

	/**
	 * One member.
	 *
	 * @param int $id Member id.
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table( 'members' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * The member with a Stripe subscription.
	 *
	 * @param string $sub Subscription id.
	 */
	public static function by_subscription( $sub ) {
		global $wpdb;
		if ( '' === (string) $sub ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE stripe_subscription = %s ORDER BY id DESC LIMIT 1', self::table( 'members' ), $sub ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * Memberships for an email address, newest first.
	 *
	 * @param string $email Email.
	 */
	public static function by_email( $email ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s AND status <> %s ORDER BY id DESC', self::table( 'members' ), strtolower( $email ), 'pending' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( array( __CLASS__, 'shape' ), (array) $rows );
	}

	/**
	 * Changes a member.
	 *
	 * @param int   $id   Member id.
	 * @param array $data Fields.
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		if ( isset( $data['family'] ) ) {
			$data['family'] = wp_json_encode( array_values( (array) $data['family'] ) );
		}
		$wpdb->update( self::table( 'members' ), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Members for the list.
	 *
	 * @param array $args status, search, page, per_page.
	 * @return array Rows and total.
	 */
	public static function find( array $args = array() ) {
		global $wpdb;
		$args   = array_merge(
			array(
				'status'   => '',
				'search'   => '',
				'page'     => 1,
				'per_page' => 50,
			),
			$args
		);
		$status = (string) $args['status'];
		$like   = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
		$offset = max( 0, ( (int) $args['page'] - 1 ) * (int) $args['per_page'] );
		$table  = self::table( 'members' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status <> %s AND ( %s = %s OR status = %s ) AND ( name LIKE %s OR email LIKE %s OR phone LIKE %s OR family LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d', $table, 'pending', $status, '', $status, $like, $like, $like, $like, (int) $args['per_page'], $offset ), ARRAY_A );
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status <> %s AND ( %s = %s OR status = %s ) AND ( name LIKE %s OR email LIKE %s OR phone LIKE %s OR family LIKE %s )', $table, 'pending', $status, '', $status, $like, $like, $like, $like ) );
		// phpcs:enable
		return array(
			'rows'  => array_map( array( __CLASS__, 'shape' ), (array) $rows ),
			'total' => $total,
		);
	}

	/** Counts by status, and money coming in a month from active plans. */
	public static function summary() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, plan, amount, COUNT(*) AS n FROM %i GROUP BY status, plan, amount', self::table( 'members' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array(
			'active'    => 0,
			'past_due'  => 0,
			'lapsed'    => 0,
			'cancelled' => 0,
			'monthly'   => 0.0,
		);
		foreach ( (array) $rows as $r ) {
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] += (int) $r['n'];
			}
			if ( 'active' === $r['status'] ) {
				$plan            = Settings::plan( $r['plan'] );
				$per_month       = $plan && 'month' === $plan['interval'] ? (float) $r['amount'] : (float) $r['amount'] / 12;
				$out['monthly'] += $per_month * (int) $r['n'];
			}
		}
		$out['monthly'] = round( $out['monthly'], 2 );
		return $out;
	}

	/**
	 * Logs something that happened to a membership.
	 *
	 * @param int    $member Member id.
	 * @param string $kind   joined, payment, failed, visit, cancelled, note, renewed.
	 * @param string $detail Short text.
	 * @param float  $amount Money.
	 * @param string $ref    Stripe id, to skip repeats.
	 */
	public static function log( $member, $kind, $detail = '', $amount = 0, $ref = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table( 'events' ),
			array(
				'member_id' => $member,
				'kind'      => $kind,
				'detail'    => mb_substr( (string) $detail, 0, 190 ),
				'amount'    => $amount,
				'ref'       => $ref,
				'user_id'   => get_current_user_id(),
				'created'   => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Has this Stripe object been logged already?
	 *
	 * @param string $ref Stripe id.
	 */
	public static function seen( $ref ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE ref = %s LIMIT 1', self::table( 'events' ), $ref ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A member's history, newest first.
	 *
	 * @param int $member Member id.
	 */
	public static function history( $member ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE member_id = %d ORDER BY id DESC LIMIT 200', self::table( 'events' ), $member ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Visits recorded for a benefit since a date.
	 *
	 * @param int    $member  Member id.
	 * @param string $benefit Benefit text.
	 * @param string $since   GMT datetime.
	 */
	public static function uses( $member, $benefit, $since ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE member_id = %d AND kind = %s AND detail = %s AND created >= %s', self::table( 'events' ), $member, 'visit', mb_substr( $benefit, 0, 190 ), $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Members whose paid time ends between two dates.
	 *
	 * @param string $from GMT datetime.
	 * @param string $to   GMT datetime.
	 */
	public static function ending( $from, $to ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status IN (%s, %s) AND paid_through >= %s AND paid_through < %s', self::table( 'members' ), 'active', 'past_due', $from, $to ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array_map( array( __CLASS__, 'shape' ), (array) $rows );
	}

	/**
	 * Decodes a row.
	 *
	 * @param array $row Row.
	 */
	public static function shape( array $row ) {
		$row['id']     = (int) $row['id'];
		$row['amount'] = (float) $row['amount'];
		$family        = json_decode( (string) $row['family'], true );
		$row['family'] = is_array( $family ) ? $family : array();
		return $row;
	}

	/**
	 * The start of a member's current membership year, GMT.
	 *
	 * @param array $member Member.
	 */
	public static function year_start( array $member ) {
		$joined = $member['joined'] ? strtotime( $member['joined'] . ' UTC' ) : time();
		$start  = $joined;
		while ( strtotime( '+1 year', $start ) <= time() ) {
			$start = strtotime( '+1 year', $start );
		}
		return gmdate( 'Y-m-d H:i:s', $start );
	}

	/** Words for each status. */
	public static function statuses() {
		return array(
			'active'    => __( 'Active', 'chairside' ),
			'past_due'  => __( 'Payment failed', 'chairside' ),
			'lapsed'    => __( 'Lapsed', 'chairside' ),
			'cancelled' => __( 'Cancelled', 'chairside' ),
			'pending'   => __( 'Not paid yet', 'chairside' ),
		);
	}
}
