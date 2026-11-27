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
 * Move the open tasks of past months into the current month, and open tasks
 * whose deadline falls in a later month into that month.
 *
 * @return int Tasks moved.
 */
function sap_plan_roll_forward( $project ) {
	global $wpdb;
	$pid = (int) $project['id'];
	$cur = sap_period_current( $pid );
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND period <> '' AND period < %s AND status IN ('inbox','next','doing','waiting','review')", $pid, $cur ) ); // phpcs:ignore
	$n   = 0;
	foreach ( $ids as $id ) {
		$t = sap_task( (int) $id );
		if ( ! $t || sap_task_month_bound( $t ) ) {
			continue;
		}
		$wpdb->update( sap_table( 'tasks' ), array( 'period' => $cur, 'updated_at' => sap_now() ), array( 'id' => (int) $id ) ); // Direct: the deadline is kept on purpose.
		++$n;
	}
	// Open tasks whose deadline is in a later month than the one they sit in (made before
	// «the deadline decides the month»): they move to their deadline's month.
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, period, due_date, recurring FROM ' . sap_table( 'tasks' ) . " WHERE project_id = %d AND period <> '' AND due_date IS NOT NULL AND status IN ('inbox','next','doing','waiting')", $pid ) ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		$to = sap_period_of( $r->due_date, $pid );
		if ( $to > $r->period && $to >= $cur && ! sap_task_month_bound( array( 'recurring' => $r->recurring ) ) ) {
			$wpdb->update( sap_table( 'tasks' ), array( 'period' => $to, 'updated_at' => sap_now() ), array( 'id' => (int) $r->id ) );
			++$n;
		}
	}
	return $n;
}

/**
 * Carried over from an earlier month? (open, deadline before this month).
 *
 * @return string Label of the month it came from, or ''.
 */
function sap_task_carried_from( $t ) {
	if ( in_array( $t['status'], array( 'done', 'dropped', 'someday' ), true ) || ! $t['due_date'] ) {
		return '';
	}
	$from = sap_period_of( $t['due_date'], $t['project_id'] );
	return $from < (string) $t['period'] ? sap_period_label( $from ) : '';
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
	$since = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
	$out   = array();
	foreach ( sap_tasks( array( 'project_id' => $project_id ) ) as $t ) {
		if ( (int) $t['id'] === (int) $exclude || 'dropped' === $t['status'] || ( 'done' === $t['status'] && (string) $t['done_at'] < $since ) ) {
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
				'assignee' => sap_user_name( $t['assignee'] ),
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
