<?php
/**
 * The Chairside screens: members, one member, add a member, plans, settings, export.
 *
 * @package Chairside
 */

namespace Chairside;

defined( 'ABSPATH' ) || exit;

final class Admin {

	const ACTIONS = array( 'settings', 'plans', 'add', 'visit', 'note', 'renew', 'start', 'cancel', 'erase', 'export', 'pages', 'test' );

	/** Who can use Chairside. Front desk staff can be given it with the chairside_capability filter. */
	public static function cap() {
		return (string) apply_filters( 'chairside_capability', 'manage_options' );
	}

	/** Hooks. */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		foreach ( self::ACTIONS as $action ) {
			add_action( 'admin_post_chairside_' . $action, array( __CLASS__, 'dispatch' ) );
		}
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CHAIRSIDE_FILE ), array( __CLASS__, 'links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=chairside-settings' ) ) . '">' . esc_html__( 'Settings', 'chairside' ) . '</a>' );
		return $links;
	}

	/** Menu. */
	public static function menu() {
		$cap = self::cap();
		add_menu_page( __( 'Chairside', 'chairside' ), __( 'Chairside', 'chairside' ), $cap, 'chairside', array( __CLASS__, 'members' ), 'dashicons-heart', 56 );
		add_submenu_page( 'chairside', __( 'Members', 'chairside' ), __( 'Members', 'chairside' ), $cap, 'chairside', array( __CLASS__, 'members' ) );
		add_submenu_page( 'chairside', __( 'Add member', 'chairside' ), __( 'Add member', 'chairside' ), $cap, 'chairside-add', array( __CLASS__, 'add_screen' ) );
		add_submenu_page( 'chairside', __( 'Plans', 'chairside' ), __( 'Plans', 'chairside' ), 'manage_options', 'chairside-plans', array( __CLASS__, 'plans_screen' ) );
		add_submenu_page( 'chairside', __( 'Settings', 'chairside' ), __( 'Settings', 'chairside' ), 'manage_options', 'chairside-settings', array( __CLASS__, 'settings_screen' ) );
	}

	/**
	 * Admin styles on Chairside screens.
	 *
	 * @param string $hook Screen.
	 */
	public static function assets( $hook ) {
		if ( false !== strpos( $hook, 'chairside' ) ) {
			wp_enqueue_style( 'chairside-admin', plugins_url( 'assets/admin.css', CHAIRSIDE_FILE ), array(), CHAIRSIDE_VERSION );
		}
	}

	/** Messages after an action, by code. */
	private static function messages() {
		return array(
			'saved'     => __( 'Saved.', 'chairside' ),
			'added'     => __( 'Member added.', 'chairside' ),
			'visit'     => __( 'Visit recorded.', 'chairside' ),
			'renewed'   => __( 'Payment recorded and membership extended.', 'chairside' ),
			'started'   => __( 'Membership started.', 'chairside' ),
			'cancelled' => __( 'Membership cancelled.', 'chairside' ),
			'ending'    => __( 'Stripe will stop charging, and the membership ends when the paid time runs out.', 'chairside' ),
			'erased'    => __( 'The member’s details were deleted.', 'chairside' ),
			'pages'     => __( 'Pages made: Membership plans, Join, and My membership. Check them, then add them to your menu.', 'chairside' ),
			'stripe_ok' => __( 'Stripe accepted the key.', 'chairside' ),
			'stripe_no' => __( 'Stripe did not accept the key. Check that you pasted the whole secret key.', 'chairside' ),
			'invalid'   => __( 'Please fill in a name, a working email address and a plan.', 'chairside' ),
			'error'     => __( 'That didn’t work. Please try again.', 'chairside' ),
		);
	}

	/** Shows the message for ?chairside_msg. */
	private static function notice() {
		$code = isset( $_GET['chairside_msg'] ) ? sanitize_key( $_GET['chairside_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message only.
		$all  = self::messages();
		if ( isset( $all[ $code ] ) ) {
			$type = in_array( $code, array( 'stripe_no', 'invalid', 'error' ), true ) ? 'error' : 'success';
			echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $all[ $code ] ) . '</p></div>';
		}
	}

	/** Runs an admin-post action after checking who's asking. */
	public static function dispatch() {
		$action = isset( $_REQUEST['action'] ) ? substr( sanitize_key( $_REQUEST['action'] ), 10 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		if ( ! in_array( $action, self::ACTIONS, true ) ) {
			wp_die( esc_html__( 'Unknown action.', 'chairside' ), 400 );
		}
		check_admin_referer( 'chairside_' . $action );
		$need = in_array( $action, array( 'settings', 'plans', 'pages', 'test' ), true ) ? 'manage_options' : self::cap();
		if ( ! current_user_can( $need ) ) {
			wp_die( esc_html__( 'You can not do that.', 'chairside' ), 403 );
		}
		$in  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each handler sanitizes what it uses.
		$url = call_user_func( array( __CLASS__, 'do_' . $action ), $in );
		if ( apply_filters( 'chairside_redirect', true, $url ) ) {
			wp_safe_redirect( $url );
			exit;
		}
		return $url;
	}

	/**
	 * An admin address with a message.
	 *
	 * @param string $page Page slug.
	 * @param string $msg  Message code.
	 * @param array  $more More query args.
	 */
	private static function back( $page, $msg, array $more = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page, 'chairside_msg' => $msg ), $more ), admin_url( 'admin.php' ) );
	}

	/**
	 * Saves settings.
	 *
	 * @param array $in Input.
	 */
	public static function do_settings( array $in ) {
		Settings::save( $in );
		return self::back( 'chairside-settings', 'saved' );
	}

	/**
	 * Saves plans.
	 *
	 * @param array $in Input.
	 */
	public static function do_plans( array $in ) {
		Settings::save_plans( isset( $in['plans'] ) && is_array( $in['plans'] ) ? $in['plans'] : array() );
		return self::back( 'chairside-plans', 'saved' );
	}

	/**
	 * Checks the Stripe key.
	 *
	 * @param array $in Input.
	 */
	public static function do_test( array $in ) {
		unset( $in );
		$account = Stripe::call( 'GET', 'account' );
		return self::back( 'chairside-settings', is_wp_error( $account ) ? 'stripe_no' : 'stripe_ok' );
	}

	/**
	 * Makes the three pages.
	 *
	 * @param array $in Input.
	 */
	public static function do_pages( array $in ) {
		unset( $in );
		$make = array(
			'plans_page'   => array( __( 'Membership plans', 'chairside' ), '<!-- wp:chairside/plans /-->' ),
			'join_page'    => array( __( 'Join our membership plan', 'chairside' ), '<!-- wp:chairside/join /-->' ),
			'account_page' => array( __( 'My membership', 'chairside' ), '<!-- wp:shortcode -->[chairside_account]<!-- /wp:shortcode -->' ),
		);
		$s    = Settings::all();
		foreach ( $make as $key => $page ) {
			if ( isset( $s[ $key ] ) && $s[ $key ] && get_post( $s[ $key ] ) ) {
				continue;
			}
			$s[ $key ] = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => $page[0],
					'post_content' => $page[1],
				)
			);
		}
		update_option( Settings::OPTION, $s, false );
		return self::back( 'chairside-settings', 'pages' );
	}

	/**
	 * Adds a member who paid at the desk.
	 *
	 * @param array $in Input.
	 */
	public static function do_add( array $in ) {
		$plan  = Settings::plan( isset( $in['plan'] ) ? sanitize_key( $in['plan'] ) : '' );
		$name  = isset( $in['name'] ) ? sanitize_text_field( $in['name'] ) : '';
		$email = isset( $in['email'] ) ? sanitize_email( $in['email'] ) : '';
		if ( ! $plan || '' === $name || ! is_email( $email ) ) {
			return self::back( 'chairside-add', 'invalid' );
		}
		$family = array();
		foreach ( preg_split( '/\R/', isset( $in['family'] ) ? sanitize_textarea_field( $in['family'] ) : '' ) as $line ) {
			$parts = array_map( 'trim', explode( ',', $line, 2 ) );
			if ( '' !== $parts[0] ) {
				$family[] = array(
					'name' => $parts[0],
					'dob'  => isset( $parts[1] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[1] ) ? $parts[1] : '',
				);
			}
		}
		$amount = isset( $in['amount'] ) && '' !== $in['amount'] ? Settings::money( $in['amount'] ) : $plan['price'] + count( $family ) * $plan['extra'];
		$now    = time();
		$id     = Store::add(
			array(
				'plan'         => $plan['id'],
				'name'         => $name,
				'email'        => strtolower( $email ),
				'phone'        => isset( $in['phone'] ) ? sanitize_text_field( $in['phone'] ) : '',
				'dob'          => isset( $in['dob'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $in['dob'] ) ? $in['dob'] : '',
				'family'       => $family,
				'status'       => 'active',
				'method'       => 'desk',
				'amount'       => $amount,
				'joined'       => gmdate( 'Y-m-d H:i:s', $now ),
				'paid_through' => gmdate( 'Y-m-d H:i:s', strtotime( '+1 ' . $plan['interval'], $now ) ),
			)
		);
		Store::log( $id, 'joined', $plan['name'] );
		Store::log( $id, 'payment', __( 'Paid at the desk', 'chairside' ), $amount );
		if ( ! empty( $in['welcome'] ) ) {
			Mail::welcome( Store::get( $id ) );
		}
		return self::back( 'chairside', 'added', array( 'member' => $id ) );
	}

	/**
	 * The member an action is about.
	 *
	 * @param array $in Input.
	 */
	private static function member( array $in ) {
		$member = Store::get( isset( $in['member'] ) ? absint( $in['member'] ) : 0 );
		if ( ! $member ) {
			wp_die( esc_html__( 'That member no longer exists.', 'chairside' ), 404 );
		}
		return $member;
	}

	/**
	 * Records a visit against a benefit.
	 *
	 * @param array $in Input.
	 */
	public static function do_visit( array $in ) {
		$member  = self::member( $in );
		$benefit = isset( $in['benefit'] ) ? sanitize_text_field( $in['benefit'] ) : '';
		$known   = wp_list_pluck( Members::benefits( $member ), 'text' );
		if ( ! in_array( $benefit, $known, true ) ) {
			return self::back( 'chairside', 'error', array( 'member' => $member['id'] ) );
		}
		Store::log( $member['id'], 'visit', $benefit );
		return self::back( 'chairside', 'visit', array( 'member' => $member['id'] ) );
	}

	/**
	 * Adds a note.
	 *
	 * @param array $in Input.
	 */
	public static function do_note( array $in ) {
		$member = self::member( $in );
		$note   = isset( $in['note'] ) ? sanitize_text_field( $in['note'] ) : '';
		if ( '' !== $note ) {
			Store::log( $member['id'], 'note', $note );
		}
		return self::back( 'chairside', 'saved', array( 'member' => $member['id'] ) );
	}

	/**
	 * Records a desk payment and extends the membership by one period.
	 *
	 * @param array $in Input.
	 */
	public static function do_renew( array $in ) {
		$member = self::member( $in );
		$plan   = Settings::plan( $member['plan'] );
		if ( 'desk' !== $member['method'] || ! $plan ) {
			return self::back( 'chairside', 'error', array( 'member' => $member['id'] ) );
		}
		$from   = max( time(), $member['paid_through'] ? strtotime( $member['paid_through'] . ' UTC' ) : 0 );
		$amount = isset( $in['amount'] ) && '' !== $in['amount'] ? Settings::money( $in['amount'] ) : $member['amount'];
		Store::update(
			$member['id'],
			array(
				'status'       => 'active',
				'paid_through' => gmdate( 'Y-m-d H:i:s', strtotime( '+1 ' . $plan['interval'], $from ) ),
				'ends'         => null,
				'reminded'     => null,
			)
		);
		Store::log( $member['id'], 'payment', __( 'Paid at the desk', 'chairside' ), $amount );
		return self::back( 'chairside', 'renewed', array( 'member' => $member['id'] ) );
	}

	/**
	 * Starts an online sign-up that will pay at the desk.
	 *
	 * @param array $in Input.
	 */
	public static function do_start( array $in ) {
		$member = self::member( $in );
		if ( 'pending' !== $member['status'] || 'desk' !== $member['method'] ) {
			return self::back( 'chairside', 'error', array( 'member' => $member['id'] ) );
		}
		Members::activate( $member, '', '' );
		Store::log( $member['id'], 'payment', __( 'Paid at the desk', 'chairside' ), $member['amount'] );
		return self::back( 'chairside', 'started', array( 'member' => $member['id'] ) );
	}

	/**
	 * Cancels: card memberships stop renewing at Stripe; desk ones end now.
	 *
	 * @param array $in Input.
	 */
	public static function do_cancel( array $in ) {
		$member = self::member( $in );
		if ( 'stripe' === $member['method'] && '' !== $member['stripe_subscription'] ) {
			$sub = Stripe::call( 'POST', 'subscriptions/' . rawurlencode( $member['stripe_subscription'] ), array( 'cancel_at_period_end' => 'true' ) );
			if ( is_wp_error( $sub ) ) {
				Store::log( $member['id'], 'note', 'Stripe: ' . $sub->get_error_message() );
				return self::back( 'chairside', 'error', array( 'member' => $member['id'] ) );
			}
			$ends = ! empty( $sub['cancel_at'] ) ? (int) $sub['cancel_at'] : ( $member['paid_through'] ? strtotime( $member['paid_through'] . ' UTC' ) : time() );
			Store::update( $member['id'], array( 'ends' => gmdate( 'Y-m-d H:i:s', $ends ) ) );
			/* translators: %s: date. */
			Store::log( $member['id'], 'note', sprintf( __( 'Cancelled by the practice. Ends on %s', 'chairside' ), Members::date( gmdate( 'Y-m-d H:i:s', $ends ) ) ) );
			return self::back( 'chairside', 'ending', array( 'member' => $member['id'] ) );
		}
		Members::cancelled( $member, null, __( 'Cancelled by the practice', 'chairside' ) );
		return self::back( 'chairside', 'cancelled', array( 'member' => $member['id'] ) );
	}

	/**
	 * Deletes a member's details and history, for a privacy request. Leaves Stripe as it is.
	 *
	 * @param array $in Input.
	 */
	public static function do_erase( array $in ) {
		global $wpdb;
		$member = self::member( $in );
		if ( in_array( $member['status'], array( 'active', 'past_due' ), true ) && '' !== $member['stripe_subscription'] && ! $member['ends'] ) {
			return self::back( 'chairside', 'error', array( 'member' => $member['id'] ) );
		}
		$wpdb->delete( Store::table( 'events' ), array( 'member_id' => $member['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( Store::table( 'members' ), array( 'id' => $member['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return self::back( 'chairside', 'erased' );
	}

	/**
	 * CSV of members.
	 *
	 * @param array $in Input.
	 */
	public static function do_export( array $in ) {
		$rows = Store::find(
			array(
				'status'   => isset( $in['status'] ) ? sanitize_key( $in['status'] ) : '',
				'per_page' => 100000,
			)
		)['rows'];
		$csv  = self::csv( $rows );
		if ( ! apply_filters( 'chairside_redirect', true, '' ) ) {
			return $csv;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=chairside-members-' . gmdate( 'Y-m-d' ) . '.csv' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file.
		exit;
	}

	/**
	 * Builds the CSV. Cells that start like a spreadsheet formula get a leading quote.
	 *
	 * @param array $rows Members.
	 */
	public static function csv( array $rows ) {
		$lines = array( array( 'Member no', 'Name', 'Email', 'Phone', 'Date of birth', 'Family', 'Plan', 'Status', 'Paid by', 'Amount', 'Joined', 'Paid through', 'Ends' ) );
		$plans = Settings::plans();
		foreach ( $rows as $m ) {
			$family  = array_map(
				static function ( $p ) {
					return trim( $p['name'] . ( $p['dob'] ? ' (' . $p['dob'] . ')' : '' ) );
				},
				$m['family']
			);
			$lines[] = array( Account::number( $m ), $m['name'], $m['email'], $m['phone'], $m['dob'], implode( '; ', $family ), isset( $plans[ $m['plan'] ] ) ? $plans[ $m['plan'] ]['name'] : $m['plan'], $m['status'], $m['method'], $m['amount'], (string) $m['joined'], (string) $m['paid_through'], (string) $m['ends'] );
		}
		$out = '';
		foreach ( $lines as $line ) {
			$cells = array();
			foreach ( $line as $cell ) {
				$cell    = (string) $cell;
				$cell    = preg_match( '/^[=+\-@\t\r]/', $cell ) ? "'" . $cell : $cell;
				$cells[] = '"' . str_replace( '"', '""', $cell ) . '"';
			}
			$out .= implode( ',', $cells ) . "\r\n";
		}
		return $out;
	}

	/**
	 * Opens a form for an action.
	 *
	 * @param string $action Action.
	 * @param array  $hidden Hidden fields.
	 * @param string $class  Form class.
	 */
	private static function form( $action, array $hidden = array(), $class = '' ) {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '">' . wp_nonce_field( 'chairside_' . $action, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="chairside_' . esc_attr( $action ) . '">';
		foreach ( $hidden as $k => $v ) {
			$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $html;
	}

	/** Members screen, or one member. */
	public static function members() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters for a list.
		if ( isset( $_GET['member'] ) ) {
			self::member_screen( absint( $_GET['member'] ) );
			return;
		}
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$sum      = Store::summary();
		$found    = Store::find(
			array(
				'status' => $status,
				'search' => $search,
				'page'   => $paged,
			)
		);
		$statuses = Store::statuses();
		$plans    = Settings::plans();
		echo '<div class="wrap chairside-admin"><h1 class="wp-heading-inline">' . esc_html__( 'Members', 'chairside' ) . '</h1> <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=chairside-add' ) ) . '">' . esc_html__( 'Add member', 'chairside' ) . '</a><hr class="wp-header-end">';
		self::notice();
		if ( ! $plans ) {
			echo '<div class="notice notice-info"><p>' . esc_html__( 'Start by adding your plans in Chairside > Plans, then make the pages in Chairside > Settings.', 'chairside' ) . '</p></div>';
		}
		echo '<div class="chairside-tiles"><div><strong>' . esc_html( number_format_i18n( $sum['active'] ) ) . '</strong>' . esc_html__( 'active members', 'chairside' ) . '</div>';
		echo '<div><strong>' . esc_html( Settings::price_text( $sum['monthly'] ) ) . '</strong>' . esc_html__( 'coming in a month, roughly', 'chairside' ) . '</div>';
		echo '<div' . ( $sum['past_due'] ? ' class="is-warning"' : '' ) . '><strong>' . esc_html( number_format_i18n( $sum['past_due'] ) ) . '</strong>' . esc_html__( 'card payments failed', 'chairside' ) . '</div></div>';
		echo '<ul class="subsubsub"><li><a href="' . esc_url( admin_url( 'admin.php?page=chairside' ) ) . '"' . ( '' === $status ? ' class="current"' : '' ) . '>' . esc_html__( 'All', 'chairside' ) . '</a></li>';
		foreach ( array( 'active', 'past_due', 'pending', 'lapsed', 'cancelled' ) as $st ) {
			echo ' | <li><a href="' . esc_url( admin_url( 'admin.php?page=chairside&status=' . $st ) ) . '"' . ( $status === $st ? ' class="current"' : '' ) . '>' . esc_html( $statuses[ $st ] ) . '</a></li>';
		}
		echo '</ul><form method="get" class="search-box"><input type="hidden" name="page" value="chairside"><input type="search" name="s" value="' . esc_attr( $search ) . '" aria-label="' . esc_attr__( 'Search members', 'chairside' ) . '"> <button class="button">' . esc_html__( 'Search', 'chairside' ) . '</button></form>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Member', 'chairside' ) . '</th><th>' . esc_html__( 'Plan', 'chairside' ) . '</th><th>' . esc_html__( 'People', 'chairside' ) . '</th><th>' . esc_html__( 'Status', 'chairside' ) . '</th><th>' . esc_html__( 'Paid until', 'chairside' ) . '</th><th>' . esc_html__( 'Paid by', 'chairside' ) . '</th></tr></thead><tbody>';
		if ( ! $found['rows'] ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No members here yet.', 'chairside' ) . '</td></tr>';
		}
		foreach ( $found['rows'] as $m ) {
			echo '<tr><td><a href="' . esc_url( admin_url( 'admin.php?page=chairside&member=' . $m['id'] ) ) . '"><strong>' . esc_html( $m['name'] ) . '</strong></a><br><span class="description">' . esc_html( Account::number( $m ) . ' · ' . $m['email'] ) . '</span></td>';
			echo '<td>' . esc_html( isset( $plans[ $m['plan'] ] ) ? $plans[ $m['plan'] ]['name'] : $m['plan'] ) . '</td><td>' . esc_html( (string) ( 1 + count( $m['family'] ) ) ) . '</td>';
			echo '<td><span class="chairside-status chairside-' . esc_attr( $m['status'] ) . '">' . esc_html( isset( $statuses[ $m['status'] ] ) ? $statuses[ $m['status'] ] : $m['status'] ) . '</span>' . ( $m['ends'] && 'cancelled' !== $m['status'] ? '<br><span class="description">' . esc_html( sprintf( /* translators: %s: date. */ __( 'Ends %s', 'chairside' ), Members::date( $m['ends'] ) ) ) . '</span>' : '' ) . '</td>';
			echo '<td>' . esc_html( Members::date( $m['paid_through'] ) ) . '</td><td>' . esc_html( 'desk' === $m['method'] ? __( 'At the desk', 'chairside' ) : __( 'Card (Stripe)', 'chairside' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $found['total'] > 50 ) {
			echo '<p>' . wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%' ),
						'current' => $paged,
						'total'   => (int) ceil( $found['total'] / 50 ),
					)
				)
			) . '</p>';
		}
		echo wp_kses( self::form( 'export', array( 'status' => $status ) ), self::allowed_form() ) . '<p><button class="button">' . esc_html__( 'Download as CSV', 'chairside' ) . '</button></p></form></div>';
	}

	/** Tags allowed in the forms built here. */
	private static function allowed_form() {
		return array(
			'form'   => array(
				'method' => true,
				'action' => true,
				'class'  => true,
			),
			'input'  => array(
				'type'  => true,
				'name'  => true,
				'value' => true,
				'id'    => true,
			),
			'button' => array( 'class' => true ),
		);
	}

	/**
	 * One member.
	 *
	 * @param int $id Member id.
	 */
	private static function member_screen( $id ) {
		$m = Store::get( $id );
		echo '<div class="wrap chairside-admin"><p><a href="' . esc_url( admin_url( 'admin.php?page=chairside' ) ) . '">&larr; ' . esc_html__( 'All members', 'chairside' ) . '</a></p>';
		if ( ! $m ) {
			self::notice();
			echo '<p>' . esc_html__( 'That member no longer exists.', 'chairside' ) . '</p></div>';
			return;
		}
		$plan     = Settings::plan( $m['plan'] );
		$statuses = Store::statuses();
		$hidden   = array( 'member' => $m['id'] );
		$allowed  = self::allowed_form();
		echo '<h1>' . esc_html( $m['name'] ) . ' <span class="chairside-status chairside-' . esc_attr( $m['status'] ) . '">' . esc_html( $statuses[ $m['status'] ] ?? $m['status'] ) . '</span></h1>';
		self::notice();
		echo '<div class="chairside-columns"><div class="chairside-box"><h2>' . esc_html__( 'Membership', 'chairside' ) . '</h2><table class="form-table" role="presentation">';
		$rows = array(
			__( 'Member no.', 'chairside' )    => Account::number( $m ),
			__( 'Plan', 'chairside' )          => ( $plan ? $plan['name'] : $m['plan'] ) . ( $plan ? ' · ' . Settings::price_text( $m['amount'], $plan['interval'] ) : '' ),
			__( 'Paid by', 'chairside' )       => 'desk' === $m['method'] ? __( 'At the desk', 'chairside' ) : __( 'Card, renewing through Stripe', 'chairside' ),
			__( 'Joined', 'chairside' )        => Members::date( $m['joined'] ),
			__( 'Paid until', 'chairside' )    => Members::date( $m['paid_through'] ),
			__( 'Ends', 'chairside' )          => Members::date( $m['ends'] ),
			__( 'Email', 'chairside' )         => $m['email'],
			__( 'Phone', 'chairside' )         => $m['phone'],
			__( 'Date of birth', 'chairside' ) => $m['dob'],
		);
		foreach ( $rows as $label => $value ) {
			if ( '' !== (string) $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
		}
		if ( $m['family'] ) {
			$family = array_map(
				static function ( $p ) {
					return $p['name'] . ( $p['dob'] ? ' (' . $p['dob'] . ')' : '' );
				},
				$m['family']
			);
			echo '<tr><th scope="row">' . esc_html__( 'Family', 'chairside' ) . '</th><td>' . esc_html( implode( ', ', $family ) ) . '</td></tr>';
		}
		echo '</table><div class="chairside-buttons">';
		if ( 'pending' === $m['status'] && 'desk' === $m['method'] ) {
			echo wp_kses( self::form( 'start', $hidden ), $allowed ) . '<button class="button button-primary">' . esc_html__( 'First payment taken: start membership', 'chairside' ) . '</button></form>';
		}
		if ( 'desk' === $m['method'] && 'pending' !== $m['status'] ) {
			echo wp_kses( self::form( 'renew', $hidden ), $allowed ) . '<button class="button">' . esc_html( sprintf( /* translators: %s: price. */ __( 'Record a desk payment of %s and extend', 'chairside' ), Settings::price_text( $m['amount'] ) ) ) . '</button></form>';
		}
		if ( in_array( $m['status'], array( 'active', 'past_due', 'pending' ), true ) && ! $m['ends'] ) {
			echo wp_kses( self::form( 'cancel', $hidden ), $allowed ) . '<button class="button" onclick="return confirm(\'' . esc_js( __( 'Cancel this membership?', 'chairside' ) ) . '\')">' . esc_html( 'stripe' === $m['method'] && $m['stripe_subscription'] ? __( 'Stop renewing at Stripe', 'chairside' ) : __( 'Cancel membership', 'chairside' ) ) . '</button></form>';
		}
		echo '</div></div><div class="chairside-box"><h2>' . esc_html__( 'Benefits this membership year', 'chairside' ) . '</h2>';
		$benefits = Members::benefits( $m );
		if ( ! $benefits ) {
			echo '<p>' . esc_html__( 'This plan lists no benefits.', 'chairside' ) . '</p>';
		}
		echo '<ul class="chairside-benefit-list">';
		foreach ( $benefits as $b ) {
			echo '<li><span>' . esc_html( $b['text'] ) . ( $b['limit'] ? ' <strong>' . esc_html( sprintf( /* translators: 1: used, 2: allowed. */ __( '%1$d of %2$d used', 'chairside' ), $b['used'], $b['limit'] ) ) . '</strong>' : '' ) . '</span>';
			if ( in_array( $m['status'], array( 'active', 'past_due' ), true ) ) {
				echo wp_kses( self::form( 'visit', $hidden + array( 'benefit' => $b['text'] ), 'chairside-inline' ), $allowed ) . '<button class="button button-small">' . esc_html__( 'Record visit', 'chairside' ) . '</button></form>';
			}
			echo '</li>';
		}
		echo '</ul></div></div><div class="chairside-box"><h2>' . esc_html__( 'History', 'chairside' ) . '</h2>';
		echo wp_kses( self::form( 'note', $hidden ), $allowed ) . '<p><input type="text" class="regular-text" name="note" aria-label="' . esc_attr__( 'Note', 'chairside' ) . '" placeholder="' . esc_attr__( 'Add a note', 'chairside' ) . '"> <button class="button">' . esc_html__( 'Add', 'chairside' ) . '</button></p></form>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( Store::history( $m['id'] ) as $e ) {
			$who = $e['user_id'] ? get_userdata( (int) $e['user_id'] ) : null;
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $e['created'] . ' UTC' ) ) ) . '</td><td>' . esc_html( ucfirst( $e['kind'] ) ) . '</td><td>' . esc_html( $e['detail'] ) . ( (float) $e['amount'] ? ' · ' . esc_html( Settings::price_text( (float) $e['amount'] ) ) : '' ) . '</td><td>' . esc_html( $who ? $who->display_name : '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<details class="chairside-danger"><summary>' . esc_html__( 'Delete this member’s details', 'chairside' ) . '</summary><p>' . esc_html__( 'For a privacy request. This deletes their details and history here. It doesn’t change anything at Stripe, so stop card renewals first.', 'chairside' ) . '</p>' . wp_kses( self::form( 'erase', $hidden ), $allowed ) . '<button class="button button-link-delete" onclick="return confirm(\'' . esc_js( __( 'Delete this member for good?', 'chairside' ) ) . '\')">' . esc_html__( 'Delete for good', 'chairside' ) . '</button></form></details></div>';
	}

	/** Add a member who pays at the desk. */
	public static function add_screen() {
		if ( ! current_user_can( self::cap() ) ) {
			return;
		}
		echo '<div class="wrap chairside-admin"><h1>' . esc_html__( 'Add a member who pays at the desk', 'chairside' ) . '</h1>';
		self::notice();
		$plans = Settings::active_plans();
		if ( ! $plans ) {
			echo '<p>' . esc_html__( 'Add a plan in Chairside > Plans first.', 'chairside' ) . '</p></div>';
			return;
		}
		echo wp_kses( self::form( 'add' ), self::allowed_form() ) . '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="cs-plan">' . esc_html__( 'Plan', 'chairside' ) . '</label></th><td><select id="cs-plan" name="plan">';
		foreach ( $plans as $p ) {
			echo '<option value="' . esc_attr( $p['id'] ) . '">' . esc_html( $p['name'] . ' · ' . Settings::price_text( $p['price'], $p['interval'] ) ) . '</option>';
		}
		echo '</select></td></tr>';
		$fields = array(
			'name'  => array( __( 'Full name', 'chairside' ), 'text' ),
			'email' => array( __( 'Email', 'chairside' ), 'email' ),
			'phone' => array( __( 'Phone', 'chairside' ), 'tel' ),
			'dob'   => array( __( 'Date of birth', 'chairside' ), 'date' ),
		);
		foreach ( $fields as $key => $f ) {
			echo '<tr><th scope="row"><label for="cs-' . esc_attr( $key ) . '">' . esc_html( $f[0] ) . '</label></th><td><input class="regular-text" type="' . esc_attr( $f[1] ) . '" id="cs-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '"' . ( in_array( $key, array( 'name', 'email' ), true ) ? ' required' : '' ) . '></td></tr>';
		}
		echo '<tr><th scope="row"><label for="cs-family">' . esc_html__( 'Family', 'chairside' ) . '</label></th><td><textarea class="regular-text" rows="3" id="cs-family" name="family" placeholder="' . esc_attr__( 'Sam Lee, 2015-04-02', 'chairside' ) . '"></textarea><p class="description">' . esc_html__( 'One person a line: name, then date of birth as YYYY-MM-DD if you like.', 'chairside' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="cs-amount">' . esc_html__( 'Amount paid', 'chairside' ) . '</label></th><td><input class="small-text" id="cs-amount" name="amount"> <span class="description">' . esc_html__( 'Leave empty for the plan price.', 'chairside' ) . '</span></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Welcome email', 'chairside' ) . '</th><td><label><input type="checkbox" name="welcome" value="1" checked> ' . esc_html__( 'Email them the plan details', 'chairside' ) . '</label></td></tr></table>';
		submit_button( __( 'Add member', 'chairside' ) );
		echo '</form></div>';
	}

	/** Plans editor. */
	public static function plans_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap chairside-admin"><h1>' . esc_html__( 'Plans', 'chairside' ) . '</h1>';
		self::notice();
		echo '<p>' . esc_html__( 'Write one benefit a line. Start a line with a number and x, like "2x Checkup and clean", to count how many a member has used each membership year. Price changes apply to new members; Stripe keeps charging existing members what they joined at.', 'chairside' ) . '</p>';
		echo wp_kses( self::form( 'plans' ), self::allowed_form() );
		$rows   = array_values( Settings::plans() );
		$rows[] = array();
		$rows[] = array();
		foreach ( $rows as $i => $p ) {
			$p = array_merge(
				array(
					'id'       => '',
					'name'     => '',
					'price'    => '',
					'interval' => 'year',
					'extra'    => '',
					'includes' => '',
					'active'   => 1,
				),
				$p
			);
			$n = 'plans[' . $i . ']';
			echo '<fieldset class="chairside-box chairside-plan-edit"><legend>' . esc_html( '' !== $p['name'] ? $p['name'] : __( 'New plan', 'chairside' ) ) . '</legend><input type="hidden" name="' . esc_attr( $n ) . '[id]" value="' . esc_attr( $p['id'] ) . '">';
			echo '<p><label>' . esc_html__( 'Name', 'chairside' ) . '<br><input class="regular-text" name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $p['name'] ) . '" placeholder="' . esc_attr__( 'Adult plan', 'chairside' ) . '"></label></p>';
			echo '<p><label>' . esc_html__( 'Price', 'chairside' ) . '<br><input class="small-text" name="' . esc_attr( $n ) . '[price]" value="' . esc_attr( $p['price'] ) . '"></label> <select name="' . esc_attr( $n ) . '[interval]" aria-label="' . esc_attr__( 'How often', 'chairside' ) . '"><option value="year"' . selected( $p['interval'], 'year', false ) . '>' . esc_html__( 'a year', 'chairside' ) . '</option><option value="month"' . selected( $p['interval'], 'month', false ) . '>' . esc_html__( 'a month', 'chairside' ) . '</option></select> ';
			echo '<label>' . esc_html__( 'Each extra family member', 'chairside' ) . ' <input class="small-text" name="' . esc_attr( $n ) . '[extra]" value="' . esc_attr( $p['extra'] ) . '"></label> <span class="description">' . esc_html__( '0 for one person only', 'chairside' ) . '</span></p>';
			echo '<p><label>' . esc_html__( 'Includes', 'chairside' ) . '<br><textarea class="large-text" rows="4" name="' . esc_attr( $n ) . '[includes]" placeholder="' . esc_attr( "2x Checkup and clean\n1x Set of X-rays\n15% off other treatment" ) . '">' . esc_textarea( $p['includes'] ) . '</textarea></label></p>';
			echo '<p><label><input type="checkbox" name="' . esc_attr( $n ) . '[active]" value="1"' . checked( $p['active'], 1, false ) . '> ' . esc_html__( 'Open for new members', 'chairside' ) . '</label></p></fieldset>';
		}
		submit_button( __( 'Save plans', 'chairside' ) );
		echo '</form></div>';
	}

	/** Settings. */
	public static function settings_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Settings::all();
		$event = get_option( 'chairside_last_event' );
		echo '<div class="wrap chairside-admin"><h1>' . esc_html__( 'Chairside settings', 'chairside' ) . '</h1>';
		self::notice();
		echo '<div class="chairside-box"><h2>' . esc_html__( 'Getting started', 'chairside' ) . '</h2><ol>';
		echo '<li>' . wp_kses_post( sprintf( /* translators: %s: link. */ __( 'Add your plans in <a href="%s">Chairside > Plans</a>.', 'chairside' ), esc_url( admin_url( 'admin.php?page=chairside-plans' ) ) ) ) . '</li>';
		echo '<li>' . esc_html__( 'Make the pages below, check them, then publish them.', 'chairside' ) . '</li>';
		echo '<li>' . esc_html__( 'Paste your Stripe secret key, and add the webhook address in Stripe so renewals, failed payments and cancellations reach Chairside.', 'chairside' ) . '</li></ol>';
		echo wp_kses( self::form( 'pages', array(), 'chairside-inline' ), self::allowed_form() ) . '<button class="button">' . esc_html__( 'Make the plans, join and member pages', 'chairside' ) . '</button></form></div>';
		echo wp_kses( self::form( 'settings' ), self::allowed_form() ) . '<h2>' . esc_html__( 'Practice', 'chairside' ) . '</h2><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="cs-practice">' . esc_html__( 'Practice name', 'chairside' ) . '</label></th><td><input class="regular-text" id="cs-practice" name="practice" value="' . esc_attr( $s['practice'] ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="cs-notify">' . esc_html__( 'Email the practice at', 'chairside' ) . '</label></th><td><input class="regular-text" type="email" id="cs-notify" name="notify" value="' . esc_attr( $s['notify'] ) . '"><p class="description">' . esc_html__( 'For new members, failed payments and cancellations. Patients’ replies go here too.', 'chairside' ) . '</p></td></tr>';
		foreach ( array(
			'join_page'    => __( 'Join page', 'chairside' ),
			'account_page' => __( 'Member page', 'chairside' ),
			'terms_page'   => __( 'Membership terms page', 'chairside' ),
		) as $key => $label ) {
			echo '<tr><th scope="row"><label for="cs-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			wp_dropdown_pages(
				array(
					'name'              => esc_attr( $key ),
					'id'                => 'cs-' . esc_attr( $key ),
					'selected'          => (int) $s[ $key ],
					'show_option_none'  => esc_html__( '— None —', 'chairside' ),
					'option_none_value' => '0',
					'post_status'       => array( 'publish', 'draft' ),
				)
			);
			echo '</td></tr>';
		}
		echo '<tr><th scope="row"><label for="cs-disclaimer">' . esc_html__( 'Note under plans', 'chairside' ) . '</label></th><td><input class="large-text" id="cs-disclaimer" name="disclaimer" value="' . esc_attr( $s['disclaimer'] ) . '"><p class="description">' . esc_html__( 'Some places require membership plans to say they are not insurance. Check your local rules.', 'chairside' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Sign-up form', 'chairside' ) . '</th><td><label><input type="checkbox" name="ask_dob" value="1"' . checked( $s['ask_dob'], 1, false ) . '> ' . esc_html__( 'Ask for dates of birth', 'chairside' ) . '</label><br><label>' . esc_html__( 'Up to', 'chairside' ) . ' <input class="small-text" type="number" min="0" max="8" name="max_family" value="' . esc_attr( $s['max_family'] ) . '"> ' . esc_html__( 'family members on one plan', 'chairside' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="cs-remind">' . esc_html__( 'Renewal reminder', 'chairside' ) . '</label></th><td><input class="small-text" type="number" min="1" max="60" id="cs-remind" name="remind_days" value="' . esc_attr( $s['remind_days'] ) . '"> ' . esc_html__( 'days before a yearly plan renews or a desk membership ends', 'chairside' ) . '</td></tr></table>';
		echo '<h2>' . esc_html__( 'Stripe', 'chairside' ) . '</h2><p>' . esc_html__( 'Patients pay by card on Stripe’s own page, straight to your Stripe account. Chairside never sees card numbers.', 'chairside' ) . '</p><table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="cs-currency">' . esc_html__( 'Currency', 'chairside' ) . '</label></th><td><input class="small-text" id="cs-currency" name="currency" value="' . esc_attr( strtoupper( $s['currency'] ) ) . '" maxlength="3"></td></tr>';
		self::secret_row( 'stripe_key', __( 'Secret key', 'chairside' ), Settings::stripe_key(), defined( 'CHAIRSIDE_STRIPE_KEY' ) && CHAIRSIDE_STRIPE_KEY, __( 'Starts with sk_live_ or sk_test_. A restricted key (rk_) works too if it can write Checkout Sessions, Subscriptions and Customer portal.', 'chairside' ) );
		echo '<tr><th scope="row">' . esc_html__( 'Webhook address', 'chairside' ) . '</th><td><code>' . esc_html( Webhook::url() ) . '</code><p class="description">' . esc_html__( 'In Stripe, go to Developers > Webhooks, add this address, and pick these events: checkout.session.completed, invoice.paid, invoice.payment_failed, customer.subscription.updated and customer.subscription.deleted.', 'chairside' ) . '</p>';
		if ( is_array( $event ) && ! empty( $event['at'] ) ) {
			/* translators: 1: event type, 2: time ago. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Last event from Stripe: %1$s, %2$s ago.', 'chairside' ), $event['type'], human_time_diff( (int) $event['at'] ) ) ) . '</p>';
		}
		echo '</td></tr>';
		self::secret_row( 'webhook_secret', __( 'Webhook signing secret', 'chairside' ), Settings::webhook_secret(), defined( 'CHAIRSIDE_WEBHOOK_SECRET' ) && CHAIRSIDE_WEBHOOK_SECRET, __( 'Starts with whsec_. Stripe shows it on the webhook’s page.', 'chairside' ) );
		echo '</table>';
		submit_button();
		echo '</form>';
		if ( Stripe::ready() ) {
			echo wp_kses( self::form( 'test' ), self::allowed_form() ) . '<p><button class="button">' . esc_html__( 'Check the Stripe key', 'chairside' ) . '</button></p></form>';
		}
		echo '</div>';
	}

	/**
	 * A secret field that never shows the saved value.
	 *
	 * @param string $key      Field.
	 * @param string $label    Label.
	 * @param string $value    Saved value.
	 * @param bool   $constant Set in wp-config.php.
	 * @param string $help     Help text.
	 */
	private static function secret_row( $key, $label, $value, $constant, $help ) {
		echo '<tr><th scope="row"><label for="cs-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( $constant ) {
			echo '<p>' . esc_html__( 'Set in wp-config.php.', 'chairside' ) . '</p>';
		} else {
			echo '<input class="regular-text" type="password" autocomplete="off" id="cs-' . esc_attr( $key ) . '" name="' . esc_attr( $key ) . '" value="" placeholder="' . esc_attr( '' !== $value ? __( 'Saved. Type a new one to replace it.', 'chairside' ) : '' ) . '">';
			if ( '' !== $value ) {
				/* translators: %s: last four characters. */
				echo ' <span class="description">' . esc_html( sprintf( __( 'Ends in %s', 'chairside' ), substr( $value, -4 ) ) ) . '</span> <label><input type="checkbox" name="forget_' . esc_attr( $key ) . '" value="1"> ' . esc_html__( 'Remove', 'chairside' ) . '</label>';
			}
		}
		echo '<p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}
}
