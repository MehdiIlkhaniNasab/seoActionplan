<?php
/**
 * Task drafts: half-made tasks a manager or project manager keeps until they
 * fill in the rest (person, description, deadline…).
 *
 * A checklist item of «ذهنت را خالی کن» turned into a task lands here first
 * (title only); the form that defines tasks — the project manager's «ثبت کار
 * جدید», a project's action plan — lists the drafts under it, and a click fills
 * the form with the draft. Submitting the form makes the task and removes the
 * draft (and ticks «در کارها» on the checklist item it came from). A half-filled
 * form can be saved as a draft too.
 *
 * Private like the notebook: stored in the person's own user meta and served
 * only to that person.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

const SAP_DRAFTS_META = 'sap_task_drafts';
const SAP_DRAFTS_KEEP = 50;

/**
 * Who may keep drafts: those who define tasks.
 */
function sap_drafts_allowed() {
	return sap_can() || sap_is_pm();
}

/**
 * The current person's drafts, newest first.
 *
 * @return array[] {id, f: fields, when, from: {n, i, t}|null, at}
 */
function sap_drafts_all() {
	$uid = get_current_user_id();
	$all = $uid ? get_user_meta( $uid, SAP_DRAFTS_META, true ) : array();
	return is_array( $all ) ? array_values( $all ) : array();
}

function sap_drafts_put( $all ) {
	$uid = get_current_user_id();
	if ( $uid ) {
		update_user_meta( $uid, SAP_DRAFTS_META, array_slice( array_values( $all ), 0, SAP_DRAFTS_KEEP ) );
	}
}

/**
 * Index of a draft by id, or null.
 */
function sap_draft_index( $all, $id ) {
	foreach ( $all as $i => $d ) {
		if ( (string) $d['id'] === (string) $id ) {
			return $i;
		}
	}
	return null;
}

/**
 * The form fields a draft keeps, cleaned.
 */
function sap_draft_clean( $f ) {
	$f   = (array) $f;
	$out = array(
		'title'      => mb_substr( trim( sanitize_text_field( (string) ( $f['title'] ?? '' ) ) ), 0, 250 ),
		'notes'      => mb_substr( trim( sanitize_textarea_field( (string) ( $f['notes'] ?? '' ) ) ), 0, 4000 ),
		'project_id' => absint( $f['project_id'] ?? 0 ),
		'context'    => array_key_exists( (string) ( $f['context'] ?? '' ), sap_contexts_all() ) ? (string) $f['context'] : '',
		'section'    => sanitize_key( (string) ( $f['section'] ?? '' ) ),
		'assignee'   => absint( $f['assignee'] ?? 0 ),
		'due_date'   => (string) ( sap_parse_date( (string) ( $f['due_date'] ?? '' ) ) ?: '' ),
		'url'        => esc_url_raw( trim( (string) ( $f['url'] ?? '' ) ) ),
		'effort'     => '' !== (string) ( $f['effort'] ?? '' ) ? max( 0.25, (float) sap_norm_text( (string) $f['effort'] ) ) : '',
	);
	if ( $out['project_id'] && ! sap_project( $out['project_id'] ) ) {
		$out['project_id'] = 0;
	}
	return array_filter( $out, function ( $v ) {
		return '' !== $v && 0 !== $v && 0.0 !== $v;
	} );
}

/**
 * Save a draft (new when $id is empty).
 *
 * @param array|null $from The notebook item it came from: {n: note id, i: index, t: text}.
 * @return array|WP_Error The draft.
 */
function sap_draft_save( $id, $fields, $from = null, $when = '' ) {
	$f = sap_draft_clean( $fields );
	if ( empty( $f['title'] ) ) {
		return new WP_Error( 'sap_draft', 'برای پیش‌نویس دست‌کم عنوان کار را بنویسید.' );
	}
	$all = sap_drafts_all();
	$i   = '' !== (string) $id ? sap_draft_index( $all, $id ) : null;
	if ( null === $i ) {
		$d = array( 'id' => substr( md5( uniqid( '', true ) ), 0, 10 ), 'f' => $f, 'when' => in_array( $when, array( 'now', 'soon', 'later' ), true ) ? $when : '', 'from' => $from, 'at' => sap_now() );
		array_unshift( $all, $d );
	} else {
		$all[ $i ]['f']  = $f;
		$all[ $i ]['at'] = sap_now();
		$d               = $all[ $i ];
	}
	sap_drafts_put( $all );
	return $d;
}

/**
 * Remove a draft. A draft that came from the notebook frees its item there
 * (it can be turned into a task again).
 */
function sap_draft_delete( $id ) {
	$all = sap_drafts_all();
	$i   = sap_draft_index( $all, $id );
	if ( null === $i ) {
		return;
	}
	$d = $all[ $i ];
	array_splice( $all, $i, 1 );
	sap_drafts_put( $all );
	if ( ! empty( $d['from'] ) && function_exists( 'sap_mind_item_mark' ) ) {
		sap_mind_item_mark( $d['from'], array( 'draft' => '' ) );
	}
}

/**
 * The form made the task: the draft goes, and its notebook item shows «در کارها».
 */
function sap_draft_done( $id, $task_id ) {
	$all = sap_drafts_all();
	$i   = '' !== (string) $id ? sap_draft_index( $all, $id ) : null;
	if ( null === $i || ! $task_id ) {
		return;
	}
	$d = $all[ $i ];
	array_splice( $all, $i, 1 );
	sap_drafts_put( $all );
	if ( ! empty( $d['from'] ) && function_exists( 'sap_mind_item_mark' ) ) {
		sap_mind_item_mark( $d['from'], array( 'draft' => '', 'task' => (int) $task_id ) );
	}
}

/**
 * Where the current person completes drafts (their task form).
 */
function sap_drafts_url() {
	return sap_is_pm() ? sap_url( 'pm' ) . '#drafts' : ( sap_is_coord() ? sap_url( 'coord' ) . '#drafts' : sap_url( 'desk' ) . '#drafts' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/drafts', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_drafts_allowed',
		'callback'            => function ( WP_REST_Request $req ) {
			$do   = sanitize_key( (string) $req->get_param( 'do' ) );
			$id   = sanitize_key( (string) $req->get_param( 'id' ) );
			$mode = 'desk' === $req->get_param( 'mode' ) ? 'desk' : 'form';
			$msg  = '';
			if ( 'save' === $do ) {
				$d = sap_draft_save( $id, (array) $req->get_param( 'fields' ) );
				if ( is_wp_error( $d ) ) {
					return $d;
				}
				$msg = 'پیش‌نویس ذخیره شد؛ هر وقت خواستید از همین فهرست تکمیلش کنید.';
			} elseif ( 'delete' === $do ) {
				sap_draft_delete( $id );
				$msg = 'پیش‌نویس حذف شد.';
			} elseif ( 'list' !== $do ) {
				return new WP_Error( 'sap_draft', 'درخواست نامعتبر.', array( 'status' => 400 ) );
			}
			ob_start();
			sap_view( 'task-drafts', array( 'mode' => $mode, 'project_id' => absint( $req->get_param( 'project' ) ) ) );
			return array( 'ok' => true, 'msg' => $msg, 'html' => (string) ob_get_clean() );
		},
	) );
} );
