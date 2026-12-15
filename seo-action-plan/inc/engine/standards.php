<?php
/**
 * Work standards («استاندارد کار»): the agency's definition of done for one kind
 * of work — publishing an article, uploading products, moving a host, getting
 * Enamad. A service says WHAT is done and WHEN; a standard says HOW each piece
 * is done right.
 *
 * Steps sit in three parts: «قبل از شروع» (once), «برای هر واحد» (a column of
 * the task's grid, e.g. every product) and «بعد از پایان» (once). A step can be
 * required (the task cannot be closed without it) or a waiting step (on the
 * client or an outside office). A standard can ask for the published link of
 * every unit and for the first unit to be approved before the rest are done.
 *
 * Applied to a task, the standard is copied into the task (`work`), so later
 * edits to the standard do not change work already under way.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

const SAP_STD_OPT = 'sap_standards';
const SAP_STD_TAB = 'استاندارد';

function sap_std_parts() {
	return array( 'pre' => 'قبل از شروع', 'row' => 'برای هر واحد', 'post' => 'بعد از پایان' );
}

/**
 * All standards: id => {id, name, desc, unit, match, link, sample, steps[{id,t,s,req,wait}], sheet, sheet_at, at}.
 * The first call fills in the agency's starter standards.
 */
function sap_standards() {
	$all = get_option( SAP_STD_OPT, null );
	if ( ! is_array( $all ) ) {
		$all = sap_std_seed_all();
		update_option( SAP_STD_OPT, $all, false );
	}
	return $all;
}

function sap_standard( $id ) {
	return sap_standards()[ sanitize_key( (string) $id ) ] ?? null;
}

function sap_standards_put( $all ) {
	update_option( SAP_STD_OPT, $all, false );
}

/**
 * A standard by its name (the «استاندارد کار» column of a service checklist).
 */
function sap_standard_by_name( $name ) {
	$name = trim( (string) $name );
	if ( '' === $name ) {
		return null;
	}
	foreach ( sap_standards() as $s ) {
		if ( $s['name'] === $name || $s['id'] === $name ) {
			return $s;
		}
	}
	return null;
}

/**
 * One step, cleaned.
 */
function sap_std_step( $t, $s = 'row', $req = 1, $wait = 0, $id = '' ) {
	$t = mb_substr( trim( sanitize_text_field( (string) $t ) ), 0, 200 );
	return array(
		'id'   => '' !== $id ? sanitize_key( $id ) : 'p' . substr( md5( $t . $s . microtime() . wp_rand() ), 0, 7 ),
		't'    => $t,
		's'    => isset( sap_std_parts()[ $s ] ) ? $s : 'row',
		'req'  => $req ? 1 : 0,
		'wait' => $wait ? 1 : 0,
	);
}

/**
 * The steps of a part.
 */
function sap_std_steps( $std, $part ) {
	return array_values( array_filter( (array) ( $std['steps'] ?? array() ), function ( $s ) use ( $part ) {
		return $s['s'] === $part;
	} ) );
}

/* ---------------------------------------------------------------------------
 * Starter standards (editable; «بازگردانی» adds back any that were deleted)
 * ------------------------------------------------------------------------- */

function sap_std_seed_defs() {
	$o = function ( $t, $req = 1, $wait = 0 ) {
		return array( $t, $req, $wait );
	};
	return array(
		'host'    => array( 'name' => 'انتقال هاست', 'unit' => '', 'match' => 'انتقال هاست,انتقال سایت,تغییر هاست,مهاجرت هاست', 'link' => 0, 'sample' => 0, 'desc' => 'بدون از دست رفتن داده، ایمیل، فرم و رتبه.',
			'pre'  => array( $o( 'دریافت دسترسی هاست قبلی و جدید از کارفرما', 1, 1 ), $o( 'بکاپ کامل فایل‌ها و دیتابیس؛ یک نسخه بیرون از هر دو سرور' ), $o( 'ثبت وضعیت قبل: سرعت صفحه اصلی، فرم‌ها، ایمیل‌ها، درگاه پرداخت' ), $o( 'کم کردن TTL رکوردهای دامنه یک روز قبل', 0 ) ),
			'post' => array( $o( 'انتقال فایل‌ها و دیتابیس به هاست جدید' ), $o( 'تست سایت روی هاست جدید قبل از تغییر DNS' ), $o( 'نصب SSL روی هاست جدید' ), $o( 'تغییر DNS یا NS در ساعت کم‌ترافیک' ), $o( 'تست بعد از انتقال: صفحه اصلی، محصول، سبد و پرداخت، فرم‌ها، ورود کاربر' ), $o( 'تست ارسال و دریافت ایمیل' ), $o( 'بررسی کرون، کش و بکاپ خودکار روی هاست جدید' ), $o( 'سرچ کنسول: خطای تازه نباشد (۳ روز بعد)', 1, 1 ), $o( 'مقایسه سرعت با قبل از انتقال' ), $o( 'هاست قبلی تا ۷ روز نگه داشته و بعد لغو شود', 0 ), $o( 'اطلاع به کارفرما با خلاصه تست‌ها' ) ),
		),
		'product' => array( 'name' => 'آپلود محصول', 'unit' => 'محصول', 'match' => 'آپلود محصول,بارگذاری محصول,ثبت محصول,درج محصول,افزودن محصول', 'link' => 1, 'sample' => 1, 'desc' => 'هر محصول کامل، درست و قابل‌فروش؛ نمونه اول را سرپرست تأیید می‌کند.',
			'pre'  => array( $o( 'دریافت فایل اطلاعات و تصاویر محصولات از کارفرما', 1, 1 ), $o( 'ساخت دسته‌ها، ویژگی‌ها و برندها قبل از آپلود' ) ),
			'row'  => array( $o( 'نام دقیق' ), $o( 'دسته‌بندی درست' ), $o( 'قیمت، موجودی و SKU' ), $o( 'ویژگی‌ها و متغیرها' ), $o( 'تصویر شاخص و گالری: فشرده، webp، نام انگلیسی، alt' ), $o( 'توضیح کوتاه' ), $o( 'توضیح کامل', 0 ), $o( 'نامک انگلیسی' ), $o( 'برچسب و برند', 0 ), $o( 'عنوان و متای سئو', 0 ), $o( 'بررسی نمایش در سایت (دسکتاپ و موبایل)' ) ),
			'post' => array( $o( 'پاک کردن کش و بررسی صفحه دسته‌ها' ) ),
		),
		'basalam' => array( 'name' => 'آپلود محصول باسلام', 'unit' => 'محصول', 'match' => 'محصول باسلام,بارگذاری محصول باسلام,آپلود محصول باسلام', 'link' => 1, 'sample' => 1, 'desc' => 'محصول کامل در غرفه باسلام.',
			'pre'  => array( $o( 'دریافت تصاویر، قیمت و موجودی از کارفرما', 1, 1 ) ),
			'row'  => array( $o( 'عنوان قابل‌جستجو' ), $o( 'دسته‌بندی باسلام' ), $o( 'قیمت، موجودی و وزن' ), $o( 'تصاویر با کیفیت (حداقل ۳ تصویر)' ), $o( 'توضیحات و ویژگی‌ها' ), $o( 'زمان آماده‌سازی و روش ارسال' ), $o( 'قرار دادن در قفسه مناسب', 0 ), $o( 'ویدیو', 0 ) ),
			'post' => array(),
		),
		'torob'   => array( 'name' => 'ادغام محصول در ترب', 'unit' => 'محصول', 'match' => 'ادغام ترب,ادغام محصول در ترب,ادغام محصولات', 'link' => 1, 'sample' => 0, 'desc' => 'هر محصول در صفحه درست ترب و با قیمت درست.',
			'pre'  => array( $o( 'اتصال سایت یا فید به پنل ترب' ) ),
			'row'  => array( $o( 'پیدا کردن صفحه درست محصول در ترب' ), $o( 'درخواست ادغام' ), $o( 'تطبیق قیمت و موجودی' ), $o( 'تأیید ادغام توسط ترب', 1, 1 ) ),
			'post' => array( $o( 'بررسی محصولات ادغام‌نشده و علت' ) ),
		),
		'publish' => array( 'name' => 'انتشار محتوا', 'unit' => 'مقاله', 'match' => 'انتشار مقاله,نوشتن مقاله,تولید مقاله,انتشار محتوا,تولید محتوا', 'link' => 1, 'sample' => 0, 'desc' => 'هر مقاله با استاندارد سئو منتشر و ایندکس می‌شود.',
			'pre'  => array(),
			'row'  => array( $o( 'کلمه اصلی و هم‌گروه‌ها از نقشه کلمات' ), $o( 'عنوان: کلمه در ابتدا، با عدد، سؤال یا تمایز' ), $o( 'متا و نامک انگلیسی کوتاه' ), $o( 'پاراگراف اول: پاسخ کوتاه و جذاب' ), $o( 'زیرعنوان‌ها با کلمات هم‌گروه' ), $o( 'لیست، جدول یا نقل‌قول', 0 ), $o( 'تصاویر webp با alt و تصویر شاخص' ), $o( 'لینک داخلی با انکر کلمه + لینک به منبع معتبر' ), $o( 'دسته‌بندی و اسکیمای FAQ', 0 ), $o( 'لینک از ۲ تا ۳ صفحه قدیمی به مقاله' ), $o( 'ارسال به ایندکس با URL Inspection' ) ),
			'post' => array(),
		),
		'update'  => array( 'name' => 'آپدیت محتوا', 'unit' => 'صفحه', 'match' => 'آپدیت محتوا,بروزرسانی محتوا,به‌روزرسانی محتوا,آپدیت مقاله', 'link' => 1, 'sample' => 0, 'desc' => 'صفحه قدیمی با داده سرچ کنسول و رقبا بهتر می‌شود.',
			'pre'  => array(),
			'row'  => array( $o( 'کوئری‌های هم‌مفهوم سرچ کنسول در متن و زیرعنوان' ), $o( 'عنوان و متا با کوئری‌های پرایمپرشن' ), $o( 'مقایسه با رتبه ۱ تا ۳ و افزودن کمبودها' ), $o( 'پاراگراف اول بهتر و جدول', 0 ), $o( 'حذف بخش‌های قدیمی و اضافه', 0 ), $o( 'لینک داخلی از صفحات دیگر' ), $o( 'به‌روزرسانی تاریخ و ارسال به ایندکس' ) ),
			'post' => array(),
		),
		'report'  => array( 'name' => 'رپورتاژ', 'unit' => 'رپورتاژ', 'match' => 'رپورتاژ,بک‌لینک,بک لینک', 'link' => 1, 'sample' => 0, 'desc' => 'رپورتاژی که هم لینک می‌دهد هم خوانده می‌شود.',
			'pre'  => array(),
			'row'  => array( $o( 'کلمه هدف از کوئری‌های پرکلیک یا لانگ‌تیل' ), $o( 'انتخاب سایت ناشر: مرتبط، ایندکس، لینک‌های خروجی کم' ), $o( 'سفارش متن: پاسخ در پاراگراف اول، عنوان جذاب، تصویر یکتا' ), $o( 'یک لینک به سایت با انکر طبیعی' ), $o( 'انتشار توسط ناشر', 1, 1 ), $o( 'بررسی ایندکس رپورتاژ' ) ),
			'post' => array(),
		),
		'enamad'  => array( 'name' => 'دریافت اینماد', 'unit' => '', 'match' => 'اینماد,نماد اعتماد', 'link' => 0, 'sample' => 0, 'desc' => 'از آماده‌سازی سایت تا نصب نماد؛ مراحل منتظر، کار را عقب‌افتاده نشان نمی‌دهند.',
			'pre'  => array( $o( 'دریافت مدارک: کارت ملی، شماره همراه به نام خود متقاضی، آدرس و کدپستی، تلفن ثابت', 1, 1 ), $o( 'سایت آماده: SSL، صفحات درباره ما، تماس با ما (آدرس و تلفن)، قوانین' ), $o( 'محصولات یا خدمات با قیمت و دکمه خرید یا ثبت سفارش' ) ),
			'post' => array( $o( 'ثبت‌نام در enamad.ir و تکمیل اطلاعات' ), $o( 'احراز هویت متقاضی', 1, 1 ), $o( 'ثبت دامنه و تأیید مالکیت (کد یا فایل در سایت)' ), $o( 'تأیید ایمیل و تلفن' ), $o( 'بررسی کارشناس اینماد', 1, 1 ), $o( 'نصب کد نماد در فوتر سایت' ), $o( 'بررسی نمایش و لینک نماد در همه صفحات' ) ),
		),
		'gsc'     => array( 'name' => 'راه‌اندازی سرچ کنسول و آنالیتیکس', 'unit' => '', 'match' => 'راه اندازی سرچ کنسول,اتصال سرچ کنسول,راه‌اندازی آنالیتیکس,اتصال آنالیتیکس', 'link' => 0, 'sample' => 0, 'desc' => '',
			'pre'  => array( $o( 'دسترسی یا ایمیل تیم در سرچ کنسول و GA4', 1, 1 ) ),
			'post' => array( $o( 'تأیید مالکیت دامنه (Domain property)' ), $o( 'ثبت نقشه سایت' ), $o( 'نصب GA4 و تست Realtime' ), $o( 'تعریف رویدادهای کلیدی (خرید، فرم، تماس)' ), $o( 'اتصال سرچ کنسول به GA4', 0 ), $o( 'اتصال در سکان' ) ),
		),
		'category' => array( 'name' => 'ساخت صفحه دسته', 'unit' => 'صفحه', 'match' => 'ساخت صفحه دسته,محتوای صفحات دسته,محتوای صفحه دسته,صفحات دسته', 'link' => 1, 'sample' => 0, 'desc' => '',
			'pre'  => array(),
			'row'  => array( $o( 'کلمه اصلی دسته از نقشه کلمات' ), $o( 'عنوان و متا' ), $o( 'متن بالای دسته (کوتاه)' ), $o( 'متن پایین و FAQ', 0 ), $o( 'لینک داخلی به زیردسته‌ها و مقالات' ), $o( 'بررسی ایندکس' ) ),
			'post' => array(),
		),
		'launch'  => array( 'name' => 'تحویل سایت (لانچ)', 'unit' => '', 'match' => 'لانچ,تحویل سایت,انتشار سایت', 'link' => 0, 'sample' => 0, 'desc' => '',
			'pre'  => array( $o( 'تأیید نهایی طراحی و محتوا توسط کارفرما', 1, 1 ) ),
			'post' => array( $o( 'برداشتن noindex و تیک «جلوگیری از ایندکس»' ), $o( 'SSL و ریدایرکت به https' ), $o( 'تست فرم‌ها، پرداخت و ایمیل‌ها' ), $o( 'سرعت موبایل صفحه اصلی' ), $o( 'robots.txt و نقشه سایت' ), $o( 'سرچ کنسول و آنالیتیکس' ), $o( 'بکاپ خودکار و امنیت' ), $o( 'آموزش پنل به کارفرما', 0 ) ),
		),
		'monthly' => array( 'name' => 'گزارش ماهانه', 'unit' => '', 'match' => 'گزارش ماهانه', 'link' => 0, 'sample' => 0, 'desc' => '',
			'pre'  => array(),
			'post' => array( $o( 'کلیک، ایمپرشن و CTR نسبت به ماه قبل' ), $o( 'رتبه کلمات قرارداد' ), $o( 'کارهای انجام‌شده از چک‌لیست قرارداد' ), $o( 'برنامه ماه بعد و آنچه از کارفرما لازم است' ), $o( 'ارسال برای کارفرما' ) ),
		),
	);
}

function sap_std_seed_all() {
	$out = array();
	foreach ( sap_std_seed_defs() as $k => $d ) {
		$steps = array();
		foreach ( array( 'pre', 'row', 'post' ) as $part ) {
			foreach ( (array) ( $d[ $part ] ?? array() ) as $i => $x ) {
				$steps[] = sap_std_step( $x[0], $part, $x[1], $x[2], $k . $part[0] . $i );
			}
		}
		$out[ 'sd' . $k ] = array( 'id' => 'sd' . $k, 'name' => $d['name'], 'desc' => $d['desc'], 'unit' => $d['unit'], 'match' => $d['match'], 'link' => $d['link'], 'sample' => $d['sample'], 'steps' => $steps, 'seed' => $k, 'at' => sap_now() );
	}
	return $out;
}

/**
 * Put back the starter standards that are missing (deleted ones); edited ones stay.
 */
function sap_std_restore() {
	$all = sap_standards();
	$n   = 0;
	foreach ( sap_std_seed_all() as $id => $s ) {
		if ( ! isset( $all[ $id ] ) ) {
			$all[ $id ] = $s;
			++$n;
		}
	}
	sap_standards_put( $all );
	return $n;
}

/* ---------------------------------------------------------------------------
 * Editing
 * ------------------------------------------------------------------------- */

/**
 * Create or update a standard's own fields (and, from a file, its steps).
 */
function sap_std_save( $id, $f, $steps = null ) {
	$all  = sap_standards();
	$id   = sanitize_key( (string) $id );
	$name = mb_substr( trim( sanitize_text_field( (string) ( $f['name'] ?? ( $all[ $id ]['name'] ?? '' ) ) ) ), 0, 80 );
	if ( '' === $name ) {
		return new WP_Error( 'sap_std', 'نام استاندارد را بنویسید.' );
	}
	if ( '' === $id || ! isset( $all[ $id ] ) ) {
		$id         = 'sd' . substr( md5( $name . microtime() ), 0, 8 );
		$all[ $id ] = array( 'id' => $id, 'desc' => '', 'unit' => '', 'match' => '', 'link' => 0, 'sample' => 0, 'steps' => array() );
	}
	$s         = &$all[ $id ];
	$s['name'] = $name;
	foreach ( array( 'desc' => 300, 'unit' => 20, 'match' => 300 ) as $k => $max ) {
		if ( isset( $f[ $k ] ) ) {
			$s[ $k ] = mb_substr( trim( sanitize_text_field( (string) $f[ $k ] ) ), 0, $max );
		}
	}
	foreach ( array( 'link', 'sample' ) as $k ) {
		if ( isset( $f[ $k ] ) ) {
			$s[ $k ] = empty( $f[ $k ] ) ? 0 : 1;
		}
	}
	if ( null !== $steps ) {
		$s['steps'] = $steps;
	}
	$s['at'] = sap_now();
	unset( $s );
	sap_standards_put( $all );
	sap_std_sheet_dirty( $id );
	return $all[ $id ];
}

/**
 * Step edits: add, set (t/req/wait/s), remove, move.
 */
function sap_std_step_edit( $id, $op, $a ) {
	$all = sap_standards();
	if ( ! isset( $all[ $id ] ) ) {
		return new WP_Error( 'sap_std', 'استاندارد پیدا نشد.', array( 'status' => 404 ) );
	}
	$steps = &$all[ $id ]['steps'];
	$pid   = sanitize_key( (string) ( $a['step'] ?? '' ) );
	$at    = null;
	foreach ( $steps as $i => $st ) {
		if ( $st['id'] === $pid ) {
			$at = $i;
		}
	}
	switch ( $op ) {
		case 'add':
			$t = trim( (string) ( $a['t'] ?? '' ) );
			if ( '' === $t ) {
				return new WP_Error( 'sap_std', 'متن مرحله را بنویسید.' );
			}
			$steps[] = sap_std_step( $t, (string) ( $a['s'] ?? 'row' ), ! isset( $a['req'] ) || ! empty( $a['req'] ), ! empty( $a['wait'] ) );
			break;
		case 'set':
			if ( null === $at ) {
				return new WP_Error( 'sap_std', 'مرحله پیدا نشد.' );
			}
			if ( isset( $a['t'] ) && '' !== trim( (string) $a['t'] ) ) {
				$steps[ $at ]['t'] = mb_substr( trim( sanitize_text_field( (string) $a['t'] ) ), 0, 200 );
			}
			foreach ( array( 'req', 'wait' ) as $k ) {
				if ( isset( $a[ $k ] ) ) {
					$steps[ $at ][ $k ] = empty( $a[ $k ] ) || 'false' === $a[ $k ] ? 0 : 1;
				}
			}
			if ( isset( $a['s'] ) && isset( sap_std_parts()[ $a['s'] ] ) ) {
				$steps[ $at ]['s'] = $a['s'];
			}
			break;
		case 'remove':
			if ( null !== $at ) {
				array_splice( $steps, $at, 1 );
			}
			break;
		case 'move':
			if ( null === $at ) {
				break;
			}
			$dir = 'up' === ( $a['dir'] ?? '' ) ? -1 : 1;
			for ( $j = $at + $dir; $j >= 0 && $j < count( $steps ); $j += $dir ) {
				if ( $steps[ $j ]['s'] === $steps[ $at ]['s'] ) {
					$tmp           = $steps[ $j ];
					$steps[ $j ]   = $steps[ $at ];
					$steps[ $at ]  = $tmp;
					break;
				}
			}
			break;
		default:
			return new WP_Error( 'sap_std', 'درخواست نامعتبر.', array( 'status' => 400 ) );
	}
	unset( $steps );
	$all[ $id ]['at'] = sap_now();
	sap_standards_put( $all );
	sap_std_sheet_dirty( $id );
	return $all[ $id ];
}

/**
 * Steps from a table (xlsx / csv / Google Sheet): «مرحله، بخش، ضروری، منتظر».
 *
 * @return array Steps (empty when nothing was found).
 */
function sap_std_parse_rows( $rows ) {
	$rows = array_values( (array) $rows );
	$head = array_map( function ( $h ) {
		return trim( (string) $h );
	}, (array) ( $rows[0] ?? array() ) );
	$col  = array( 't' => 0, 's' => null, 'req' => null, 'wait' => null );
	foreach ( $head as $i => $h ) {
		if ( preg_match( '/^(مرحله|عنوان|آیتم|کار)/u', $h ) ) {
			$col['t'] = $i;
		} elseif ( preg_match( '/^بخش/u', $h ) ) {
			$col['s'] = $i;
		} elseif ( preg_match( '/^ضروری/u', $h ) ) {
			$col['req'] = $i;
		} elseif ( preg_match( '/^(منتظر|انتظار)/u', $h ) ) {
			$col['wait'] = $i;
		}
	}
	$yes   = function ( $v ) {
		$v = trim( (string) $v );
		return '' !== $v && ! preg_match( '/^(خیر|نه|false|0|no)$/iu', $v );
	};
	$steps = array();
	foreach ( array_slice( $rows, 1 ) as $r ) {
		$t = trim( (string) ( $r[ $col['t'] ] ?? '' ) );
		if ( '' === $t ) {
			continue;
		}
		$sv   = null !== $col['s'] ? (string) ( $r[ $col['s'] ] ?? '' ) : '';
		$part = preg_match( '/قبل|شروع/u', $sv ) ? 'pre' : ( preg_match( '/بعد|پایان/u', $sv ) ? 'post' : ( preg_match( '/هر|واحد|ردیف/u', $sv ) || '' === $sv ? 'row' : 'post' ) );
		$steps[] = sap_std_step( $t, $part, null === $col['req'] ? 1 : $yes( $r[ $col['req'] ] ?? '' ), null !== $col['wait'] && $yes( $r[ $col['wait'] ] ?? '' ) );
	}
	return array_slice( $steps, 0, 80 );
}

/**
 * A standard with no unit has no per-unit steps: they are done once.
 */
function sap_std_rows_of( $std ) {
	return '' !== (string) $std['unit'] ? sap_std_steps( $std, 'row' ) : array();
}

/* ---------------------------------------------------------------------------
 * Google Sheet: one spreadsheet for all standards, one tab each. Sokan writes
 * every change; «دریافت از شیت» reads a tab back (edits made in the sheet).
 * ------------------------------------------------------------------------- */

function sap_std_sheet_id() {
	return (string) get_option( 'sap_std_sheet', '' );
}

function sap_std_sheet_dirty( $id ) {
	if ( '' === sap_std_sheet_id() ) {
		return;
	}
	set_transient( 'sap_std_dirty', time(), DAY_IN_SECONDS );
	if ( ! wp_next_scheduled( 'sap_std_sheet_push' ) ) {
		wp_schedule_single_event( time() + 45, 'sap_std_sheet_push' );
	}
}

add_action( 'sap_std_sheet_push', function () {
	if ( get_transient( 'sap_std_dirty' ) ) {
		delete_transient( 'sap_std_dirty' );
		sap_std_sheet_write();
	}
} );

function sap_std_tab_name( $s ) {
	return mb_substr( preg_replace( '/[\[\]\*\?\/\\\\:]/u', ' ', $s['name'] ), 0, 90 );
}

/**
 * Write every standard to its tab (and make the spreadsheet the first time).
 *
 * @return array|WP_Error {url, msg}
 */
function sap_std_sheet_write( $existing = '' ) {
	if ( ! sap_google_connected() || ! sap_google_has_sheets() ) {
		return new WP_Error( 'sap_sheet', 'حساب گوگل با دسترسی Google Sheets متصل نیست (تنظیمات › اتصال حساب گوگل).' );
	}
	$sheet = sap_sheet_id_from_url( $existing ) ?: sap_std_sheet_id();
	if ( '' === $sheet ) {
		if ( 'service' === sap_setting( 'google_auth_mode' ) ) {
			return new WP_Error( 'sap_sheet_sa', sprintf( 'با سرویس اکانت، یک گوگل شیت خالی بسازید، با %s (Editor) به‌اشتراک بگذارید و لینکش را وارد کنید.', sap_google_service_email() ) );
		}
		$res = sap_google_request( 'POST', 'https://sheets.googleapis.com/v4/spreadsheets', array(
			'properties' => array( 'title' => 'سکان · استانداردهای کار', 'timeZone' => 'Asia/Tehran' ),
		), 60 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$sheet = (string) ( $res['spreadsheetId'] ?? '' );
		if ( '' === $sheet ) {
			return new WP_Error( 'sap_sheet', 'گوگل شیت ساخته نشد.' );
		}
	}
	update_option( 'sap_std_sheet', $sheet, false );
	$tabs = null;
	foreach ( sap_standards() as $s ) {
		$tab = sap_std_tab_name( $s );
		$tid = sap_gs_ensure_tab( $sheet, $tab, $tabs );
		if ( is_wp_error( $tid ) ) {
			return $tid;
		}
		$values = array(
			array( 'مرحله', 'بخش', 'ضروری', 'منتظر' ),
		);
		foreach ( array( 'pre', 'row', 'post' ) as $part ) {
			foreach ( sap_std_steps( $s, $part ) as $st ) {
				$values[] = array( $st['t'], 'row' === $part && '' !== $s['unit'] ? 'برای هر ' . $s['unit'] : sap_std_parts()[ $part ], $st['req'] ? 'بله' : 'خیر', $st['wait'] ? 'بله' : '' );
			}
		}
		$values[] = array( '' );
		$values[] = array( 'واحد: ' . ( $s['unit'] ?: '— (یک‌باره)' ) . ' · لینک خروجی: ' . ( $s['link'] ? 'لازم' : 'نه' ) . ' · تأیید نمونه اول: ' . ( $s['sample'] ? 'بله' : 'نه' ) );
		$res = sap_gs_put_tab( $sheet, $tab, $values );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$fmt   = sap_gs_reset( $tid, array( 0 => 460, 1 => 140, 2 => 70, 3 => 70 ) );
		$fmt[] = sap_gs_fmt( $tid, 0, 1, 0, 4, '#0E2A47', '#FFFFFF', true );
		$fmt[] = array( 'updateSheetProperties' => array( 'properties' => array( 'sheetId' => $tid, 'rightToLeft' => true, 'gridProperties' => array( 'frozenRowCount' => 1 ) ), 'fields' => 'rightToLeft,gridProperties.frozenRowCount' ) );
		sap_gs_batch( $sheet, $fmt );
	}
	update_option( 'sap_std_sheet_at', sap_now(), false );
	return array( 'url' => 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit', 'msg' => 'گوگل شیت استانداردها به‌روز شد.' );
}

/**
 * Read a standard's tab back into Sokan (edits made in the sheet).
 */
function sap_std_sheet_pull( $id ) {
	$s = sap_standard( $id );
	if ( ! $s || '' === sap_std_sheet_id() ) {
		return new WP_Error( 'sap_std', 'این استاندارد هنوز گوگل شیت ندارد.' );
	}
	$rows = sap_sheet_values( sap_std_sheet_id(), sap_std_tab_name( $s ) );
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	$rows = array_values( array_filter( $rows, function ( $r ) {
		return isset( $r[1] ) && '' !== trim( (string) $r[1] );
	} ) );
	$steps = sap_std_parse_rows( $rows );
	if ( ! $steps ) {
		return new WP_Error( 'sap_std', 'در تب این استاندارد مرحله‌ای پیدا نشد.' );
	}
	// Keep ids of unchanged steps, so tasks and history still match.
	foreach ( $steps as &$st ) {
		foreach ( $s['steps'] as $old ) {
			if ( $old['t'] === $st['t'] && $old['s'] === $st['s'] ) {
				$st['id'] = $old['id'];
			}
		}
	}
	unset( $st );
	sap_std_save( $id, array(), $steps );
	return array( 'msg' => sprintf( '%s مرحله از گوگل شیت خوانده شد.', sap_num( count( $steps ) ) ) );
}

/* ---------------------------------------------------------------------------
 * A standard on a task: the work grid
 * ------------------------------------------------------------------------- */

/**
 * The standard that fits a task title, with the count in it: «آپلود ۳۶ محصول».
 *
 * @return array|null {sid, n}
 */
function sap_std_suggest( $title ) {
	$t    = sap_quality_num( (string) $title );
	$bare = trim( preg_replace( '/\s+/u', ' ', preg_replace( '/\d+(\s*عدد)?/u', ' ', $t ) ) ); // «آپلود ۳۶ محصول» matches «آپلود محصول».
	$best = null;
	$len  = 0;
	foreach ( sap_standards() as $s ) {
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $s['match'] ) ) ) as $m ) {
			if ( ( false !== mb_strpos( $t, $m ) || false !== mb_strpos( $bare, $m ) ) && mb_strlen( $m ) > $len ) {
				$best = $s;
				$len  = mb_strlen( $m );
			}
		}
	}
	if ( ! $best ) {
		return null;
	}
	$n = 1;
	if ( '' !== $best['unit'] && preg_match( '/(\d+)\s*(?:عدد\s*)?' . preg_quote( $best['unit'], '/' ) . '/u', $t, $m ) ) {
		$n = (int) $m[1];
	} elseif ( '' !== $best['unit'] && preg_match( '/(\d+)/u', $t, $m ) ) {
		$n = (int) $m[1];
	}
	return array( 'sid' => $best['id'], 'n' => max( 1, min( 500, $n ) ) );
}

/**
 * A fresh grid for a task: the standard's steps copied in, one row per unit.
 */
function sap_work_build( $std, $n = 1, $names = array() ) {
	$per = '' !== (string) $std['unit'];
	$n   = $per ? max( 1, min( 500, (int) $n ) ) : 0;
	$rows = array();
	$names = is_string( $names ) ? preg_split( '/\R/u', $names ) : $names;
	$names = array_values( array_filter( array_map( 'trim', (array) $names ), 'strlen' ) );
	for ( $i = 0; $i < max( $n, $per ? count( $names ) : 0 ); $i++ ) {
		$rows[] = array( 'n' => mb_substr( sanitize_text_field( $names[ $i ] ?? '' ), 0, 160 ), 'c' => array(), 'link' => '', 'back' => '' );
	}
	$steps = $per ? $std['steps'] : array_map( function ( $s ) {
		if ( 'row' === $s['s'] ) {
			$s['s'] = 'pre';
		}
		return $s;
	}, $std['steps'] );
	return array(
		'sid'    => $std['id'],
		'name'   => $std['name'],
		'unit'   => $per ? $std['unit'] : '',
		'link'   => $per ? (int) $std['link'] : 0,
		'sample' => $per && count( $rows ) > 1 ? (int) $std['sample'] : 0,
		'steps'  => array_values( $steps ),
		'once'   => array(),
		'rows'   => $rows,
		'smp'    => '',
	);
}

/**
 * Put a standard on a task.
 */
function sap_work_apply( $task_id, $sid, $n = 1, $names = array() ) {
	$std = sap_standard( $sid );
	if ( ! $std ) {
		return new WP_Error( 'sap_std', 'استاندارد کار پیدا نشد.' );
	}
	$w = sap_work_build( $std, $n, $names );
	sap_task_save( array( 'work' => $w ), $task_id );
	return $w;
}

/**
 * From a task form: the «استاندارد کار» field (work_std, work_n, work_names).
 */
function sap_work_from_post( $task_id ) {
	// phpcs:disable WordPress.Security.NonceVerification
	$sid = sanitize_key( wp_unslash( (string) ( $_POST['work_std'] ?? '' ) ) );
	if ( ! $task_id || '' === $sid ) {
		return;
	}
	$names = preg_split( '/\R/u', sanitize_textarea_field( wp_unslash( (string) ( $_POST['work_names'] ?? '' ) ) ) );
	sap_work_apply( $task_id, $sid, (int) sap_quality_num( wp_unslash( (string) ( $_POST['work_n'] ?? '1' ) ) ), $names );
	// phpcs:enable
}

function sap_work_steps( $w, $part ) {
	return array_values( array_filter( (array) $w['steps'], function ( $s ) use ( $part ) {
		return $s['s'] === $part;
	} ) );
}

/**
 * Is a row complete: every required column ticked, the link in when one is asked, not sent back.
 */
function sap_work_row_ok( $w, $row ) {
	if ( '' !== (string) ( $row['back'] ?? '' ) || ( ! empty( $w['link'] ) && '' === (string) $row['link'] ) ) {
		return false;
	}
	foreach ( sap_work_steps( $w, 'row' ) as $s ) {
		if ( $s['req'] && ! in_array( $s['id'], (array) $row['c'], true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Rows past the first wait for the first one to be approved.
 */
function sap_work_locked( $w, $ri ) {
	return ! empty( $w['sample'] ) && $ri > 0 && 'ok' !== $w['smp'];
}

/**
 * Where the grid stands.
 *
 * @return array {cells, done, pct, rows, rows_ok, left[], back, complete, waiting}
 */
function sap_work_stats( $w ) {
	$cols  = sap_work_steps( $w, 'row' );
	$once  = array_merge( sap_work_steps( $w, 'pre' ), sap_work_steps( $w, 'post' ) );
	$cells = count( $once ) + count( $cols ) * count( $w['rows'] ) + ( ! empty( $w['link'] ) ? count( $w['rows'] ) : 0 );
	$done  = 0;
	$left  = array();
	$wait  = array();
	foreach ( $once as $s ) {
		if ( isset( $w['once'][ $s['id'] ] ) ) {
			++$done;
		} elseif ( $s['req'] ) {
			$left[] = $s['t'];
			if ( $s['wait'] ) {
				$wait[] = $s['t'];
			}
		}
	}
	$ok   = 0;
	$back = 0;
	foreach ( $w['rows'] as $r ) {
		$done += count( array_intersect( (array) $r['c'], array_column( $cols, 'id' ) ) ) + ( ! empty( $w['link'] ) && '' !== $r['link'] ? 1 : 0 );
		$ok   += sap_work_row_ok( $w, $r ) ? 1 : 0;
		$back += '' !== (string) ( $r['back'] ?? '' ) ? 1 : 0;
	}
	$n = count( $w['rows'] );
	if ( $n && $ok < $n ) {
		$left[] = sprintf( '%s از %s %s کامل نشده', sap_num( $n - $ok ), sap_num( $n ), $w['unit'] );
	}
	return array(
		'cells'    => $cells,
		'done'     => $done,
		'pct'      => $cells ? (int) floor( 100 * $done / $cells ) : 0,
		'rows'     => $n,
		'rows_ok'  => $ok,
		'back'     => $back,
		'left'     => $left,
		'waiting'  => $wait,
		'complete' => ! $left,
	);
}

/**
 * What stops a task with a grid from being closed ('' = nothing).
 */
function sap_work_gate( $task ) {
	if ( empty( $task['work'] ) ) {
		return '';
	}
	$st = sap_work_stats( $task['work'] );
	if ( $st['complete'] ) {
		return '';
	}
	return 'استاندارد «' . $task['work']['name'] . '» کامل نیست: ' . implode( '؛ ', array_slice( $st['left'], 0, 4 ) ) . ( count( $st['left'] ) > 4 ? '…' : '' ) . '.';
}

/**
 * A manager closes a task whose grid is not complete: the reason is kept on the task.
 */
function sap_work_force( $task, $why ) {
	$w          = $task['work'];
	$w['force'] = array( 'by' => get_current_user_id(), 'at' => sap_now(), 'why' => mb_substr( sanitize_text_field( (string) $why ), 0, 300 ) );
	sap_task_save( array( 'work' => $w ), $task['id'] );
	sap_comment_add( $task['project_id'], 'task', $task['id'], '⚠️ بستن کار با استاندارد ناقص: ' . $w['force']['why'] );
}

/**
 * The grid as report lines: «✓ کفش مدل X — https://…».
 */
function sap_work_report( $w ) {
	$st    = sap_work_stats( $w );
	$lines = array( sprintf( 'استاندارد «%s»: %s', $w['name'], $st['rows'] ? sprintf( '%s از %s %s کامل', sap_num( $st['rows_ok'] ), sap_num( $st['rows'] ), $w['unit'] ) : ( $st['complete'] ? 'همه مراحل انجام شد' : 'ناقص' ) ) );
	foreach ( array_slice( $w['rows'], 0, 60 ) as $i => $r ) {
		$lines[] = ( sap_work_row_ok( $w, $r ) ? '✓ ' : '✗ ' ) . ( '' !== $r['n'] ? $r['n'] : $w['unit'] . ' ' . sap_fa( $i + 1 ) ) . ( '' !== $r['link'] ? ' — ' . $r['link'] : '' );
	}
	return implode( "\n", $lines );
}

/**
 * The rows a reviewer checks: up to three, picked at random per submission
 * (always the same three for the same submission).
 */
function sap_work_sample_rows( $task ) {
	$n = count( $task['work']['rows'] ?? array() );
	if ( $n <= 3 ) {
		return range( 0, max( 0, $n - 1 ) );
	}
	mt_srand( crc32( $task['id'] . '|' . $task['submitted_at'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$pick = array();
	while ( count( $pick ) < 3 ) {
		$pick[ mt_rand( 0, $n - 1 ) ] = true; // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	mt_srand();
	$out = array_keys( $pick );
	sort( $out );
	return $out;
}

/**
 * One action on a task's grid.
 *
 * @return array|WP_Error {msg, work, stats, status}
 */
function sap_work_act( $task, $do, $p ) {
	$review = sap_can_review( $task );
	$mine   = (int) $task['assignee'] === get_current_user_id();
	if ( in_array( $do, array( 'apply', 'remove', 'rows' ), true ) ) {
		if ( ! ( $review || sap_is_pm() ) ) {
			return new WP_Error( 'sap_forbidden', 'فقط مدیر یا مدیر پروژه استاندارد کار را عوض می‌کند.', array( 'status' => 403 ) );
		}
		if ( 'remove' === $do ) {
			sap_task_save( array( 'work' => null ), $task['id'] );
			return array( 'msg' => 'استاندارد از این کار برداشته شد.', 'work' => null );
		}
		if ( 'apply' === $do ) {
			$names = preg_split( '/\R/u', sanitize_textarea_field( (string) ( $p['names'] ?? '' ) ) );
			$w     = sap_work_apply( $task['id'], (string) ( $p['sid'] ?? '' ), (int) sap_quality_num( (string) ( $p['n'] ?? '1' ) ), $names );
			return is_wp_error( $w ) ? $w : array( 'msg' => 'استاندارد «' . $w['name'] . '» روی کار گذاشته شد.', 'work' => $w );
		}
	}
	$w = $task['work'];
	if ( ! $w ) {
		return new WP_Error( 'sap_std', 'این کار استاندارد ندارد.' );
	}
	$closed = in_array( $task['status'], array( 'done', 'dropped' ), true );
	$ri     = (int) ( $p['row'] ?? -1 );
	$row_ok = function () use ( $w, $ri ) {
		return isset( $w['rows'][ $ri ] );
	};
	$status = null;
	switch ( $do ) {
		case 'rows': // Resize / rename the rows.
			$names = array_values( array_map( 'trim', preg_split( '/\R/u', sanitize_textarea_field( (string) ( $p['names'] ?? '' ) ) ) ) );
			$n     = max( 1, min( 500, (int) sap_quality_num( (string) ( $p['n'] ?? count( $w['rows'] ) ) ) ) );
			$n     = max( $n, count( array_filter( $names, 'strlen' ) ) );
			for ( $i = 0; $i < $n; $i++ ) {
				if ( ! isset( $w['rows'][ $i ] ) ) {
					$w['rows'][ $i ] = array( 'n' => '', 'c' => array(), 'link' => '', 'back' => '' );
				}
				if ( isset( $names[ $i ] ) && '' !== $names[ $i ] ) {
					$w['rows'][ $i ]['n'] = mb_substr( $names[ $i ], 0, 160 );
				}
			}
			$w['rows'] = array_slice( $w['rows'], 0, $n );
			break;
		case 'tick':
		case 'all':
		case 'link':
		case 'name':
			if ( ! $mine && ! $review ) {
				return new WP_Error( 'sap_forbidden', 'این کار به شما سپرده نشده.', array( 'status' => 403 ) );
			}
			if ( $closed || 'review' === $task['status'] ) {
				return new WP_Error( 'sap_std', 'کار بسته یا در انتظار تأیید است.' );
			}
			if ( $ri >= 0 && ( ! $row_ok() || sap_work_locked( $w, $ri ) ) ) {
				return new WP_Error( 'sap_std', $row_ok() ? 'اول ردیف نمونه باید تأیید شود؛ بعد بقیه باز می‌شوند.' : 'ردیف پیدا نشد.' );
			}
			if ( 'tick' === $do ) {
				$sid = sanitize_key( (string) ( $p['step'] ?? '' ) );
				$on  = ! empty( $p['on'] ) && 'false' !== $p['on'];
				if ( $ri < 0 ) {
					if ( $on ) {
						$w['once'][ $sid ] = array( 'by' => get_current_user_id(), 'at' => sap_now() );
					} else {
						unset( $w['once'][ $sid ] );
					}
				} else {
					$c = array_diff( (array) $w['rows'][ $ri ]['c'], array( $sid ) );
					if ( $on ) {
						$c[] = $sid;
					}
					$w['rows'][ $ri ]['c'] = array_values( $c );
				}
			} elseif ( 'all' === $do ) {
				$w['rows'][ $ri ]['c'] = empty( $p['on'] ) || 'false' === $p['on'] ? array() : array_column( sap_work_steps( $w, 'row' ), 'id' );
			} elseif ( 'link' === $do ) {
				$w['rows'][ $ri ]['link'] = esc_url_raw( trim( (string) ( $p['url'] ?? '' ) ) );
			} else {
				$w['rows'][ $ri ]['n'] = mb_substr( sanitize_text_field( (string) ( $p['n'] ?? '' ) ), 0, 160 );
			}
			if ( in_array( $task['status'], array( 'inbox', 'next' ), true ) ) {
				$status = 'doing';
			}
			break;
		case 'fixed':
			if ( ! $row_ok() ) {
				return new WP_Error( 'sap_std', 'ردیف پیدا نشد.' );
			}
			$w['rows'][ $ri ]['back'] = '';
			break;
		case 'sample': // The assignee sends the first unit for approval.
			if ( empty( $w['sample'] ) || ! sap_work_row_ok( $w, $w['rows'][0] ) ) {
				return new WP_Error( 'sap_std', 'اول ردیف نمونه را کامل کنید (همه ستون‌های ضروری' . ( $w['link'] ? ' و لینک' : '' ) . ').' );
			}
			$w['smp'] = 'sent';
			$to       = $task['created_by'] && $task['created_by'] !== get_current_user_id() ? $task['created_by'] : 0;
			foreach ( $to ? array( $to ) : sap_std_reviewers() as $uid ) {
				sap_notice_add( $uid, array( 'icon' => '🔎', 'title' => 'نمونه اول «' . $task['title'] . '» منتظر تأیید است', 'text' => $w['rows'][0]['n'] . ( '' !== $w['rows'][0]['link'] ? ' — ' . $w['rows'][0]['link'] : '' ), 'url' => sap_project_url( $task['project_id'], 'plan' ) . '#task-' . $task['id'] ) );
			}
			break;
		case 'sample_ok':
		case 'sample_back':
		case 'flag':
			if ( ! $review ) {
				return new WP_Error( 'sap_forbidden', 'فقط بررسی‌کننده کار.', array( 'status' => 403 ) );
			}
			$note = trim( sanitize_text_field( (string) ( $p['note'] ?? '' ) ) );
			if ( 'sample_ok' === $do ) {
				$w['smp'] = 'ok';
				$msg_to   = 'نمونه اول «' . $task['title'] . '» تأیید شد؛ بقیه را با همین کیفیت جلو ببرید.';
			} else {
				if ( '' === $note ) {
					return new WP_Error( 'sap_std', 'بنویسید چه چیزی باید اصلاح شود.' );
				}
				$ri = 'sample_back' === $do ? 0 : $ri;
				if ( ! isset( $w['rows'][ $ri ] ) ) {
					return new WP_Error( 'sap_std', 'ردیف پیدا نشد.' );
				}
				$w['rows'][ $ri ]['back'] = $note;
				if ( 'sample_back' === $do ) {
					$w['smp'] = '';
				}
				$msg_to = '«' . ( $w['rows'][ $ri ]['n'] ?: $w['unit'] . ' ' . sap_fa( $ri + 1 ) ) . '» در «' . $task['title'] . '» برگشت: ' . $note;
			}
			if ( $task['assignee'] ) {
				sap_notice_add( $task['assignee'], array( 'icon' => 'sample_ok' === $do ? '✅' : '🔁', 'title' => $msg_to, 'text' => '', 'url' => sap_url( 'my' ) . '#task-' . $task['id'] ) );
			}
			break;
		case 'wait': // A waiting step: the task waits, on whom the step says.
			$sid = sanitize_key( (string) ( $p['step'] ?? '' ) );
			foreach ( $w['steps'] as $s ) {
				if ( $s['id'] === $sid && ! $closed ) {
					sap_task_save( array( 'status' => 'waiting', 'waiting_for' => mb_substr( $s['t'], 0, 180 ) ), $task['id'] );
				}
			}
			return array( 'msg' => 'کار به «در انتظار» رفت؛ با تیک همین مرحله دوباره «در حال انجام» می‌شود.', 'work' => $w, 'status' => 'waiting' );
		default:
			return new WP_Error( 'sap_std', 'درخواست نامعتبر.', array( 'status' => 400 ) );
	}
	if ( 'tick' === $do && 'waiting' === $task['status'] && $ri < 0 ) {
		$status = 'doing'; // The step it waited on is in.
	}
	$data = array( 'work' => $w );
	if ( $status ) {
		$data['status'] = $status;
	}
	sap_task_save( $data, $task['id'] );
	return array( 'msg' => array( 'sample' => 'نمونه برای تأیید فرستاده شد.', 'sample_ok' => 'نمونه تأیید شد؛ بقیه ردیف‌ها باز شدند.', 'sample_back' => 'نمونه با یادداشت برگشت داده شد.', 'flag' => 'ردیف برگشت داده شد.', 'rows' => 'ردیف‌ها به‌روز شد.' )[ $do ] ?? 'ذخیره شد.', 'work' => $w, 'stats' => sap_work_stats( $w ), 'status' => $status ?: $task['status'] );
}

/**
 * Who approves a sample when the task has no other creator: the SEO managers.
 */
function sap_std_reviewers() {
	$ids = array();
	foreach ( sap_team_users() as $u ) {
		if ( user_can( $u->ID, 'manage_options' ) || 'full' === sap_user_role( $u->ID ) ) {
			$ids[] = (int) $u->ID;
		}
	}
	return array_slice( $ids, 0, 3 );
}

/* ---------------------------------------------------------------------------
 * REST
 * ------------------------------------------------------------------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/standards', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_plan',
		'callback'            => function ( WP_REST_Request $req ) {
			$do = sanitize_key( (string) $req->get_param( 'do' ) );
			$id = sanitize_key( (string) $req->get_param( 'id' ) );
			switch ( $do ) {
				case 'save':
					$steps = null;
					$files = $req->get_file_params();
					if ( ! empty( $files['file']['tmp_name'] ) ) {
						$ext  = strtolower( pathinfo( (string) $files['file']['name'], PATHINFO_EXTENSION ) );
						$rows = 'csv' === $ext ? array_map( 'str_getcsv', (array) file( $files['file']['tmp_name'], FILE_IGNORE_NEW_LINES ) ) : sap_xlsx_rows( $files['file']['tmp_name'] );
						if ( is_wp_error( $rows ) ) {
							return $rows;
						}
						$steps = sap_std_parse_rows( $rows );
						if ( ! $steps ) {
							return new WP_Error( 'sap_std', 'در فایل مرحله‌ای پیدا نشد؛ ستون اول «مرحله» باشد.' );
						}
					}
					$s = sap_std_save( $id, (array) $req->get_params(), $steps );
					return is_wp_error( $s ) ? $s : array( 'ok' => true, 'id' => $s['id'], 'msg' => 'ذخیره شد.' );
				case 'step':
					$s = sap_std_step_edit( $id, sanitize_key( (string) $req->get_param( 'op' ) ), (array) $req->get_param( 'args' ) );
					return is_wp_error( $s ) ? $s : array( 'ok' => true, 'msg' => 'ذخیره شد.' );
				case 'delete':
					if ( ! sap_can() ) {
						return new WP_Error( 'sap_std', 'حذف استاندارد فقط با مدیر است.', array( 'status' => 403 ) );
					}
					$all = sap_standards();
					unset( $all[ $id ] );
					sap_standards_put( $all );
					return array( 'ok' => true, 'msg' => 'استاندارد حذف شد (کارهایی که از آن ساخته شده‌اند جدولشان را نگه می‌دارند).' );
				case 'restore':
					$n = sap_std_restore();
					return array( 'ok' => true, 'msg' => $n ? sap_num( $n ) . ' استاندارد پیش‌فرض برگشت.' : 'همه استانداردهای پیش‌فرض سر جایشان هستند.' );
				case 'sheet':
					$r = sap_std_sheet_write( (string) $req->get_param( 'existing' ) );
					return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
				case 'pull':
					$r = sap_std_sheet_pull( $id );
					return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
			}
			return new WP_Error( 'sap_std', 'درخواست نامعتبر.', array( 'status' => 400 ) );
		},
	) );
	register_rest_route( 'seoactionplan/v1', '/task/(?P<id>\d+)/work', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			$t = sap_task( (int) $req['id'] );
			if ( ! $t ) {
				return new WP_Error( 'sap_task', 'کار پیدا نشد.', array( 'status' => 404 ) );
			}
			if ( ! sap_can() && ! sap_can_review( $t ) && (int) $t['assignee'] !== get_current_user_id() && ! sap_is_pm() ) {
				return new WP_Error( 'sap_forbidden', 'این کار به شما سپرده نشده.', array( 'status' => 403 ) );
			}
			$r = sap_work_act( $t, sanitize_key( (string) $req->get_param( 'do' ) ), (array) $req->get_params() );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			if ( $req->get_param( 'html' ) ) {
				ob_start();
				sap_view( 'work-grid', array( 't' => sap_task( $t['id'] ) ) );
				$r['html'] = (string) ob_get_clean();
			}
			unset( $r['work'] );
			return array( 'ok' => true ) + $r;
		},
	) );
	register_rest_route( 'seoactionplan/v1', '/standards/suggest', array(
		'methods'             => 'GET',
		'permission_callback' => 'sap_can_work',
		'callback'            => function ( WP_REST_Request $req ) {
			return array( 'ok' => true, 'hit' => sap_std_suggest( (string) $req->get_param( 'title' ) ) );
		},
	) );
} );
