<?php
/**
 * The action plan by weeks: a month (in the project's cycle) cut into working
 * weeks, Saturday to Friday, and every task in the week of its deadline — its
 * state on the card, not in a separate column. A week's header says how much is
 * done and how many hours it holds against the team's weekly capacity.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Weeks of a period: Saturday–Friday, clipped to the period's first and last day.
 *
 * @return array[] {n, from, to, label, days}
 */
function sap_weeks_of( $period, $project_id ) {
	list( $start, $end ) = sap_period_range( $period, $project_id );
	$out = array();
	$d   = $start;
	$n   = 0;
	while ( $d <= $end ) {
		// PHP: 6 = Saturday. The week runs to the next Friday (or the period's end).
		$to    = gmdate( 'Y-m-d', strtotime( $d . ' +' . ( ( 5 - (int) gmdate( 'w', strtotime( $d ) ) + 7 ) % 7 ) . ' days' ) );
		$to    = min( $to, $end );
		$out[] = array(
			'n'     => ++$n,
			'from'  => $d,
			'to'    => $to,
			'label' => 'هفته ' . sap_fa( $n ),
			'days'  => sap_jdate( $d, 'day' ) . ( $d !== $to ? ' تا ' . sap_jdate( $to, 'day' ) : '' ),
			'len'   => (int) round( ( strtotime( $to ) - strtotime( $d ) ) / DAY_IN_SECONDS ) + 1,
		);
		$d = gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) );
	}
	return $out;
}

/**
 * Tasks of a period placed in their weeks. A deadline before the month goes to
 * week 1 (it is overdue), after it to the last week; no deadline → «زمان‌بندی نشده».
 *
 * @return array {weeks: [week + tasks[]], none: tasks[]}
 */
function sap_weeks_place( $tasks, $period, $project_id ) {
	$weeks = sap_weeks_of( $period, $project_id );
	foreach ( $weeks as &$w ) {
		$w['tasks'] = array();
	}
	unset( $w );
	$none = array();
	$last = count( $weeks ) - 1;
	foreach ( $tasks as $t ) {
		$d = (string) $t['due_date'];
		if ( '' === $d ) {
			$none[] = $t;
			continue;
		}
		$i = $d < $weeks[0]['from'] ? 0 : $last;
		foreach ( $weeks as $k => $w ) {
			if ( $d >= $w['from'] && $d <= $w['to'] ) {
				$i = $k;
				break;
			}
		}
		$weeks[ $i ]['tasks'][] = $t;
	}
	// Open work first (overdue, then by deadline), finished work at the bottom.
	$order = function ( $a, $b ) {
		$da = 'done' === $a['status'] ? 1 : 0;
		$db = 'done' === $b['status'] ? 1 : 0;
		return array( $da, (string) ( $a['due_date'] ?: '9999' ), -$a['score'] ) <=> array( $db, (string) ( $b['due_date'] ?: '9999' ), -$b['score'] );
	};
	foreach ( $weeks as &$w ) {
		usort( $w['tasks'], $order );
	}
	unset( $w );
	usort( $none, $order );
	return array( 'weeks' => $weeks, 'none' => $none );
}

/**
 * Numbers of a list of tasks: total, done, open hours, overdue.
 */
function sap_weeks_stats( $tasks ) {
	$today = current_time( 'Y-m-d' );
	$s     = array( 'n' => 0, 'done' => 0, 'hours' => 0.0, 'late' => 0 );
	foreach ( $tasks as $t ) {
		++$s['n'];
		$s['hours'] += (float) $t['effort'];
		if ( 'done' === $t['status'] ) {
			++$s['done'];
		} elseif ( $t['due_date'] && $t['due_date'] < $today ) {
			++$s['late'];
		}
	}
	return $s;
}
