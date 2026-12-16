<?php
/**
 * Project charter («شناسنامه پروژه»): what was contracted, in numbers — length,
 * services (each with its checklist, minus what this project leaves out, plus
 * the counts), commitments outside the checklists, what the client delivers,
 * what is out of scope, and who does each role.
 *
 * The planner (the strongest connected AI model) reads the charter, asks the
 * questions this project needs answered (counts, sources, who does what), then
 * designs the tasks phase by phase: related items grouped into one task with a
 * checklist, counted work cut into weekly batches that fit the team's hours,
 * phases in order, every included item in exactly one task. The plan is shown
 * for review and only then made into tasks, week by week, with their people.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * The charter of a project (defaults filled).
 */
function sap_charter( $project ) {
	$c = (array) ( $project['options']['charter'] ?? array() );
	return array_merge( array(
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
		'qa'       => array(),
		'brief'    => array(),
		'plan'     => array(),
		'created'  => array(),
	), $c );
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
 * Team hours per week (the default for one person when nobody is set).
 */
function sap_charter_capacity( $c ) {
	return array_sum( sap_charter_people( $c ) ) ?: (int) $c['hours'];
}

/**
 * Weekly hours of the person who holds a role (the default when nobody does).
 */
function sap_charter_role_hours( $c, $role ) {
	$uid = absint( $c['team'][ $role ] ?? 0 );
	return $uid ? sap_charter_person_hours( $c, $uid ) : (int) $c['hours'];
}

function sap_charter_put( $pid, $c ) {
	sap_project_set_option( $pid, 'charter', $c );
}

/**
 * Last day of the contract.
 */
function sap_charter_end( $c ) {
	return '' !== (string) $c['start'] ? gmdate( 'Y-m-d', strtotime( $c['start'] . ' +' . max( 1, (int) $c['months'] ) . ' months -1 day' ) ) : '';
}

/**
 * Weeks of the contract.
 */
function sap_charter_weeks( $c ) {
	return '' !== (string) $c['start'] ? max( 1, (int) ceil( ( strtotime( sap_charter_end( $c ) ) - strtotime( $c['start'] ) + DAY_IN_SECONDS ) / ( 7 * DAY_IN_SECONDS ) ) ) : 4 * max( 1, (int) $c['months'] );
}

/**
 * Deadline of week n (Thursday-ish: the 6th day from the week's start, never a Friday).
 */
function sap_charter_week_due( $c, $n ) {
	$d = gmdate( 'Y-m-d', strtotime( $c['start'] . ' +' . ( 7 * ( max( 1, (int) $n ) - 1 ) + 5 ) . ' days' ) );
	$d = min( $d, sap_charter_end( $c ) );
	return 5 === (int) gmdate( 'w', strtotime( $d ) ) ? gmdate( 'Y-m-d', strtotime( $d . ' -1 day' ) ) : $d;
}

/**
 * Save the charter form.
 */
function sap_charter_save_form( $project, $f ) {
	$c          = sap_charter( $project );
	$c['start'] = (string) ( sap_parse_date( (string) ( $f['start'] ?? '' ) ) ?: $c['start'] );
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
	$svcs = array();
	$was  = array();
	foreach ( $c['services'] as $s ) {
		$was[ $s['sid'] ] = (array) ( $s['done'] ?? array() );
	}
	foreach ( (array) ( $f['services'] ?? array() ) as $s ) {
		$sv = sap_service( $s['sid'] ?? '' );
		if ( ! $sv ) {
			continue;
		}
		$ids  = array_keys( sap_service_items( $sv ) );
		$qty  = array();
		foreach ( (array) ( $s['qty'] ?? array() ) as $iid => $n ) {
			if ( in_array( $iid, $ids, true ) && (int) sap_quality_num( (string) $n ) > 0 ) {
				$qty[ $iid ] = (int) sap_quality_num( (string) $n );
			}
		}
		// Done before this contract: kept out of the plan (the note says how we know).
		$done = array();
		foreach ( (array) ( $s['done'] ?? array() ) as $k => $v ) {
			$iid = is_int( $k ) ? (string) $v : (string) $k; // A list of ids, or id => note.
			if ( in_array( $iid, $ids, true ) ) {
				$note         = is_int( $k ) ? '' : trim( sanitize_text_field( (string) $v ) );
				$done[ $iid ] = mb_substr( (string) ( $was[ $sv['id'] ][ $iid ] ?? ( '' !== $note ? $note : 'دستی' ) ), 0, 200 );
			}
		}
		$svcs[] = array( 'sid' => $sv['id'], 'name' => $sv['name'], 'off' => array_values( array_intersect( (array) ( $s['off'] ?? array() ), $ids ) ), 'qty' => $qty, 'done' => $done );
	}
	$c['services'] = $svcs;
	$c['extras']   = array();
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
 * Everything the charter includes, flat: [{key, sid, service, phase, pi, t, role, notes, src, unit, qty, min, hours}].
 */
function sap_charter_scope( $c ) {
	$out = array();
	foreach ( $c['services'] as $s ) {
		$sv = sap_service( $s['sid'] );
		if ( ! $sv ) {
			continue;
		}
		foreach ( sap_service_items( $sv ) as $iid => $it ) {
			if ( in_array( $iid, (array) $s['off'], true ) || isset( $s['done'][ $iid ] ) ) {
				continue;
			}
			$fixed = preg_match( '/(\d+)/u', sap_quality_num( $it['t'] ), $m ) ? (int) $m[1] : 0;
			$qty   = '' !== $it['unit'] ? ( (int) ( $s['qty'][ $iid ] ?? 0 ) ?: $fixed ) : 0;
			$rep   = (string) ( $it['rep'] ?? '' );
			$once  = round( ( $qty ? $qty * $it['min'] : $it['min'] ) / 60, 2 ); // One month of it when monthly.
			$out[] = array(
				'key'     => $s['sid'] . ':' . $iid,
				'sid'     => $s['sid'],
				'service' => $sv['name'],
				'phase'   => $it['phase'],
				'pi'      => $it['pi'],
				't'       => $it['t'],
				'role'    => $it['role'],
				'notes'   => $it['notes'],
				'src'     => $it['src'],
				'unit'    => $it['unit'],
				'qty'     => $qty,
				'min'     => (int) $it['min'],
				'rep'     => $rep,
				'std'     => (string) ( $it['std'] ?? '' ),
				'once'    => $once,
				'hours'   => $rep ? round( $once * max( 1, (int) $c['months'] ), 2 ) : $once,
			);
		}
	}
	foreach ( $c['extras'] as $i => $x ) {
		$min   = $x['unit'] ? sap_service_unit_minutes( $x['unit'] ) : 120;
		$h     = round( ( $x['qty'] ? $x['qty'] * $min : $min ) / 60, 2 );
		$out[] = array( 'key' => 'x:' . $i, 'sid' => 'x', 'service' => 'خارج از چک‌لیست', 'phase' => 'تعهدات دیگر', 'pi' => 99, 't' => $x['t'], 'role' => $x['role'], 'notes' => '', 'src' => '', 'unit' => $x['unit'], 'qty' => $x['qty'], 'min' => $min, 'rep' => '', 'std' => '', 'once' => $h, 'hours' => $h );
	}
	return $out;
}

/**
 * Items of the chosen services already done before this contract (out of the plan).
 *
 * @return array[] {key, sid, iid, t, service, phase, note}
 */
function sap_charter_prior( $c ) {
	$out = array();
	foreach ( $c['services'] as $s ) {
		$sv = sap_service( $s['sid'] );
		if ( ! $sv || empty( $s['done'] ) ) {
			continue;
		}
		foreach ( sap_service_items( $sv ) as $iid => $it ) {
			if ( isset( $s['done'][ $iid ] ) && ! in_array( $iid, (array) $s['off'], true ) ) {
				$out[] = array( 'key' => $s['sid'] . ':' . $iid, 'sid' => $s['sid'], 'iid' => $iid, 't' => $it['t'], 'service' => $sv['name'], 'phase' => $it['phase'], 'note' => (string) $s['done'][ $iid ] );
			}
		}
	}
	return $out;
}

/**
 * Mark items done before this contract: key («sid:iid») => note.
 */
function sap_charter_mark_prior( $project, $marks ) {
	$c = sap_charter( $project );
	$n = 0;
	foreach ( $c['services'] as &$s ) {
		foreach ( (array) $marks as $key => $note ) {
			list( $sid, $iid ) = array_pad( explode( ':', (string) $key, 2 ), 2, '' );
			if ( $sid === $s['sid'] && '' !== $iid && ! isset( $s['done'][ $iid ] ) ) {
				$s['done'][ $iid ] = mb_substr( sanitize_text_field( (string) $note ) ?: 'دستی', 0, 200 );
				++$n;
			}
		}
	}
	unset( $s );
	sap_charter_put( $project['id'], $c );
	return $n;
}

/**
 * Words of a title for matching (no small joining words, digits normalised).
 */
function sap_charter_words( $t ) {
	$t    = mb_strtolower( str_replace( array( "\u{200C}", 'ي', 'ك' ), array( '', 'ی', 'ک' ), sap_quality_num( (string) $t ) ) );
	$stop = array( 'و', 'در', 'به', 'از', 'با', 'برای', 'ها', 'های', 'را', 'که', 'یک', 'این', 'آن', 'هر', 'تا', 'یا', 'سایت', 'کار', 'انجام' );
	$out  = array();
	foreach ( preg_split( '/[^\p{L}\p{N}]+/u', $t, -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		$w = preg_replace( '/(ها|های)$/u', '', $w );
		if ( mb_strlen( $w ) > 1 && ! in_array( $w, $stop, true ) ) {
			$out[ $w ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * The project's own tasks (not made from the charter) that look like an item of
 * the chosen services: a done one means the item was done before; an open one
 * means it already has a task. Monthly items are left out (they repeat).
 *
 * @return array[] {key, t, why, task, status}
 */
function sap_charter_match( $project ) {
	$c     = sap_charter( $project );
	$made  = array_flip( array_map( 'intval', (array) ( $c['created']['map'] ?? array() ) ) );
	$tasks = array();
	foreach ( sap_tasks( array( 'project_id' => $project['id'] ) ) as $t ) {
		if ( ! isset( $made[ (int) $t['id'] ] ) && 'dropped' !== $t['status'] && 'charter' !== $t['source'] ) {
			$tasks[] = array( 'id' => (int) $t['id'], 'title' => $t['title'], 'status' => $t['status'], 'w' => sap_charter_words( $t['title'] ) );
		}
	}
	$out = array();
	foreach ( sap_charter_scope( $c ) as $x ) {
		if ( '' !== $x['rep'] || 'x' === $x['sid'] ) {
			continue;
		}
		$iw   = sap_charter_words( $x['t'] );
		$best = null;
		$bs   = 0;
		foreach ( $tasks as $t ) {
			$common = count( array_intersect( $iw, $t['w'] ) );
			$score  = $common / max( 1, min( count( $iw ), count( $t['w'] ) ) );
			if ( $common >= 2 && $score >= 0.6 && ( $score > $bs || ( $score === $bs && 'done' === $t['status'] ) ) ) {
				$best = $t;
				$bs   = $score;
			}
		}
		if ( $best ) {
			$done  = 'done' === $best['status'];
			$out[] = array( 'key' => $x['key'], 't' => $x['t'], 'why' => ( $done ? 'انجام شده در کار «' : 'کار باز دارد: «' ) . $best['title'] . '»', 'task' => $best['id'], 'status' => $best['status'] );
		}
	}
	return $out;
}

/**
 * Counted items still missing their count (the planner must not guess them).
 */
function sap_charter_missing_qty( $c ) {
	return array_values( array_filter( sap_charter_scope( $c ), function ( $x ) {
		return '' !== $x['unit'] && ! $x['qty'];
	} ) );
}

/**
 * The first round of the interview: what any project needs answered before it
 * is planned — where the site stands, what was done before, how success is
 * measured, what comes first, access, the client, the competition.
 */
function sap_charter_base_questions( $c ) {
	$q = array(
		array( 'id' => 'b:state', 'q' => 'سایت الان در چه وضعیتی است؟', 'why' => 'برنامه سایتی که تازه راه می‌افتد با سایتی که ترافیک دارد فرق می‌کند.', 'kind' => 'choice', 'options' => array( 'هنوز راه نیفتاده', 'تازه راه افتاده (زیر ۶ ماه)', 'فعال با ترافیک کم', 'فعال با ترافیک خوب' ), 'ph' => 'پلتفرم، تعداد صفحه یا محصول، ترافیک ماهانه تقریبی' ),
		array( 'id' => 'b:before', 'q' => 'قبلاً روی سئوی این سایت کار شده؟', 'why' => 'کارهای انجام‌شده دوباره برنامه‌ریزی نمی‌شوند.', 'kind' => 'choice', 'options' => array( 'نه، از صفر شروع می‌کنیم', 'بله، خود کارفرما', 'بله، تیم یا آژانس دیگری', 'بله، خودمان قبلاً' ), 'ph' => 'چه کارهایی و تا کجا؟ مثلاً: تحقیق کلمات و سئوی فنی انجام شده، محتوا نه' ),
		array( 'id' => 'b:kpi', 'q' => 'موفقیت این پروژه را با چه می‌سنجیم؟', 'why' => 'اولویت کارها از معیار موفقیت می‌آید.', 'kind' => 'choice', 'multi' => true, 'options' => array( 'ترافیک ارگانیک', 'رتبه کلمات قرارداد', 'فروش یا لید', 'تحویل کامل کارهای قرارداد' ), 'ph' => 'عدد هدف، مثلاً: ۲ برابر شدن ترافیک تا ماه ششم' ),
		array( 'id' => 'b:prio', 'q' => 'چه چیزی باید زودتر انجام شود؟', 'why' => 'کارهای فوری در هفته‌های اول می‌آیند.', 'kind' => 'text', 'ph' => 'مثلاً: صفحات دسته کفش قبل از کمپین عید؛ رفع خطاهای ایندکس' ),
		array( 'id' => 'b:access', 'q' => 'به چه چیزهایی دسترسی داریم؟', 'why' => 'کاری که دسترسی‌اش نیست، منتظر کارفرما می‌ماند.', 'kind' => 'choice', 'multi' => true, 'options' => array( 'پیشخوان سایت', 'هاست', 'سرچ کنسول', 'آنالیتیکس' ), 'ph' => '' ),
		array( 'id' => 'b:client', 'q' => 'کارفرما چقدر سریع جواب می‌دهد و محتوا یا اطلاعات تحویل می‌دهد؟', 'why' => 'کارهای وابسته به کارفرما با فاصله زمانی چیده می‌شوند.', 'kind' => 'choice', 'options' => array( 'سریع', 'معمولی', 'کند؛ با تأخیر حساب کنیم' ), 'ph' => '' ),
		array( 'id' => 'b:comp', 'q' => 'رقبای اصلی و کلمات مهم کارفرما؟', 'why' => 'تحقیق و محتوا از همین‌جا شروع می‌شود.', 'kind' => 'text', 'ph' => 'دامنه رقبا و چند کلمه اصلی' ),
	);
	if ( '' === trim( (string) $c['goal'] ) ) {
		array_unshift( $q, array( 'id' => 'b:goal', 'q' => 'کارفرما تا پایان قرارداد دقیقاً چه نتیجه‌ای می‌خواهد؟', 'why' => 'همه برنامه در خدمت همین هدف است.', 'kind' => 'text', 'ph' => 'با عدد و تاریخ' ) );
	}
	return $q;
}

/**
 * One round of the planner's interview. First round: the fixed questions every
 * project needs. Then the AI reads the charter, the answers so far, the items
 * already marked done and the project's own tasks; it says what it understood,
 * asks the next questions that change the plan, points to items that look done
 * already, gives its advice, and says when it knows enough.
 *
 * @return array|WP_Error {questions[{id, q, why, kind, options, multi, ph}], understanding, tips[], already[{key, t, why}], ready, round}
 */
function sap_charter_questions( $project ) {
	$c   = sap_charter( $project );
	$out = array();
	if ( '' === (string) $c['start'] || ! $c['services'] ) {
		return new WP_Error( 'sap_charter', 'اول تاریخ شروع، مدت و دست‌کم یک خدمت را در شناسنامه ثبت و ذخیره کنید.' );
	}
	$asked = array();
	foreach ( (array) $c['qa'] as $x ) {
		$asked[ $x['id'] ] = true;
	}
	$scope = sap_charter_scope( $c );
	$roles = array();
	foreach ( $scope as $x ) {
		$roles[ $x['role'] ] = true;
	}
	foreach ( array_keys( $roles ) as $r ) {
		if ( 'کارفرما' !== $r && empty( $c['team'][ $r ] ) ) {
			$out[] = array( 'id' => 'role:' . $r, 'q' => 'چه کسی کارهای نقش «' . $r . '» را انجام می‌دهد؟', 'why' => 'بدون مسئول، کارها واگذار نمی‌شوند. (در بخش «تیم پروژه» انتخاب کنید)', 'kind' => 'info' );
		}
	}
	foreach ( sap_charter_missing_qty( $c ) as $x ) {
		$out[] = array( 'id' => 'qty:' . $x['key'], 'q' => '«' . $x['t'] . '»: ' . ( '' !== $x['rep'] ? 'در هر ماه چند ' : 'چند ' ) . $x['unit'] . '؟', 'why' => 'کارهای شمارشی بدون تعداد برنامه‌ریزی نمی‌شوند.', 'kind' => 'number' );
	}
	// Items that look done, by the project's own tasks (no AI needed).
	$prior   = array_flip( array_column( sap_charter_prior( $c ), 'key' ) );
	$already = array();
	foreach ( sap_charter_match( $project ) as $m ) {
		$already[ $m['key'] ] = array( 'key' => $m['key'], 't' => $m['t'], 'why' => $m['why'] );
	}
	$res = array( 'understanding' => (string) ( $c['brief']['summary'] ?? '' ), 'tips' => (array) ( $c['brief']['tips'] ?? array() ), 'ready' => false, 'round' => (int) ( $c['brief']['round'] ?? 0 ) + 1 );
	$base = array_values( array_filter( sap_charter_base_questions( $c ), function ( $q ) use ( $asked ) {
		return ! isset( $asked[ $q['id'] ] );
	} ) );
	if ( $base && (int) ( $c['brief']['round'] ?? 0 ) < 1 ) {
		// First round: the fixed questions, no AI call yet.
		return $res + array( 'questions' => array_merge( $out, $base ), 'already' => array_values( $already ) );
	}
	if ( ! sap_ai_connected() ) {
		$res['ready'] = ! $out;
		return $res + array( 'questions' => $out, 'already' => array_values( $already ) );
	}
	$items = array_map( function ( $x ) {
		return array( 'id' => $x['key'], 'service' => $x['service'], 'phase' => $x['phase'], 'task' => $x['t'], 'role' => $x['role'], 'unit' => $x['unit'], 'count' => $x['qty'], 'monthly' => '' !== $x['rep'] );
	}, $scope );
	$own = array();
	foreach ( sap_tasks( array( 'project_id' => $project['id'] ) ) as $t ) {
		if ( 'charter' !== $t['source'] && 'dropped' !== $t['status'] ) {
			$own[] = array( 'title' => $t['title'], 'status' => $t['status'] );
		}
	}
	$str    = array( 'type' => 'string' );
	$schema = sap_ai_obj( array(
		'understanding' => $str,
		'ready'         => array( 'type' => 'boolean' ),
		'questions'     => array( 'type' => 'array', 'items' => sap_ai_obj( array(
			'id'      => $str,
			'q'       => $str,
			'why'     => $str,
			'kind'    => array( 'type' => 'string', 'enum' => array( 'number', 'text', 'choice' ) ),
			'options' => array( 'type' => 'array', 'items' => $str ),
		) ) ),
		'already'       => array( 'type' => 'array', 'items' => sap_ai_obj( array( 'id' => $str, 'why' => $str ) ) ),
		'tips'          => array( 'type' => 'array', 'items' => $str ),
	) );
	$system = 'تو مدیر پروژه ارشد یک آژانس سئو و دیجیتال مارکتینگ هستی. قبل از برنامه‌ریزی، مثل یک مشاور باتجربه با مدیر پروژه گفت‌وگو می‌کنی تا پروژه را عمیق بفهمی: هدف واقعی و عددی، وضعیت فعلی سایت، کارهایی که قبلاً انجام شده و کیفیتشان، منابع و دسترسی‌ها، محدودیت‌ها، اولویت‌ها، ریسک‌ها و رقبا. سؤال‌هایت دقیق، کوتاه و مخصوص همین پروژه است؛ سؤال کلی و کتابی نمی‌پرسی. فارسی روان با نیم‌فاصله درست.';
	$input  = wp_json_encode( array(
		'project'        => $project['name'],
		'site'           => (string) ( $project['site_url'] ?? '' ),
		'start'          => $c['start'],
		'months'         => (int) $c['months'],
		'goal'           => $c['goal'],
		'out_of_scope'   => $c['out'],
		'client_gives'   => $c['client'],
		'team_hours_per_week_by_role' => sap_charter_roles_hours( $c ),
		'scope'          => array_slice( $items, 0, 300 ),
		'already_done'   => array_map( function ( $x ) {
			return $x['t'] . ' (' . $x['note'] . ')';
		}, sap_charter_prior( $c ) ),
		'project_tasks'  => array_slice( $own, 0, 150 ),
		'answers'        => array_map( function ( $x ) {
			return array( 'q' => $x['q'] ?: $x['id'], 'a' => $x['a'] );
		}, (array) $c['qa'] ),
		'round'          => $res['round'],
	), JSON_UNESCAPED_UNICODE );
	$task = "این دور " . $res['round'] . " گفت‌وگو است. جواب‌های قبلی (answers)، کارهای موجود پروژه (project_tasks) و آیتم‌های قرارداد (scope) را بخوان و:\n"
		. "- understanding: ۳ تا ۶ جمله: برداشتت از پروژه تا این لحظه (هدف، وضعیت، کارهای قبلی، مسیر پیشنهادی). اگر چیزی مبهم است بگو.\n"
		. "- questions: حداکثر ۶ سؤال تازه که جوابشان ترتیب، حجم یا زمان کارها را عوض می‌کند. عمیق‌تر شو: اگر گفته شده قبلاً کار شده، بپرس دقیقاً کدام کارها و با چه کیفیتی (مثلاً «فایل تحقیق کلمات موجود است؟ چند کلمه؟»). اگر سایت ترافیک دارد، بپرس کدام صفحات و دسته‌ها مهم‌ترند. برای آیتم‌های scope که معلوم نیست لازم‌اند یا نه، بپرس. وقتی چند گزینه روشن هست kind = choice با options (۲ تا ۵ گزینه کوتاه). id هر سؤال یک شناسه کوتاه انگلیسی یکتا با پیشوند «ai:». سؤال جواب‌داده را دوباره نپرس.\n"
		. "- already: آیتم‌هایی از scope (id دقیق آیتم) که طبق جواب‌ها یا project_tasks به احتمال زیاد قبلاً انجام شده‌اند، با why یک‌جمله‌ای و مدرک. فقط با مدرک.\n"
		. "- tips: ۲ تا ۶ پیشنهاد مشخص برای همین پروژه: از کجا شروع شود، چه چیزی اولویت دارد، کدام آیتم لازم نیست یا جا افتاده، ریسک‌ها.\n"
		. "- ready: اگر برای ساخت برنامه دقیق اطلاعات کافی هست true (معمولاً بعد از ۲ یا ۳ دور)؛ در این صورت questions می‌تواند خالی باشد.";
	$r = sap_ai_request( $system, $task . "\n\n" . $input, $schema, array( 'purpose' => 'plan', 'max_tokens' => 4000, 'effort' => 'medium' ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$keys = array_flip( array_column( $scope, 'key' ) );
	$t_of = array_column( $scope, 't', 'key' );
	foreach ( (array) ( $r['already'] ?? array() ) as $a ) {
		$k = sanitize_text_field( (string) ( $a['id'] ?? '' ) );
		if ( isset( $keys[ $k ] ) && ! isset( $prior[ $k ] ) && ! isset( $already[ $k ] ) ) {
			$already[ $k ] = array( 'key' => $k, 't' => $t_of[ $k ], 'why' => sanitize_text_field( (string) ( $a['why'] ?? '' ) ) );
		}
	}
	foreach ( (array) ( $r['questions'] ?? array() ) as $q ) {
		$id = sanitize_text_field( (string) ( $q['id'] ?? '' ) );
		$id = 0 === strpos( $id, 'ai:' ) ? $id : 'ai:' . $id;
		if ( 'ai:' === $id || isset( $asked[ $id ] ) || '' === trim( (string) ( $q['q'] ?? '' ) ) ) {
			continue;
		}
		$kind  = in_array( $q['kind'] ?? '', array( 'number', 'choice' ), true ) ? $q['kind'] : 'text';
		$opts  = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $q['options'] ?? array() ) ), 'strlen' ) ), 0, 5 );
		$out[] = array( 'id' => $id, 'q' => sanitize_text_field( (string) $q['q'] ), 'why' => sanitize_text_field( (string) ( $q['why'] ?? '' ) ), 'kind' => 'choice' === $kind && ! $opts ? 'text' : $kind, 'options' => $opts, 'ph' => 'choice' === $kind ? 'توضیح بیشتر (اختیاری)' : '' );
	}
	$res['understanding'] = trim( sanitize_textarea_field( (string) ( $r['understanding'] ?? '' ) ) );
	$res['tips']          = array_slice( array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $r['tips'] ?? array() ) ), 'strlen' ) ), 0, 6 );
	$res['ready']         = ! empty( $r['ready'] ) || ! array_filter( $out, function ( $q ) {
		return 'info' !== $q['kind'];
	} );
	$c['brief'] = array( 'summary' => $res['understanding'], 'tips' => $res['tips'], 'round' => $res['round'], 'ready' => $res['ready'], 'at' => sap_now() );
	sap_charter_put( $project['id'], $c );
	return $res + array( 'questions' => $out, 'already' => array_values( $already ) );
}

/**
 * Store answers: a count answer fills the item's count in the charter.
 */
function sap_charter_answer( $project, $answers, $round = 0 ) {
	$c  = sap_charter( $project );
	if ( $round > (int) ( $c['brief']['round'] ?? 0 ) ) {
		$c['brief']['round'] = (int) $round; // A round answered (even skipped) is not asked again.
	}
	$qa = array();
	foreach ( (array) $c['qa'] as $x ) {
		$qa[ $x['id'] ] = $x;
	}
	foreach ( (array) $answers as $a ) {
		$id = sanitize_text_field( (string) ( $a['id'] ?? '' ) );
		$v  = trim( sanitize_textarea_field( (string) ( $a['a'] ?? '' ) ) );
		if ( '' === $id || '' === $v ) {
			continue;
		}
		$qa[ $id ] = array( 'id' => $id, 'q' => sanitize_text_field( (string) ( $a['q'] ?? '' ) ), 'a' => mb_substr( $v, 0, 1000 ) );
		if ( 0 === strpos( $id, 'qty:' ) && (int) sap_quality_num( $v ) > 0 ) {
			list( $sid, $iid ) = array_pad( explode( ':', substr( $id, 4 ), 2 ), 2, '' );
			foreach ( $c['services'] as &$s ) {
				if ( $s['sid'] === $sid ) {
					$s['qty'][ $iid ] = (int) sap_quality_num( $v );
				}
			}
			unset( $s );
		}
	}
	$c['qa'] = array_values( $qa );
	sap_charter_put( $project['id'], $c );
	return $c;
}

/**
 * Phases in order with their weeks: each phase gets a window proportional to its
 * hours against the team's weekly capacity, one after another.
 *
 * @return array[] {key, service, phase, items[], hours, from, to}
 */
function sap_charter_phases( $c ) {
	$groups = array();
	foreach ( sap_charter_scope( $c ) as $x ) {
		if ( '' !== $x['rep'] ) {
			continue; // Monthly work is laid out month by month, not as a phase.
		}
		$k = $x['sid'] . '|' . $x['pi'];
		if ( ! isset( $groups[ $k ] ) ) {
			$groups[ $k ] = array( 'key' => $k, 'service' => $x['service'], 'phase' => $x['phase'], 'pi' => $x['pi'], 'items' => array(), 'hours' => 0 );
		}
		$groups[ $k ]['items'][] = $x;
		$groups[ $k ]['hours']  += $x['hours'];
	}
	$weeks = sap_charter_weeks( $c );
	$cap   = max( 1, sap_charter_capacity( $c ) );
	// Services run side by side; phases of a service one after another.
	$by_service = array();
	foreach ( $groups as $g ) {
		$by_service[ $g['service'] ][] = $g;
	}
	$out = array();
	$all = max( 1, array_sum( array_column( $groups, 'hours' ) ) );
	foreach ( $by_service as $list ) {
		usort( $list, function ( $a, $b ) {
			return $a['pi'] <=> $b['pi'];
		} );
		$total = array_sum( array_column( $list, 'hours' ) );
		// Services run side by side and share the team in proportion to their work.
		$need  = max( 1, $total / max( 1, $cap * $total / $all ) ); // Weeks this service needs.
		$scale = min( 1, $weeks / $need );
		$w     = 1.0;
		foreach ( $list as $g ) {
			$len      = max( 1, ( $g['hours'] / max( 1, $total ) ) * min( $weeks, $need ) );
			$g['from'] = min( $weeks, (int) floor( $w ) );
			$g['to']   = min( $weeks, max( $g['from'], (int) ceil( $w + $len - 1 ) ) );
			$g['over'] = $scale < 1;
			$w        += $len;
			$out[]     = $g;
		}
	}
	return $out;
}

/**
 * The planner, one phase at a time (the browser calls again until done): the AI
 * designs the phase's tasks; the server checks them and keeps the preview.
 *
 * @return array|WP_Error {done, step, of, msg}
 */
function sap_charter_plan_step( $project, $step ) {
	$c      = sap_charter( $project );
	$phases = sap_charter_phases( $c );
	if ( ! sap_charter_scope( $c ) ) {
		return new WP_Error( 'sap_charter', 'شناسنامه هنوز آیتمی ندارد.' );
	}
	$miss = sap_charter_missing_qty( $c );
	if ( $miss ) {
		return new WP_Error( 'sap_charter', 'تعداد این موارد هنوز مشخص نیست: ' . implode( '، ', array_map( function ( $x ) {
			return '«' . $x['t'] . '»';
		}, array_slice( $miss, 0, 5 ) ) ) . '. اول به سؤال‌های برنامه‌ریز جواب بدهید.' );
	}
	if ( 0 === (int) $step ) {
		$c['plan'] = array( 'tasks' => array(), 'warnings' => array(), 'at' => sap_now() );
		$weeks     = sap_charter_weeks( $c );
		$hours     = array_sum( array_column( sap_charter_scope( $c ), 'hours' ) );
		$cap       = max( 1, sap_charter_capacity( $c ) ) * $weeks;
		if ( $hours > $cap ) {
			$c['plan']['warnings'][] = sprintf( 'کل کار حدود %s ساعت است ولی ظرفیت تیم در %s هفته حدود %s ساعت است؛ یا نفر اضافه شود، یا مدت بیشتر شود، یا بخشی از کار خارج شود.', sap_num( round( $hours ) ), sap_num( $weeks ), sap_num( $cap ) );
		}
		// Monthly work: laid out by rule (no AI), one task per month or per week of the month.
		$c['plan']['tasks'] = sap_charter_monthly_tasks( $c );
		if ( ! $phases ) {
			sap_charter_put( $project['id'], $c );
			return array( 'done' => true, 'step' => 1, 'of' => 1, 'msg' => 'برنامه ماهانه آماده است.' );
		}
	}
	$g = $phases[ (int) $step ] ?? null;
	if ( ! $g ) {
		return array( 'done' => true, 'step' => (int) $step, 'of' => count( $phases ), 'msg' => 'برنامه آماده است.' );
	}
	$str    = array( 'type' => 'string' );
	$schema = sap_ai_obj( array(
		'tasks'    => array( 'type' => 'array', 'items' => sap_ai_obj( array(
			'title'     => $str,
			'items'     => array( 'type' => 'array', 'items' => $str ),
			'checklist' => array( 'type' => 'array', 'items' => $str ),
			'notes'     => $str,
			'role'      => $str,
			'hours'     => array( 'type' => 'number' ),
			'week'      => array( 'type' => 'integer' ),
		) ) ),
		'warnings' => array( 'type' => 'array', 'items' => $str ),
	) );
	$system = 'تو مدیر پروژه ارشد یک آژانس دیجیتال مارکتینگ هستی و چک‌لیست قرارداد را به کارهای هفتگی دقیق، شفاف، قابل اندازه‌گیری و شدنی تبدیل می‌کنی. فارسی دقیق با نیم‌فاصله درست؛ بدون کلی‌گویی.';
	$input  = wp_json_encode( array(
		'project'   => $project['name'],
		'service'   => $g['service'],
		'phase'     => $g['phase'],
		'weeks'     => array( 'from' => $g['from'], 'to' => $g['to'], 'contract_weeks' => sap_charter_weeks( $c ) ),
		'hours_per_week_by_role' => sap_charter_roles_hours( $c ),
		'items'     => array_map( function ( $x ) {
			return array( 'id' => $x['key'], 'task' => $x['t'], 'role' => $x['role'], 'notes' => $x['notes'], 'unit' => $x['unit'], 'count' => $x['qty'], 'minutes_each' => $x['min'], 'hours' => $x['hours'] );
		}, $g['items'] ),
		'answers'   => $c['qa'],
		'goal'      => $c['goal'],
		'brief'     => array( 'understanding' => (string) ( $c['brief']['summary'] ?? '' ), 'advice' => (array) ( $c['brief']['tips'] ?? array() ) ),
		'already_done' => array_column( sap_charter_prior( $c ), 't' ),
	), JSON_UNESCAPED_UNICODE );
	$task = "کارهای این فاز را طراحی کن:\n- هر آیتم دقیقاً در یک کار بیاید (id آیتم‌ها در items).\n- آیتم‌های کوچک و هم‌نقشِ مرتبط را در یک کار با checklist جمع کن (هر آیتم یک ردیف چک‌لیست با خروجی مشخص)؛ آیتم بزرگ کار جدا شود.\n- کار شمارشی (count > 0) را به دسته‌های هفتگی بشکن که با ساعت هفتگی نفرِ همان نقش (hours_per_week_by_role) جور باشد (hours ≈ count × minutes_each / 60)، هر دسته یک کار با تعداد دقیق در عنوان، مثلاً «آپلود ۱۵۰ محصول دسته کفش (دسته ۲ از ۴)».\n- عنوان: فعل + موضوع مشخص + تعداد یا صفحه؛ هیچ عنوان کلی مثل «بررسی سایت» یا «انجام تغییرات لازم».\n- notes: ۱ تا ۳ جمله: هدف، خروجی و معیار تحویل.\n- role: یکی از نقش‌های آیتم‌ها (کارهای «کارفرما» یعنی چیزی که کارفرما باید تحویل بدهد).\n- week بین weeks.from و weeks.to، به ترتیب منطقی انجام.\n- warnings: اگر این فاز در هفته‌هایش جا نمی‌شود یا وابستگی خطرناکی دارد، یک جمله.\n- برداشت و پیشنهادهای brief و جواب‌ها را در ترتیب و اولویت کارها به کار ببر؛ آیتم‌های already_done انجام شده‌اند و پیش‌نیاز آماده حساب می‌شوند.";
	$r = sap_ai_request( $system, $task . "\n\n" . $input, $schema, array( 'purpose' => 'plan', 'max_tokens' => 9000, 'effort' => 'medium', 'timeout' => 280 ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$known = array();
	foreach ( $g['items'] as $x ) {
		$known[ $x['key'] ] = $x;
	}
	$used = array();
	foreach ( (array) $r['tasks'] as $t ) {
		$items = array_values( array_intersect( (array) $t['items'], array_keys( $known ) ) );
		$title = trim( sanitize_text_field( (string) $t['title'] ) );
		if ( '' === $title ) {
			continue;
		}
		foreach ( $items as $k ) {
			$used[ $k ] = true;
		}
		$role = (string) $t['role'];
		$c['plan']['tasks'][] = array(
			'id'        => 't' . substr( md5( $g['key'] . $title . count( $c['plan']['tasks'] ) ), 0, 10 ), // Never all digits (a numeric key would be renumbered).
			'service'   => $g['service'],
			'sid'       => $g['items'][0]['sid'],
			'phase'     => $g['phase'],
			'title'     => mb_substr( $title, 0, 240 ),
			'items'     => $items,
			'checklist' => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', (array) $t['checklist'] ), 'strlen' ) ), 0, 40 ),
			'notes'     => trim( sanitize_textarea_field( (string) $t['notes'] ) ),
			'role'      => in_array( $role, sap_service_roles(), true ) ? $role : ( $items ? $known[ $items[0] ]['role'] : 'مدیر پروژه' ),
			'hours'     => max( 0.25, min( 60, round( (float) $t['hours'], 2 ) ) ),
			'week'      => max( $g['from'], min( $g['to'], (int) $t['week'] ) ),
			'on'        => true,
		);
	}
	// Nothing left behind: an item the AI skipped becomes its own task.
	foreach ( $known as $k => $x ) {
		if ( ! isset( $used[ $k ] ) ) {
			list( $note, $check ) = sap_charter_split_notes( $x['notes'] );
			$c['plan']['tasks'][] = array( 'id' => 't' . substr( md5( $k ), 0, 10 ), 'service' => $g['service'], 'sid' => $x['sid'], 'phase' => $g['phase'], 'title' => $x['t'] . ( $x['qty'] ? ' (' . sap_num( $x['qty'] ) . ' ' . $x['unit'] . ')' : '' ), 'items' => array( $k ), 'checklist' => $check, 'notes' => $note, 'role' => $x['role'], 'hours' => max( 0.25, $x['hours'] ), 'week' => $g['from'], 'on' => true );
		}
	}
	foreach ( (array) $r['warnings'] as $w ) {
		if ( '' !== trim( (string) $w ) ) {
			$c['plan']['warnings'][] = $g['phase'] . ': ' . sanitize_text_field( (string) $w );
		}
	}
	if ( ! empty( $g['over'] ) && 0 === (int) $step ) {
		$c['plan']['warnings'][] = 'حجم کار بیشتر از مدت قرارداد است؛ هفته‌ها فشرده شده‌اند.';
	}
	sap_charter_put( $project['id'], $c );
	return array( 'done' => (int) $step + 1 >= count( $phases ), 'step' => (int) $step + 1, 'of' => count( $phases ), 'msg' => $g['phase'] . ' آماده شد.' );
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
 * Weeks (of the contract) whose first day falls in month n of the contract.
 *
 * @return int[]
 */
function sap_charter_month_weeks( $c, $n ) {
	$from  = strtotime( $c['start'] . ' +' . ( $n - 1 ) . ' months' );
	$to    = min( strtotime( $c['start'] . ' +' . $n . ' months -1 day' ), strtotime( sap_charter_end( $c ) ) );
	$total = sap_charter_weeks( $c );
	$out   = array();
	for ( $w = 1; $w <= $total; $w++ ) {
		$d = strtotime( $c['start'] . ' +' . ( 7 * ( $w - 1 ) ) . ' days' );
		if ( $d >= $from && $d <= $to ) {
			$out[] = $w;
		}
	}
	if ( ! $out ) {
		$out[] = max( 1, min( $total, (int) floor( ( $from - strtotime( $c['start'] ) ) / WEEK_IN_SECONDS ) + 1 ) );
	}
	return $out;
}

/**
 * The monthly items of the charter as plan tasks, every month of the contract:
 * a counted one is spread over the month's weeks (8 articles → 2 a week), any
 * other is one task in the month's last week (or its first, for «اول ماه»).
 *
 * @return array[] Plan tasks (with 'month').
 */
function sap_charter_monthly_tasks( $c ) {
	$out    = array();
	$months = max( 1, (int) $c['months'] );
	foreach ( sap_charter_scope( $c ) as $x ) {
		if ( '' === $x['rep'] ) {
			continue;
		}
		list( $note, $check ) = sap_charter_split_notes( $x['notes'] );
		for ( $m = 1; $m <= $months; $m++ ) {
			$weeks = sap_charter_month_weeks( $c, $m );
			$parts = array();
			if ( $x['qty'] > 0 ) {
				$k = min( count( $weeks ), $x['qty'] );
				for ( $i = 0; $i < $k; $i++ ) {
					$parts[] = array( 'n' => intdiv( $x['qty'], $k ) + ( $i < $x['qty'] % $k ? 1 : 0 ), 'week' => $weeks[ (int) floor( $i * count( $weeks ) / $k ) ] );
				}
			} else {
				$parts[] = array( 'n' => 0, 'week' => 'ms' === $x['rep'] ? $weeks[0] : end( $weeks ) );
			}
			foreach ( $parts as $i => $p ) {
				$label = $p['n'] ? sap_num( $p['n'] ) . ' ' . $x['unit'] . ' · ' : '';
				$out[] = array(
					'id'        => 't' . substr( md5( $x['key'] . '|m' . $m . '|' . $i ), 0, 10 ),
					'service'   => $x['service'],
					'sid'       => $x['sid'],
					'phase'     => $x['phase'],
					'title'     => mb_substr( $x['t'] . ' (' . $label . 'ماه ' . sap_fa( $m ) . ')', 0, 240 ),
					'items'     => array( $x['key'] ),
					'checklist' => sap_standard_by_name( $x['std'] ) ? array() : $check, // A work checklist carries the steps.
					'notes'     => $note,
					'role'      => $x['role'],
					'hours'     => max( 0.25, round( ( $p['n'] ? $p['n'] * $x['min'] : $x['min'] ) / 60, 2 ) ),
					'week'      => (int) $p['week'],
					'month'     => $m,
					'n'         => (int) $p['n'],
					'on'        => true,
				);
			}
		}
	}
	return $out;
}

/**
 * Work area of a role.
 */
function sap_charter_context( $role ) {
	$map = array( 'فنی' => 'technical', 'سئو' => 'onpage', 'محتوا' => 'content_new', 'طراح' => 'cro', 'ادمین' => 'content_update', 'مدیر پروژه' => 'management', 'کارفرما' => 'management' );
	return $map[ $role ] ?? 'management';
}

/**
 * role => weekly hours of whoever holds it (roles with nobody get the default).
 */
function sap_charter_roles_hours( $c ) {
	$out = array();
	foreach ( sap_service_roles() as $r ) {
		if ( 'کارفرما' !== $r ) {
			$out[ $r ] = sap_charter_role_hours( $c, $r );
		}
	}
	return $out;
}

/**
 * Week-by-week load of the plan per role (hours), against the weekly capacity.
 *
 * @return array role => [week => hours]
 */
function sap_charter_load( $c ) {
	$out = array();
	foreach ( (array) ( $c['plan']['tasks'] ?? array() ) as $t ) {
		if ( empty( $t['on'] ) || 'کارفرما' === $t['role'] ) {
			continue;
		}
		$out[ $t['role'] ][ $t['week'] ] = ( $out[ $t['role'] ][ $t['week'] ] ?? 0 ) + $t['hours'];
	}
	return $out;
}

/**
 * Make the reviewed plan into tasks: in the week of their deadline, with their
 * person (by role), a section per service, the checklist and the source notes.
 *
 * @return array|WP_Error {n, msg}
 */
function sap_charter_create( $project, $off = array() ) {
	$c = sap_charter( $project );
	if ( empty( $c['plan']['tasks'] ) ) {
		return new WP_Error( 'sap_charter', 'برنامه‌ای برای ساخت نیست؛ اول «ساخت برنامه» را بزنید.' );
	}
	$pid  = (int) $project['id'];
	$secs = sap_sections( $project );
	$sec_of = array();
	foreach ( $c['plan']['tasks'] as $t ) {
		if ( isset( $sec_of[ $t['service'] ] ) ) {
			continue;
		}
		foreach ( $secs as $k => $sv ) {
			if ( $sv['name'] === $t['service'] ) {
				$sec_of[ $t['service'] ] = $k;
			}
		}
		if ( ! isset( $sec_of[ $t['service'] ] ) ) {
			$r = sap_section_change( sap_project( $pid ), 'add', '', $t['service'] );
			if ( ! is_wp_error( $r ) ) {
				foreach ( $r as $k => $sv ) {
					if ( $sv['name'] === $t['service'] ) {
						$sec_of[ $t['service'] ] = $k;
					}
				}
			}
		}
	}
	$scope = array();
	foreach ( sap_charter_scope( $c ) as $x ) {
		$scope[ $x['key'] ] = $x;
	}
	$made = array();
	foreach ( $c['plan']['tasks'] as $t ) {
		if ( empty( $t['on'] ) || in_array( $t['id'], (array) $off, true ) || isset( $c['created']['map'][ $t['id'] ] ) ) {
			continue;
		}
		$client = 'کارفرما' === $t['role'];
		$src    = array();
		foreach ( $t['items'] as $k ) {
			if ( ! empty( $scope[ $k ]['src'] ) ) {
				$src[] = $scope[ $k ]['src'];
			}
		}
		$id = sap_task_save( array(
			'project_id'   => $pid,
			'title'        => $client ? 'دریافت از کارفرما: ' . $t['title'] : $t['title'],
			'notes'        => trim( $t['notes'] . ( $src ? "\n\nمنابع:\n" . implode( "\n", array_unique( $src ) ) : '' ) . "\n\n(از شناسنامه پروژه · " . $t['service'] . ' · ' . $t['phase'] . ')' ),
			'checklist'    => $t['checklist'],
			'context'      => sap_charter_context( $t['role'] ),
			'section'      => $sec_of[ $t['service'] ] ?? '',
			'assignee'     => $client ? (int) ( $c['team']['مدیر پروژه'] ?? 0 ) : (int) ( $c['team'][ $t['role'] ] ?? 0 ),
			'due_date'     => sap_charter_week_due( $c, $t['week'] ),
			'effort'       => $t['hours'],
			'status'       => 'next',
			'source'       => 'charter',
			'ai_ref'       => 'ch' . substr( $t['id'], 0, 8 ),
			'needs_client' => $client ? 1 : 0,
		) );
		if ( $id ) {
			$made[ $t['id'] ] = (int) $id;
			$c['created']['meta'][ $t['id'] ] = array( 'items' => (array) $t['items'], 'month' => (int) ( $t['month'] ?? 0 ) );
			$std = sap_charter_task_std( $t, $scope );
			if ( $std ) {
				sap_work_apply( $id, $std['sid'], $std['n'] );
			}
		}
	}
	$c['created']['map'] = (array) ( $c['created']['map'] ?? array() ) + $made; // Keys kept as they are.
	$c['created']['at']  = sap_now();
	sap_charter_put( $pid, $c );
	return array( 'n' => count( $made ), 'msg' => sprintf( '%s کار از شناسنامه ساخته شد و هر کدام در هفته خودش در اکشن پلن قرار گرفت.', sap_num( count( $made ) ) ) );
}

/**
 * Start the tasks over from the current plan (after the dates, team or services
 * changed): the tasks made from the charter are deleted from the database and
 * made again. Done ones can stay: a monthly one keeps its place (the plan makes
 * the same month again and skips it), a one-off one marks its items as done
 * before, so they are not planned twice.
 *
 * @return array|WP_Error {n, msg}
 */
function sap_charter_rebuild( $project, $keep_done = true ) {
	$c    = sap_charter( $project );
	$map  = (array) ( $c['created']['map'] ?? array() );
	$meta = (array) ( $c['created']['meta'] ?? array() );
	$plan = array();
	foreach ( (array) ( $c['plan']['tasks'] ?? array() ) as $pt ) {
		$plan[ $pt['id'] ] = $pt;
	}
	$tasks = $map ? sap_tasks_by_ids( array_values( $map ) ) : array();
	$keep  = array();
	$marks = array();
	$gone  = 0;
	foreach ( $map as $pk => $tid ) {
		$t = $tasks[ $tid ] ?? null;
		if ( ! $t ) {
			continue;
		}
		if ( $keep_done && 'done' === $t['status'] ) {
			$m = $meta[ $pk ] ?? ( isset( $plan[ $pk ] ) ? array( 'items' => (array) $plan[ $pk ]['items'], 'month' => (int) ( $plan[ $pk ]['month'] ?? 0 ) ) : null );
			$keep[ $pk ] = (int) $tid;
			if ( $m && ! $m['month'] ) {
				foreach ( $m['items'] as $k ) {
					if ( 0 !== strpos( (string) $k, 'x:' ) ) {
						$marks[ $k ] = 'کار انجام‌شده #' . $tid;
					}
				}
			}
			continue;
		}
		sap_task_delete( $tid );
		++$gone;
	}
	$c['created']['map']  = $keep;
	$c['created']['meta'] = array_intersect_key( $meta, $keep );
	sap_charter_put( $project['id'], $c );
	if ( $marks ) {
		sap_charter_mark_prior( sap_project( $project['id'] ), $marks );
		// Those items left the scope: take them out of the plan too.
		$c = sap_charter( sap_project( $project['id'] ) );
		foreach ( $c['plan']['tasks'] as $i => $pt ) {
			if ( ! isset( $keep[ $pt['id'] ] ) && $pt['items'] && ! array_diff( (array) $pt['items'], array_keys( $marks ) ) ) {
				unset( $c['plan']['tasks'][ $i ] );
			}
		}
		$c['plan']['tasks'] = array_values( $c['plan']['tasks'] );
		sap_charter_put( $project['id'], $c );
	}
	$r = sap_charter_create( sap_project( $project['id'] ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	return array( 'n' => $r['n'], 'msg' => sprintf( '%s کار قبلی پاک شد%s و %s کار از برنامه فعلی ساخته شد.', sap_num( $gone ), $keep ? '، ' . sap_num( count( $keep ) ) . ' کار انجام‌شده ماند' : '', sap_num( $r['n'] ) ) );
}

/**
 * The work standard of a plan task: the one its items name, else the one its
 * title matches (only when that standard's unit is the items' unit, or it is a
 * one-off). Count: the month's share, the items' counts, or the number in the title.
 *
 * @return array|null {sid, n}
 */
function sap_charter_task_std( $t, $scope ) {
	$sid   = '';
	$n     = 0;
	$units = array();
	foreach ( (array) $t['items'] as $k ) {
		$x = $scope[ $k ] ?? null;
		if ( ! $x ) {
			continue;
		}
		$units[] = $x['unit'];		$xs = (string) ( sap_standard_by_name( $x['std'] )['id'] ?? '' );
		if ( '' !== $xs && ( '' === $sid || $sid === $xs ) ) {
			$sid = $xs;
			$n  += (int) $x['qty'];
		}
	}
	if ( '' === $sid ) {
		$hit = sap_std_suggest( $t['title'] );
		$std = $hit ? sap_standard( $hit['sid'] ) : null;
		if ( ! $std || ( '' !== $std['unit'] && ! in_array( $std['unit'], $units, true ) ) ) {
			return null;
		}
		return array( 'sid' => $std['id'], 'n' => ! empty( $t['n'] ) ? (int) $t['n'] : $hit['n'] );
	}
	if ( ! empty( $t['n'] ) ) {
		$n = (int) $t['n'];
	} elseif ( preg_match( '/(\d+)/u', sap_quality_num( $t['title'] ), $m ) && ( ! $n || count( (array) $t['items'] ) > 1 ) ) {
		$n = (int) $m[1];
	}
	return array( 'sid' => $sid, 'n' => max( 1, $n ) );
}

/**
 * Where the contracted work stands: per service tasks done / total, hours, the
 * share of time gone, and a warning when the work is behind the time.
 *
 * @return array {services: [{name, n, done, hours, done_h, pct}], time_pct, risk[], client: [{t, due, task}]}
 */
function sap_charter_progress( $project ) {
	$c     = sap_charter( $project );
	$map   = (array) ( $c['created']['map'] ?? array() );
	$tasks = $map ? sap_tasks_by_ids( array_values( $map ) ) : array();
	$by    = array();
	$plan  = array();
	foreach ( (array) ( $c['plan']['tasks'] ?? array() ) as $pt ) {
		$plan[ $pt['id'] ] = $pt;
	}
	$client = array();
	$phases = array();
	$months = array();
	$today  = current_time( 'Y-m-d' );
	foreach ( $map as $pidk => $tid ) {
		$t = $tasks[ $tid ] ?? null;
		$p = $plan[ $pidk ] ?? null;
		if ( ! $t || ! $p || 'dropped' === $t['status'] ) {
			continue;
		}
		$s = $p['service'];
		if ( ! isset( $by[ $s ] ) ) {
			$by[ $s ] = array( 'name' => $s, 'n' => 0, 'done' => 0, 'hours' => 0, 'done_h' => 0, 'late' => 0 );
		}
		++$by[ $s ]['n'];
		$by[ $s ]['hours'] += $t['effort'];
		if ( 'done' === $t['status'] ) {
			++$by[ $s ]['done'];
			$by[ $s ]['done_h'] += $t['effort'];
		} elseif ( $t['due_date'] && $t['due_date'] < current_time( 'Y-m-d' ) ) {
			++$by[ $s ]['late'];
		}
		if ( 'کارفرما' === $p['role'] ) {
			$client[] = array( 't' => $p['title'], 'due' => $t['due_date'], 'done' => 'done' === $t['status'] );
		}
		// The contract checklist: one row per phase (one-off) or per month (monthly work).
		$done = 'done' === $t['status'];
		$late = ! $done && $t['due_date'] && $t['due_date'] < $today;
		if ( ! empty( $p['month'] ) ) {
			$k = (int) $p['month'];
			$months[ $k ] = $months[ $k ] ?? array( 'month' => $k, 'n' => 0, 'done' => 0, 'late' => 0, 'from' => $t['due_date'], 'open' => array() );
			$row = &$months[ $k ];
		} else {
			$k = $p['sid'] . '|' . $p['phase'];
			$phases[ $k ] = $phases[ $k ] ?? array( 'service' => $s, 'phase' => $p['phase'], 'n' => 0, 'done' => 0, 'late' => 0, 'from' => $t['due_date'], 'open' => array() );
			$row = &$phases[ $k ];
		}
		++$row['n'];
		$row['done'] += $done ? 1 : 0;
		$row['late'] += $late ? 1 : 0;
		if ( $t['due_date'] && ( ! $row['from'] || $t['due_date'] < $row['from'] ) ) {
			$row['from'] = $t['due_date'];
		}
		if ( ! $done ) {
			$row['open'][] = array( 'id' => (int) $t['id'], 't' => $t['title'], 'due' => $t['due_date'], 'late' => $late );
		}
		unset( $row );
	}
	foreach ( array( &$phases, &$months ) as &$rows ) {
		foreach ( $rows as &$r ) {
			$r['pct'] = round( 100 * $r['done'] / max( 1, $r['n'] ) );
			usort( $r['open'], function ( $a, $b ) {
				return strcmp( (string) $a['due'], (string) $b['due'] );
			} );
			$r['more'] = max( 0, count( $r['open'] ) - 4 );
			$r['open'] = array_slice( $r['open'], 0, 4 );
		}
		unset( $r );
	}
	unset( $rows );
	uasort( $phases, function ( $a, $b ) {
		return strcmp( (string) $a['from'], (string) $b['from'] );
	} );
	ksort( $months );
	foreach ( $c['client'] as $x ) {
		$client[] = array( 't' => $x['t'], 'due' => $x['due'], 'done' => false );
	}
	$time = 0;
	if ( '' !== (string) $c['start'] ) {
		$len  = max( 1, strtotime( sap_charter_end( $c ) ) - strtotime( $c['start'] ) );
		$time = max( 0, min( 100, round( 100 * ( strtotime( current_time( 'Y-m-d' ) ) - strtotime( $c['start'] ) ) / $len ) ) );
	}
	$risk = array();
	foreach ( $by as &$s ) {
		$s['pct'] = $s['hours'] ? round( 100 * $s['done_h'] / $s['hours'] ) : 0;
		if ( $time >= 20 && $s['pct'] + 15 < $time ) {
			$risk[] = sprintf( '«%s»: %s٪ زمان قرارداد گذشته ولی %s٪ کار انجام شده.', $s['name'], sap_num( $time ), sap_num( $s['pct'] ) );
		}
	}
	unset( $s );
	$cur = '' !== (string) $c['start'] ? (int) floor( ( strtotime( $today ) - strtotime( $c['start'] ) ) / ( 30.44 * DAY_IN_SECONDS ) ) + 1 : 0;
	foreach ( $months as $m ) {
		if ( $m['month'] < $cur && $m['pct'] < 100 ) {
			$risk[] = sprintf( 'کار ماهانه ماه %s کامل نشده (%s از %s).', sap_fa( $m['month'] ), sap_num( $m['done'] ), sap_num( $m['n'] ) );
		}
	}
	return array( 'services' => array_values( $by ), 'phases' => array_values( $phases ), 'months' => array_values( $months ), 'month_now' => $cur, 'time_pct' => $time, 'risk' => $risk, 'client' => $client, 'end' => sap_charter_end( $c ) );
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
			switch ( sanitize_key( (string) $req->get_param( 'do' ) ) ) {
				case 'save':
					sap_charter_save_form( $p, (array) $req->get_param( 'charter' ) );
					return array( 'ok' => true, 'msg' => 'شناسنامه پروژه ذخیره شد.' );
				case 'questions':
					$q = sap_charter_questions( $p );
					return is_wp_error( $q ) ? $q : array( 'ok' => true ) + $q;
				case 'answer':
					sap_charter_answer( $p, (array) $req->get_param( 'answers' ), (int) $req->get_param( 'round' ) );
					$prior = array();
					foreach ( (array) $req->get_param( 'prior' ) as $x ) {
						$prior[ sanitize_text_field( (string) ( $x['key'] ?? '' ) ) ] = 'گفت‌وگو: ' . sanitize_text_field( (string) ( $x['why'] ?? '' ) );
					}
					if ( $prior ) {
						sap_charter_mark_prior( sap_project( $p['id'] ), $prior );
					}
					return array( 'ok' => true, 'msg' => 'جواب‌ها ثبت شد.' );
				case 'match':
					return array( 'ok' => true, 'items' => sap_charter_match( $p ) );
				case 'prior':
					$marks = array();
					foreach ( (array) $req->get_param( 'items' ) as $x ) {
						$marks[ sanitize_text_field( (string) ( $x['key'] ?? '' ) ) ] = sanitize_text_field( (string) ( $x['why'] ?? '' ) );
					}
					$n = sap_charter_mark_prior( $p, $marks );
					return array( 'ok' => true, 'msg' => sprintf( '%s آیتم «قبلاً انجام شده» علامت خورد و در برنامه نمی‌آید.', sap_num( $n ) ) );
				case 'rebuild':
					$r = sap_charter_rebuild( $p, (bool) $req->get_param( 'keep' ) );
					return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
				case 'plan':
					$r = sap_charter_plan_step( $p, (int) $req->get_param( 'step' ) );
					return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
				case 'toggle':
					$c = sap_charter( $p );
					foreach ( $c['plan']['tasks'] as &$t ) {
						if ( $t['id'] === (string) $req->get_param( 'id' ) ) {
							$t['on'] = (bool) $req->get_param( 'on' );
							if ( null !== $req->get_param( 'week' ) ) {
								$t['week'] = max( 1, min( sap_charter_weeks( $c ), (int) $req->get_param( 'week' ) ) );
							}
							if ( null !== $req->get_param( 'title' ) && '' !== trim( (string) $req->get_param( 'title' ) ) ) {
								$t['title'] = mb_substr( sanitize_text_field( (string) $req->get_param( 'title' ) ), 0, 240 );
							}
						}
					}
					unset( $t );
					sap_charter_put( $p['id'], $c );
					return array( 'ok' => true );
				case 'create':
					$r = sap_charter_create( sap_project( $p['id'] ) );
					return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
			}
			return new WP_Error( 'sap_charter', 'درخواست نامعتبر.', array( 'status' => 400 ) );
		},
	) );
} );
