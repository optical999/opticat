<?php
/**
 * Plugin Name: Optical Axis Loyalty Card
 * Description: Digital stamp card on the customer's phone. Staff type a PIN on the customer's phone to add a stamp. 8 stamps = 100% OFF up to Rs 4,000 on the next visit.
 * Version: 1.3.2
 * Author: Optical Axis
 * Requires PHP: 7.2
 * Text Domain: oa-loyalty
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OAL_VERSION', '1.3.2' );
define( 'OAL_DB', '3' );
define( 'OAL_URL', plugin_dir_url( __FILE__ ) );

/* Tell WooCommerce this plugin does not touch orders or checkout, so it is compatible with its new features. */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

/* ---------------------------------------------------------------
 * Settings and helpers
 * ------------------------------------------------------------- */

function oal_settings() {
	$defaults = array(
		'stamps'   => 8,
		'min'      => 2000,
		'limit'    => 4000,
		'daily'    => 1,
		'per_day'  => 4,
		'gap'      => 15,
		'open'     => '10:00',
		'close'    => '00:00',
	);
	$saved = get_option( 'oal_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

function oal_tables() {
	global $wpdb;
	return array( $wpdb->prefix . 'oal_customers', $wpdb->prefix . 'oal_log' );
}

function oal_now() {
	return current_time( 'mysql' );
}

function oal_today() {
	return current_time( 'Y-m-d' );
}

/** Two-digit code for a branch and a date. It changes every day and is different for each branch. */
function oal_day_code( $branch, $date ) {
	$secret = get_option( 'oal_secret' );
	if ( ! $secret ) {
		$secret = wp_generate_password( 32, true, true );
		update_option( 'oal_secret', $secret, false );
	}
	$h = hash_hmac( 'sha256', strtolower( trim( $branch ) ) . '|' . $date, $secret );
	return str_pad( (string) ( hexdec( substr( $h, 0, 8 ) ) % 100 ), 2, '0', STR_PAD_LEFT );
}

function oal_branches() {
	$b = array( 'Saddar', 'Satellite Town' );
	foreach ( get_option( 'oal_staff', array() ) as $st ) {
		if ( ! empty( $st['branch'] ) && ! in_array( $st['branch'], $b, true ) ) {
			$b[] = $st['branch'];
		}
	}
	return $b;
}

/** Is the shop open now? Handles closing after midnight too. */
function oal_is_open() {
	$s = oal_settings();
	$o = preg_match( '/^\d{2}:\d{2}$/', $s['open'] ) ? $s['open'] : '00:00';
	$c = preg_match( '/^\d{2}:\d{2}$/', $s['close'] ) ? $s['close'] : '23:59';
	$n = current_time( 'H:i' );
	if ( $o === $c ) {
		return true;
	}
	return $o < $c ? ( $n >= $o && $n < $c ) : ( $n >= $o || $n < $c );
}

/** Minutes left before this card can get another stamp (0 = unlocked). */
function oal_lock_left( $row ) {
	$s   = oal_settings();
	$gap = (int) $s['gap'];
	if ( $gap < 1 || empty( $row->last_stamp_at ) ) {
		return 0;
	}
	$left = $gap * 60 - ( strtotime( oal_now() ) - strtotime( $row->last_stamp_at ) );
	return $left > 0 ? (int) ceil( $left / 60 ) : 0;
}

function oal_pages() {
	$p = get_option( 'oal_pages', array() );
	return is_array( $p ) ? $p : array();
}

function oal_card_url() {
	$p = oal_pages();
	return ! empty( $p['card'] ) ? get_permalink( $p['card'] ) : home_url( '/loyalty-card/' );
}

function oal_norm_phone( $p ) {
	$d = preg_replace( '/\D+/', '', (string) $p );
	if ( strpos( $d, '0092' ) === 0 ) {
		$d = substr( $d, 2 );
	}
	if ( strlen( $d ) === 11 && $d[0] === '0' ) {
		$d = '92' . substr( $d, 1 );
	} elseif ( strlen( $d ) === 10 && $d[0] === '3' ) {
		$d = '92' . $d;
	}
	return ( strlen( $d ) >= 10 && strlen( $d ) <= 15 ) ? $d : '';
}

function oal_show_phone( $p ) {
	return ( strpos( $p, '92' ) === 0 && strlen( $p ) === 12 ) ? '0' . substr( $p, 2 ) : '+' . $p;
}

function oal_new_token() {
	return strtolower( wp_generate_password( 20, false, false ) );
}

function oal_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
}

/** Simple per-IP rate limit. Returns false when the limit is reached. */
function oal_rate( $what, $max, $secs ) {
	$k = 'oal_rl_' . $what . '_' . md5( oal_ip() );
	$n = (int) get_transient( $k );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $k, $n + 1, $secs );
	return true;
}

function oal_post( $key ) {
	return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore
}

function oal_fail( $msg, $extra = array() ) {
	wp_send_json_error( array_merge( array( 'msg' => $msg ), $extra ) );
}

function oal_customer( $field, $val ) {
	global $wpdb;
	list( $c ) = oal_tables();
	if ( ! in_array( $field, array( 'id', 'token', 'phone', 'ref_code' ), true ) || $val === '' ) {
		return null;
	}
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $c WHERE $field = %s", $val ) ); // phpcs:ignore
}

/* ---------------------------------------------------------------
 * Activation: tables + pages
 * ------------------------------------------------------------- */

register_activation_hook( __FILE__, 'oal_activate' );

function oal_activate() {
	global $wpdb;
	list( $c, $l ) = oal_tables();
	$cs = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	/* v3: one phone number may hold several family cards, so the phone index is no longer unique. */
	if ( $wpdb->get_var( "SHOW TABLES LIKE '$c'" ) === $c ) { // phpcs:ignore
		$uniq = $wpdb->get_var( "SHOW INDEX FROM $c WHERE Key_name = 'phone' AND Non_unique = 0" ); // phpcs:ignore
		if ( $uniq ) {
			$wpdb->query( "ALTER TABLE $c DROP INDEX phone, ADD INDEX phone (phone)" ); // phpcs:ignore
		}
	}

	dbDelta( "CREATE TABLE $c (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token varchar(40) NOT NULL,
  name varchar(100) NOT NULL DEFAULT '',
  phone varchar(20) NOT NULL,
  stamps int(11) NOT NULL DEFAULT 0,
  rewards int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  last_stamp_at datetime NULL,
  ref_code varchar(12) NOT NULL DEFAULT '',
  referred_by bigint(20) unsigned NULL,
  ref_paid tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY phone (phone),
  KEY ref_code (ref_code),
  KEY referred_by (referred_by)
) $cs;" );

	dbDelta( "CREATE TABLE $l (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  customer_id bigint(20) unsigned NOT NULL,
  type varchar(10) NOT NULL,
  branch varchar(60) NOT NULL DEFAULT '',
  staff varchar(60) NOT NULL DEFAULT '',
  note varchar(120) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY customer_id (customer_id)
) $cs;" );

	$pages = oal_pages();
	if ( empty( $pages['card'] ) || ! get_post( $pages['card'] ) ) {
		$pages['card'] = wp_insert_post( array(
			'post_title'   => 'Loyalty Card',
			'post_name'    => 'loyalty-card',
			'post_content' => '[oa_loyalty_card]',
			'post_status'  => 'publish',
			'post_type'    => 'page',
		) );
	}
	update_option( 'oal_pages', $pages );
	update_option( 'oal_db', OAL_DB );
	if ( ! get_option( 'oal_settings' ) ) {
		update_option( 'oal_settings', oal_settings() );
	}
}

/* Upgrade the tables when a new version is uploaded over an old one. */
add_action( 'admin_init', function () {
	if ( get_option( 'oal_db' ) !== OAL_DB ) {
		oal_activate();
	}
} );

/* ---------------------------------------------------------------
 * Front end: shortcodes and assets
 * ------------------------------------------------------------- */

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'oal', OAL_URL . 'assets/c.css', array(), OAL_VERSION );
	wp_register_script( 'oal', OAL_URL . 'assets/c.js', array(), OAL_VERSION, true );
} );

function oal_enqueue( $view ) {
	static $done = false;
	wp_enqueue_style( 'oal' );
	wp_enqueue_script( 'oal' );
	if ( ! $done ) {
		$s = oal_settings();
		wp_localize_script( 'oal', 'OAL', array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'cardUrl' => oal_card_url(),
			'stamps'  => (int) $s['stamps'],
			'min'     => (int) $s['min'],
			'limit'   => (int) $s['limit'],
			'daily'   => ! empty( $s['daily'] ) ? 1 : 0,
			'perDay'  => (int) $s['per_day'],
		) );
		$done = true;
	}
}

add_shortcode( 'oa_loyalty_card', function () {
	oal_enqueue( 'card' );
	return '<div id="oal-app" class="oal" data-view="card"><p class="oal-loading">Loading…</p></div>';
} );


/* Keep the card page out of search results. Customers open it from the QR, the menu or their link. */
add_action( 'wp_head', function () {
	$p = oal_pages();
	if ( ! empty( $p['card'] ) && is_page( $p['card'] ) ) {
		echo '<meta name="robots" content="noindex,nofollow">' . "\n";
	}
}, 1 );

/* Never cache the card page. */
add_action( 'template_redirect', function () {
	$p = oal_pages();
	if ( ! empty( $p['card'] ) && is_page( $p['card'] ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		do_action( 'litespeed_control_set_nocache', 'oa loyalty' );
		nocache_headers();
	}
} );


/* ---------------------------------------------------------------
 * AJAX
 * ------------------------------------------------------------- */

foreach ( array( 'join', 'card', 'stamp', 'redeem' ) as $oal_a ) {
	add_action( 'wp_ajax_oal_' . $oal_a, 'oal_ajax_' . $oal_a );
	add_action( 'wp_ajax_nopriv_oal_' . $oal_a, 'oal_ajax_' . $oal_a );
}

function oal_ref_code( $row ) {
	global $wpdb;
	list( $c ) = oal_tables();
	if ( ! empty( $row->ref_code ) ) {
		return $row->ref_code;
	}
	do {
		$code = strtolower( wp_generate_password( 8, false, false ) );
	} while ( oal_customer( 'ref_code', $code ) );
	$wpdb->update( $c, array( 'ref_code' => $code ), array( 'id' => $row->id ) );
	return $code;
}

function oal_public_card( $row ) {
	global $wpdb;
	list( $c ) = oal_tables();
	$s       = oal_settings();
	$friends = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE referred_by = %d AND ref_paid = 1", $row->id ) ); // phpcs:ignore
	list( , $l ) = oal_tables();
	$logs    = $wpdb->get_results( $wpdb->prepare( "SELECT type, branch, note, created_at FROM $l WHERE customer_id = %d AND type IN ('stamp','referral','redeem') ORDER BY id DESC LIMIT 60", $row->id ) ); // phpcs:ignore
	$current = (int) $row->stamps % max( 1, (int) $s['stamps'] );
	$history = array();
	$kinds   = array();
	foreach ( $logs as $lg ) {
		$friend = '';
		if ( $lg->type === 'referral' ) {
			$friend = trim( preg_replace( '/\s*\(.*$/', '', preg_replace( '/^Friend:\s*/', '', $lg->note ) ) );
		}
		if ( count( $history ) < 10 ) {
			$history[] = array( 'type' => $lg->type, 'date' => substr( $lg->created_at, 0, 10 ), 'branch' => $lg->branch, 'friend' => $friend );
		}
		if ( $lg->type !== 'redeem' && count( $kinds ) < $current ) {
			$kinds[] = $lg->type === 'referral' ? 'ref' : 'buy';
		}
	}
	$kinds = count( $kinds ) === $current ? array_reverse( $kinds ) : array();
	return array(
		'token'   => $row->token,
		'name'    => $row->name,
		'stamps'  => (int) $row->stamps,
		'total'   => (int) $s['stamps'],
		'ready'   => (int) floor( (int) $row->stamps / max( 1, (int) $s['stamps'] ) ),
		'current' => (int) $row->stamps % max( 1, (int) $s['stamps'] ),
		'rewards' => (int) $row->rewards,
		'today'   => oal_lock_left( $row ) > 0,
		'lockMin' => oal_lock_left( $row ),
		'friends' => $friends,
		'history' => $history,
		'kinds'   => $kinds,
		'url'     => add_query_arg( 'c', $row->token, oal_card_url() ),
		'refUrl'  => add_query_arg( 'ref', oal_ref_code( $row ), oal_card_url() ),
	);
}

function oal_same_name( $a, $b ) {
	$n = function ( $x ) {
		return preg_replace( '/\s+/', ' ', strtolower( trim( $x ) ) );
	};
	return $n( $a ) === $n( $b );
}

/*
 * Join or open a card.
 * One mobile number can hold several cards (family members), but never two cards with the same name.
 * Same number + same name opens the existing card. Same number + new name asks first, then makes a family card.
 */
function oal_ajax_join() {
	global $wpdb;
	list( $c ) = oal_tables();
	if ( oal_post( 'website' ) !== '' ) {
		oal_fail( 'Something went wrong.' );
	}
	if ( ! oal_rate( 'join', 30, HOUR_IN_SECONDS ) ) {
		oal_fail( 'Too many attempts. Try again later.' );
	}
	$name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( oal_post( 'name' ) ) ) );
	$phone = oal_norm_phone( oal_post( 'phone' ) );
	if ( ! $phone ) {
		oal_fail( 'Enter a valid mobile number, like 0300 1234567.' );
	}
	$cards = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $c WHERE phone = %s ORDER BY id ASC", $phone ) ); // phpcs:ignore

	$pick = sanitize_key( oal_post( 'pick' ) );
	foreach ( $cards as $card ) {
		if ( ( $pick && $card->token === $pick ) || ( $name !== '' && oal_same_name( $card->name, $name ) ) ) {
			wp_send_json_success( oal_public_card( $card ) );
		}
	}
	if ( $cards && oal_post( 'new' ) !== '1' ) {
		$list = array();
		foreach ( $cards as $card ) {
			$list[] = array( 'token' => $card->token, 'name' => $card->name );
		}
		wp_send_json_success( array( 'choose' => $list, 'name' => $name ) );
	}
	if ( strlen( $name ) < 2 ) {
		oal_fail( 'Enter your name.' );
	}
	if ( count( $cards ) >= 8 ) {
		oal_fail( 'This number already has 8 cards. Ask our staff for help.' );
	}
	$data = array(
		'token'      => oal_new_token(),
		'name'       => substr( $name, 0, 100 ),
		'phone'      => $phone,
		'stamps'     => 0,
		'rewards'    => 0,
		'created_at' => oal_now(),
	);
	$ref = oal_customer( 'ref_code', sanitize_key( oal_post( 'ref' ) ) );
	if ( $ref && $ref->phone !== $phone ) { // no bonus for inviting a card on your own number
		$data['referred_by'] = (int) $ref->id;
	}
	$wpdb->insert( $c, $data );
	$row = oal_customer( 'token', $data['token'] );
	if ( ! $row ) {
		oal_fail( 'Could not create your card. Try again.' );
	}
	wp_send_json_success( oal_public_card( $row ) );
}

function oal_ajax_card() {
	if ( ! oal_rate( 'card', 200, HOUR_IN_SECONDS ) ) {
		oal_fail( 'Too many requests. Try again later.' );
	}
	$row = oal_customer( 'token', sanitize_key( oal_post( 'c' ) ) );
	if ( ! $row ) {
		oal_fail( 'Card not found.', array( 'gone' => 1 ) );
	}
	wp_send_json_success( oal_public_card( $row ) );
}

/* Staff PIN on the customer's phone -------------------------- */

function oal_staff_list() {
	$s = get_option( 'oal_staff', array() );
	return is_array( $s ) ? $s : array();
}

/**
 * Check what staff typed on the customer's phone: their own PIN, followed by today's
 * 2-digit branch code when the daily code is on. Also blocks use outside shop hours.
 */
function oal_check_pin( $row ) {
	$s = oal_settings();
	if ( ! oal_is_open() ) {
		oal_fail( 'Stamps and rewards work during shop hours only (' . $s['open'] . ' to ' . $s['close'] . ').' );
	}
	$ipk   = 'oal_rl_pinfail_' . md5( oal_ip() );
	$cardk = 'oal_rl_pinfail_c' . $row->id;
	if ( (int) get_transient( $ipk ) >= 5 || (int) get_transient( $cardk ) >= 5 ) {
		oal_fail( 'Too many wrong PINs. Wait 15 minutes.' );
	}
	$pin   = preg_replace( '/\D+/', '', oal_post( 'pin' ) );
	$daily = ! empty( $s['daily'] );
	$base  = $daily ? substr( $pin, 0, -2 ) : $pin;
	$code  = $daily ? substr( $pin, -2 ) : '';
	if ( strlen( $base ) >= 4 ) {
		foreach ( oal_staff_list() as $st ) {
			if ( ! empty( $st['active'] ) && wp_check_password( $base, $st['hash'] )
				&& ( ! $daily || hash_equals( oal_day_code( $st['branch'], oal_today() ), $code ) ) ) {
				return $st;
			}
		}
	}
	set_transient( $ipk, (int) get_transient( $ipk ) + 1, 15 * MINUTE_IN_SECONDS );
	set_transient( $cardk, (int) get_transient( $cardk ) + 1, 15 * MINUTE_IN_SECONDS );
	oal_fail( $daily ? 'Wrong PIN or today\'s code.' : 'Wrong staff PIN.', array( 'pin' => 1 ) );
}

function oal_log( $row, $type, $st, $note = '' ) {
	global $wpdb;
	list( , $l ) = oal_tables();
	$wpdb->insert( $l, array(
		'customer_id' => $row->id,
		'type'        => $type,
		'branch'      => $st['branch'],
		'staff'       => $st['name'],
		'note'        => substr( $note, 0, 120 ),
		'created_at'  => oal_now(),
	) );
}

function oal_ajax_stamp() {
	global $wpdb;
	list( $c ) = oal_tables();
	$s   = oal_settings();
	$row = oal_customer( 'token', sanitize_key( oal_post( 'c' ) ) );
	if ( ! $row ) {
		oal_fail( 'Card not found.' );
	}
	$st = oal_check_pin( $row );
	$wait = oal_lock_left( $row );
	if ( $wait > 0 ) {
		oal_fail( 'Stamps were just added. The next stamp can be added in ' . $wait . ' minute' . ( $wait > 1 ? 's' : '' ) . '.' );
	}
	$qty = max( 1, min( max( 1, (int) $s['per_day'] ), (int) oal_post( 'qty' ) ) );
	$ok = $wpdb->query( $wpdb->prepare( "UPDATE $c SET stamps = stamps + %d, last_stamp_at = %s WHERE id = %d", $qty, oal_now(), $row->id ) ); // phpcs:ignore
	if ( ! $ok ) {
		oal_fail( 'Could not add the stamp. Try again.' );
	}
	for ( $i = 0; $i < $qty; $i++ ) {
		oal_log( $row, 'stamp', $st, $qty > 1 ? ( $i + 1 ) . ' of ' . $qty . ' orders' : '' );
	}

	$bonus_to = oal_pay_referral( $row, $st );

	$row = oal_customer( 'id', $row->id );
	wp_send_json_success( array_merge( oal_public_card( $row ), array( 'done' => 'stamp', 'qty' => $qty, 'bonusTo' => $bonus_to ) ) );
}

/* First purchase of a referred friend: the friend who brought them gets 1 bonus stamp. Returns that friend's name. */
function oal_pay_referral( $row, $st ) {
	global $wpdb;
	list( $c ) = oal_tables();
	if ( empty( $row->referred_by ) || ! empty( $row->ref_paid ) ) {
		return '';
	}
	$claimed = $wpdb->query( $wpdb->prepare( "UPDATE $c SET ref_paid = 1 WHERE id = %d AND ref_paid = 0", $row->id ) ); // phpcs:ignore
	$ref     = $claimed ? oal_customer( 'id', $row->referred_by ) : null;
	if ( ! $ref ) {
		return '';
	}
	$wpdb->query( $wpdb->prepare( "UPDATE $c SET stamps = stamps + 1 WHERE id = %d", $ref->id ) ); // phpcs:ignore
	oal_log( $ref, 'referral', $st, 'Friend: ' . $row->name . ' (' . oal_show_phone( $row->phone ) . ')' );
	return $ref->name;
}

/* ---------------------------------------------------------------
 * Shop app (OptiCAT): one stamp when an invoice is saved
 * POST /wp-json/oa-loyalty/v1/stamp  key, phone, name, invoice, amount, branch
 * ------------------------------------------------------------- */

function oal_app_key() {
	$k = get_option( 'oal_app_key' );
	if ( ! $k ) {
		$k = 'oak_' . strtolower( wp_generate_password( 32, false, false ) );
		update_option( 'oal_app_key', $k, false );
	}
	return $k;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'oa-loyalty/v1', '/stamp', array(
		'methods'             => 'POST',
		'callback'            => 'oal_rest_stamp',
		'permission_callback' => '__return_true',
	) );
} );

function oal_rest_out( $data, $code = 200 ) {
	$r = new WP_REST_Response( $data, $code );
	$r->header( 'Access-Control-Allow-Origin', '*' );
	$r->header( 'Cache-Control', 'no-store' );
	return $r;
}

function oal_rest_stamp( WP_REST_Request $req ) {
	global $wpdb;
	list( $c, $l ) = oal_tables();
	$bad = 'oal_rl_appbad_' . md5( oal_ip() );
	if ( (int) get_transient( $bad ) >= 20 || ! oal_rate( 'app', 600, HOUR_IN_SECONDS ) ) {
		return oal_rest_out( array( 'ok' => false, 'message' => 'Too many requests. Try again later.' ), 429 );
	}
	$key = (string) $req->get_param( 'key' );
	if ( $key === '' || ! hash_equals( oal_app_key(), $key ) ) {
		set_transient( $bad, (int) get_transient( $bad ) + 1, HOUR_IN_SECONDS );
		return oal_rest_out( array( 'ok' => false, 'message' => 'Wrong app key' ), 403 );
	}
	$s       = oal_settings();
	$phone   = oal_norm_phone( $req->get_param( 'phone' ) );
	$name    = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $req->get_param( 'name' ) ) ) );
	$name    = trim( preg_replace( '/\s+\d{4}$/', '', $name ) );
	$invoice = substr( sanitize_text_field( (string) $req->get_param( 'invoice' ) ), 0, 40 );
	$amount  = (int) $req->get_param( 'amount' );
	$branch  = substr( sanitize_text_field( (string) $req->get_param( 'branch' ) ), 0, 60 );
	if ( ! $phone ) {
		return oal_rest_out( array( 'ok' => false, 'message' => 'Phone number is not valid' ), 400 );
	}
	if ( $invoice === '' ) {
		return oal_rest_out( array( 'ok' => false, 'message' => 'Invoice number missing' ), 400 );
	}
	if ( $amount < (int) $s['min'] ) {
		return oal_rest_out( array( 'ok' => false, 'message' => 'Invoice is below Rs ' . (int) $s['min'] ), 400 );
	}
	if ( strlen( $name ) < 2 ) {
		$name = 'Customer';
	}

	/* One request at a time per number, so two quick saves cannot make two cards. */
	$lock = 'oal_app_' . md5( $phone );
	$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 8)', $lock ) );
	$res = oal_rest_stamp_locked( $req, $phone, $name, $invoice, $branch, $s );
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	return $res;
}

function oal_rest_stamp_locked( $req, $phone, $name, $invoice, $branch, $s ) {
	global $wpdb;
	list( $c, $l ) = oal_tables();
	/* Same invoice sent again (to any card on this number): do nothing new. */
	$note  = 'Invoice ' . $invoice;
	$done  = $wpdb->get_var( $wpdb->prepare( "SELECT l.customer_id FROM $l l JOIN $c c ON c.id = l.customer_id WHERE c.phone = %s AND l.type = 'stamp' AND l.note = %s LIMIT 1", $phone, $note ) ); // phpcs:ignore
	if ( $done ) {
		$row  = oal_customer( 'id', $done );
		$card = oal_public_card( $row );
		return oal_rest_out( array( 'ok' => true, 'already' => true, 'new' => false, 'stamps' => ( $card['current'] === 0 && $card['ready'] > 0 ) ? $card['total'] : $card['current'], 'total' => $card['total'], 'ready' => $card['ready'], 'url' => $card['url'], 'bonusTo' => '', 'holder' => $row->name ) );
	}
	/* This person's card: same number and same name. A new card is made if there is none. */
	$cards = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $c WHERE phone = %s ORDER BY id ASC", $phone ) ); // phpcs:ignore
	$row   = null;
	foreach ( $cards as $card ) {
		if ( oal_same_name( $card->name, $name ) ) {
			$row = $card;
			break;
		}
	}
	/* Family card: the app can ask to use the first card made on this number, whatever the name. */
	if ( ! $row && (string) $req->get_param( 'family' ) === '1' && ! empty( $cards ) ) {
		$row = $cards[0];
	}
	$new = false;
	if ( ! $row ) {
		if ( count( $cards ) >= 8 ) {
			return oal_rest_out( array( 'ok' => false, 'message' => 'This number already has 8 cards' ), 400 );
		}
		$token = oal_new_token();
		$wpdb->insert( $c, array( 'token' => $token, 'name' => substr( $name, 0, 100 ), 'phone' => $phone, 'stamps' => 0, 'rewards' => 0, 'created_at' => oal_now() ) );
		$row = oal_customer( 'token', $token );
		$new = true;
		if ( ! $row ) {
			return oal_rest_out( array( 'ok' => false, 'message' => 'Could not make the card' ), 500 );
		}
	}

	/* One stamp per invoice, even if the app sends it twice. */
	$note     = 'Invoice ' . $invoice;
	$dup      = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $l WHERE customer_id = %d AND type = 'stamp' AND note = %s LIMIT 1", $row->id, $note ) ); // phpcs:ignore
	$st       = array( 'name' => 'Shop app', 'branch' => $branch );
	$bonus_to = '';
	if ( ! $dup ) {
		$wpdb->query( $wpdb->prepare( "UPDATE $c SET stamps = stamps + 1, last_stamp_at = %s WHERE id = %d", oal_now(), $row->id ) ); // phpcs:ignore
		oal_log( $row, 'stamp', $st, $note );
		$bonus_to = oal_pay_referral( $row, $st );
		$row      = oal_customer( 'id', $row->id );
	}
	$card = oal_public_card( $row );
	return oal_rest_out( array(
		'ok'      => true,
		'already' => (bool) $dup,
		'new'     => $new,
		'stamps'  => ( $card['current'] === 0 && $card['ready'] > 0 ) ? $card['total'] : $card['current'],
		'total'   => $card['total'],
		'ready'   => $card['ready'],
		'url'     => $card['url'],
		'bonusTo' => $bonus_to,
		'holder'  => $row->name,
	) );
}

function oal_ajax_redeem() {
	global $wpdb;
	list( $c ) = oal_tables();
	$s   = oal_settings();
	$row = oal_customer( 'token', sanitize_key( oal_post( 'c' ) ) );
	if ( ! $row ) {
		oal_fail( 'Card not found.' );
	}
	$st = oal_check_pin( $row );
	$ok = $wpdb->query( $wpdb->prepare( "UPDATE $c SET stamps = stamps - %d, rewards = rewards + 1 WHERE id = %d AND stamps >= %d", (int) $s['stamps'], $row->id, (int) $s['stamps'] ) ); // phpcs:ignore
	if ( ! $ok ) {
		oal_fail( 'No reward is ready on this card yet.' );
	}
	oal_log( $row, 'redeem', $st );
	$row = oal_customer( 'id', $row->id );
	wp_send_json_success( array_merge( oal_public_card( $row ), array( 'done' => 'redeem' ) ) );
}

/* ---------------------------------------------------------------
 * Admin
 * ------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_menu_page( 'Loyalty Card', 'Loyalty Card', 'manage_options', 'oal', 'oal_admin_page', 'dashicons-tickets-alt', 56 );
} );

add_action( 'admin_post_oal_export', function () {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'No access' );
	}
	check_admin_referer( 'oal_export' );
	global $wpdb;
	list( $c ) = oal_tables();
	$rows = $wpdb->get_results( "SELECT name, phone, stamps, rewards, created_at, last_stamp_at FROM $c ORDER BY id DESC", ARRAY_A ); // phpcs:ignore
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=loyalty-customers-' . oal_today() . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'Name', 'Phone', 'Stamps', 'Rewards used', 'Joined', 'Last stamp' ) );
	foreach ( $rows as $r ) {
		$r['phone'] = oal_show_phone( $r['phone'] );
		fputcsv( $out, $r );
	}
	exit;
} );

function oal_admin_notice( $msg, $type = 'success' ) {
	echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
}

function oal_admin_handle() {
	if ( empty( $_POST['oal_do'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'oal_admin' );
	$do = sanitize_key( wp_unslash( $_POST['oal_do'] ) );
	global $wpdb;
	list( $c ) = oal_tables();

	if ( $do === 'add_staff' ) {
		$name   = sanitize_text_field( oal_post( 'name' ) );
		$branch = sanitize_text_field( oal_post( 'branch' ) );
		$pin    = preg_replace( '/\D+/', '', oal_post( 'pin' ) );
		if ( $name === '' || $branch === '' || strlen( $pin ) < 4 || strlen( $pin ) > 8 ) {
			oal_admin_notice( 'Enter name, branch and a 4 to 8 digit PIN.', 'error' );
			return;
		}
		$list = oal_staff_list();
		foreach ( $list as $st ) {
			if ( wp_check_password( $pin, $st['hash'] ) ) {
				oal_admin_notice( 'This PIN is already used by another staff member. Choose a different PIN.', 'error' );
				return;
			}
		}
		$list[ 's' . time() . wp_rand( 100, 999 ) ] = array( 'name' => $name, 'branch' => $branch, 'hash' => wp_hash_password( $pin ), 'active' => 1 );
		update_option( 'oal_staff', $list, false );
		oal_admin_notice( 'Staff added: ' . $name );
	} elseif ( $do === 'toggle_staff' || $do === 'delete_staff' ) {
		$id   = sanitize_text_field( oal_post( 'id' ) );
		$list = oal_staff_list();
		if ( isset( $list[ $id ] ) ) {
			if ( $do === 'delete_staff' ) {
				unset( $list[ $id ] );
			} else {
				$list[ $id ]['active'] = empty( $list[ $id ]['active'] ) ? 1 : 0;
			}
			update_option( 'oal_staff', $list, false );
			oal_admin_notice( 'Staff updated.' );
		}
	} elseif ( $do === 'save_settings' ) {
		$s = array(
			'stamps'   => max( 1, min( 20, (int) oal_post( 'stamps' ) ) ),
			'min'      => max( 0, (int) oal_post( 'min' ) ),
			'limit'    => max( 0, (int) oal_post( 'limit' ) ),
			'daily'    => oal_post( 'daily' ) === '1' ? 1 : 0,
			'per_day'  => max( 1, min( 6, (int) oal_post( 'per_day' ) ) ),
			'gap'      => max( 0, min( 1440, (int) oal_post( 'gap' ) ) ),
			'open'     => preg_match( '/^\d{2}:\d{2}$/', oal_post( 'open' ) ) ? oal_post( 'open' ) : '10:00',
			'close'    => preg_match( '/^\d{2}:\d{2}$/', oal_post( 'close' ) ) ? oal_post( 'close' ) : '00:00',
					);
		update_option( 'oal_settings', $s );
		oal_admin_notice( 'Settings saved.' );
	} elseif ( $do === 'new_app_key' ) {
		delete_option( 'oal_app_key' );
		oal_app_key();
		oal_admin_notice( 'New app key made. Put it in the shop app: Settings > Loyalty card > App key.' );
	} elseif ( $do === 'edit_customer' ) {
		$id = (int) oal_post( 'id' );
		$wpdb->update( $c, array(
			'name'   => sanitize_text_field( oal_post( 'name' ) ),
			'stamps' => max( 0, (int) oal_post( 'stamps' ) ),
		), array( 'id' => $id ) );
		oal_admin_notice( 'Customer updated.' );
	} elseif ( $do === 'delete_customer' ) {
		list( , $l ) = oal_tables();
		$id = (int) oal_post( 'id' );
		$wpdb->delete( $c, array( 'id' => $id ) );
		$wpdb->delete( $l, array( 'customer_id' => $id ) );
		oal_admin_notice( 'Customer deleted.' );
	}
}

function oal_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	list( $c, $l ) = oal_tables();
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'customers'; // phpcs:ignore
	$base = admin_url( 'admin.php?page=oal' );
	$s    = oal_settings();
	$p    = oal_pages();

	echo '<div class="wrap"><h1>Loyalty Card</h1>';
	oal_admin_handle();
	$s = oal_settings();

	$total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $c" ); // phpcs:ignore
	$today   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $l WHERE type = 'stamp' AND created_at >= %s", oal_today() . ' 00:00:00' ) ); // phpcs:ignore
	$redeems = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $l WHERE type = 'redeem'" ); // phpcs:ignore
	$ready   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE stamps >= %d", (int) $s['stamps'] ) ); // phpcs:ignore

	echo '<div style="display:flex;gap:12px;margin:12px 0;flex-wrap:wrap">';
	foreach ( array( 'Customers' => $total, 'Stamps today' => $today, 'Rewards ready' => $ready, 'Rewards used' => $redeems ) as $k => $v ) {
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:12px 18px;min-width:130px"><div style="color:#646970">' . esc_html( $k ) . '</div><div style="font-size:24px;font-weight:600">' . esc_html( $v ) . '</div></div>';
	}
	echo '</div>';

	if ( ! empty( $s['daily'] ) ) {
		$tom   = gmdate( 'Y-m-d', strtotime( oal_today() . ' +1 day' ) );
		$lines = array();
		echo '<div style="background:#fff8ec;border:1px solid #f0c674;border-radius:8px;padding:12px 16px;margin:8px 0;max-width:640px"><strong>Today\'s codes (' . esc_html( oal_today() ) . ')</strong><table style="margin-top:6px"><tr><th style="text-align:left;padding-right:24px">Branch</th><th style="text-align:left;padding-right:24px">Today</th><th style="text-align:left">Tomorrow</th></tr>';
		foreach ( oal_branches() as $br ) {
			$today_code = oal_day_code( $br, oal_today() );
			$lines[]    = $br . ': ' . $today_code;
			echo '<tr><td style="padding-right:24px">' . esc_html( $br ) . '</td><td style="padding-right:24px;font-size:20px;font-weight:700;letter-spacing:2px">' . esc_html( $today_code ) . '</td><td style="color:#646970">' . esc_html( oal_day_code( $br, $tom ) ) . '</td></tr>';
		}
		$msg = "Today's loyalty codes (" . oal_today() . "):\n" . implode( "\n", $lines ) . "\nType your PIN then the code.";
		echo '</table><p style="margin:8px 0 0">Staff type their own PIN, then this code. Example: PIN 4512 + code 37 = <b>451237</b>.</p>';
		echo '<p style="margin:8px 0 0"><a class="button" target="_blank" href="' . esc_url( 'https://wa.me/?text=' . rawurlencode( $msg ) ) . '">Send today\'s codes on WhatsApp</a></p></div>';
	}

	echo '<p>Customer card page: <a href="' . esc_url( oal_card_url() ) . '" target="_blank">' . esc_html( oal_card_url() ) . '</a>';
	echo '</p>';

	echo '<h2 class="nav-tab-wrapper">';
	foreach ( array( 'customers' => 'Customers', 'log' => 'Activity', 'staff' => 'Staff PINs', 'settings' => 'Settings' ) as $k => $v ) {
		echo '<a class="nav-tab' . ( $tab === $k ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', $k, $base ) ) . '">' . esc_html( $v ) . '</a>';
	}
	echo '</h2>';

	$nonce = wp_nonce_field( 'oal_admin', '_wpnonce', true, false );

	if ( $tab === 'customers' ) {
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
		$pg    = max( 1, isset( $_GET['pg'] ) ? (int) $_GET['pg'] : 1 ); // phpcs:ignore
		$per   = 50;
		$where = '1=1';
		$args  = array();
		if ( $q !== '' ) {
			$ph    = oal_norm_phone( $q );
			$where = '(c.name LIKE %s OR c.phone LIKE %s)';
			$args  = array( '%' . $wpdb->esc_like( $q ) . '%', '%' . $wpdb->esc_like( $ph ? $ph : $q ) . '%' );
		}
		$sql  = "SELECT c.*, (SELECT COUNT(*) FROM $c f WHERE f.referred_by = c.id AND f.ref_paid = 1) AS friends, (SELECT COUNT(*) FROM $l x WHERE x.customer_id = c.id AND x.type = 'stamp') AS own FROM $c c WHERE $where ORDER BY c.id DESC LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $args, array( $per, ( $pg - 1 ) * $per ) ) ) ); // phpcs:ignore

		echo '<form method="get" style="margin:12px 0"><input type="hidden" name="page" value="oal"><input type="hidden" name="tab" value="customers"><input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Name or mobile number"> <button class="button">Search</button> ';
		echo '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=oal_export' ), 'oal_export' ) ) . '">Download CSV</a></form>';

		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Mobile</th><th>Stamps</th><th>From own purchases</th><th>From friends</th><th>Rewards used</th><th>Joined</th><th>Last stamp</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			echo '<tr><td colspan="8">No customers yet.</td></tr>';
		}
		foreach ( $rows as $r ) {
			$fid = 'oalf' . (int) $r->id;
			echo '<tr>';
			echo '<td><input type="text" name="name" form="' . esc_attr( $fid ) . '" value="' . esc_attr( $r->name ) . '"></td>';
			echo '<td>' . esc_html( oal_show_phone( $r->phone ) ) . '</td>';
			echo '<td><input type="number" name="stamps" form="' . esc_attr( $fid ) . '" min="0" value="' . esc_attr( $r->stamps ) . '" style="width:60px"> / ' . esc_html( $s['stamps'] ) . '</td>';
			echo '<td>' . esc_html( $r->own ) . '</td>';
			echo '<td>' . esc_html( $r->friends ) . '</td>';
			echo '<td>' . esc_html( $r->rewards ) . '</td>';
			echo '<td>' . esc_html( substr( $r->created_at, 0, 10 ) ) . '</td>';
			echo '<td>' . esc_html( $r->last_stamp_at ? substr( $r->last_stamp_at, 0, 16 ) : '—' ) . '</td>';
			echo '<td><form id="' . esc_attr( $fid ) . '" method="post" style="display:inline">' . $nonce . '<input type="hidden" name="oal_do" value="edit_customer"><input type="hidden" name="id" value="' . esc_attr( $r->id ) . '"><button class="button">Save</button></form> <a href="' . esc_url( add_query_arg( 'c', $r->token, oal_card_url() ) ) . '" target="_blank">Card</a> <form method="post" style="display:inline" onsubmit="return confirm(\'Delete this card and all its stamps? This cannot be undone.\')">' . $nonce . '<input type="hidden" name="oal_do" value="delete_customer"><input type="hidden" name="id" value="' . esc_attr( $r->id ) . '"><button class="button-link-delete" style="color:#b32d2e;border:0;background:none;cursor:pointer;text-decoration:underline">Delete</button></form></td></tr>'; // phpcs:ignore
		}
		echo '</tbody></table>';
		$prev = $pg > 1 ? '<a class="button" href="' . esc_url( add_query_arg( array( 'tab' => 'customers', 'q' => $q, 'pg' => $pg - 1 ), $base ) ) . '">‹ Previous</a> ' : '';
		$next = count( $rows ) === $per ? '<a class="button" href="' . esc_url( add_query_arg( array( 'tab' => 'customers', 'q' => $q, 'pg' => $pg + 1 ), $base ) ) . '">Next ›</a>' : '';
		echo '<p>' . $prev . $next . '</p>'; // phpcs:ignore
	} elseif ( $tab === 'log' ) {
		$rows = $wpdb->get_results( "SELECT l.*, c.name, c.phone FROM $l l LEFT JOIN $c c ON c.id = l.customer_id ORDER BY l.id DESC LIMIT 300" ); // phpcs:ignore
		echo '<table class="widefat striped" style="margin-top:12px"><thead><tr><th>Time</th><th>Action</th><th>Customer</th><th>Mobile</th><th>Branch</th><th>Staff</th><th>Note</th></tr></thead><tbody>';
		$labels = array( 'stamp' => 'Stamp added', 'redeem' => 'Reward used (100% OFF)', 'referral' => 'Bonus stamp (friend bought)' );
		if ( ! $rows ) {
			echo '<tr><td colspan="7">No activity yet.</td></tr>';
		}
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( substr( $r->created_at, 0, 16 ) ) . '</td><td>' . esc_html( isset( $labels[ $r->type ] ) ? $labels[ $r->type ] : $r->type ) . '</td><td>' . esc_html( $r->name ) . '</td><td>' . esc_html( $r->phone ? oal_show_phone( $r->phone ) : '' ) . '</td><td>' . esc_html( $r->branch ) . '</td><td>' . esc_html( $r->staff ) . '</td><td>' . esc_html( $r->note ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} elseif ( $tab === 'staff' ) {
		echo '<h3>Add staff</h3><p>Staff type their PIN on the customer\'s phone to add a stamp or give the reward. Each staff member gets their own PIN, so every stamp records who added it and at which branch. Use 5 or 6 digits and change PINs from time to time.</p>';
		echo '<form method="post">' . $nonce . '<input type="hidden" name="oal_do" value="add_staff">'; // phpcs:ignore
		echo '<input type="text" name="name" placeholder="Staff name" required> ';
		echo '<select name="branch"><option>Saddar</option><option>Satellite Town</option><option>Branch 3</option></select> ';
		echo '<input type="password" name="pin" placeholder="PIN (4 to 8 digits)" inputmode="numeric" required> ';
		echo '<button class="button button-primary">Add staff</button></form>';
		echo '<table class="widefat striped" style="margin-top:16px"><thead><tr><th>Name</th><th>Branch</th><th>Status</th><th></th></tr></thead><tbody>';
		$list = oal_staff_list();
		if ( ! $list ) {
			echo '<tr><td colspan="4">No staff yet. Add at least one PIN, otherwise no stamp can be added.</td></tr>';
		}
		foreach ( $list as $id => $st ) {
			echo '<tr><td>' . esc_html( $st['name'] ) . '</td><td>' . esc_html( $st['branch'] ) . '</td><td>' . ( ! empty( $st['active'] ) ? 'Active' : 'Blocked' ) . '</td><td>';
			foreach ( array( 'toggle_staff' => ! empty( $st['active'] ) ? 'Block' : 'Unblock', 'delete_staff' => 'Delete' ) as $act => $lbl ) {
				echo '<form method="post" style="display:inline">' . $nonce . '<input type="hidden" name="oal_do" value="' . esc_attr( $act ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><button class="button"' . ( $act === 'delete_staff' ? ' onclick="return confirm(\'Delete this staff PIN?\')"' : '' ) . '>' . esc_html( $lbl ) . '</button></form> '; // phpcs:ignore
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	} else {
		echo '<form method="post" style="margin-top:12px">' . $nonce . '<input type="hidden" name="oal_do" value="save_settings"><table class="form-table">'; // phpcs:ignore
		echo '<tr><th>Stamps needed for reward</th><td><input type="number" name="stamps" min="1" max="20" value="' . esc_attr( $s['stamps'] ) . '"><p class="description">Number of purchase stamps. The reward circle (100% OFF) comes after them. It can be used as soon as it unlocks.</p></td></tr>';
		echo '<tr><th>Minimum purchase for a stamp (Rs)</th><td><input type="number" name="min" value="' . esc_attr( $s['min'] ) . '"><p class="description">Shown on the card. Staff enter their PIN only for purchases of this amount or more.</p></td></tr>';
		echo '<tr><th>Reward limit (Rs)</th><td><input type="number" name="limit" value="' . esc_attr( $s['limit'] ) . '"><p class="description">100% OFF on any glasses up to this amount.</p></td></tr>';
		echo '<tr><th>Most stamps at one time</th><td><input type="number" name="per_day" min="1" max="6" value="' . esc_attr( $s['per_day'] ) . '"><p class="description">For a customer who places several orders in one visit (each order of the minimum amount or more). Staff choose the number when they type the PIN.</p></td></tr>';
		echo '<tr><th>Wait between stamps (minutes)</th><td><input type="number" name="gap" min="0" max="1440" value="' . esc_attr( $s['gap'] ) . '"><p class="description">After stamps are added, the card is locked for this many minutes, so nobody can keep pressing the button. Customers can still come back later the same day. 0 = no wait.</p></td></tr>';
		echo '<tr><th>Daily code</th><td><label><input type="checkbox" name="daily" value="1"' . checked( ! empty( $s['daily'] ), true, false ) . '> Staff type their PIN plus today\'s 2-digit branch code</label><p class="description">The code changes every day and is shown at the top of this page. Send it to your staff each morning.</p></td></tr>';
		echo '<tr><th>Shop hours</th><td><input type="time" name="open" value="' . esc_attr( $s['open'] ) . '"> to <input type="time" name="close" value="' . esc_attr( $s['close'] ) . '"><p class="description">Stamps and rewards work only between these times. Set both the same to allow any time.</p></td></tr>';
		echo '</table><p><button class="button button-primary">Save settings</button></p></form>';
		echo '<h2 style="margin-top:28px">Shop app (OptiCAT)</h2><p>When an invoice of Rs ' . esc_html( $s['min'] ) . ' or more is saved in the shop app, it adds one stamp here by itself. If the customer has no card yet, a card is made for them.</p>';
		echo '<table class="form-table"><tr><th>App key</th><td><input type="text" readonly value="' . esc_attr( oal_app_key() ) . '" style="width:420px;max-width:100%;font-family:monospace" onclick="this.select()"><p class="description">Copy this into the shop app: Settings &rarr; Loyalty card &rarr; App key. Keep it private.</p></td></tr></table>';
		echo '<form method="post">' . $nonce . '<input type="hidden" name="oal_do" value="new_app_key"><button class="button" onclick="return confirm(\'Make a new key? The old key stops working until you put the new one in the app.\')">Make a new key</button></form>'; // phpcs:ignore

	}
	echo '</div>';
}
