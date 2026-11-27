<?php
/**
 * Project sections and the month a task lives in.
 *
 *  - Sections: the parts of a project (e.g. «طراحی سایت», «ترب», «باسلام»).
 *    Every task can belong to one; the action plan filters by section and the
 *    overview draws a mind map of each section's done and open work.
 *  - Roll forward: open tasks of past months move into the current month (their
 *    deadline stays, so they show as overdue and get a new one). Month-bound
 *    tasks (monthly templates, technical analysis, report, off-page) are made
 *    again for each month and are not carried.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Colours given to sections in order.
 */
function sap_section_palette() {
	return array( '#2563EB', '#0F8A4B', '#B85A0B', '#7C3AED', '#0E7C86', '#BE185D', '#4D7C0F', '#9A3412' );
}

/**
 * Sections of a project, in order: key => {name, color}.
 */
function sap_sections( $project ) {
	$out = array();
	$pal = sap_section_palette();
	$i   = 0;
	foreach ( (array) ( $project['options']['sections'] ?? array() ) as $k => $s ) {
		$name = trim( (string) ( $s['name'] ?? '' ) );
		if ( '' === $name ) {
			continue;
		}
		$out[ sanitize_key( $k ) ] = array( 'name' => $name, 'color' => (string) ( $s['color'] ?? '' ) ?: $pal[ $i % count( $pal ) ] );
		++$i;
	}
	return $out;
}

/**
 * Add, rename or delete a section. Deleting moves its tasks to «بدون بخش».
 *
 * @return array|WP_Error Sections.
 */
function sap_section_change( $project, $do, $key = '', $name = '' ) {
	$all  = (array) ( $project['options']['sections'] ?? array() );
	$name = trim( sanitize_text_field( (string) $name ) );
	$key  = sanitize_key( (string) $key );
	if ( 'add' === $do ) {
		if ( '' === $name ) {
			return new WP_Error( 'sap_section', 'نام بخش را بنویسید.' );
		}
		foreach ( $all as $s ) {
			if ( sap_norm_text( (string) $s['name'] ) === sap_norm_text( $name ) ) {
				return new WP_Error( 'sap_section', 'این بخش از قبل هست.' );
			}
		}
		$pal         = sap_section_palette();
		$key         = 's' . substr( md5( $name . microtime() ), 0, 7 );
		$all[ $key ] = array( 'name' => mb_substr( $name, 0, 40 ), 'color' => $pal[ count( $all ) % count( $pal ) ] );
	} elseif ( 'rename' === $do && isset( $all[ $key ] ) && '' !== $name ) {
		$all[ $key ]['name'] = mb_substr( $name, 0, 40 );
	} elseif ( 'delete' === $do && isset( $all[ $key ] ) ) {
		unset( $all[ $key ] );
		global $wpdb;
		$wpdb->update( sap_table( 'tasks' ), array( 'section' => '' ), array( 'project_id' => (int) $project['id'], 'section' => $key ) );
	} else {
		return new WP_Error( 'sap_section', 'درخواست نامعتبر.' );
	}
	sap_project_set_option( $project['id'], 'sections', $all );
	return sap_sections( sap_project( $project['id'] ) );
}

/**
 * Is a task bound to its month (made again each month, so never carried)?
 */
function sap_task_month_bound( $t ) {
	$r = (string) $t['recurring'];
	return ( '' !== $r && 'p' === $r[0] ) || preg_match( '/^cyc_(tech|report|off)_/', $r );
}

/**
 * Move the open tasks of past months into the current month (with the update or
 * article each one works on), the open updates and calendar articles of past
 * months that have no task, and open tasks whose deadline falls in a later month
 * into that month. What is carried keeps the month it came from («از آبان»):
 * it shows in the new month but is not counted toward that month's commitment.
 *
 * @return int Tasks and items moved.
 */
function sap_plan_roll_forward( $project ) {
	global $wpdb;
	$pid = (int) $project['id'];
	$cur = sap_period_current( $pid );
	$now = sap_now();
	$n   = 0;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, period, carried_from, recurring FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND period <> '' AND period < %s AND status IN ('inbox','next','doing','waiting','review','proposed')", $pid, $cur ) ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		if ( sap_task_month_bound( array( 'recurring' => $r->recurring ) ) ) {
			continue;
		}
		$from = '' !== (string) $r->carried_from ? (string) $r->carried_from : (string) $r->period;
		$wpdb->update( sap_table( 'tasks' ), array( 'period' => $cur, 'carried_from' => $from, 'updated_at' => $now ), array( 'id' => (int) $r->id ) ); // Direct: the deadline is kept on purpose.
		sap_task_items_follow( (int) $r->id, $cur, $from );
		++$n;
	}
	$n += sap_items_roll_forward( $pid, $cur );
	// Open tasks whose deadline is in a later month than the one they sit in (made before
	// «the deadline decides the month»): they move to their deadline's month.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, period, due_date, recurring FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND period <> '' AND due_date IS NOT NULL AND status IN ('inbox','next','doing','waiting','proposed')", $pid ) ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		$to = sap_period_of( $r->due_date, $pid );
		if ( $to > $r->period && $to >= $cur && ! sap_task_month_bound( array( 'recurring' => $r->recurring ) ) ) {
			$wpdb->update( sap_table( 'tasks' ), array( 'period' => $to, 'carried_from' => '', 'updated_at' => $now ), array( 'id' => (int) $r->id ) );
			sap_task_items_follow( (int) $r->id, $to, '' );
			++$n;
		}
	}
	return $n;
}

/**
 * Once per project after the upgrade to 0.37 (one item, one month):
 *  - open tasks already carried into this month get their «از …» mark;
 *  - an update or article whose open task sits in another month joins it;
 *  - articles an old sheet sync made from update rows (the page is in the
 *    updates, or the «links» are the update block's numbers) leave the calendar,
 *    with their task when nobody started it;
 *  - the sheet is rewritten soon, so past months move to the archive tab.
 */
function sap_v037_fix( $project ) {
	global $wpdb;
	$pid = (int) $project['id'];
	$key = 'sap_fix037_' . $pid;
	if ( get_option( $key ) ) {
		return;
	}
	update_option( $key, sap_now(), false );
	$cur = sap_period_current( $pid );
	$now = sap_now();
	// 1. Carried marks for open tasks already moved into this month.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, due_date FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND period = %s AND carried_from = '' AND due_date IS NOT NULL AND status IN ('inbox','next','doing','waiting','review','proposed')", $pid, $cur ) ) as $r ) { // phpcs:ignore
		$from = sap_period_of( $r->due_date, $pid );
		if ( $from < $cur ) {
			$wpdb->update( sap_table( 'tasks' ), array( 'carried_from' => $from ), array( 'id' => (int) $r->id ) );
		}
	}
	// 2. Items join the month of their open task.
	foreach ( array( 'updates' => "status IN ('planned','in_progress')", 'ideas' => "status = 'scheduled'" ) as $tb => $open ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT i.id, i.period, t.period AS tp, t.carried_from AS tc FROM ' . sap_table( $tb ) . ' i JOIN ' . sap_table( 'tasks' ) . " t ON t.id = i.task_id WHERE i.project_id = %d AND i.$open AND t.status NOT IN ('done','dropped') AND t.period <> '' AND t.period <> i.period", $pid ) ); // phpcs:ignore
		foreach ( (array) $rows as $r ) {
			$wpdb->update( sap_table( $tb ), array( 'period' => $r->tp, 'carried_from' => (string) $r->tc, 'updated_at' => $now ), array( 'id' => (int) $r->id ) );
		}
	}
	// 3. Fake articles from update rows.
	sap_cplan_fake_ideas_cleanup( $pid );
	// 4. Open items of past months into this one; then the sheet follows.
	sap_plan_roll_forward( $project );
	if ( '' !== (string) $project['sheet_id'] && function_exists( 'sap_cal_mark_dirty' ) ) {
		sap_cal_mark_dirty( $pid );
	}
}

/**
 * Articles an old sheet sync made from update rows: from the sheet, and their
 * keyword, title or link is a page of the updates, or a «link» / «anchor» is
 * just a number (the update block's position and clicks read as links). They
 * leave the calendar; their task goes too when nobody started it.
 *
 * @return int Articles removed.
 */
function sap_cplan_fake_ideas_cleanup( $pid ) {
	$pages = array();
	$urls  = array();
	foreach ( sap_updates( $pid ) as $u ) {
		if ( 'cancelled' === $u['status'] ) {
			continue;
		}
		$pages[ sap_kw_key( $u['keyword'] ) ] = true;
		$pages[ sap_kw_key( $u['title'] ) ]   = true;
		$urls[ sap_norm_url( $u['url'] ) ]    = true;
	}
	unset( $pages[''], $urls[''] );
	$numeric = function ( $v ) {
		$v = trim( sap_norm_text( (string) $v ) );
		return '' !== $v && (bool) preg_match( '/^[\d.,٫٬\s%]+$/u', $v );
	};
	$n = 0;
	foreach ( sap_ideas( $pid, array( 'status' => array( 'scheduled', 'approved', 'new', 'published' ) ) ) as $i ) {
		if ( 'sheet' !== $i['origin'] ) {
			continue;
		}
		$fake = isset( $pages[ sap_kw_key( $i['keyword'] ) ] ) || isset( $urls[ sap_norm_url( $i['keyword'] ) ] ) || ( '' !== $i['published_url'] && isset( $urls[ sap_norm_url( $i['published_url'] ) ] ) );
		foreach ( (array) $i['links'] as $l ) {
			if ( isset( $urls[ sap_norm_url( (string) ( $l['url'] ?? '' ) ) ] ) || $numeric( $l['url'] ?? '' ) || $numeric( $l['anchor'] ?? '' ) ) {
				$fake = true;
			}
		}
		if ( ! $fake || ( 'published' === $i['status'] && '' !== $i['published_url'] && ! isset( $urls[ sap_norm_url( $i['published_url'] ) ] ) ) ) {
			continue; // A real published article with its own link stays.
		}
		$t = $i['task_id'] ? sap_task( $i['task_id'] ) : null;
		if ( $t && ! in_array( $t['status'], array( 'inbox', 'next', 'proposed', 'dropped' ), true ) ) {
			continue; // Someone is working on it: leave it to them.
		}
		if ( $t && 'dropped' !== $t['status'] && ( '' !== $t['started_at'] || ( function_exists( 'sap_progress_own' ) && sap_progress_own( $t ) ) ) ) {
			continue;
		}
		sap_idea_save( array( 'status' => 'rejected', 'task_id' => 0, 'source_note' => trim( $i['source_note'] . ' | ردیف آپدیت بود که به‌اشتباه مقاله جدید خوانده شده بود.', ' |' ) ), $i['id'] );
		if ( $t ) {
			sap_task_delete( $t['id'] );
		}
		++$n;
	}
	return $n;
}

/**
 * Roll forward when a page shows the month, at most every fifteen minutes per
 * project (the hourly job does it once a day as well).
 */
function sap_plan_roll_maybe( $project ) {
	sap_v037_fix( $project );
	$key = 'sap_rollchk_' . (int) $project['id'];
	$cur = sap_period_current( (int) $project['id'] );
	if ( get_transient( $key ) === $cur ) {
		return 0;
	}
	set_transient( $key, $cur, 15 * MINUTE_IN_SECONDS );
	return sap_plan_roll_forward( $project );
}

/**
 * Open updates and calendar articles of past months (those without an open
 * task; the others moved with their task) into the current month, marked with
 * the month they came from.
 *
 * @return int Items moved.
 */
function sap_items_roll_forward( $pid, $cur ) {
	global $wpdb;
	$now = sap_now();
	$n   = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . sap_table( 'updates' ) . " SET carried_from = IF(carried_from = '', period, carried_from), period = %s, updated_at = %s WHERE project_id = %d AND period <> '' AND period < %s AND status IN ('planned','in_progress')", $cur, $now, $pid, $cur ) ); // phpcs:ignore
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . sap_table( 'ideas' ) . " WHERE project_id = %d AND period <> '' AND period < %s AND status = 'scheduled' ORDER BY period ASC, slot ASC, id ASC", $pid, $cur ) ); // phpcs:ignore
	if ( $ids ) {
		$slot = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(slot) FROM ' . sap_table( 'ideas' ) . " WHERE project_id = %d AND period = %s AND status IN ('scheduled','published')", $pid, $cur ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . sap_table( 'ideas' ) . " SET carried_from = IF(carried_from = '', period, carried_from), period = %s, slot = %d, updated_at = %s WHERE id = %d", $cur, ++$slot, $now, $id ) ); // phpcs:ignore
			++$n;
		}
	}
	return $n;
}

/**
 * A task moved to another month: the update or calendar article it works on
 * moves with it (one item, one month). Direct writes, so nothing loops.
 */
function sap_task_items_follow( $task_id, $period, $carried = '' ) {
	global $wpdb;
	if ( '' === (string) $period ) {
		return;
	}
	$now = sap_now();
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . sap_table( 'updates' ) . " SET period = %s, carried_from = %s, updated_at = %s WHERE task_id = %d AND period <> %s AND status IN ('planned','in_progress')", $period, $carried, $now, $task_id, $period ) ); // phpcs:ignore
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, project_id FROM ' . sap_table( 'ideas' ) . " WHERE task_id = %d AND period <> %s AND status = 'scheduled'", $task_id, $period ) ); // phpcs:ignore
	if ( $row ) {
		$slot = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(slot) FROM ' . sap_table( 'ideas' ) . " WHERE project_id = %d AND period = %s AND status IN ('scheduled','published')", $row->project_id, $period ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . sap_table( 'ideas' ) . ' SET period = %s, carried_from = %s, slot = %d, updated_at = %s WHERE id = %d', $period, $carried, $slot + 1, $now, $row->id ) ); // phpcs:ignore
	}
}

/**
 * An update or calendar article moved to another month: its open task moves
 * with it. Direct write, so nothing loops.
 */
function sap_item_task_follow( $task_id, $period, $carried = '' ) {
	global $wpdb;
	$t = '' !== (string) $period ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, period, status, recurring FROM ' . sap_table( 'tasks' ) . ' WHERE id = %d', $task_id ) ) : null; // phpcs:ignore
	if ( ! $t || (string) $t->period === (string) $period || in_array( $t->status, array( 'done', 'dropped' ), true ) || sap_task_month_bound( array( 'recurring' => $t->recurring ) ) ) {
		return;
	}
	$wpdb->update( sap_table( 'tasks' ), array( 'period' => $period, 'carried_from' => (string) $carried, 'updated_at' => sap_now() ), array( 'id' => (int) $t->id ) );
}

/**
 * Carried over from an earlier month?
 *
 * @return string Label of the month it came from, or ''.
 */
function sap_task_carried_from( $t ) {
	if ( 'dropped' === $t['status'] || '' === (string) ( $t['carried_from'] ?? '' ) ) {
		return '';
	}
	return sap_period_label( $t['carried_from'] );
}

/**
 * The «از آبان» label of a carried update or article ('' when it was planned for its month).
 */
function sap_item_carried_label( $item ) {
	$c = (string) ( $item['carried_from'] ?? '' );
	return '' !== $c ? 'از ' . sap_period_label( $c ) : '';
}

/**
 * Mind map data: per section (and «بدون بخش») the tasks of a period, open
 * first, with counts.
 *
 * @param string        $period '' = all months.
 * @param callable|null $keep   Only tasks it accepts (e.g. a project manager's own).
 * @return array[] {key, name, color, done, open, tasks[]}
 */
function sap_section_map( $project, $period = '', $keep = null ) {
	$secs  = sap_sections( $project );
	$nodes = array();
	foreach ( $secs as $k => $s ) {
		$nodes[ $k ] = array( 'key' => $k, 'name' => $s['name'], 'color' => $s['color'], 'done' => 0, 'open' => 0, 'tasks' => array() );
	}
	$nodes[''] = array( 'key' => '', 'name' => 'بدون بخش', 'color' => '#94A3B8', 'done' => 0, 'open' => 0, 'tasks' => array() );
	foreach ( sap_tasks( array( 'project_id' => $project['id'], 'period' => $period ) ) as $t ) {
		if ( in_array( $t['status'], array( 'dropped', 'proposed', 'someday' ), true ) || ( $keep && ! $keep( $t ) ) ) {
			continue;
		}
		$k = isset( $nodes[ $t['section'] ] ) ? $t['section'] : '';
		$d = 'done' === $t['status'];
		++$nodes[ $k ][ $d ? 'done' : 'open' ];
		$nodes[ $k ]['tasks'][] = $t;
	}
	foreach ( $nodes as &$n ) {
		usort( $n['tasks'], function ( $a, $b ) {
			return array( 'done' === $a['status'] ? 1 : 0, (string) ( $a['due_date'] ?: '9999' ) ) <=> array( 'done' === $b['status'] ? 1 : 0, (string) ( $b['due_date'] ?: '9999' ) );
		} );
	}
	unset( $n );
	if ( ! $nodes['']['tasks'] && $secs ) {
		unset( $nodes[''] );
	}
	return array_values( $nodes );
}

/**
 * A task saved into another month (its deadline moved, or the month was picked):
 * the update or article it works on goes with it.
 */
add_action( 'sap_task_saved', function ( $before, $after ) {
	if ( $before && $after && (string) $before['period'] !== (string) $after['period'] && ! in_array( $after['status'], array( 'done', 'dropped' ), true ) ) {
		sap_task_items_follow( $after['id'], $after['period'], (string) $after['carried_from'] );
	}
}, 8, 2 );

/* ---------------------------------------------------------------------------
 * Jobs and REST
 * ------------------------------------------------------------------------- */

/**
 * Once a day per project: carry the open tasks of past months forward.
 */
add_action( 'sap_hourly', function () {
	foreach ( sap_projects() as $p ) {
		if ( get_option( 'sap_roll_' . $p['id'] ) === current_time( 'Y-m-d' ) ) {
			continue;
		}
		update_option( 'sap_roll_' . $p['id'], current_time( 'Y-m-d' ), false );
		sap_v037_fix( $p );
		sap_plan_roll_forward( $p );
	}
} );

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/sections/(?P<project>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return sap_can() || sap_is_pm();
		},
		'callback'            => function ( WP_REST_Request $req ) {
			$p = sap_project( (int) $req['project'] );
			if ( ! $p ) {
				return new WP_Error( 'sap_section', 'پروژه پیدا نشد.', array( 'status' => 404 ) );
			}
			$r = sap_section_change( $p, sanitize_key( (string) $req->get_param( 'do' ) ), (string) $req->get_param( 'key' ), (string) $req->get_param( 'name' ) );
			return is_wp_error( $r ) ? $r : array( 'ok' => true, 'sections' => $r, 'msg' => 'بخش‌های پروژه ذخیره شد' );
		},
	) );
} );

/* ---------------------------------------------------------------------------
 * The same task twice? Similar tasks of a project
 * ------------------------------------------------------------------------- */

/**
 * Words of a task title that carry meaning (normalized, stop words out).
 */
function sap_task_title_words( $title ) {
	static $stop = array( 'و', 'در', 'به', 'از', 'برای', 'با', 'را', 'که', 'این', 'آن', 'یک', 'کار', 'انجام', 'صفحه', 'های', 'ها', 'هر', 'تا', 'کن', 'کنید', 'شود', 'شده', 'کردن', 'بشه', 'باید' );
	$w = array_diff( sap_tokens( mb_strtolower( (string) $title ) ), $stop );
	return array_values( array_unique( $w ) );
}

/**
 * Tasks of a project that look like the same work: open ones and those done in
 * the last 60 days, by how many title words they share.
 *
 * @return array[] {id, title, status, label, assignee, due, period, score, same}
 */
function sap_task_similar( $project_id, $title, $exclude = 0, $limit = 5 ) {
	$mine = sap_task_title_words( $title );
	if ( count( $mine ) < 2 && mb_strlen( trim( (string) $title ) ) < 6 ) {
		return array();
	}
	$norm  = trim( preg_replace( '/\s+/u', ' ', sap_norm_text( mb_strtolower( (string) $title ) ) ) );
	$out   = array();
	$full  = sap_can();
	$me    = get_current_user_id();
	foreach ( sap_task_similar_pool( $project_id ) as $t ) {
		if ( (int) $t['id'] === (int) $exclude ) {
			continue;
		}
		$same  = trim( preg_replace( '/\s+/u', ' ', sap_norm_text( mb_strtolower( $t['title'] ) ) ) ) === $norm;
		$other = sap_task_title_words( $t['title'] );
		$inter = count( array_intersect( $mine, $other ) );
		$score = $same ? 1 : ( $inter ? $inter / max( 1, min( count( $mine ), count( $other ) ) ) * ( $inter / max( 1, count( array_unique( array_merge( $mine, $other ) ) ) ) ) ** 0.5 : 0 );
		if ( $same || ( $inter >= 2 && $score >= 0.5 ) ) {
			$out[] = array(
				'id'       => (int) $t['id'],
				'title'    => $t['title'],
				'status'   => $t['status'],
				'label'    => sap_task_statuses()[ $t['status'] ] ?? $t['status'],
				// A project manager sees whose task it is only for their own work (as in their panel).
				'assignee' => $full || (int) $t['assignee'] === $me || (int) $t['created_by'] === $me ? sap_user_name( $t['assignee'] ) : '',
				'due'      => $t['due_date'] ? sap_jdate( $t['due_date'], 'day' ) : '',
				'period'   => $t['period'] ? sap_period_label( $t['period'] ) : '',
				'score'    => round( $score, 2 ),
				'same'     => $same || $score >= 0.85,
				'url'      => sap_project_url( $project_id, 'plan', array( 'task' => $t['id'] ) ),
			);
		}
	}
	usort( $out, function ( $a, $b ) {
		return array( 'done' === $a['status'] ? 1 : 0, -$a['score'] ) <=> array( 'done' === $b['status'] ? 1 : 0, -$b['score'] );
	} );
	return array_slice( $out, 0, $limit );
}

/**
 * The tasks a new title is compared with: open ones and those done in the last
 * 60 days, titles only (one light query per request and project).
 *
 * @return array[] {id, title, status, assignee, created_by, due_date, period}
 */
function sap_task_similar_pool( $project_id ) {
	static $cache = array();
	$pid = (int) $project_id;
	if ( ! isset( $cache[ $pid ] ) ) {
		global $wpdb;
		$since         = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
		$cache[ $pid ] = array_map( function ( $r ) {
			return array( 'id' => (int) $r->id, 'title' => (string) $r->title, 'status' => (string) $r->status, 'assignee' => (int) $r->assignee, 'created_by' => (int) $r->created_by, 'due_date' => (string) $r->due_date, 'period' => (string) $r->period );
		}, (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, status, assignee, created_by, due_date, period FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND status <> 'dropped' AND ( status <> 'done' OR done_at >= %s ) ORDER BY id DESC LIMIT 800", $pid, $since ) ) ); // phpcs:ignore
	}
	return $cache[ $pid ];
}

/**
 * Refuse a new task that is clearly the same as an open one, unless confirmed.
 *
 * @return string '' or the message naming the existing task.
 */
function sap_task_dup_guard( $project_id, $title, $confirmed ) {
	if ( $confirmed ) {
		return '';
	}
	foreach ( sap_task_similar( $project_id, $title, 0, 3 ) as $s ) {
		if ( $s['same'] && 'done' !== $s['status'] ) {
			return sprintf( 'این کار قبلاً ثبت شده: «%s» (%s%s). اگر کار دیگری است، عنوان را دقیق‌تر بنویسید یا «با این حال ثبت شود» را بزنید.', $s['title'], $s['label'], '' !== $s['assignee'] ? '، ' . $s['assignee'] : '' );
		}
	}
	return '';
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/tasks/similar', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return sap_can() || sap_is_pm();
		},
		'callback'            => function ( WP_REST_Request $req ) {
			$pid = absint( $req->get_param( 'project' ) );
			return array( 'ok' => true, 'items' => $pid ? sap_task_similar( $pid, (string) $req->get_param( 'title' ), absint( $req->get_param( 'exclude' ) ) ) : array() );
		},
	) );
} );
