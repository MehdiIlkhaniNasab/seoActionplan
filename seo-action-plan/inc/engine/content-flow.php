<?php
/**
 * From draft to published page: who writes, who publishes, and what the page
 * really links to.
 *
 *  - The writer's task («نوشتن محتوای جدید» / «آپدیت محتوا») ends with a finished
 *    text. Without a page of the site in its report the article is not published:
 *    it is «آماده انتشار» and gets its own task for the publisher.
 *  - Whoever puts the link in the calendar, sets the row to published, or
 *    finishes the publishing task is the publisher of that row. The writer stays
 *    the writer.
 *  - Calendar and action plan follow each other both ways: publishing in the
 *    calendar closes both tasks (a task whose checklist is not complete stays
 *    open), finishing the publishing task publishes the row.
 *  - Internal links and anchors of a published article or a finished update are
 *    read from the page itself; the hand-written list stays the plan.
 *
 * A «row» is a calendar article (kind «idea») or a content update (kind «update»).
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------------------
 * Where a row stands
 * ------------------------------------------------------------------------- */

function sap_item( $kind, $id ) {
	return 'idea' === $kind ? sap_idea( $id ) : sap_update( $id );
}

function sap_item_save( $kind, $data, $id ) {
	return 'idea' === $kind ? sap_idea_save( $data, $id ) : sap_update_save( $data, $id );
}

/**
 * Is the row on the site: article published, update done.
 */
function sap_item_is_live( $kind, $row ) {
	return $row && ( 'idea' === $kind ? 'published' : 'done' ) === $row['status'];
}

/**
 * The row's address on the site ('' until an article is published).
 */
function sap_item_url( $kind, $row ) {
	return 'idea' === $kind ? $row['published_url'] : $row['url'];
}

/**
 * Stage shown in the calendar, from the row and its writing task.
 *
 * @return array {label, tone}
 */
function sap_item_stage( $kind, $row, $task = null ) {
	if ( sap_item_is_live( $kind, $row ) ) {
		return array( 'idea' === $kind ? 'منتشر شد' : 'انجام شد', 'is-good' );
	}
	$st = $task ? $task['status'] : '';
	if ( 'done' === $st ) {
		return array( 'آماده انتشار', 'is-info' );
	}
	if ( 'review' === $st ) {
		return array( 'در انتظار تأیید', 'is-warn' );
	}
	if ( 'update' === $kind ) {
		return array( sap_update_statuses()[ $row['status'] ] ?? $row['status'], 'in_progress' === $row['status'] ? 'is-warn' : '' );
	}
	return 'doing' === $st ? array( 'در حال نوشتن', 'is-warn' ) : array( 'در تقویم', '' );
}

/**
 * Who publishes a row that is not published yet: chosen on the row, else the
 * project's «بررسی و انتشار محتوا» person.
 */
function sap_item_publisher( $row, $project = null ) {
	$project = $project ?: sap_project( $row['project_id'] );
	return (int) $row['publisher'] ?: (int) ( $project ? sap_commit( $project )['people']['publish'] : 0 );
}

/**
 * Writer and publisher names for the sheet.
 *
 * @param array $tasks Tasks by id.
 * @return string[] {writer, publisher}
 */
function sap_item_people( $row, $tasks ) {
	$t = $tasks[ (int) $row['task_id'] ] ?? null;
	return array( $t ? sap_user_name( $t['assignee'] ) : '', in_array( $row['status'], array( 'published', 'done' ), true ) ? sap_user_name( $row['publisher'] ) : '' );
}

/* ---------------------------------------------------------------------------
 * The row changed: tasks, log and links follow
 * ------------------------------------------------------------------------- */

/**
 * Called by the save functions of ideas and updates after a status or link change.
 */
function sap_item_changed( $kind, $was, $now ) {
	static $busy = array();
	$key = $kind . $now['id'];
	if ( isset( $busy[ $key ] ) ) {
		return;
	}
	$busy[ $key ] = true;
	$a = $was && sap_item_is_live( $kind, $was );
	$b = sap_item_is_live( $kind, $now );
	if ( $b && ! $a ) {
		sap_item_went_live( $kind, $now );
	} elseif ( $a && ! $b ) {
		sap_item_withdrawn( $kind, $was );
	} elseif ( $b && sap_norm_url( sap_item_url( $kind, $was ) ) !== sap_norm_url( sap_item_url( $kind, $now ) ) ) {
		sap_item_log( $kind, $now, $was );
		sap_item_set( $kind, $now['id'], array( 'live_links' => null ) );
		sap_item_links_later( $kind, $now['id'] );
	}
	unset( $busy[ $key ] );
}

/**
 * Direct write of this file's own columns (no events).
 */
function sap_item_set( $kind, $id, $fields ) {
	global $wpdb;
	$wpdb->update( sap_table( 'idea' === $kind ? 'ideas' : 'updates' ), $fields, array( 'id' => (int) $id ) );
}

function sap_item_went_live( $kind, $row ) {
	if ( 'idea' === $kind ) {
		sap_track_published( $row['project_id'], $row['id'], $row['published_at'] );
	}
	sap_item_close_task( $row['task_id'], $kind, $row );
	sap_item_close_task( $row['pub_task_id'], $kind, $row, true );
	$t = 'update' === $kind && $row['task_id'] ? sap_task( $row['task_id'] ) : null;
	if ( ! $t || 'done' !== $t['status'] || $t['assignee'] !== $row['publisher'] ) {
		sap_item_log( $kind, $row ); // Otherwise the update is in the log through its own finished task.
	}
	sap_item_links_later( $kind, $row['id'] );
}

/**
 * Taken back in the panel: the publishing task opens again, the log entry goes.
 */
function sap_item_withdrawn( $kind, $was ) {
	sap_item_unlog( $kind, $was );
	$set = array( 'publisher' => 0, 'live_links' => null );
	if ( 'idea' === $kind ) {
		$set += array( 'published_url' => '', 'published_at' => null );
	}
	sap_item_set( $kind, $was['id'], $set );
	$t = $was['pub_task_id'] ? sap_task( $was['pub_task_id'] ) : null;
	if ( $t && 'done' === $t['status'] ) {
		sap_task_save( array( 'status' => 'next', 'result' => '' ), $t['id'] );
	}
}

/**
 * Finish a task of a published row. A checklist that is not complete keeps its
 * task open (only the page link is filled in), and so does a report that waits
 * for a manager's approval when the person publishing is not one.
 *
 * @param bool $publishing The publishing task: done by the publisher.
 */
function sap_item_close_task( $task_id, $kind, $row, $publishing = false ) {
	$t = $task_id ? sap_task( $task_id ) : null;
	if ( ! $t || in_array( $t['status'], array( 'done', 'dropped' ), true ) || ( 'review' === $t['status'] && ! sap_can() ) ) {
		return;
	}
	$url  = sap_item_url( $kind, $row );
	$data = array();
	if ( $url && ! empty( $t['work']['link'] ) && 1 === count( (array) ( $t['work']['rows'] ?? array() ) ) && '' === (string) $t['work']['rows'][0]['link'] ) {
		$t['work']['rows'][0]['link'] = $url;
		$data['work']                 = $t['work'];
	}
	if ( $url && false === strpos( rawurldecode( $t['result'] ), rawurldecode( $url ) ) ) {
		$data['result'] = trim( $t['result'] . "\nلینک صفحه: " . $url );
	}
	if ( $publishing && $row['publisher'] ) {
		$data['assignee'] = $row['publisher'];
	}
	$gate = sap_work_gate( $t );
	if ( '' === $gate ) {
		$data['status'] = 'done';
	} else {
		$GLOBALS['sap_item_notes'][] = 'کار «' . mb_strimwidth( $t['title'], 0, 60, '…' ) . '» باز ماند؛ ' . $gate;
	}
	if ( $data ) {
		sap_task_save( $data, $t['id'] );
	}
}

/**
 * What happened besides the save (for the message to the user), once.
 */
function sap_item_notes() {
	$n = (array) ( $GLOBALS['sap_item_notes'] ?? array() );
	unset( $GLOBALS['sap_item_notes'] );
	return implode( ' ', array_unique( $n ) );
}

function sap_item_ref( $kind, $row ) {
	return 'idea' === $kind ? 'pub:' . md5( sap_norm_url( $row['published_url'] ) ) : 'upd:' . $row['id'];
}

/**
 * The publication in the activity log, credited to the publisher.
 */
function sap_item_log( $kind, $row, $was = null ) {
	if ( $was ) {
		sap_item_unlog( $kind, $was );
	}
	$url = sap_item_url( $kind, $row );
	if ( '' === $url ) {
		return;
	}
	$new = 'idea' === $kind;
	sap_activity_upsert_ref( $row['project_id'], sap_item_ref( $kind, $row ), array(
		'focus_id'    => $row['focus_id'],
		'task_id'     => $row['pub_task_id'] ?: $row['task_id'],
		'category'    => $new ? 'content_new' : 'content_update',
		'action'      => $new ? 'content_published' : 'content_updated',
		'title'       => $new ? sprintf( 'انتشار محتوا: «%s»', $row['keyword'] ) : ( $row['pub_task_id'] ? 'انتشار آپدیت: «' : 'آپدیت محتوای «' ) . $row['title'] . '»',
		'url'         => $url,
		'source'      => 'tool',
		'user_id'     => $row['publisher'],
		'happened_at' => $new ? ( $row['published_at'] ?: current_time( 'Y-m-d' ) ) . ' 12:00:00' : ( $row['done_at'] ?: sap_now() ),
	) );
}

function sap_item_unlog( $kind, $row ) {
	if ( '' !== sap_item_url( $kind, $row ) ) {
		sap_activity_delete_ref( $row['project_id'], sap_item_ref( $kind, $row ) );
	}
}

/* ---------------------------------------------------------------------------
 * The writer finished: the publisher's turn
 * ------------------------------------------------------------------------- */

/**
 * The page of the project's own site named in a task (report, checklist links).
 * A draft in Google Docs, a preview or a wp-admin address is not a published page.
 */
function sap_task_page_url( $task, $project = null, $more = '' ) {
	$project = $project ?: sap_project( $task['project_id'] );
	$host    = sap_url_host( (string) ( $project['site_url'] ?? '' ) );
	$text    = $more . ' ' . $task['result'] . ' ' . $task['url'];
	foreach ( (array) ( $task['work']['rows'] ?? array() ) as $r ) {
		$text .= ' ' . (string) ( $r['link'] ?? '' );
	}
	preg_match_all( '#https?://[^\s<>"\'«»]+#u', $text, $m );
	foreach ( $m[0] as $u ) {
		$u = rtrim( $u, '.,)،؛' );
		if ( '' !== $host && sap_url_host( $u ) === $host && '' !== trim( (string) wp_parse_url( $u, PHP_URL_PATH ), '/' ) && ! preg_match( '#/wp-admin/|/wp-login|[?&](preview|p|page_id)=#', $u ) ) {
			return esc_url_raw( $u );
		}
	}
	return '';
}

function sap_url_host( $url ) {
	return strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
}

/**
 * The row a task belongs to: {kind, row, role: write|publish} or null.
 */
function sap_task_item( $task_id ) {
	global $wpdb;
	$id = (int) $task_id;
	foreach ( array( 'idea' => 'ideas', 'update' => 'updates' ) as $kind => $table ) {
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT id, pub_task_id FROM ' . sap_table( $table ) . ' WHERE task_id = %d OR pub_task_id = %d LIMIT 1', $id, $id ) ); // phpcs:ignore
		if ( $r ) {
			return array( 'kind' => $kind, 'row' => sap_item( $kind, (int) $r->id ), 'role' => (int) $r->pub_task_id === $id ? 'publish' : 'write' );
		}
	}
	return null;
}

/**
 * What stops a publishing task of an article from being closed: no page link yet.
 *
 * @return WP_Error|null
 */
function sap_pub_gate( $task, $result = '' ) {
	if ( 0 !== strpos( (string) $task['recurring'], 'cyc_pub_i' ) || '' !== sap_task_page_url( $task, null, (string) $result ) ) {
		return null;
	}
	$it = sap_task_item( $task['id'] );
	if ( ! $it || 'idea' !== $it['kind'] || '' !== $it['row']['published_url'] ) {
		return null;
	}
	return new WP_Error( 'sap_pub_link', 'لینک صفحه منتشرشده را بنویسید: در گزارش همین کار، یا در ستون «لینک» تقویم محتوا (کار خودش بسته می‌شود).', array( 'status' => 409 ) );
}

/**
 * The publisher's task for a finished text. One per row; an earlier one is opened again.
 *
 * @return int Task id.
 */
function sap_item_pub_task( $kind, $row, $writing ) {
	$project = sap_project( $row['project_id'] );
	$old     = $row['pub_task_id'] ? sap_task( $row['pub_task_id'] ) : null;
	if ( $old && 'dropped' !== $old['status'] ) {
		if ( 'done' === $old['status'] ) {
			sap_task_save( array( 'status' => 'next', 'result' => '' ), $old['id'] );
		}
		return $old['id'];
	}
	// Nobody chosen: the manager who accepted the text.
	$who   = sap_item_publisher( $row, $project ) ?: ( sap_can() ? get_current_user_id() : 0 );
	$today = current_time( 'Y-m-d' );
	$end   = sap_period_range( $row['period'] ?: sap_period_current( $row['project_id'] ), $row['project_id'] )[1];
	$due   = 'idea' === $kind && (string) $row['planned_date'] > $today ? (string) $row['planned_date'] : gmdate( 'Y-m-d', strtotime( $today . ' +2 days' ) );
	if ( $end >= $today && $due > $end ) {
		$due = $end;
	}
	$name   = $row['title'] ?: $row['keyword'];
	$writer = $writing['assignee'] ? sap_user_name( $writing['assignee'] ) : '';
	$tid    = sap_task_save( array(
		'project_id' => $row['project_id'],
		'focus_id'   => $row['focus_id'],
		'title'      => ( 'idea' === $kind ? 'بررسی و انتشار محتوا: «' : 'بررسی و انتشار آپدیت: «' ) . $name . '»',
		'notes'      => trim( ( $writer ? 'نویسنده: ' . $writer . "\n" : '' ) . 'کلمه اصلی: ' . $row['keyword']
			. ( 'idea' === $kind ? "\nبعد از انتشار، لینک صفحه را در ستون «لینک» تقویم محتوا یا در گزارش همین کار بنویسید." : "\nبعد از اعمال متن روی صفحه، کار را «انجام شد» کنید." )
			. ( '' !== trim( $writing['result'] ) ? "\n\nگزارش نویسنده:\n" . mb_substr( trim( $writing['result'] ), 0, 1200 ) : '' ) ),
		'url'        => 'idea' === $kind ? '' : $row['url'],
		'keyword'    => $row['keyword'],
		'context'    => 'idea' === $kind ? 'content_new' : 'content_update',
		'status'     => 'next',
		'period'     => $row['period'],
		'due_date'   => $due,
		'effort'     => 0.5,
		'assignee'   => $who,
		'source'     => 'cycle',
		'recurring'  => 'cyc_pub_' . ( 'idea' === $kind ? 'i' : 'u' ) . $row['id'],
	) );
	sap_item_set( $kind, $row['id'], array( 'pub_task_id' => $tid ) );
	$sid = (string) sap_commit( $project )['pub_std'];
	if ( '' === $sid ) {
		$sid = (string) ( sap_std_suggest( 'انتشار محتوا' )['sid'] ?? '' );
	}
	if ( '' !== $sid && 'none' !== $sid && sap_standard( $sid ) ) {
		sap_work_apply( $tid, $sid, 1, array( $name ) );
	}
	$GLOBALS['sap_item_notes'][] = 'متن آماده است؛ کار انتشار' . ( $who ? ' برای ' . sap_user_name( $who ) : '' ) . ' در اکشن پلن ساخته شد.';
	return $tid;
}

/**
 * A finished task moves its calendar row on: writing → ready to publish (or
 * published, when the report already names the page), publishing → published.
 */
add_action( 'sap_task_saved', function ( $before, $after ) {
	if ( ! $after || ! in_array( $after['status'], array( 'done', 'review' ), true ) || ( $before && $before['status'] === $after['status'] ) ) {
		return;
	}
	$it = sap_task_item( $after['id'] );
	if ( ! $it || sap_item_is_live( $it['kind'], $it['row'] ) || in_array( $it['row']['status'], array( 'cancelled', 'rejected' ), true ) ) {
		return;
	}
	$kind = $it['kind'];
	$row  = $it['row'];
	$url  = 'idea' === $kind ? sap_task_page_url( $after ) : '';
	$by   = $after['assignee'] ?: get_current_user_id();
	$live = array( 'status' => 'idea' === $kind ? 'published' : 'done', 'publisher' => $by ) + ( $url ? array( 'published_url' => $url ) : array() );
	if ( 'publish' === $it['role'] ) {
		// The page is out as soon as the publisher reports its link; the approval is about the task.
		if ( 'done' === $after['status'] || $url ) {
			sap_item_save( $kind, $live, $row['id'] );
		}
		return;
	}
	if ( 'done' !== $after['status'] ) {
		return;
	}
	// An update needs a second step only when somebody else publishes in this project.
	$next = 'idea' === $kind ? '' === $url : ! in_array( sap_item_publisher( $row ), array( 0, (int) $after['assignee'] ), true );
	if ( $next ) {
		sap_item_pub_task( $kind, $row, $after );
	} else {
		sap_item_save( $kind, $live, $row['id'] );
	}
}, 10, 2 );

/* ---------------------------------------------------------------------------
 * Internal links as they are on the page
 * ------------------------------------------------------------------------- */

/**
 * Links read from the page: list, or null when the page has not been read.
 */
function sap_item_live_links( $row ) {
	return isset( $row['live_links']['links'] ) && in_array( $row['status'], array( 'published', 'done' ), true ) ? (array) $row['live_links']['links'] : null;
}

/**
 * The links to show for a row: from the page when it was read, else the plan.
 */
function sap_item_links( $row ) {
	return array_values( sap_item_live_links( $row ) ?? (array) $row['links'] );
}

/**
 * Planned links the page does not have.
 */
function sap_item_links_missing( $row ) {
	$live = sap_item_live_links( $row );
	if ( null === $live ) {
		return array();
	}
	$has = array_flip( array_map( 'sap_norm_url', array_column( $live, 'url' ) ) );
	return array_values( array_filter( (array) $row['links'], function ( $l ) use ( $has ) {
		return ! empty( $l['url'] ) && ! isset( $has[ sap_norm_url( $l['url'] ) ] );
	} ) );
}

/**
 * Internal links with anchors in a piece of page HTML (the text itself, without
 * menus): links to the page itself, files and shop actions are left out.
 *
 * @return array[] {url, anchor}
 */
function sap_html_internal_links( $html, $url ) {
	if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
		return array();
	}
	$prev = libxml_use_internal_errors( true );
	$dom  = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOWARNING | LIBXML_NOERROR );
	libxml_clear_errors();
	libxml_use_internal_errors( $prev );
	$host = sap_url_host( $url );
	$self = sap_norm_url( $url );
	$out  = array();
	foreach ( $dom->getElementsByTagName( 'a' ) as $a ) {
		$href = trim( $a->getAttribute( 'href' ) );
		if ( '' === $href || preg_match( '/^(#|mailto:|tel:|javascript:|sms:)/i', $href ) ) {
			continue;
		}
		$href = strtok( WP_Http::make_absolute_url( $href, $url ), '#' );
		$n    = sap_norm_url( $href );
		if ( sap_url_host( $href ) !== $host || $n === $self || preg_match( '#/wp-(content|admin|login)|add-to-cart=|\.(jpe?g|png|webp|gif|svg|pdf|zip|mp4)$#i', $href ) ) {
			continue;
		}
		$anchor = trim( preg_replace( '/\s+/u', ' ', $a->textContent ) );
		if ( '' === $anchor ) {
			$img    = $a->getElementsByTagName( 'img' )->item( 0 );
			$anchor = $img ? trim( 'تصویر ' . $img->getAttribute( 'alt' ) ) : '';
		}
		$out[ $n . '|' . $anchor ] = array( 'url' => esc_url_raw( $href ), 'anchor' => mb_substr( $anchor, 0, 120 ) );
	}
	return array_slice( array_values( $out ), 0, 60 );
}

/**
 * Read the links of a published row from its page and keep them on the row.
 *
 * @return array|WP_Error Links.
 */
function sap_item_links_read( $kind, $id ) {
	$row = sap_item( $kind, $id );
	$url = $row && sap_item_is_live( $kind, $row ) ? sap_item_url( $kind, $row ) : '';
	if ( '' === $url ) {
		return new WP_Error( 'sap_links', 'این محتوا هنوز لینک منتشرشده ندارد.', array( 'status' => 409 ) );
	}
	$page = sap_page_content_blocks( $url, sap_project( $row['project_id'] ) );
	if ( ! is_wp_error( $page ) && empty( $page['blocks'] ) ) {
		$page = new WP_Error( 'sap_links', 'متن این صفحه پیدا نشد.' );
	}
	$keep = array_intersect_key( (array) $row['live_links'], array( 'links' => 1, 'at' => 1 ) );
	$keep = is_wp_error( $page )
		? $keep + array( 'err' => $page->get_error_message(), 'try' => time() )
		: array( 'at' => sap_now(), 'try' => time(), 'links' => sap_html_internal_links( implode( "\n", array_column( $page['blocks'], 'html' ) ), $url ) );
	sap_item_set( $kind, $id, array( 'live_links' => wp_json_encode( $keep, JSON_UNESCAPED_UNICODE ) ) );
	return is_wp_error( $page ) ? $page : $keep['links'];
}

/**
 * Should the page be read (again): never read, or read more than a week ago; a
 * page that did not open is tried once a day.
 */
function sap_item_links_due( $kind, $row ) {
	if ( ! sap_item_is_live( $kind, $row ) || '' === sap_item_url( $kind, $row ) ) {
		return false;
	}
	$l = (array) $row['live_links'];
	return empty( $l['try'] ) || (int) $l['try'] < time() - ( empty( $l['err'] ) ? WEEK_IN_SECONDS : DAY_IN_SECONDS );
}

/**
 * Read shortly, in the background.
 */
function sap_item_links_later( $kind, $id ) {
	if ( ! wp_next_scheduled( 'sap_item_links_read', array( $kind, (int) $id ) ) ) {
		wp_schedule_single_event( time() + 30, 'sap_item_links_read', array( $kind, (int) $id ) );
	}
}

add_action( 'sap_item_links_read', function ( $kind, $id ) {
	$row = sap_item( $kind, (int) $id );
	if ( $row && sap_item_links_due( $kind, $row ) && ! is_wp_error( sap_item_links_read( $kind, (int) $id ) ) ) {
		sap_cal_mark_dirty( $row['project_id'] );
	}
}, 10, 2 );

/**
 * Every hour a few pages of this and last month, so the lists stay as the pages are.
 */
add_action( 'sap_hourly', function () {
	$left = 6;
	foreach ( sap_projects() as $p ) {
		$cur = sap_period_current( $p['id'] );
		foreach ( array( $cur, sap_period_shift( $cur, -1 ) ) as $period ) {
			foreach ( array( 'idea' => sap_ideas( $p['id'], array( 'period' => $period, 'status' => 'published' ) ), 'update' => sap_updates( $p['id'], array( 'period' => $period, 'status' => 'done' ) ) ) as $kind => $rows ) {
				foreach ( $rows as $row ) {
					if ( $left > 0 && sap_item_links_due( $kind, $row ) ) {
						sap_item_links_read( $kind, $row['id'] );
						--$left;
					}
				}
			}
		}
	}
} );

/**
 * The links cell of the calendar.
 *
 * @param int $dead Counts links to removed or redirected pages.
 */
function sap_item_links_html( $kind, $row, &$dead = 0 ) {
	$live = sap_item_live_links( $row );
	$list = sap_item_links( $row );
	$out  = '';
	foreach ( array_slice( $list, 0, 5 ) as $l ) {
		// A link to a pruned / redirected page is flagged so the anchor gets fixed.
		$tg   = sap_link_target( $row['project_id'], (string) $l['url'] );
		$flag = '';
		if ( 'ok' !== $tg['state'] ) {
			++$dead;
			$flag = '<em class="sap-sc-dead" title="' . esc_attr( $tg['why'] . ( 'moved' === $tg['state'] ? ' → ' . rawurldecode( $tg['url'] ) : '' ) ) . '">' . ( 'moved' === $tg['state'] ? 'ریدایرکت شده' : 'صفحه حذف شده' ) . '</em>';
		}
		$out .= '<li class="' . ( $flag ? 'is-dead' : '' ) . '"><bdi dir="ltr">' . esc_html( sap_short_url( (string) $l['url'], 34 ) ) . '</bdi>' . ( '' !== (string) ( $l['anchor'] ?? '' ) ? '<span>«' . esc_html( $l['anchor'] ) . '»</span>' : '' ) . $flag . '</li>';
	}
	if ( count( $list ) > 5 ) {
		$out .= '<li class="sap-muted">و ' . esc_html( sap_num( count( $list ) - 5 ) ) . ' لینک دیگر</li>';
	}
	$out = $out ? '<ul class="sap-sc-links">' . $out . '</ul>' : '';
	if ( null !== $live ) {
		$miss = count( sap_item_links_missing( $row ) );
		$out  = ( $live ? '' : '<span class="sap-sc-warn">در متن این صفحه لینک داخلی نیست</span>' ) . $out
			. ( $miss && $live ? '<span class="sap-sc-hint">' . esc_html( sap_num( $miss ) ) . ' لینک برنامه در صفحه نیست</span>' : '' )
			. '<small class="sap-sc-src">از صفحه · ' . esc_html( sap_jdate( substr( $row['live_links']['at'], 0, 10 ), 'day' ) ) . '</small>';
	} elseif ( ! empty( $row['live_links']['err'] ) && sap_item_is_live( $kind, $row ) ) {
		$out .= '<small class="sap-sc-src" title="' . esc_attr( $row['live_links']['err'] ) . '">صفحه برای خواندن لینک‌ها باز نشد</small>';
	}
	return $out;
}

/**
 * What the links window shows for a published row (null = the row is not published:
 * its planned links are edited by hand).
 */
function sap_item_links_data( $kind, $row ) {
	if ( ! sap_item_is_live( $kind, $row ) || '' === sap_item_url( $kind, $row ) ) {
		return null;
	}
	$text = function ( $l ) {
		return array( 'u' => rawurldecode( (string) $l['url'] ), 'a' => (string) ( $l['anchor'] ?? '' ) );
	};
	return array(
		'live' => array_map( $text, sap_item_live_links( $row ) ?? array() ),
		'miss' => array_map( $text, sap_item_links_missing( $row ) ),
		'read' => null !== sap_item_live_links( $row ),
	);
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/links/(?P<kind>idea|update)/(?P<id>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => function ( WP_REST_Request $req ) {
			$r = sap_item_links_read( $req['kind'], (int) $req['id'] );
			if ( is_wp_error( $r ) ) {
				return new WP_Error( 'sap_links', 'لینک‌ها خوانده نشد: ' . $r->get_error_message(), array( 'status' => 409 ) );
			}
			$row = sap_item( $req['kind'], (int) $req['id'] );
			sap_cal_mark_dirty( $row['project_id'] );
			return array( 'ok' => true, 'msg' => $r ? sprintf( '%s لینک داخلی از صفحه خوانده شد', sap_num( count( $r ) ) ) : 'در متن این صفحه لینک داخلی نیست', 'html' => sap_item_links_html( $req['kind'], $row ), 'data' => sap_item_links_data( $req['kind'], $row ) );
		},
	) );
} );

/* ---------------------------------------------------------------------------
 * 0.47: rows the old sheet read-back took from «published»
 * ------------------------------------------------------------------------- */

/**
 * An article that has a publish date but is «in the calendar» without a link was
 * published and then reverted by an old row left in the Google Sheet (taking it
 * back in the panel clears the date). It is published again, with its link where
 * the log, the site's page list or its task still has it.
 *
 * @return int Rows restored.
 */
function sap_items_restore( $project ) {
	global $wpdb;
	$pid = (int) $project['id'];
	$n   = 0;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . sap_table( 'ideas' ) . " WHERE project_id = %d AND status = 'scheduled' AND published_at IS NOT NULL AND published_at > '2000-01-01'", $pid ) ); // phpcs:ignore
	foreach ( $ids as $id ) {
		$it  = sap_idea( $id );
		$url = $it['published_url'];
		if ( '' === $url ) {
			$url = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT url FROM ' . sap_table( 'activity' ) . " WHERE project_id = %d AND action = 'content_published' AND url <> '' AND title IN (%s, %s) ORDER BY id DESC LIMIT 1", $pid, sprintf( 'انتشار محتوا: «%s»', $it['keyword'] ), sprintf( 'انتشار محتوا: «%s»', $it['title'] ) ) ); // phpcs:ignore
		}
		$t = '' === $url && $it['task_id'] ? sap_task( $it['task_id'] ) : null;
		if ( $t ) {
			$url = sap_task_page_url( $t, $project );
		}
		if ( '' === $url ) {
			$keys = array_filter( array( sap_kw_key( $it['title'] ), sap_kw_key( $it['keyword'] ) ) );
			foreach ( sap_site_inventory( $pid ) as $p ) {
				if ( 'post' === ( $p['kind'] ?? '' ) && 'product' !== ( $p['type'] ?? '' ) && in_array( sap_kw_key( (string) $p['title'] ), $keys, true ) && substr( (string) $p['date'], 0, 10 ) >= gmdate( 'Y-m-d', strtotime( $it['published_at'] . ' -60 days' ) ) ) {
					$url = (string) $p['url'];
					break;
				}
			}
		}
		$set = array( 'status' => 'published', 'published_at' => $it['published_at'], 'published_url' => $url, 'publisher' => 0 );
		if ( '' !== $it['carried_from'] ) {
			$set['period']       = min( $it['period'], max( $it['carried_from'], sap_period_of( $it['published_at'], $pid ) ) ); // Carried to a new month only because of the bug.
			$set['carried_from'] = $set['period'] > $it['carried_from'] ? $it['carried_from'] : '';
		}
		sap_idea_save( $set, $id );
		++$n;
	}
	// Updates: still open although their task is finished.
	$ups = $wpdb->get_results( $wpdb->prepare( 'SELECT u.id, t.done_at, t.assignee FROM ' . sap_table( 'updates' ) . ' u JOIN ' . sap_table( 'tasks' ) . " t ON t.id = u.task_id WHERE u.project_id = %d AND u.status IN ('planned','in_progress') AND t.status = 'done'", $pid ) ); // phpcs:ignore
	foreach ( $ups as $u ) {
		sap_update_save( array( 'status' => 'done', 'done_at' => $u->done_at, 'publisher' => $u->assignee ), $u->id );
		++$n;
	}
	return $n;
}
