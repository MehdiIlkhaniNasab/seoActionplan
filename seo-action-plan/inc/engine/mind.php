<?php
/**
 * «ذهن‌ریزی»: a private page in every person's desk to empty their head.
 *
 * Write everything down as it comes; the AI (cheap model, only when asked)
 * turns it into a checklist of what needs doing and a short reading: what the
 * mind is busy with, the real challenge, and where to start — grounded in the
 * person's own open tasks.
 *
 * Private by design: stored in the person's own user meta and served only to
 * that person (no user id is ever taken from the request), so no one else —
 * managers included — can read it.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

const SAP_MIND_META = 'sap_mind';
const SAP_MIND_KEEP = 20;

/**
 * The current person's notes, newest first.
 *
 * @return array[] {id, text, at, result}
 */
function sap_mind_all() {
	$uid = get_current_user_id();
	if ( ! $uid ) {
		return array();
	}
	$all = get_user_meta( $uid, SAP_MIND_META, true );
	return is_array( $all ) ? array_values( $all ) : array();
}

/**
 * Store the current person's notes.
 */
function sap_mind_put( $all ) {
	$uid = get_current_user_id();
	if ( $uid ) {
		update_user_meta( $uid, SAP_MIND_META, array_slice( array_values( $all ), 0, SAP_MIND_KEEP ) );
	}
}

/**
 * One note by id (index in the list).
 */
function sap_mind_find( $all, $id ) {
	foreach ( $all as $i => $n ) {
		if ( (string) $n['id'] === (string) $id ) {
			return $i;
		}
	}
	return null;
}

/**
 * Save the draft being written (new note when $id is empty).
 *
 * @return array The note.
 */
function sap_mind_save( $id, $text ) {
	$text = trim( sanitize_textarea_field( (string) $text ) );
	$all  = sap_mind_all();
	$i    = '' !== (string) $id ? sap_mind_find( $all, $id ) : null;
	// A second «new note» seconds after the first (an autosave and «مرتبش کن» racing):
	// the same note, not a twin.
	if ( null === $i && '' === (string) $id && isset( $all[0] ) && strtotime( (string) $all[0]['at'] ) > strtotime( sap_now() ) - 15
		&& ( '' === $all[0]['text'] || 0 === mb_strpos( $text, $all[0]['text'] ) || 0 === mb_strpos( $all[0]['text'], $text ) ) ) {
		$i = 0;
	}
	if ( null === $i ) {
		$note = array( 'id' => substr( md5( uniqid( '', true ) ), 0, 10 ), 'text' => $text, 'at' => sap_now(), 'result' => null );
		array_unshift( $all, $note );
	} else {
		$all[ $i ]['text'] = $text;
		$all[ $i ]['at']   = sap_now();
		$note              = $all[ $i ];
	}
	sap_mind_put( $all );
	return $note;
}

/**
 * Read the note with the AI: checklist + what the mind is busy with, the
 * challenge and where to start.
 *
 * @return array|WP_Error The note with its result.
 */
function sap_mind_analyze( $id ) {
	if ( ! sap_ai_connected() ) {
		return new WP_Error( 'sap_mind', 'هوش مصنوعی در تنظیمات وصل نشده است.' );
	}
	$all = sap_mind_all();
	$i   = sap_mind_find( $all, $id );
	if ( null === $i || mb_strlen( trim( $all[ $i ]['text'] ) ) < 12 ) {
		return new WP_Error( 'sap_mind', 'اول بنویسید چه چیزهایی در ذهنتان است؛ هر چه بیشتر، تحلیل دقیق‌تر.' );
	}
	// Ground «where to start» in the person's own open work (titles and deadlines only).
	$mine = array();
	foreach ( sap_tasks( array( 'assignee' => get_current_user_id(), 'status' => array( 'next', 'doing', 'waiting', 'review' ) ) ) as $t ) {
		$p      = sap_project( $t['project_id'] );
		$mine[] = trim( $t['title'] . ' | ' . ( $p ? $p['name'] : '' ) . ( $t['due_date'] ? ' | ددلاین ' . sap_jdate( $t['due_date'], 'short' ) : '' ) . ( $t['due_date'] && $t['due_date'] < current_time( 'Y-m-d' ) ? ' (عقب‌افتاده)' : '' ) );
		if ( count( $mine ) >= 25 ) {
			break;
		}
	}
	$str    = array( 'type' => 'string' );
	$schema = sap_ai_obj( array(
		'checklist' => array( 'type' => 'array', 'description' => 'فقط کارهایی که واقعاً اقدام لازم دارند، هر کدام کوتاه و با فعل شروع شود', 'items' => sap_ai_obj( array(
			't'    => array( 'type' => 'string', 'description' => 'کار، کوتاه و اجرایی' ),
			'when' => array( 'type' => 'string', 'enum' => array( 'now', 'soon', 'later' ), 'description' => 'now = امروز، soon = این هفته، later = بعداً' ),
		) ) ),
		'busy'      => array( 'type' => 'array', 'items' => $str, 'description' => '۲ تا ۵ موضوعی که ذهن درگیرش است، هر کدام ۲ تا ۵ کلمه' ),
		'challenge' => array( 'type' => 'string', 'description' => 'چالش اصلی در یک تا دو جمله، صادقانه و مشخص' ),
		'advice'    => array( 'type' => 'string', 'description' => 'بهتر است چه کار کنی، ۲ تا ۳ جمله کاربردی' ),
		'start'     => array( 'type' => 'array', 'items' => $str, 'description' => '۱ تا ۳ قدم اول به ترتیب: از کجا شروع کنی' ),
	) );
	$system = implode( "\n", array(
		'تو یک همکار آرام و باتجربه در تیم سئو هستی. یکی از اعضا هر چه در ذهنش بوده نوشته (note). کمکش کن ذهنش مرتب شود.',
		'- checklist فقط موارد اقدام‌کردنی؛ نگرانی، احساس و فکرِ بدون اقدام را چک‌لیست نکن. تکراری‌ها را یکی کن. اگر موردی همان کار باز او (open_tasks) است، همان عنوان را به کار ببر.',
		'- busy، challenge و advice را از خود متن دربیاور؛ کلی‌گویی و نصیحت عمومی نکن. اگر عقب‌افتاده‌ای در open_tasks هست و به متن ربط دارد، در start در نظر بگیر.',
		'- لحن دوستانه و مستقیم، فارسی روان با نیم‌فاصله درست، بدون تعارف.',
	) );
	$input  = wp_json_encode( array( 'note' => mb_substr( $all[ $i ]['text'], 0, 6000 ), 'open_tasks' => $mine, 'today' => sap_jdate( current_time( 'Y-m-d' ), 'long' ) ), JSON_UNESCAPED_UNICODE );
	$res    = sap_ai_request( $system, $input, $schema, array( 'purpose' => 'help', 'max_tokens' => 1600, 'effort' => 'low' ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$old   = array();
	foreach ( (array) ( $all[ $i ]['result']['checklist'] ?? array() ) as $c ) {
		$old[ sap_norm_text( $c['t'] ) ] = $c; // Ticks survive a new reading.
	}
	$check = array();
	foreach ( (array) ( $res['checklist'] ?? array() ) as $c ) {
		$t = trim( (string) ( $c['t'] ?? '' ) );
		if ( '' === $t ) {
			continue;
		}
		$prev    = $old[ sap_norm_text( $t ) ] ?? array();
		$check[] = array( 't' => mb_substr( $t, 0, 200 ), 'when' => in_array( $c['when'] ?? '', array( 'now', 'soon', 'later' ), true ) ? $c['when'] : 'soon', 'd' => ! empty( $prev['d'] ), 'task' => (int) ( $prev['task'] ?? 0 ), 'draft' => (string) ( $prev['draft'] ?? '' ) );
	}
	$all[ $i ]['result'] = array(
		'checklist' => array_slice( $check, 0, 25 ),
		'busy'      => array_slice( array_values( array_filter( array_map( 'strval', (array) ( $res['busy'] ?? array() ) ) ) ), 0, 5 ),
		'challenge' => trim( (string) ( $res['challenge'] ?? '' ) ),
		'advice'    => trim( (string) ( $res['advice'] ?? '' ) ),
		'start'     => array_slice( array_values( array_filter( array_map( 'strval', (array) ( $res['start'] ?? array() ) ) ) ), 0, 3 ),
		'at'        => sap_now(),
	);
	sap_mind_put( $all );
	return $all[ $i ];
}

/**
 * Set fields of a checklist item from where it is referenced ({n: note id, i:
 * index, t: text}); the index is checked against the text, since a new reading
 * may reorder the list.
 */
function sap_mind_item_mark( $from, $set ) {
	$all = sap_mind_all();
	$i   = sap_mind_find( $all, (string) ( $from['n'] ?? '' ) );
	if ( null === $i || empty( $all[ $i ]['result']['checklist'] ) ) {
		return;
	}
	$list = &$all[ $i ]['result']['checklist'];
	$k    = (int) ( $from['i'] ?? -1 );
	$t    = sap_norm_text( (string) ( $from['t'] ?? '' ) );
	if ( ! isset( $list[ $k ] ) || ( '' !== $t && sap_norm_text( $list[ $k ]['t'] ) !== $t ) ) {
		$k = -1;
		foreach ( $list as $j => $c ) {
			if ( sap_norm_text( $c['t'] ) === $t ) {
				$k = $j;
				break;
			}
		}
	}
	if ( $k < 0 ) {
		return;
	}
	foreach ( $set as $f => $v ) {
		$list[ $k ][ $f ] = $v;
	}
	unset( $list );
	sap_mind_put( $all );
}

/**
 * Tick a checklist item, or turn it into a task draft (managers and project
 * managers): the draft waits under their task form, where they fill in the
 * person, description and deadline.
 *
 * @return array|WP_Error
 */
function sap_mind_item( $id, $index, $do, $project_id = 0 ) {
	$all = sap_mind_all();
	$i   = sap_mind_find( $all, $id );
	if ( null === $i || ! isset( $all[ $i ]['result']['checklist'][ $index ] ) ) {
		return new WP_Error( 'sap_mind', 'این مورد پیدا نشد.', array( 'status' => 404 ) );
	}
	$item = &$all[ $i ]['result']['checklist'][ $index ];
	$msg  = '';
	if ( 'tick' === $do ) {
		$item['d'] = ! $item['d'];
	} elseif ( 'task' === $do ) {
		if ( ! sap_drafts_allowed() ) {
			return new WP_Error( 'sap_mind', 'ساخت کار از این‌جا برای مدیر و مدیر پروژه است.', array( 'status' => 403 ) );
		}
		if ( empty( $item['task'] ) && empty( $item['draft'] ) ) {
			$d = sap_draft_save( '', array( 'title' => $item['t'], 'project_id' => $project_id ), array( 'n' => (string) $id, 'i' => (int) $index, 't' => $item['t'] ), $item['when'] );
			if ( is_wp_error( $d ) ) {
				return $d;
			}
			$item['draft'] = $d['id'];
		}
		$msg = 'به پیش‌نویس کارها رفت؛ در «ثبت کار جدید» رویش بزنید و مسئول، توضیحات و ددلاین را کامل کنید.';
	}
	unset( $item );
	sap_mind_put( $all );
	return array( 'note' => $all[ $i ], 'msg' => $msg );
}

add_action( 'rest_api_init', function () {
	$ns = 'seoactionplan/v1';
	register_rest_route( $ns, '/mind', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$do = sanitize_key( (string) $req->get_param( 'do' ) );
			$id = sanitize_key( (string) $req->get_param( 'id' ) );
			switch ( $do ) {
				case 'save':
					return array( 'ok' => true, 'note' => sap_mind_save( $id, (string) $req->get_param( 'text' ) ) );
				case 'analyze':
					if ( null !== $req->get_param( 'text' ) ) {
						$id = sap_mind_save( $id, (string) $req->get_param( 'text' ) )['id'];
					}
					$r = sap_mind_analyze( $id );
					return is_wp_error( $r ) ? $r : array( 'ok' => true, 'note' => $r );
				case 'tick':
				case 'task':
					$r = sap_mind_item( $id, (int) $req->get_param( 'i' ), $do, absint( $req->get_param( 'project' ) ) );
					return is_wp_error( $r ) ? $r : array( 'ok' => true, 'note' => $r['note'], 'msg' => $r['msg'] );
				case 'delete':
					$all = sap_mind_all();
					$i   = sap_mind_find( $all, $id );
					if ( null !== $i ) {
						array_splice( $all, $i, 1 );
						sap_mind_put( $all );
					}
					return array( 'ok' => true );
			}
			return new WP_Error( 'sap_mind', 'درخواست نامعتبر.', array( 'status' => 400 ) );
		},
	) );
} );
