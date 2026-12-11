<?php
/**
 * Task quality gate: every new task is measured before it is saved, the way
 * modern task systems do it — specific (a clear action on a named object),
 * measurable (a count, a page, a deliverable or a checklist), achievable in its
 * time (volume against the deadline and the hours), one piece of work (not
 * several hidden in one title) and with a description the person can act on.
 *
 * Rules run on every keystroke in the form (cheap, no AI) and again on the
 * server when the form is submitted; a «blocking» issue stops the save for
 * everyone. The AI «شفاف‌سازی» then turns the description into a checklist.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Vague phrases that say nothing about what to deliver.
 */
function sap_quality_vague() {
	return array(
		'بررسی سایت', 'بررسی کلی', 'تغییرات لازم', 'اصلاحات لازم', 'کارهای لازم', 'موارد لازم', 'اقدامات لازم',
		'موارد مختلف', 'کارهای مختلف', 'بهبود سایت', 'بهتر کردن سایت', 'رفع مشکلات سایت', 'رفع مشکلات', 'رسیدگی به سایت',
		'پیگیری کارها', 'انجام کارها', 'کارهای باقی', 'و غیره', 'و ...', 'چک کردن سایت', 'هر چی لازمه', 'مرتب کردن سایت',
		'کارهای سئو', 'سئو سایت', 'بهینه سازی سایت', 'بهینه‌سازی سایت',
	);
}

/**
 * Verbs that start a concrete action.
 */
function sap_quality_verbs() {
	return array(
		'نوشتن', 'نگارش', 'طراحی', 'ساخت', 'ایجاد', 'آپلود', 'بارگذاری', 'درج', 'ثبت', 'اضافه', 'افزودن', 'حذف', 'ویرایش',
		'بهینه', 'رفع', 'اصلاح', 'تهیه', 'تنظیم', 'نصب', 'پیکربندی', 'راه', 'ارسال', 'انتشار', 'منتشر', 'ریدایرکت', 'انتقال',
		'تحقیق', 'تحلیل', 'آنالیز', 'استخراج', 'مقایسه', 'تکمیل', 'ادغام', 'اتصال', 'تست', 'بررسی', 'کنترل', 'تأیید', 'تایید',
		'تحویل', 'دریافت', 'آموزش', 'برگزاری', 'جلسه', 'تماس', 'پاسخ', 'به‌روزرسانی', 'بروزرسانی', 'آپدیت', 'بازنویسی', 'ترجمه',
		'عکاسی', 'ویرایش', 'فشرده', 'لینک', 'ساختن', 'خرید', 'تمدید', 'فعال', 'غیرفعال', 'مستندسازی', 'گزارش', 'برنامه‌ریزی',
	);
}

/**
 * Minutes one unit of a counted job usually takes (for «is the deadline possible?»).
 *
 * @return array regex (Persian noun) => minutes per unit
 */
function sap_quality_units() {
	return array(
		'محصول'        => 12,
		'مقاله'        => 240,
		'صفحه'         => 90,
		'دسته'         => 60,
		'دسته‌بندی'    => 60,
		'تصویر|عکس'    => 6,
		'لینک'         => 4,
		'ویدیو|ویدئو'  => 120,
		'پست'          => 45,
		'توضیحات'      => 20,
		'کلمه'         => 3,
		'برند'         => 30,
	);
}

/**
 * Persian / Arabic digits to Latin, and «۲٬۰۰۰» to 2000.
 */
function sap_quality_num( $s ) {
	return (string) preg_replace( '/(?<=\d)[,٬](?=\d{3})/u', '', sap_norm_text( (string) $s ) );
}

/**
 * Working hours between today and a deadline (Saturday–Thursday, 6 h a day).
 */
function sap_quality_hours_until( $due ) {
	$from = strtotime( current_time( 'Y-m-d' ) );
	$to   = strtotime( (string) $due );
	if ( ! $to || $to < $from ) {
		return 0;
	}
	$days = 0;
	for ( $d = $from; $d <= $to && $days < 400; $d += DAY_IN_SECONDS ) {
		if ( 5 !== (int) gmdate( 'w', $d ) ) {
			++$days;
		}
	}
	return $days * 6;
}

/**
 * Measure a task before it is saved.
 *
 * @param array $f title, notes, checklist (text or array), due_date, effort, assignee, url.
 * @param bool  $strict A project manager's task: description and deadline are required too.
 * @return array {score 0–100, block bool, issues: [{level: block|warn, msg, fix}], hours: estimated hours or 0, units: [n, noun]}
 */
function sap_task_quality( $f, $strict = false ) {
	$title  = trim( preg_replace( '/\s+/u', ' ', sap_quality_num( $f['title'] ?? '' ) ) );
	$notes  = trim( (string) ( $f['notes'] ?? '' ) );
	$check  = is_array( $f['checklist'] ?? null ) ? $f['checklist'] : array_filter( array_map( 'trim', preg_split( '/\n+/u', (string) ( $f['checklist'] ?? '' ) ) ), 'strlen' );
	$due    = (string) ( $f['due_date'] ?? '' );
	$effort = (float) sap_quality_num( (string) ( $f['effort'] ?? 0 ) );
	$issues = array();
	$add    = function ( $level, $msg, $fix = '' ) use ( &$issues ) {
		$issues[] = array( 'level' => $level, 'msg' => $msg, 'fix' => $fix );
	};
	$words = sap_task_title_words( $title );

	// 1. Specific: not a vague phrase, long enough to name the object.
	foreach ( sap_quality_vague() as $v ) {
		if ( false !== mb_strpos( $title, $v ) ) {
			$add( 'block', 'عنوان کلی است («' . $v . '»): معلوم نیست دقیقاً چه چیزی، روی کدام صفحه یا بخش، باید تحویل شود.', 'به‌جایش بنویسید چه کاری روی چه چیزی، مثلاً «رفع خطای ۴۰۴ در ۱۲ لینک داخلی صفحه دسته کفش» یا «نوشتن توضیحات ۲۰ محصول دسته اسکوتر».' );
			break;
		}
	}
	if ( mb_strlen( $title ) < 12 || count( $words ) < 3 ) {
		$add( 'block', 'عنوان خیلی کوتاه است و کار را مشخص نمی‌کند.', 'فعل + موضوع دقیق + (تعداد یا صفحه) را بنویسید.' );
	}
	// 2. An action verb.
	$has_verb = false;
	foreach ( sap_quality_verbs() as $v ) {
		if ( false !== mb_strpos( $title, $v ) ) {
			$has_verb = true;
			break;
		}
	}
	if ( ! $has_verb ) {
		$add( 'warn', 'عنوان با یک فعل اجرایی شروع نشده؛ معلوم نیست کار چیست (نوشتن؟ آپلود؟ رفع؟).', 'با فعل شروع کنید: «آپلود …»، «نوشتن …»، «رفع …».' );
	}
	// 3. One piece of work: several actions in one title belong to a checklist or separate tasks.
	$verbs_in = 0;
	foreach ( sap_quality_verbs() as $v ) {
		$verbs_in += (int) preg_match( '/(^|\s)' . preg_quote( $v, '/' ) . '/u', $title );
	}
	if ( $verbs_in >= 3 || substr_count( $title, '،' ) >= 2 ) {
		$add( 'warn', 'چند کار در یک عنوان آمده است.', 'کار اصلی را عنوان کنید و بقیه را آیتم چک‌لیست یا کار جدا کنید.' );
	}
	// 4. Measurable: a count, a page, a deliverable list.
	$n    = 0;
	$noun = '';
	if ( preg_match( '/(\d+)\s*(?:عدد|تا)?\s*(' . implode( '|', array_keys( sap_quality_units() ) ) . ')/u', $title, $m ) ) {
		$n    = (int) $m[1];
		$noun = $m[2];
	}
	$measurable = $n || preg_match( '/\d/u', $title ) || count( $check ) >= 2 || '' !== trim( (string) ( $f['url'] ?? '' ) ) || preg_match( '/«[^»]{2,}»|صفحه\s+\S+|دسته\s+\S+/u', $title );
	if ( ! $measurable ) {
		$add( $strict ? 'block' : 'warn', 'قابل اندازه‌گیری نیست: نه تعداد دارد، نه صفحه یا آدرس مشخص، نه چک‌لیست.', 'تعداد (مثلاً ۲۰ محصول)، صفحه یا آدرس را بنویسید، یا چک‌لیست بسازید.' );
	}
	// 5. Achievable: volume against the deadline and the hours.
	$hours = 0;
	if ( $n ) {
		foreach ( sap_quality_units() as $re => $min ) {
			if ( preg_match( '/^(' . $re . ')$/u', $noun ) ) {
				$hours = round( $n * $min / 60, 1 );
				break;
			}
		}
	}
	if ( $hours && '' !== $due ) {
		$avail = sap_quality_hours_until( $due );
		if ( $hours > max( 6, $avail ) * 1.5 ) {
			$per_week = max( 1, (int) floor( 30 * 60 / max( 1, $hours * 60 / $n ) ) );
			$add( 'block', sprintf( '%s %s حدود %s ساعت کار است، ولی تا ددلاین فقط حدود %s ساعت کاری فرصت هست.', sap_num( $n ), $noun, sap_num( $hours ), sap_num( $avail ) ), sprintf( 'کار را فازبندی کنید: هر هفته حدود %s %s (یک نفر، ۳۰ ساعت در هفته)، هر فاز یک کار با ددلاین خودش.', sap_num( $per_week ), $noun ) );
		}
	}
	if ( $hours && $effort && $hours > $effort * 2.5 ) {
		$add( 'warn', sprintf( 'زمان تخمینی (%s ساعت) با حجم کار (حدود %s ساعت) جور نیست.', sap_num( $effort, 1 ), sap_num( $hours ) ), 'زمان تخمینی را واقعی کنید یا کار را کوچک‌تر کنید.' );
	}
	// 6. A description the person can act on; long prose becomes a checklist.
	if ( '' === $notes && count( $check ) < 2 ) {
		$add( $strict ? 'block' : 'warn', 'توضیحات و چک‌لیست ندارد؛ انجام‌دهنده نمی‌داند دقیقاً چه تحویل بدهد.', 'یکی دو خط بنویسید و «شفاف‌سازی» را بزنید تا چک‌لیست و معیار تحویل ساخته شود.' );
	}
	$sentences = preg_split( '/[\.\n؛]+/u', $notes );
	if ( mb_strlen( $notes ) > 350 && count( array_filter( $sentences, 'strlen' ) ) >= 4 && count( $check ) < 2 ) {
		$add( 'warn', 'توضیحات طولانی است و چند کار در دل متن آمده.', '«شفاف‌سازی» را بزنید تا متن به چک‌لیست قدم‌به‌قدم تبدیل شود؛ با تیک همه آیتم‌ها کار کامل است.' );
	}
	// 7. Time-bound and owned.
	if ( '' === $due ) {
		$add( $strict ? 'block' : 'warn', 'ددلاین ندارد.', 'ددلاین بگذارید؛ کار در هفته همان ددلاین در اکشن پلن قرار می‌گیرد.' );
	}
	if ( array_key_exists( 'assignee', $f ) && ! (int) $f['assignee'] ) {
		$add( 'warn', 'مسئول ندارد.', 'مسئول انجام را انتخاب کنید.' );
	}
	$score = 100;
	foreach ( $issues as $i ) {
		$score -= 'block' === $i['level'] ? 30 : 10;
	}
	return array(
		'score'  => max( 0, $score ),
		'block'  => (bool) array_filter( $issues, function ( $i ) {
			return 'block' === $i['level'];
		} ),
		'issues' => $issues,
		'hours'  => $hours,
		'units'  => $n ? array( $n, $noun ) : array(),
	);
}

/**
 * The blocking issues of a new task as one message ('' when it may be saved).
 */
function sap_task_quality_error( $f, $strict = false ) {
	$q = sap_task_quality( $f, $strict );
	if ( ! $q['block'] ) {
		return '';
	}
	$msgs = array();
	foreach ( $q['issues'] as $i ) {
		if ( 'block' === $i['level'] ) {
			$msgs[] = $i['msg'] . ( '' !== $i['fix'] ? ' ' . $i['fix'] : '' );
		}
	}
	return 'کار ثبت نشد؛ کیفیت تعریف کار کافی نیست: ' . implode( ' | ', $msgs );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/task/quality', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return sap_can() || sap_is_pm();
		},
		'callback'            => function ( WP_REST_Request $req ) {
			$f = array();
			foreach ( array( 'title', 'notes', 'checklist', 'due_date', 'effort', 'assignee', 'url' ) as $k ) {
				if ( null !== $req->get_param( $k ) ) {
					$f[ $k ] = $req->get_param( $k );
				}
			}
			return array( 'ok' => true ) + sap_task_quality( $f, sap_is_pm() && ! sap_can() );
		},
	) );
} );
