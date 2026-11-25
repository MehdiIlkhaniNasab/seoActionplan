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
 * @param string $period '' = all months.
 * @return array[] {key, name, color, done, open, tasks[]}
 */
function sap_section_map( $project, $period = '' ) {
	$secs  = sap_sections( $project );
	$nodes = array();
	foreach ( $secs as $k => $s ) {
		$nodes[ $k ] = array( 'key' => $k, 'name' => $s['name'], 'color' => $s['color'], 'done' => 0, 'open' => 0, 'tasks' => array() );
	}
	$nodes[''] = array( 'key' => '', 'name' => 'بدون بخش', 'color' => '#94A3B8', 'done' => 0, 'open' => 0, 'tasks' => array() );
	foreach ( sap_tasks( array( 'project_id' => $project['id'], 'period' => $period ) ) as $t ) {
		if ( in_array( $t['status'], array( 'dropped', 'proposed', 'someday' ), true ) ) {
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
