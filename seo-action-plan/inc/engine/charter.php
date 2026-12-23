<?php
/**
 * Project charter («شناسنامه پروژه»): what was contracted — length, goal, who
 * does each role, the checklists (services) this project works from, other
 * commitments, what the client hands over and what is out of scope.
 *
 * Every month the project manager ticks the items this month needs, sets a date
 * range, and each ticked item becomes one task of the action plan. Nothing is
 * guessed: a task is exactly the item of the checklist.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * The charter of a project (defaults filled).
 *
 * services: [{sid, name, done: item id => note (done before this contract)}]
 * made:     task id => {key, sid, service, phase, role, n} — the tasks made from it.
 */
function sap_charter( $project ) {
	$c = array_merge( array(
		'start'    => '',
		'months'   => 3,
		'goal'     => '',
		'out'      => '',
		'hours'    => 30,
		'uh'       => array(),
		'team'     => array(),
		'services' => array(),
		'extras'   => array(),
		'client'   => array(),
		'made'     => array(),
	), (array) ( $project['options']['charter'] ?? array() ) );
	return isset( $c['plan'] ) || isset( $c['created'] ) || isset( $c['qa'] ) ? sap_charter_from_plan( $c ) : $c;
}

/**
 * A charter saved before 0.48 kept the planner's interview and plan: only the
 * tasks really made from it are kept.
 */
function sap_charter_from_plan( $c ) {
	$plan = array_column( (array) ( $c['plan']['tasks'] ?? array() ), null, 'id' );
	$meta = (array) ( $c['created']['meta'] ?? array() );
	foreach ( (array) ( $c['created']['map'] ?? array() ) as $k => $tid ) {
		$t    = $plan[ $k ] ?? array();
		$keys = (array) ( $t['items'] ?? ( $meta[ $k ]['items'] ?? array() ) );
		foreach ( $keys as &$key ) {
			$i   = 0 === strpos( (string) $key, 'x:' ) ? (int) substr( $key, 2 ) : -1;
			$key = isset( $c['extras'][ $i ] ) ? sap_charter_extra_key( $c['extras'][ $i ]['t'] ) : (string) $key;
		}
		unset( $key );
		$sid = (string) ( $t['sid'] ?? strtok( (string) ( $keys[0] ?? '' ), ':' ) );
		$c['made'][ (int) $tid ] = array(
			'key'     => $keys,
			'sid'     => $sid,
			'service' => (string) ( $t['service'] ?? ( sap_service( $sid )['name'] ?? '' ) ),
			'phase'   => (string) ( $t['phase'] ?? '' ),
			'role'    => (string) ( $t['role'] ?? '' ),
			'n'       => (int) ( $t['n'] ?? 0 ),
		);
	}
	foreach ( $c['services'] as &$s ) {
		unset( $s['off'] );
	}
	unset( $s, $c['plan'], $c['created'], $c['qa'], $c['brief'] );
	return $c;
}

function sap_charter_put( $pid, $c ) {
	sap_project_set_option( $pid, 'charter', $c );
}

/**
 * Key of a commitment outside the checklists (stable while its title stays).
 */
function sap_charter_extra_key( $title ) {
	return 'x:' . substr( md5( sap_norm_text( (string) $title ) ), 0, 8 );
}

/**
 * Weekly hours one person gives this project (their own number, else the default).
 */
function sap_charter_person_hours( $c, $uid ) {
	$uh = (array) ( $c['uh'] ?? array() );
	return isset( $uh[ $uid ] ) ? (int) $uh[ $uid ] : (int) $c['hours'];
}

/**
 * People of the project with their weekly hours: uid => hours.
 */
function sap_charter_people( $c ) {
	$out = array();
	foreach ( array_unique( array_filter( array_map( 'absint', (array) $c['team'] ) ) ) as $uid ) {
		$out[ $uid ] = sap_charter_person_hours( $c, $uid );
	}
	return $out;
}

/**
 * Last day of the contract.
 */
function sap_charter_end( $c ) {
	return '' !== (string) $c['start'] ? gmdate( 'Y-m-d', strtotime( $c['start'] . ' +' . max( 1, (int) $c['months'] ) . ' months -1 day' ) ) : '';
}

/**
 * Save the contract form (the checklists have their own buttons).
 */
function sap_charter_save_form( $project, $f ) {
	$c           = sap_charter( $project );
	$c['start']  = (string) ( sap_parse_date( (string) ( $f['start'] ?? '' ) ) ?: $c['start'] );
	$c['months'] = max( 1, min( 36, (int) ( $f['months'] ?? $c['months'] ) ) );
	$c['goal']   = mb_substr( trim( sanitize_textarea_field( (string) ( $f['goal'] ?? '' ) ) ), 0, 1500 );
	$c['out']    = mb_substr( trim( sanitize_textarea_field( (string) ( $f['out'] ?? '' ) ) ), 0, 3000 );
	$c['hours']  = max( 5, min( 60, (int) ( $f['hours'] ?? $c['hours'] ) ) );
	$c['team']   = array();
	foreach ( (array) ( $f['team'] ?? array() ) as $role => $uid ) {
		if ( in_array( $role, sap_service_roles(), true ) && absint( $uid ) ) {
			$c['team'][ $role ] = absint( $uid );
		}
	}
	$c['uh'] = array();
	foreach ( array_unique( array_values( $c['team'] ) ) as $uid ) {
		$h               = (int) ( $f['uh'][ $uid ] ?? 0 );
		$c['uh'][ $uid ] = $h > 0 ? max( 1, min( 60, $h ) ) : (int) $c['hours'];
	}
	$c['extras'] = array();
	foreach ( preg_split( '/\n+/u', (string) ( $f['extras'] ?? '' ) ) as $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( '' !== $p[0] ) {
			$c['extras'][] = array( 't' => mb_substr( sanitize_text_field( $p[0] ), 0, 200 ), 'qty' => (int) sap_quality_num( $p[1] ?? '' ), 'unit' => sanitize_text_field( $p[2] ?? '' ), 'role' => sanitize_text_field( $p[3] ?? '' ) ?: 'مدیر پروژه' );
		}
	}
	$c['client'] = array();
	foreach ( preg_split( '/\n+/u', (string) ( $f['client'] ?? '' ) ) as $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( '' !== $p[0] ) {
			$c['client'][] = array( 't' => mb_substr( sanitize_text_field( $p[0] ), 0, 200 ), 'due' => (string) ( sap_parse_date( $p[1] ?? '' ) ?: '' ) );
		}
	}
	sap_charter_put( $project['id'], $c );
	return $c;
}

/**
 * Put a checklist on the project, or take it off (its tasks stay).
 *
 * @return string|WP_Error Message.
 */
function sap_charter_service( $project, $sid, $on ) {
	$c  = sap_charter( $project );
	$sv = sap_service( $sid );
	if ( $on && ! $sv ) {
		return new WP_Error( 'sap_charter', 'این چک‌لیست پیدا نشد.', array( 'status' => 404 ) );
	}
	$has = in_array( $sid, array_column( $c['services'], 'sid' ), true );
	if ( $on && ! $has ) {
		$c['services'][] = array( 'sid' => $sv['id'], 'name' => $sv['name'], 'done' => array() );
	} elseif ( ! $on ) {
		$c['services'] = array_values( array_filter( $c['services'], function ( $s ) use ( $sid ) {
			return $s['sid'] !== $sid;
		} ) );
	}
	sap_charter_put( $project['id'], $c );
	return $on ? sprintf( 'چک‌لیست «%s» به پروژه اضافه شد.', $sv['name'] ) : 'چک‌لیست از پروژه برداشته شد؛ کارهای ساخته‌شده می‌مانند.';
}

/**
 * Item notes → [text, checklist]: lines starting with «-», «•» or «*» are checklist rows.
 */
function sap_charter_split_notes( $notes ) {
	$text  = array();
	$check = array();
	foreach ( preg_split( '/\R/u', (string) $notes ) as $line ) {
		$line = trim( $line );
		if ( preg_match( '/^[-•*▪]\s*(.+)$/u', $line, $m ) ) {
			$check[] = mb_substr( trim( $m[1] ), 0, 240 );
		} elseif ( '' !== $line ) {
			$text[] = $line;
		}
	}
	return array( implode( "\n", $text ), array_slice( $check, 0, 40 ) );
}

/**
 * The checklists of the project, ready to tick.
 *
 * @return array[] {sid, name, phases: [{name, items: [{key, t, role, unit, min, rep, std, src, text, check[], n, prior}]}]}
 */
function sap_charter_lists( $c ) {
	$out = array();
	foreach ( $c['services'] as $s ) {
		$sv = sap_service( $s['sid'] );
		if ( ! $sv ) {
			continue;
		}
		$list = array( 'sid' => $sv['id'], 'name' => $sv['name'], 'phases' => array() );
		foreach ( $sv['phases'] as $ph ) {
			$items = array();
			foreach ( $ph['items'] as $it ) {
				list( $text, $check ) = sap_charter_split_notes( $it['notes'] );
				$items[] = array(
					'key'   => $sv['id'] . ':' . $it['id'],
					'text'  => $text,
					'check' => $check,
					'n'     => (int) ( $s['qty'][ $it['id'] ] ?? 0 ),
					'prior' => (string) ( $s['done'][ $it['id'] ] ?? '' ),
				) + $it + array( 'rep' => '', 'std' => '' );
			}
			if ( $items ) {
				$list['phases'][] = array( 'name' => $ph['name'], 'items' => $items );
			}
		}
		$out[] = $list;
	}
	if ( $c['extras'] ) {
		$items = array();
		foreach ( $c['extras'] as $x ) {
			$items[] = array( 'key' => sap_charter_extra_key( $x['t'] ), 't' => $x['t'], 'role' => $x['role'], 'unit' => $x['unit'], 'min' => $x['unit'] ? sap_service_unit_minutes( $x['unit'] ) : 120, 'rep' => '', 'std' => '', 'src' => '', 'text' => '', 'check' => array(), 'n' => (int) $x['qty'], 'prior' => '' );
		}
		$out[] = array( 'sid' => 'x', 'name' => 'تعهدات دیگر', 'phases' => array( array( 'name' => 'خارج از چک‌لیست', 'items' => $items ) ) );
	}
	return $out;
}

/**
 * Tasks made from each item that still exist (a deleted or dropped one frees the item).
 *
 * @return array key => [{id, period, status, n, title, due, open}] oldest first
 */
function sap_charter_history( $c ) {
	$out   = array();
	$tasks = sap_tasks_by_ids( array_keys( $c['made'] ) );
	foreach ( $c['made'] as $tid => $m ) {
		$t = $tasks[ $tid ] ?? null;
		if ( ! $t || 'dropped' === $t['status'] ) {
			continue;
		}
		foreach ( (array) $m['key'] as $key ) {
			$out[ $key ][] = array( 'id' => (int) $tid, 'period' => $t['period'], 'status' => $t['status'], 'n' => (int) $m['n'], 'title' => $t['title'], 'due' => $t['due_date'], 'untouched' => sap_charter_untouched( $t ) );
		}
	}
	foreach ( $out as &$list ) {
		usort( $list, function ( $a, $b ) {
			return strcmp( $a['period'], $b['period'] );
		} );
	}
	return $out;
}

/**
 * Nobody worked on the task yet: taking the item back may delete it.
 */
function sap_charter_untouched( $t ) {
	return in_array( $t['status'], array( 'inbox', 'next' ), true ) && ! $t['progress'] && ! (float) $t['spent'] && '' === (string) $t['started_at']
		&& ! array_filter( (array) $t['checklist'], function ( $i ) {
			return ! empty( $i['d'] );
		} );
}

/**
 * Work area of a role.
 */
function sap_charter_context( $role ) {
	$map = array( 'فنی' => 'technical', 'سئو' => 'onpage', 'محتوا' => 'content_new', 'طراح' => 'cro', 'ادمین' => 'content_update', 'مدیر پروژه' => 'management', 'کارفرما' => 'management' );
	return $map[ $role ] ?? 'management';
}

/**
 * Section of the action plan for a checklist (made when missing).
 */
function sap_charter_section( $pid, $name ) {
	$name = mb_substr( $name, 0, 40 );
	for ( $try = 0; $try < 2; $try++ ) {
		foreach ( sap_sections( sap_project( $pid ) ) as $k => $s ) {
			if ( $s['name'] === $name ) {
				return $k;
			}
		}
		sap_section_change( sap_project( $pid ), 'add', '', $name );
	}
	return '';
}

/**
 * Ticked items → tasks of the action plan, in the month of the range.
 *
 * @param array $picks [{key, n}]
 * @param array $a     start, end (dates), spread (deadlines across the range instead of
 *                     all on its last day), assignee (0: the person of the item's role).
 * @return array|WP_Error {n, skipped, msg, period}
 */
function sap_charter_add( $project, $picks, $a ) {
	$pid   = (int) $project['id'];
	$c     = sap_charter( $project );
	$start = (string) sap_parse_date( (string) ( $a['start'] ?? '' ) );
	$end   = (string) sap_parse_date( (string) ( $a['end'] ?? '' ) );
	if ( '' === $start || '' === $end || $end < $start ) {
		return new WP_Error( 'sap_charter', 'تاریخ شروع و پایان بازه را درست انتخاب کنید؛ پایان نباید قبل از شروع باشد.', array( 'status' => 400 ) );
	}
	// A deadline on Friday would move to Saturday, maybe into the next month: Thursday instead.
	$last  = 5 === (int) gmdate( 'w', strtotime( $end ) ) && $end > $start ? gmdate( 'Y-m-d', strtotime( $end . ' -1 day' ) ) : $end;
	$month = sap_period_of( sap_no_friday( $last ), $pid );
	$items = array();
	foreach ( sap_charter_lists( $c ) as $list ) {
		foreach ( $list['phases'] as $ph ) {
			foreach ( $ph['items'] as $it ) {
				$items[ $it['key'] ] = $it + array( 'sid' => $list['sid'], 'service' => $list['name'], 'phase' => $ph['name'] );
			}
		}
	}
	$hist    = sap_charter_history( $c );
	$todo    = array();
	$need    = array();
	$skipped = 0;
	foreach ( (array) $picks as $p ) {
		$key = (string) ( $p['key'] ?? '' );
		$it  = $items[ $key ] ?? null;
		if ( ! $it || isset( $todo[ $key ] ) ) {
			continue;
		}
		if ( in_array( $month, array_column( $hist[ $key ] ?? array(), 'period' ), true ) ) {
			++$skipped;
			continue;
		}
		$it['n'] = '' !== $it['unit'] ? min( 100000, (int) sap_quality_num( (string) ( $p['n'] ?? '' ) ) ) : 0;
		if ( '' !== $it['unit'] && $it['n'] < 1 ) {
			$need[] = '«' . $it['t'] . '»';
		}
		$it['hours']  = max( 0.25, round( max( 1, $it['n'] ) * $it['min'] / 60, 2 ) );
		$todo[ $key ] = $it;
	}
	if ( $need ) {
		return new WP_Error( 'sap_charter', 'تعداد این موارد را بنویسید: ' . implode( '، ', array_slice( $need, 0, 5 ) ), array( 'status' => 400 ) );
	}
	if ( ! $todo ) {
		return new WP_Error( 'sap_charter', $skipped ? 'همه این موارد از قبل در این ماه هستند.' : 'هیچ موردی تیک نخورده است.', array( 'status' => 400 ) );
	}
	$who   = absint( $a['assignee'] ?? 0 );
	$total = array_sum( array_column( $todo, 'hours' ) );
	$days  = (int) round( ( strtotime( $last ) - strtotime( $start ) ) / DAY_IN_SECONDS );
	$sum   = 0;
	$secs  = array();
	foreach ( $todo as $key => $it ) {
		$sum += $it['hours'];
		$due  = $last;
		if ( ! empty( $a['spread'] ) ) {
			$due = min( $last, gmdate( 'Y-m-d', strtotime( $start . ' +' . (int) round( $days * $sum / $total ) . ' days' ) ) );
		}
		$client = 'کارفرما' === $it['role'];
		$secs[ $it['service'] ] = $secs[ $it['service'] ] ?? sap_charter_section( $pid, $it['service'] );
		$std    = sap_standard_by_name( $it['std'] ); // The work checklist named on the item.
		$id     = sap_task_save( array(
			'project_id'   => $pid,
			'title'        => ( $client && false === mb_strpos( $it['t'], 'کارفرما' ) ? 'دریافت از کارفرما: ' : '' ) . $it['t'] . ( $it['n'] ? ' (' . sap_num( $it['n'] ) . ' ' . $it['unit'] . ')' : '' ),
			'notes'        => trim( $it['text'] . ( $it['src'] ? "\n\nمنبع:\n" . $it['src'] : '' ) . "\n\n(از چک‌لیست " . $it['service'] . '، ' . $it['phase'] . ')' ),
			'checklist'    => $std ? array() : array_map( function ( $x ) { // A work checklist carries the steps itself.
				return array( 't' => $x );
			}, $it['check'] ),
			'context'      => sap_charter_context( $it['role'] ),
			'section'      => $secs[ $it['service'] ],
			'assignee'     => $who ?: (int) ( $c['team'][ $client ? 'مدیر پروژه' : $it['role'] ] ?? 0 ),
			'period'       => $month,
			'start_date'   => $start,
			'due_date'     => $due,
			'effort'       => $it['hours'],
			'status'       => 'next',
			'source'       => 'charter',
			'needs_client' => $client ? 1 : 0,
		) );
		if ( ! $id ) {
			continue;
		}
		if ( $std ) {
			sap_work_apply( $id, $std['id'], max( 1, $it['n'] ) );
		}
		$c['made'][ $id ] = array( 'key' => array( $key ), 'sid' => $it['sid'], 'service' => $it['service'], 'phase' => $it['phase'], 'role' => $it['role'], 'n' => $it['n'] );
	}
	sap_charter_put( $pid, $c );
	return array( 'n' => count( $todo ), 'skipped' => $skipped, 'period' => $month, 'msg' => sprintf( '%s کار به اکشن پلن %s اضافه شد.', sap_num( count( $todo ) ), sap_period_label( $month ) ) . ( $skipped ? ' ' . sap_num( $skipped ) . ' مورد از قبل در این ماه بود.' : '' ) );
}

/**
 * Take a task of this month back (ticked by mistake), while nobody worked on it.
 *
 * @return string|WP_Error Message.
 */
function sap_charter_take_back( $project, $task_id ) {
	$c = sap_charter( $project );
	$t = isset( $c['made'][ $task_id ] ) ? sap_task( $task_id ) : null;
	if ( ! $t || (int) $t['project_id'] !== (int) $project['id'] ) {
		return new WP_Error( 'sap_charter', 'این کار پیدا نشد.', array( 'status' => 404 ) );
	}
	if ( ! sap_charter_untouched( $t ) ) {
		return new WP_Error( 'sap_charter', 'روی این کار اقدام شده؛ اگر لازم نیست از خود اکشن پلن کنارش بگذارید.', array( 'status' => 409 ) );
	}
	sap_task_delete( $task_id );
	unset( $c['made'][ $task_id ] );
	sap_charter_put( $project['id'], $c );
	return 'کار از اکشن پلن برداشته شد.';
}

/**
 * Where the contracted work stands: per checklist and per month, tasks done of
 * those added, what is late, and what the client still owes.
 *
 * @return array {services: [{name, n, done, late, pct}], months: [{period, n, done, late, pct, open[], more}], time_pct, risk[], client: [{t, due, done}], end}
 */
function sap_charter_progress( $project ) {
	$c      = sap_charter( $project );
	$tasks  = sap_tasks_by_ids( array_keys( $c['made'] ) );
	$today  = current_time( 'Y-m-d' );
	$now    = sap_period_current( $project['id'] );
	$by     = array();
	$months = array();
	$client = array();
	foreach ( $c['made'] as $tid => $m ) {
		$t = $tasks[ $tid ] ?? null;
		if ( ! $t || 'dropped' === $t['status'] ) {
			continue;
		}
		$done = 'done' === $t['status'];
		$late = ! $done && $t['due_date'] && $t['due_date'] < $today;
		$row  = array( 'n' => 0, 'done' => 0, 'late' => 0 );
		$by[ $m['service'] ]    = $by[ $m['service'] ] ?? array( 'name' => $m['service'] ) + $row;
		$months[ $t['period'] ] = $months[ $t['period'] ] ?? array( 'period' => $t['period'], 'open' => array() ) + $row;
		foreach ( array( &$by[ $m['service'] ], &$months[ $t['period'] ] ) as &$r ) {
			++$r['n'];
			$r['done'] += $done ? 1 : 0;
			$r['late'] += $late ? 1 : 0;
		}
		unset( $r );
		if ( ! $done ) {
			$months[ $t['period'] ]['open'][] = array( 'id' => (int) $tid, 't' => $t['title'], 'due' => $t['due_date'], 'late' => $late );
		}
		if ( 'کارفرما' === $m['role'] ) {
			$client[] = array( 't' => $t['title'], 'due' => $t['due_date'], 'done' => $done );
		}
	}
	ksort( $months );
	$risk = array();
	foreach ( $months as &$r ) {
		$r['pct'] = round( 100 * $r['done'] / $r['n'] );
		usort( $r['open'], function ( $a, $b ) {
			return strcmp( (string) $a['due'], (string) $b['due'] );
		} );
		$r['more'] = max( 0, count( $r['open'] ) - 6 );
		$r['open'] = array_slice( $r['open'], 0, 6 );
		if ( '' !== $r['period'] && $r['period'] < $now && $r['pct'] < 100 ) {
			$risk[] = sprintf( 'کارهای %s کامل نشده (%s از %s).', sap_period_label( $r['period'] ), sap_num( $r['done'] ), sap_num( $r['n'] ) );
		}
	}
	unset( $r );
	foreach ( $by as &$s ) {
		$s['pct'] = round( 100 * $s['done'] / $s['n'] );
	}
	unset( $s );
	foreach ( $c['client'] as $x ) {
		$client[] = array( 't' => $x['t'], 'due' => $x['due'], 'done' => false );
	}
	$time = 0;
	if ( '' !== (string) $c['start'] ) {
		$len  = max( 1, strtotime( sap_charter_end( $c ) ) - strtotime( $c['start'] ) );
		$time = max( 0, min( 100, round( 100 * ( strtotime( $today ) - strtotime( $c['start'] ) ) / $len ) ) );
	}
	return array( 'services' => array_values( $by ), 'months' => array_values( $months ), 'time_pct' => $time, 'risk' => $risk, 'client' => $client, 'end' => sap_charter_end( $c ) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/charter/(?P<project>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_plan',
		'callback'            => function ( WP_REST_Request $req ) {
			$p = sap_project( (int) $req['project'] );
			if ( ! $p ) {
				return new WP_Error( 'sap_charter', 'پروژه پیدا نشد.', array( 'status' => 404 ) );
			}
			sap_period_project( $p['id'] );
			$do = sanitize_key( (string) $req->get_param( 'do' ) );
			switch ( $do ) {
				case 'save':
					sap_charter_save_form( $p, (array) $req->get_param( 'charter' ) );
					return array( 'ok' => true, 'msg' => 'شناسنامه پروژه ذخیره شد.' );
				case 'attach':
				case 'detach':
					$r = sap_charter_service( $p, sanitize_key( (string) $req->get_param( 'sid' ) ), 'attach' === $do );
					break;
				case 'add':
					$r = sap_charter_add( $p, (array) $req->get_param( 'items' ), array(
						'start'    => $req->get_param( 'start' ),
						'end'      => $req->get_param( 'end' ),
						'spread'   => (bool) $req->get_param( 'spread' ),
						'assignee' => $req->get_param( 'assignee' ),
					) );
					break;
				case 'take_back':
					$r = sap_charter_take_back( $p, (int) $req->get_param( 'task' ) );
					break;
				default:
					$r = new WP_Error( 'sap_charter', 'درخواست نامعتبر.', array( 'status' => 400 ) );
			}
			return is_wp_error( $r ) ? $r : array( 'ok' => true ) + ( is_array( $r ) ? $r : array( 'msg' => $r ) );
		},
	) );
} );
