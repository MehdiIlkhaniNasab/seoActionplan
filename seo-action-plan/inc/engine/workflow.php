<?php
/**
 * Team workflow: a member's «done» goes to the manager's desk for review
 * (approve → done, feedback → back to the member), questions to the managers,
 * tasks proposed by project managers waiting for approval, escalation of tasks
 * 7 days past their deadline, and the cheap-model helpers (task brief, step-by-step help).
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/* ---------------------------------------------------------------------------
 * Desk
 * ------------------------------------------------------------------------- */

/**
 * Everything waiting for a full-access manager.
 *
 * @return array {review, questions, proposed, late}
 */
function sap_desk_items() {
	global $wpdb;
	$late_day = gmdate( 'Y-m-d', current_time( 'timestamp' ) - 7 * DAY_IN_SECONDS ); // phpcs:ignore
	$late     = array_values( array_filter( sap_tasks( array( 'status' => array( 'inbox', 'next', 'doing', 'waiting' ) ) ), function ( $t ) use ( $late_day ) {
		return $t['assignee'] && $t['due_date'] && $t['due_date'] <= $late_day;
	} ) );
	usort( $late, function ( $a, $b ) {
		return strcmp( $a['due_date'], $b['due_date'] );
	} );
	$review = sap_tasks( array( 'status' => 'review' ) );
	usort( $review, function ( $a, $b ) {
		return strcmp( (string) $a['submitted_at'], (string) $b['submitted_at'] );
	} );
	$open = (array) $wpdb->get_results( 'SELECT * FROM ' . sap_table( 'questions' ) . " WHERE status = 'open' ORDER BY COALESCE(updated_at, created_at) ASC LIMIT 300", ARRAY_A ); // phpcs:ignore
	$proposed = sap_tasks( array( 'status' => 'proposed' ) );
	return array(
		'review'    => $review,
		'questions' => array_values( array_filter( $open, function ( $q ) {
			return 'request' !== ( $q['kind'] ?? 'task' );
		} ) ),
		'requests'  => array_values( array_filter( $open, function ( $q ) {
			return 'request' === ( $q['kind'] ?? 'task' );
		} ) ),
		'proposed'  => array_values( array_filter( $proposed, function ( $t ) {
			return ! sap_is_client_request( $t );
		} ) ),
		'client'    => array_values( array_filter( $proposed, 'sap_is_client_request' ) ),
		'late'      => $late,
	);
}

/**
 * Badge of the desk in the menu.
 */
function sap_desk_count() {
	static $n = null;
	if ( null === $n ) {
		$d = sap_desk_items();
		$n = count( $d['review'] ) + count( $d['questions'] ) + count( $d['requests'] ) + count( $d['proposed'] ) + count( $d['client'] ) + count( $d['late'] );
	}
	return $n;
}

/**
 * Email every full-access manager.
 */
function sap_notify_full( $subject, $args ) {
	foreach ( sap_full_users() as $u ) {
		$m = sap_member( $u->ID );
		if ( $m && $m['notify_email'] ) {
			sap_notify_email( $u->user_email, $subject, $args );
		}
	}
}

/**
 * Days between a date and today (positive = late).
 */
function sap_days_late( $date ) {
	return (int) floor( ( strtotime( current_time( 'Y-m-d' ) ) - strtotime( (string) $date ) ) / DAY_IN_SECONDS );
}

/* ---------------------------------------------------------------------------
 * Review: submit → approve / feedback
 * ------------------------------------------------------------------------- */

/**
 * A member finishes a task: report, hours and documents go to the managers' desk.
 * A full-access manager's own «done» is final at once.
 *
 * @return array|WP_Error
 */
function sap_task_submit( $task, $result, $spent = null, $attachments = null, $force = '' ) {
	$link = sap_pub_gate( $task, $result );
	if ( $link ) {
		return $link;
	}
	// A work standard on the task: not closed until it is complete (a manager may, with a reason).
	$gate = sap_work_gate( $task );
	if ( '' !== $gate ) {
		if ( ! sap_can() ) {
			return new WP_Error( 'sap_work_gate', $gate, array( 'status' => 409 ) );
		}
		if ( '' === trim( (string) $force ) ) {
			return new WP_Error( 'sap_work_gate', $gate . ' برای بستن، دلیل را بنویسید.', array( 'status' => 409, 'force' => true ) );
		}
		sap_work_force( $task, $force );
	}
	if ( $task['work'] && false === mb_strpos( (string) $result, 'چک‌لیست «' ) ) {
		$result = trim( trim( (string) $result ) . "\n\n" . sap_work_report( $task['work'] ) );
	}
	// The checklist is the backbone of the report: each item with its tick.
	$items = (array) $task['checklist'];
	$all   = $items && count( array_filter( $items, function ( $i ) {
		return ! empty( $i['d'] );
	} ) ) === count( $items );
	if ( '' === trim( (string) $result ) && ! $all ) {
		return new WP_Error( 'sap_report', $items ? 'همه آیتم‌های چک‌لیست تیک نخورده‌اند؛ یا تیک بزنید یا در گزارش بنویسید چرا.' : 'گزارش کار را بنویسید: دقیقاً چه کاری انجام شد.' );
	}
	if ( $items && false === mb_strpos( (string) $result, 'چک‌لیست کار:' ) ) {
		$lines = array_map( function ( $i ) {
			return ( ! empty( $i['d'] ) ? '✓ ' : '✗ ' ) . $i['t'];
		}, $items );
		$result = trim( trim( (string) $result ) . "\n\nچک‌لیست کار:\n" . implode( "\n", $lines ) );
	}
	$data = array( 'result' => $result );
	if ( null !== $spent ) {
		$data['spent'] = $spent;
	}
	if ( null !== $attachments ) {
		$data['attachments'] = $attachments;
	}
	// The SEO manager's own «done» is final; a coordinator's own work is still reviewed by whoever created the task.
	if ( 'full' === sap_user_role() || ( sap_can() && ( ! $task['created_by'] || $task['created_by'] === get_current_user_id() ) ) ) {
		$data['status'] = 'done';
		sap_task_save( $data, $task['id'] );
		return array( 'status' => 'done', 'msg' => 'خسته نباشید! کار ثبت شد و در گزارش می‌آید.' );
	}
	$data['status']       = 'review';
	$data['submitted_at'] = sap_now();
	$data['review_note']  = '';
	sap_task_save( $data, $task['id'] );
	return array( 'status' => 'review', 'msg' => 'گزارش ثبت شد و برای تأیید مدیر ارسال شد. دمت گرم! 🌿' );
}

/**
 * Manager decision on a submitted task.
 *
 * @param string $do approve|feedback.
 * @return array|WP_Error
 */
function sap_task_review( $task, $do, $note = '' ) {
	if ( 'review' !== $task['status'] ) {
		return new WP_Error( 'sap_review', 'این کار در انتظار تأیید نیست.' );
	}
	$m = $task['assignee'] ? sap_member( $task['assignee'] ) : null;
	$p = sap_project( $task['project_id'] );
	$flagged = array();
	foreach ( (array) ( $task['work']['rows'] ?? array() ) as $i => $r ) {
		if ( '' !== (string) ( $r['back'] ?? '' ) ) {
			$flagged[] = '«' . ( $r['n'] ?: $task['work']['unit'] . ' ' . sap_fa( $i + 1 ) ) . '»: ' . $r['back'];
		}
	}
	if ( 'approve' === $do && $flagged ) {
		return new WP_Error( 'sap_review', 'ردیف‌هایی برگشت خورده‌اند؛ به‌جای تأیید، بازخورد بدهید.' );
	}
	if ( 'feedback' === $do && $flagged ) {
		$note = trim( trim( (string) $note ) . "\n" . implode( "\n", $flagged ) );
	}
	if ( 'approve' === $do ) {
		sap_task_save( array( 'status' => 'done', 'review_note' => '' ), $task['id'] );
		return array( 'msg' => 'تأیید شد و در لاگ اقدامات و گزارش ماهانه ثبت شد.' );
	}
	$note = trim( (string) $note );
	if ( '' === $note ) {
		return new WP_Error( 'sap_review', 'بازخورد را بنویسید تا مسئول بداند چه چیزی باید اصلاح شود.' );
	}
	sap_task_save( array( 'status' => 'doing', 'review_note' => $note, 'submitted_at' => null ), $task['id'] );
	sap_comment_add( $task['project_id'], 'task', $task['id'], '🔁 بازخورد مدیر: ' . $note );
	if ( $task['assignee'] ) {
		sap_notice_add( $task['assignee'], array( 'icon' => '🔁', 'title' => 'کار «' . $task['title'] . '» نیاز به اصلاح دارد', 'text' => $note, 'url' => sap_url( 'my' ) . '#task-' . $task['id'] ) );
	}
	if ( $m && $m['notify_email'] ) {
		sap_notify_email( $m['email'], '🔁 ' . sap_first_name( $m['name'] ) . ' عزیز، کار «' . mb_substr( $task['title'], 0, 60 ) . '» نیاز به اصلاح دارد', array(
			'title'     => 'یک قدم تا تأیید نهایی',
			'badge'     => '🔁 بازخورد مدیر · ' . ( $p['name'] ?? '' ),
			'tone'      => '#EA580C',
			'preheader' => mb_substr( $note, 0, 120 ),
			'intro'     => $m['name'] . ' عزیز، گزارش کار «' . $task['title'] . '» بررسی شد. با اعمال نکات زیر دوباره «انجام شد» را بزنید:',
			'items'     => array_map( 'esc_html', array_filter( array_map( 'trim', explode( "\n", $note ) ) ) ),
			'button'    => array( 'باز کردن کار', sap_url( 'my' ) . '#task-' . $task['id'] ),
		) );
	}
	return array( 'msg' => 'بازخورد برای ' . ( $m['name'] ?? 'مسئول' ) . ' ارسال شد و کار به «در حال انجام» برگشت.' );
}

/* ---------------------------------------------------------------------------
 * Questions to the managers
 * ------------------------------------------------------------------------- */

function sap_question_add( $task, $text ) {
	global $wpdb;
	$text = trim( sanitize_textarea_field( (string) $text ) );
	if ( '' === $text ) {
		return new WP_Error( 'sap_q', 'سوال خالی است.' );
	}
	$now = sap_now();
	$wpdb->insert( sap_table( 'questions' ), array(
		'project_id' => (int) $task['project_id'],
		'task_id'    => (int) $task['id'],
		'user_id'    => get_current_user_id(),
		'kind'       => 'task',
		'question'   => $text,
		'thread'     => wp_json_encode( array( array( 'u' => get_current_user_id(), 'a' => 0, 'text' => $text, 'at' => $now ) ), JSON_UNESCAPED_UNICODE ),
		'status'     => 'open',
		'created_at' => $now,
		'updated_at' => $now,
	) );
	$id = (int) $wpdb->insert_id;
	$me = sap_member( get_current_user_id() );
	$p  = sap_project( $task['project_id'] );
	sap_notify_full( '❓ ' . ( $me['name'] ?? '' ) . ' درباره «' . mb_substr( $task['title'], 0, 50 ) . '» سوال دارد', array(
		'title'     => 'یک سوال منتظر پاسخ شماست',
		'badge'     => '❓ سوال از تیم · ' . ( $p['name'] ?? '' ),
		'tone'      => '#7C3AED',
		'preheader' => mb_substr( $text, 0, 120 ),
		'intro'     => ( $me['name'] ?? 'یکی از اعضا' ) . ' هنگام انجام کار «' . $task['title'] . '» این سوال را پرسیده. پاسخ سریع شما کار را جلو می‌اندازد:',
		'rows'      => array( 'سوال' => $text, 'پروژه' => $p['name'] ?? '', 'سررسید کار' => $task['due_date'] ? sap_jdate( $task['due_date'] ) : '—' ),
		'button'    => array( 'پاسخ در میز کار', sap_url( 'desk' ) . '#q-' . $id ),
	) );
	return $id;
}

function sap_question_answer( $id, $answer ) {
	global $wpdb;
	$q = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sap_table( 'questions' ) . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore
	$answer = trim( sanitize_textarea_field( (string) $answer ) );
	if ( ! $q || '' === $answer ) {
		return new WP_Error( 'sap_q', 'پاسخ خالی است.' );
	}
	$asked = sap_thread( $q );
	$asked = array_values( array_filter( $asked, function ( $x ) {
		return empty( $x['a'] );
	} ) );
	$last_q = $asked ? (string) end( $asked )['text'] : (string) $q['question'];
	sap_thread_push( $q, $answer, true );
	$t = $q['task_id'] ? sap_task( (int) $q['task_id'] ) : null;
	$m = sap_member( (int) $q['user_id'] );
	$is_req = 'request' === ( $q['kind'] ?? 'task' );
	sap_notice_add( (int) $q['user_id'], array(
		'icon'  => '💬',
		'title' => $is_req ? 'پاسخ درخواست «' . $q['title'] . '»' : 'پاسخ سوال شما درباره «' . ( $t['title'] ?? '' ) . '»',
		'text'  => $answer,
		'url'   => $is_req ? sap_url( 'requests' ) . '#r-' . $q['id'] : sap_url( 'my' ) . '#task-' . ( $t['id'] ?? 0 ),
	) );
	if ( $m && $m['notify_email'] && $is_req ) {
		sap_notify_email( $m['email'], '💬 پاسخ درخواست شما: «' . mb_substr( $q['title'], 0, 50 ) . '»', array(
			'title'  => 'درخواست شما پاسخ داده شد',
			'badge'  => '💬 پاسخ مدیر',
			'tone'   => '#0F766E',
			'intro'  => $m['name'] . ' عزیز، پاسخ درخواستتان:',
			'rows'   => array( 'درخواست' => $last_q, 'پاسخ' => $answer ),
			'button' => array( 'دیدن گفتگو', sap_url( 'requests' ) . '#r-' . $q['id'] ),
		) );
	} elseif ( $m && $m['notify_email'] && $t ) {
		sap_notify_email( $m['email'], '💬 پاسخ سوال شما درباره «' . mb_substr( $t['title'], 0, 50 ) . '»', array(
			'title'  => 'سوال شما پاسخ داده شد',
			'badge'  => '💬 پاسخ مدیر',
			'tone'   => '#7C3AED',
			'intro'  => $m['name'] . ' عزیز، پاسخ سوالتان درباره کار «' . $t['title'] . '»:',
			'rows'   => array( 'سوال شما' => $last_q, 'پاسخ' => $answer ),
			'button' => array( 'ادامه کار', sap_url( 'my' ) . '#task-' . $t['id'] ),
		) );
	}
	return true;
}

/**
 * Questions of a task (newest last).
 */
function sap_task_questions( $task_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . sap_table( 'questions' ) . ' WHERE task_id = %d ORDER BY id ASC', $task_id ), ARRAY_A ); // phpcs:ignore
}

/* ---------------------------------------------------------------------------
 * Overdue escalation (7 days past the deadline)
 * ------------------------------------------------------------------------- */

/**
 * Tasks 7+ days late: the managers get an email at once, the person an SMS (once per task).
 *
 * @return int tasks escalated
 */
function sap_late_escalate() {
	$n = 0;
	foreach ( sap_desk_items()['late'] as $t ) {
		if ( '' !== $t['late_alert'] ) {
			continue;
		}
		sap_task_save( array( 'late_alert' => sap_now() ), $t['id'] );
		$m    = sap_member( $t['assignee'] );
		$p    = sap_project( $t['project_id'] );
		$days = sap_days_late( $t['due_date'] );
		sap_notify_full( sprintf( '⏰ پیگیری فوری: «%s» از %s %s روز عقب افتاده', mb_substr( $t['title'], 0, 50 ), $m['name'] ?? '', sap_num( $days ) ), array(
			'title'     => 'کاری که نیاز به پیگیری دارد',
			'badge'     => '⏰ ' . sap_num( $days ) . ' روز بعد از سررسید',
			'tone'      => '#DC2626',
			'preheader' => ( $m['name'] ?? '' ) . ' هنوز این کار را انجام نداده است.',
			'intro'     => sprintf( 'کار «%s» که به %s سپرده شده بود، %s روز از تاریخ سررسیدش گذشته و هنوز انجام نشده. به مسئول هم پیامک اطلاع داده شد.', $t['title'], $m['name'] ?? '—', sap_num( $days ) ),
			'rows'      => array( 'مسئول' => $m['name'] ?? '—', 'پروژه' => $p['name'] ?? '', 'سررسید' => sap_jdate( $t['due_date'] ), 'وضعیت' => sap_task_statuses()[ $t['status'] ] ?? $t['status'] ),
			'button'    => array( 'مشاهده در میز کار', sap_url( 'desk' ) . '#late' ),
		) );
		if ( $m && $m['notify_sms'] && '' !== $m['phone'] ) {
			$first = sap_first_name( $m['name'] );
			sap_sms_send( $m['phone'], sprintf( "⏰ سکان | %s عزیز\nیکی از کارهای شما %s روز از تاریخ سررسید گذشته و به مدیر گزارش شد.\nلطفاً امروز انجامش دهید یا وضعیتش را در پنل ثبت کنید.", $first, sap_num( $days ) ), 'late', array( $first, sap_num( $days ) ) );
		}
		++$n;
	}
	return $n;
}
add_action( 'sap_hourly', 'sap_late_escalate' );

/* ---------------------------------------------------------------------------
 * Project manager proposals
 * ------------------------------------------------------------------------- */

/**
 * A project manager adds a task: it waits on the desk until a full-access manager approves it.
 *
 * @return int|WP_Error task id
 */
function sap_pm_propose( $data ) {
	$p = sap_project( absint( $data['project_id'] ?? 0 ) );
	if ( ! $p ) {
		return new WP_Error( 'sap_pm', 'پروژه را انتخاب کنید.' );
	}
	if ( '' === trim( (string) ( $data['title'] ?? '' ) ) ) {
		return new WP_Error( 'sap_pm', 'عنوان کار الزامی است.' );
	}
	$dup = sap_task_dup_guard( $p['id'], (string) $data['title'], ! empty( $data['dup_ok'] ) );
	if ( '' !== $dup ) {
		return new WP_Error( 'sap_dup', $dup );
	}
	// The quality gate (stricter for a project manager: description and deadline too).
	$bad = sap_task_quality_error( array( 'title' => $data['title'], 'notes' => $data['notes'] ?? '', 'checklist' => $data['checklist'] ?? '', 'due_date' => $data['due_date'] ?? '', 'effort' => $data['effort'] ?? 0, 'url' => $data['url'] ?? '' ), ! sap_can() );
	if ( '' !== $bad ) {
		return new WP_Error( 'sap_quality', $bad );
	}
	$secs = sap_sections( $p );
	$id = sap_task_save( array(
		'project_id' => $p['id'],
		'section'    => isset( $secs[ (string) ( $data['section'] ?? '' ) ] ) ? (string) $data['section'] : '',
		'title'      => $data['title'],
		'notes'      => $data['notes'] ?? '',
		'outcome'    => $data['outcome'] ?? '',
		'context'    => $data['context'] ?? 'management',
		'assignee'   => absint( $data['assignee'] ?? 0 ),
		'due_date'   => $data['due_date'] ?? '',
		'url'        => $data['url'] ?? '',
		'effort'     => $data['effort'] ?? 1,
		'checklist'  => (string) ( $data['checklist'] ?? '' ),
		'repeat_every' => (string) ( $data['repeat_every'] ?? '' ),
		'status'     => sap_can() ? 'next' : 'proposed',
		'period'     => sap_period_current( $p['id'] ),
		'source'     => 'pm',
	) );
	if ( ! sap_can() ) {
		$me = sap_member( get_current_user_id() );
		sap_notify_full( '📝 ' . ( $me['name'] ?? '' ) . ' یک کار برای تأیید ثبت کرد: «' . mb_substr( (string) $data['title'], 0, 60 ) . '»', array(
			'title'  => 'کار جدید منتظر تأیید شماست',
			'badge'  => '📝 پیشنهاد مدیر پروژه · ' . $p['name'],
			'tone'   => '#0891B2',
			'intro'  => 'بعد از تأیید شما، کار به مسئول واگذار و برایش اطلاع‌رسانی می‌شود.',
			'rows'   => array( 'عنوان' => (string) $data['title'], 'مسئول' => sap_user_name( absint( $data['assignee'] ?? 0 ) ) ?: '—', 'سررسید' => (string) ( $data['due_date'] ?? '' ) ),
			'button' => array( 'بررسی در میز کار', sap_url( 'desk' ) . '#proposed' ),
		) );
	}
	return $id;
}

/* ---------------------------------------------------------------------------
 * Cheap-model helpers
 * ------------------------------------------------------------------------- */

/**
 * Turn a short task description into a clear brief for the person doing it:
 * goal, steps, expected output and exactly what to write in the report.
 *
 * @return array|WP_Error {notes, outcome}
 */
function sap_ai_task_brief( $f ) {
	$p      = sap_project( absint( $f['project_id'] ?? 0 ) );
	$str    = array( 'type' => 'string' );
	$schema = array(
		'type'                 => 'object',
		'additionalProperties' => false,
		'required'             => array( 'title', 'goal', 'scope', 'inputs', 'checklist', 'output', 'acceptance', 'out', 'report', 'tips', 'split' ),
		'properties'           => array(
			'title'      => $str,
			'goal'       => $str,
			'scope'      => $str,
			'inputs'     => array( 'type' => 'array', 'items' => $str ),
			'out'        => $str,
			'checklist'  => array( 'type' => 'array', 'items' => $str ),
			'output'     => $str,
			'acceptance' => array( 'type' => 'array', 'items' => $str ),
			'report'     => array( 'type' => 'array', 'items' => $str ),
			'tips'       => array( 'type' => 'array', 'items' => $str ),
			'split'      => $str,
		),
	);
	$system = 'تو مدیر پروژه‌ای باتجربه هستی و کار را برای عضو تیم طوری تعریف می‌کنی که شفاف، مشخص، قابل اندازه‌گیری، شدنی در زمانش و بدون ابهام باشد. فارسی ساده و دقیق با نیم‌فاصله درست؛ بدون کلی‌گویی. فقط بر اساس اطلاعات داده‌شده؛ چیزی درباره سایت از خودت نساز.';
	$user   = "اطلاعات کار:\n" . wp_json_encode( array(
		'project'     => $p['name'] ?? '',
		'site'        => $p['site_url'] ?? '',
		'title'       => (string) ( $f['title'] ?? '' ),
		'type'        => sap_context_label( (string) ( $f['context'] ?? '' ) ),
		'page'        => (string) ( $f['url'] ?? '' ),
		'deadline'    => (string) ( $f['due_date'] ?? '' ),
		'description' => mb_substr( (string) ( $f['notes'] ?? '' ), 0, 4000 ),
	), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n\nبنویس:\n- title: عنوان دقیق و اجرایی = فعل + موضوع مشخص + تعداد یا صفحه (اگر عنوان فعلی دقیق است، همان را برگردان). عنوان کلی مثل «بررسی سایت و تغییرات لازم» قبول نیست.\n- goal: هدف در یک جمله (چرا این کار انجام می‌شود).\n- scope: شرح کامل کار در ۲ تا ۶ جمله: چه چیزی، کجا (صفحه، بخش یا دسته)، چقدر و با چه شرط‌هایی. همه جزئیات توضیحات فعلی (عددها، لینک‌ها، نام صفحه‌ها و محصولات، کلمه‌ها، محدودیت‌ها و خواسته‌های کارفرما) باید اینجا بماند؛ هیچ اطلاعاتی حذف نشود.\n- inputs: دسترسی‌ها، فایل‌ها و منابعی که قبل از شروع لازم است (۰ تا ۵ مورد؛ فقط چیزهایی که واقعاً لازم است).\n- out: کاری که جزو این کار نیست تا دامنه روشن بماند؛ اگر چیزی نیست رشته خالی.\n- checklist: کل کار به‌صورت آیتم‌های قابل تیک، ۳ تا ۱۵ مورد، هر آیتم یک اقدام مشخص با خروجی روشن، به ترتیب انجام؛ طوری که تیک خوردن همه آیتم‌ها یعنی کار ۱۰۰٪ انجام شده. اگر کار از واحدهای قابل شمارش است (۹ محصول، ۵ مقاله)، برای هر واحد یک آیتم. همه کارهایی که در توضیحات به‌صورت متن آمده باید آیتم شوند.\n- output: خروجی نهایی که تحویل می‌شود.\n- acceptance: ۲ تا ۴ معیار تحویل قابل بررسی (کار کی «انجام‌شده» حساب می‌شود).\n- report: ۲ تا ۵ مورد که عضو باید در گزارش کار بنویسد (قالب پرکردنی).\n- tips: حداکثر ۳ نکته یا اشتباه رایج.\n- split: اگر حجم کار برای یک کار یا ددلاینش زیاد است، پیشنهاد فازبندی در یک جمله (مثلاً «هر هفته ۲۰۰ محصول، ۱۰ کار هفتگی»)؛ وگرنه رشته خالی.";
	$r = sap_ai_request( $system, $user, $schema, array( 'purpose' => 'assist', 'max_tokens' => 3600 ) );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$check = array_slice( array_values( array_filter( array_map( function ( $x ) {
		return trim( sanitize_text_field( (string) $x ) );
	}, (array) ( $r['checklist'] ?? array() ) ), 'strlen' ) ), 0, 60 );
	$lines = array( '🎯 هدف: ' . trim( (string) $r['goal'] ) );
	if ( '' !== trim( (string) ( $r['scope'] ?? '' ) ) ) {
		$lines[] = '';
		$lines[] = '📋 شرح کار:';
		$lines[] = trim( (string) $r['scope'] );
	}
	$inputs = array_filter( array_map( 'trim', (array) ( $r['inputs'] ?? array() ) ), 'strlen' );
	if ( $inputs ) {
		$lines[] = '';
		$lines[] = '📎 لازم برای شروع:';
		foreach ( $inputs as $in ) {
			$lines[] = '- ' . $in;
		}
	}
	if ( $check ) {
		$lines[] = '';
		$lines[] = sprintf( '🧭 مراحل انجام: %s مرحله در چک‌لیست کار؛ به ترتیب تیک بزنید.', sap_num( count( $check ) ) );
	}
	$lines[] = '';
	$lines[] = '📦 خروجی: ' . trim( (string) $r['output'] );
	if ( ! empty( $r['acceptance'] ) ) {
		$lines[] = '';
		$lines[] = '✅ معیار تحویل:';
		foreach ( (array) $r['acceptance'] as $a ) {
			$lines[] = '- ' . trim( (string) $a );
		}
	}
	if ( '' !== trim( (string) ( $r['out'] ?? '' ) ) ) {
		$lines[] = '';
		$lines[] = '🚫 خارج از این کار: ' . trim( (string) $r['out'] );
	}
	if ( ! empty( $r['tips'] ) ) {
		$lines[] = '';
		$lines[] = '💡 نکته‌ها:';
		foreach ( (array) $r['tips'] as $tp ) {
			$lines[] = '- ' . trim( (string) $tp );
		}
	}
	$lines[] = '';
	$lines[] = '📝 در گزارش کار دقیقاً این‌ها را بنویسید:';
	foreach ( (array) $r['report'] as $rp ) {
		$lines[] = '- ' . trim( (string) $rp );
	}
	// Links from the original description are facts: never lose one.
	$text = implode( "\n", $lines ) . "\n" . implode( "\n", $check );
	preg_match_all( '#https?://[^\s<>"\'،)]+#u', (string) ( $f['notes'] ?? '' ), $m );
	$lost = array_values( array_filter( array_unique( $m[0] ), function ( $u ) use ( $text ) {
		return false === strpos( $text, $u );
	} ) );
	if ( $lost ) {
		$lines[] = '';
		$lines[] = '🔗 لینک‌ها:';
		foreach ( array_slice( $lost, 0, 30 ) as $u ) {
			$lines[] = '- ' . $u;
		}
	}
	return array( 'notes' => implode( "\n", $lines ), 'outcome' => trim( (string) $r['output'] ), 'checklist' => $check, 'title' => trim( sanitize_text_field( (string) $r['title'] ) ), 'split' => trim( (string) $r['split'] ) );
}

/**
 * Step-by-step help for a member stuck on a task.
 *
 * @return string|WP_Error
 */
function sap_ai_task_help( $task, $question, $history = array() ) {
	$p      = sap_project( $task['project_id'] );
	$schema = array(
		'type'                 => 'object',
		'additionalProperties' => false,
		'required'             => array( 'answer' ),
		'properties'           => array( 'answer' => array( 'type' => 'string' ) ),
	);
	$system = 'تو مربی صبور یک تیم سئو هستی. به سوال عضو تیم درباره همین کار، گام به گام، کوتاه و عملی جواب بده (قدم‌ها را شماره بزن). اگر جواب به تصمیم مدیر یا اطلاعات کارفرما نیاز دارد، صادقانه بگو و پیشنهاد کن از دکمه «سوال از مدیر» بپرسد. وردپرس، ووکامرس و رنک‌مث را می‌شناسی.';
	$ctx    = array(
		'project' => $p['name'] ?? '',
		'site'    => $p['site_url'] ?? '',
		'task'    => $task['title'],
		'type'    => sap_context_label( $task['context'] ),
		'page'    => $task['url'],
		'brief'   => mb_substr( $task['notes'], 0, 2500 ),
		'output'  => $task['outcome'],
		'feedback_from_manager' => $task['review_note'],
	);
	$conv = '';
	foreach ( array_slice( (array) $history, -6 ) as $h ) {
		$conv .= ( 'user' === ( $h['role'] ?? '' ) ? 'عضو: ' : 'تو: ' ) . mb_substr( wp_strip_all_tags( (string) ( $h['text'] ?? '' ) ), 0, 800 ) . "\n";
	}
	$user = "کار:\n" . wp_json_encode( $ctx, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ( '' !== $conv ? "\n\nگفتگوی قبلی:\n" . $conv : '' ) . "\n\nسوال تازه عضو:\n" . mb_substr( (string) $question, 0, 1500 );
	$r    = sap_ai_request( $system, $user, $schema, array( 'purpose' => 'help', 'max_tokens' => 1500 ) );
	return is_wp_error( $r ) ? $r : trim( (string) $r['answer'] );
}

/* ---------------------------------------------------------------------------
 * Attachments (documents of a report)
 * ------------------------------------------------------------------------- */

/**
 * Store an uploaded file (image or PDF, ≤ 8 MB) for a task.
 *
 * @return array|WP_Error {type, url, name}
 */
function sap_task_attach_file( $task, $file ) {
	if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		return new WP_Error( 'sap_att', 'فایلی نرسید.' );
	}
	if ( (int) $file['size'] > 8 * MB_IN_BYTES ) {
		return new WP_Error( 'sap_att', 'حداکثر حجم فایل ۸ مگابایت است.' );
	}
	$ok   = array( 'jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf' );
	$type = wp_check_filetype_and_ext( $file['tmp_name'], (string) $file['name'], $ok );
	if ( empty( $type['ext'] ) ) {
		return new WP_Error( 'sap_att', 'فقط تصویر (JPG، PNG، WebP) یا PDF.' );
	}
	$up  = wp_upload_dir();
	$dir = trailingslashit( $up['basedir'] ) . 'sokan-files/' . (int) $task['project_id'];
	wp_mkdir_p( $dir );
	$name = 't' . (int) $task['id'] . '-' . wp_generate_password( 10, false ) . '.' . $type['ext'];
	if ( ! @move_uploaded_file( $file['tmp_name'], $dir . '/' . $name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return new WP_Error( 'sap_att', 'ذخیره فایل ناموفق بود.' );
	}
	return array( 'type' => 0 === strpos( (string) $type['type'], 'image/' ) ? 'image' : 'file', 'url' => trailingslashit( $up['baseurl'] ) . 'sokan-files/' . (int) $task['project_id'] . '/' . $name, 'name' => sanitize_file_name( (string) $file['name'] ) );
}

/* ---------------------------------------------------------------------------
 * Endpoints
 * ------------------------------------------------------------------------- */

/**
 * The task, when the current user may work on it (assignee, or a full manager).
 */
function sap_task_for_user( $id ) {
	$t = sap_task( (int) $id );
	if ( ! $t ) {
		return new WP_Error( 'sap_task', 'کار پیدا نشد.', array( 'status' => 404 ) );
	}
	if ( ! sap_can() && (int) $t['assignee'] !== get_current_user_id() ) {
		return new WP_Error( 'sap_forbidden', 'این کار به شما سپرده نشده.', array( 'status' => 403 ) );
	}
	return $t;
}

add_action( 'rest_api_init', function () {
	$ns = 'seoactionplan/v1';
	register_rest_route( $ns, '/task/(?P<id>\d+)/submit', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task_for_user( $req['id'] );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$links = array_values( array_filter( array_map( 'esc_url_raw', array_map( 'trim', (array) $req->get_param( 'links' ) ) ) ) );
			$keep  = array_values( array_filter( $t['attachments'], function ( $a ) {
				return 'link' !== ( $a['type'] ?? '' );
			} ) );
			foreach ( $links as $l ) {
				$keep[] = array( 'type' => 'link', 'url' => $l, 'name' => '' );
			}
			$r = sap_task_submit( $t, (string) $req->get_param( 'result' ), null !== $req->get_param( 'spent' ) ? (string) $req->get_param( 'spent' ) : null, $keep, (string) $req->get_param( 'force' ) );
			return is_wp_error( $r ) ? $r : array_merge( array( 'ok' => true ), $r );
		},
	) );
	register_rest_route( $ns, '/task/(?P<id>\d+)/attach', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task_for_user( $req['id'] );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			if ( 'remove' === $req->get_param( 'do' ) ) {
				$url = (string) $req->get_param( 'url' );
				$att = array_values( array_filter( $t['attachments'], function ( $a ) use ( $url ) {
					return $a['url'] !== $url;
				} ) );
				sap_task_save( array( 'attachments' => $att ), $t['id'] );
				return array( 'ok' => true );
			}
			$files = $req->get_file_params();
			$a     = sap_task_attach_file( $t, $files['file'] ?? array() );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			$att   = $t['attachments'];
			$att[] = $a;
			sap_task_save( array( 'attachments' => $att ), $t['id'] );
			return array( 'ok' => true, 'file' => $a );
		},
	) );
	register_rest_route( $ns, '/task/(?P<id>\d+)/help', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task_for_user( $req['id'] );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$a = sap_ai_task_help( $t, (string) $req->get_param( 'question' ), (array) $req->get_param( 'history' ) );
			return is_wp_error( $a ) ? $a : array( 'ok' => true, 'answer' => $a );
		},
	) );
	register_rest_route( $ns, '/task/(?P<id>\d+)/ask', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task_for_user( $req['id'] );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$r = sap_question_add( $t, (string) $req->get_param( 'question' ) );
			return is_wp_error( $r ) ? $r : array( 'ok' => true, 'msg' => 'سوال برای مدیران ارسال شد؛ پاسخ با ایمیل و همین‌جا می‌رسد.' );
		},
	) );
	register_rest_route( $ns, '/task/(?P<id>\d+)/review', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task( (int) $req['id'] );
			if ( ! $t ) {
				return new WP_Error( 'sap_task', 'کار پیدا نشد.', array( 'status' => 404 ) );
			}
			if ( ! sap_can_review( $t ) ) {
				return new WP_Error( 'sap_forbidden', 'فقط مدیر سئو یا مدیر پروژه‌ای که این کار را ثبت کرده می‌تواند گزارش را تأیید کند.', array( 'status' => 403 ) );
			}
			$r = sap_task_review( $t, sanitize_key( (string) $req->get_param( 'do' ) ), (string) $req->get_param( 'note' ) );
			return is_wp_error( $r ) ? $r : array_merge( array( 'ok' => true ), $r );
		},
	) );
	register_rest_route( $ns, '/question/(?P<id>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => function ( WP_REST_Request $req ) {
			$r = sap_question_answer( (int) $req['id'], (string) $req->get_param( 'answer' ) );
			return is_wp_error( $r ) ? $r : array( 'ok' => true, 'msg' => 'پاسخ ارسال شد.' );
		},
	) );
	register_rest_route( $ns, '/proposal/(?P<id>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task( (int) $req['id'] );
			if ( ! $t || 'proposed' !== $t['status'] ) {
				return new WP_Error( 'sap_task', 'پیشنهاد پیدا نشد.', array( 'status' => 404 ) );
			}
			if ( 'reject' === $req->get_param( 'do' ) ) {
				sap_task_save( array( 'status' => 'dropped' ), $t['id'] );
				return array( 'ok' => true, 'msg' => 'پیشنهاد رد شد.' );
			}
			$data = array( 'status' => 'next' );
			if ( null !== $req->get_param( 'assignee' ) ) {
				$data['assignee'] = absint( $req->get_param( 'assignee' ) );
			}
			if ( '' !== (string) $req->get_param( 'due_date' ) ) {
				$data['due_date'] = (string) $req->get_param( 'due_date' );
			}
			sap_task_save( $data, $t['id'] );
			return array( 'ok' => true, 'msg' => 'تأیید شد و به مسئول واگذار شد.' );
		},
	) );
	register_rest_route( $ns, '/task-brief', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return sap_can() || sap_is_pm();
		},
		'callback'            => function ( WP_REST_Request $req ) {
			$r = sap_ai_task_brief( array(
				'project_id' => absint( $req->get_param( 'project_id' ) ),
				'title'      => (string) $req->get_param( 'title' ),
				'notes'      => (string) $req->get_param( 'notes' ),
				'context'    => sanitize_key( (string) $req->get_param( 'context' ) ),
				'url'        => esc_url_raw( (string) $req->get_param( 'url' ) ),
				'due_date'   => sanitize_text_field( (string) $req->get_param( 'due_date' ) ),
			) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			// Saved straight into the task when asked from a task card.
			$tid = absint( $req->get_param( 'task_id' ) );
			$saved_check = false;
			if ( $tid && sap_can() && ( $old = sap_task( $tid ) ) ) {
				$save = array( 'notes' => $r['notes'], 'outcome' => $r['outcome'] );
				if ( $r['checklist'] && ! $old['checklist'] ) {
					$save['checklist'] = implode( "\n", $r['checklist'] );
					$saved_check       = true;
				}
				sap_task_save( $save, $tid );
			}
			return array( 'ok' => true, 'notes' => $r['notes'], 'outcome' => $r['outcome'], 'checklist' => $r['checklist'], 'checklist_saved' => $saved_check, 'title' => $r['title'], 'split' => $r['split'] );
		},
	) );
} );

/**
 * Project manager's form (admin-post).
 */
add_action( 'admin_post_sap_pm_task', function () {
	if ( ! ( sap_can() || sap_is_pm() ) || ! isset( $_POST['_sap_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_sap_nonce'] ) ), 'sap_pm_task' ) ) {
		wp_die( 'دسترسی غیرمجاز', 403 );
	}
	$r = sap_pm_propose( array(
		'project_id' => sap_post( 'project_id' ),
		'title'      => sap_post( 'title' ),
		'notes'      => sap_post( 'notes' ),
		'outcome'    => sap_post( 'outcome' ),
		'context'    => sap_post( 'context' ),
		'assignee'   => sap_post( 'assignee' ),
		'due_date'   => sap_post( 'due_date' ),
		'url'        => sap_post( 'url' ),
		'effort'     => sap_post( 'effort' ),
		'checklist'  => sap_checklist_posted(),
		'repeat_every' => sap_post( 'repeat_every' ),
		'section'    => sap_post( 'section' ),
		'dup_ok'     => sap_post( 'dup_ok' ),
	) );
	if ( ! is_wp_error( $r ) && $r ) {
		sap_work_from_post( (int) $r );
	}
	if ( ! is_wp_error( $r ) && $r && '' !== (string) sap_post( 'draft_id' ) ) {
		sap_draft_done( sanitize_key( (string) sap_post( 'draft_id' ) ), (int) $r ); // Completed from a draft.
	}
	sap_back( sap_url( 'pm' ), is_wp_error( $r ) ? $r->get_error_message() : ( sap_can() ? 'کار ثبت و واگذار شد.' : 'کار ثبت شد و بعد از تأیید مدیر سئو به مسئول واگذار می‌شود.' ), ! is_wp_error( $r ) );
} );

/**
 * Checklist text from a task form: the «کار چک‌لیستی» switch decides; null when the form has no checklist field.
 */
function sap_checklist_posted() {
	// phpcs:disable WordPress.Security.NonceVerification
	if ( ! isset( $_POST['checklist_sent'] ) ) {
		return null;
	}
	return ! empty( $_POST['has_checklist'] ) ? sanitize_textarea_field( wp_unslash( (string) ( $_POST['checklist'] ?? '' ) ) ) : '';
	// phpcs:enable
}
