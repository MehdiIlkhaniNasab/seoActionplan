<?php
/**
 * Work checklists («چک‌لیست‌های کار»): the agency's own definition of done for
 * one kind of work — publishing an article, uploading products. Each is a plain
 * list of items (with an optional hint), required unless marked optional. With
 * a unit («هر مقاله»، «هر محصول») the list repeats for every unit of the task,
 * as a grid with the published link of each.
 *
 * Applied to a task, the checklist is copied into the task (`work`), so later
 * edits do not change work already under way. (Code names keep «standard».)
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
 * All checklists: id => {id, name, desc, unit, match, link, sample, steps[{id,t,h,s,req,wait}], at}.
 */
function sap_standards() {
	$all = get_option( SAP_STD_OPT, array() );
	return is_array( $all ) ? $all : array();
}

/**
 * Once (0.44): drop the starter checklists of 0.43; the agency writes its own.
 */
function sap_std_drop_seeds() {
	$all = sap_standards();
	foreach ( $all as $id => $s ) {
		if ( ! empty( $s['seed'] ) ) {
			unset( $all[ $id ] );
		}
	}
	sap_standards_put( $all );
}

function sap_standard( $id ) {
	return sap_standards()[ sanitize_key( (string) $id ) ] ?? null;
}

function sap_standards_put( $all ) {
	update_option( SAP_STD_OPT, $all, false );
}

/** * A checklist by its id or name (the «چک‌لیست کار» column of a service checklist).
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
 * Pasted or typed lines → item texts (bullets and numbers dropped).
 */
function sap_std_lines( $txt ) {
	$out = array();
	foreach ( preg_split( '/\R/u', (string) $txt ) as $l ) {
		$l = trim( preg_replace( '/^\s*(?:[-•*▪✓✔]|[0-9۰-۹]+[.)\-–])\s*/u', '', $l ) );
		if ( '' !== $l ) {
			$out[] = $l;
		}
	}
	return array_slice( $out, 0, 80 );
}

/**
 * A service item's checklist: the id when the checklist exists, else its name
 * (kept, so a checklist uploaded later still links up).
 */
function sap_std_ref( $v ) {
	$s = sap_standard_by_name( $v );
	return $s ? $s['id'] : mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 80 );
}

/**
 * One step, cleaned.
 */
function sap_std_step( $t, $s = 'row', $req = 1, $wait = 0, $id = '', $h = '' ) {
	$t = mb_substr( trim( sanitize_text_field( (string) $t ) ), 0, 200 );
	return array(
		'id'   => '' !== $id ? sanitize_key( $id ) : 'p' . substr( md5( $t . $s . microtime() . wp_rand() ), 0, 7 ),
		't'    => $t,
		'h'    => mb_substr( trim( sanitize_textarea_field( (string) $h ) ), 0, 400 ),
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
		return new WP_Error( 'sap_std', 'نام چک‌لیست را بنویسید.' );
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
		return new WP_Error( 'sap_std', 'چک‌لیست پیدا نشد.', array( 'status' => 404 ) );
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
		case 'add':			$lines = sap_std_lines( (string) ( $a['t'] ?? '' ) );
			if ( ! $lines ) {
				return new WP_Error( 'sap_std', 'متن مورد را بنویسید.' );
			}
			foreach ( $lines as $t ) {
				$steps[] = sap_std_step( $t, (string) ( $a['s'] ?? 'row' ), ! isset( $a['req'] ) || ! empty( $a['req'] ), ! empty( $a['wait'] ), '', (string) ( $a['h'] ?? '' ) );
			}
			break;
		case 'set':
			if ( null === $at ) {
				return new WP_Error( 'sap_std', 'مورد پیدا نشد.' );
			}
			if ( isset( $a['t'] ) && '' !== trim( (string) $a['t'] ) ) {
				$steps[ $at ]['t'] = mb_substr( trim( sanitize_text_field( (string) $a['t'] ) ), 0, 200 );
			}
			if ( isset( $a['h'] ) ) {
				$steps[ $at ]['h'] = mb_substr( trim( sanitize_textarea_field( (string) $a['h'] ) ), 0, 400 );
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
 * Items from a table (xlsx / csv / Google Sheet): «مورد، توضیح، ضروری».
 * The older «بخش» and «منتظر» columns are still read.
 *
 * @return array Steps (empty when nothing was found).
 */
function sap_std_parse_rows( $rows ) {
	$rows = array_values( (array) $rows );
	$head = array_map( function ( $h ) {
		return trim( (string) $h );
	}, (array) ( $rows[0] ?? array() ) );	$col  = array( 't' => null, 'h' => null, 's' => null, 'req' => null, 'wait' => null );
	foreach ( $head as $i => $h ) {
		if ( preg_match( '/^(مورد|مرحله|عنوان|آیتم|کار)/u', $h ) ) {
			$col['t'] = $i;
		} elseif ( preg_match( '/^(توضیح|راهنما|جزئیات)/u', $h ) ) {
			$col['h'] = $i;
		} elseif ( preg_match( '/^بخش/u', $h ) ) {
			$col['s'] = $i;
		} elseif ( preg_match( '/^(ضروری|اجباری)/u', $h ) ) {
			$col['req'] = $i;
		} elseif ( preg_match( '/^(منتظر|انتظار)/u', $h ) ) {
			$col['wait'] = $i;
		}
	}	if ( null === $col['t'] ) {
		return array(); // No «مورد» column: a guide tab, not a checklist.
	}
	$yes   = function ( $v ) {
		$v = trim( (string) $v );
		return '' !== $v && ! preg_match( '/^(خیر|نه|اختیاری|false|0|no)$/iu', $v );
	};
	$steps = array();
	foreach ( array_slice( $rows, 1 ) as $r ) {
		$t = trim( (string) ( $r[ $col['t'] ] ?? '' ) );
		if ( '' === $t ) {
			continue;
		}
		$sv      = null !== $col['s'] ? (string) ( $r[ $col['s'] ] ?? '' ) : '';
		$part    = preg_match( '/قبل|شروع/u', $sv ) ? 'pre' : ( preg_match( '/بعد|پایان/u', $sv ) ? 'post' : 'row' );
		$steps[] = sap_std_step( $t, $part, null === $col['req'] ? 1 : $yes( $r[ $col['req'] ] ?? '' ), null !== $col['wait'] && $yes( $r[ $col['wait'] ] ?? '' ), '', null !== $col['h'] ? (string) ( $r[ $col['h'] ] ?? '' ) : '' );
	}
	return array_slice( $steps, 0, 80 );
}

/**
 * «انتشار محتوا (هر مقاله)» → name + unit. A tab or file title carries the unit.
 *
 * @return array {name, unit}
 */
function sap_std_split_title( $title ) {
	$title = trim( (string) $title );
	if ( preg_match( '/^(.+?)\s*[\(（]\s*(?:برای\s+)?هر\s+([^\)）]+)[\)）]\s*$/u', $title, $m ) ) {
		return array( 'name' => trim( $m[1] ), 'unit' => trim( $m[2] ) );
	}
	return array( 'name' => $title, 'unit' => '' );
}

/**
 * Tab names of an .xlsx file, in order.
 */
function sap_xlsx_tabs( $path ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return array();
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return array();
	}
	$wb = $zip->getFromName( 'xl/workbook.xml' );
	$zip->close();
	$out = array();
	if ( $wb ) {
		foreach ( simplexml_load_string( $wb )->sheets->sheet as $sh ) {
			$out[] = trim( (string) $sh['name'] );
		}
	}
	return $out;
}

/**
 * Checklists from an uploaded file: every tab with items becomes one checklist,
 * named after the tab («انتشار محتوا (هر مقاله)»). A checklist with the same
 * name gets the new items, so a fixed file can simply be uploaded again.
 *
 * @param string      $name Name from the form, for a one-tab file or CSV.
 * @param string|null $unit Unit from the form, for a one-tab file or CSV.
 * @return array|WP_Error Saved checklists.
 */
function sap_std_import_file( $path, $filename, $name = '', $unit = null ) {
	$sets = array();
	if ( 'csv' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ) {		$rows = array_map( 'str_getcsv', (array) file( $path, FILE_IGNORE_NEW_LINES ) );
		if ( $rows && ! preg_match( '/^\s*(مورد|مرحله|عنوان|آیتم|کار)/u', (string) ( $rows[0][0] ?? '' ) ) ) {
			array_unshift( $rows, array( 'مورد' ) ); // A plain list without a header.
		}
		$sets[ pathinfo( (string) $filename, PATHINFO_FILENAME ) ] = $rows;
	} else {
		foreach ( sap_xlsx_tabs( $path ) ?: array( '' ) as $tab ) {
			$rows = sap_xlsx_rows( $path, $tab );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$sets[ $tab ] = $rows;
		}
	}
	$sets = array_filter( array_map( 'sap_std_parse_rows', $sets ) );
	$one  = 1 === count( $sets );
	$out  = array();
	foreach ( $sets as $tab => $steps ) {
		$title = sap_std_split_title( $one && '' !== trim( (string) $name ) ? $name : $tab );
		if ( '' === $title['name'] ) {
			$title['name'] = 'چک‌لیست ' . sap_num( count( $out ) + 1 );
		}
		if ( $one && null !== $unit && '' === $title['unit'] ) {
			$title['unit'] = $unit;
		}
		$old = sap_standard_by_name( $title['name'] );
		$s   = sap_std_save( $old ? $old['id'] : '', $title, $old ? sap_std_keep_ids( $old, $steps ) : $steps );
		if ( ! is_wp_error( $s ) ) {
			$out[] = $s;
		}
	}
	if ( ! $out ) {
		return new WP_Error( 'sap_std', 'در فایل موردی پیدا نشد؛ ستون اول «مورد» باشد و هر ردیف یک کار.' );
	}
	return $out;
}

/**
 * Keep the ids of unchanged items, so tasks and history still match.
 */
function sap_std_keep_ids( $old, $steps ) {
	foreach ( $steps as &$st ) {
		foreach ( (array) $old['steps'] as $o ) {
			if ( $o['t'] === $st['t'] ) {
				$st['id'] = $o['id'];
			}
		}
	}
	unset( $st );
	return $steps;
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
	return mb_substr( preg_replace( '/[\[\]\*\?\/\\\\:]/u', ' ', $s['name'] . ( '' !== (string) $s['unit'] ? ' (هر ' . $s['unit'] . ')' : '' ) ), 0, 90 );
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
			'properties' => array( 'title' => 'سکان · چک‌لیست‌های کار', 'timeZone' => 'Asia/Tehran' ),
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
		$values = array( array( 'مورد', 'توضیح', 'ضروری' ) );
		foreach ( (array) $s['steps'] as $st ) {
			$values[] = array( $st['t'], (string) ( $st['h'] ?? '' ), $st['req'] ? 'بله' : 'اختیاری' );
		}
		$res = sap_gs_put_tab( $sheet, $tab, $values );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$fmt   = sap_gs_reset( $tid, array( 0 => 340, 1 => 420, 2 => 80 ) );
		$fmt[] = sap_gs_fmt( $tid, 0, 1, 0, 3, '#0E2A47', '#FFFFFF', true );
		$fmt[] = array( 'updateSheetProperties' => array( 'properties' => array( 'sheetId' => $tid, 'rightToLeft' => true, 'gridProperties' => array( 'frozenRowCount' => 1 ) ), 'fields' => 'rightToLeft,gridProperties.frozenRowCount' ) );
		sap_gs_batch( $sheet, $fmt );
	}
	update_option( 'sap_std_sheet_at', sap_now(), false );
	return array( 'url' => 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit', 'msg' => 'گوگل شیت چک‌لیست‌ها به‌روز شد.' );
}

/**
 * Read a standard's tab back into Sokan (edits made in the sheet).
 */
function sap_std_sheet_pull( $id ) {
	$s = sap_standard( $id );
	if ( ! $s || '' === sap_std_sheet_id() ) {
		return new WP_Error( 'sap_std', 'چک‌لیست‌ها هنوز گوگل شیت ندارند.' );
	}
	$rows = sap_sheet_values( sap_std_sheet_id(), sap_std_tab_name( $s ) );
	if ( is_wp_error( $rows ) ) {
		return $rows;
	}
	$steps = sap_std_keep_ids( $s, sap_std_parse_rows( $rows ) );
	if ( ! $steps ) {
		return new WP_Error( 'sap_std', 'در تب این چک‌لیست موردی پیدا نشد.' );
	}
	sap_std_save( $id, array(), $steps );
	return array( 'msg' => sprintf( '%s مورد از گوگل شیت خوانده شد.', sap_num( count( $steps ) ) ) );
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
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $s['match'] . ',' . $s['name'] ) ) ) as $m ) {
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
		return new WP_Error( 'sap_std', 'چک‌لیست پیدا نشد.' );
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
	return 'چک‌لیست «' . $task['work']['name'] . '» کامل نیست: ' . implode( '؛ ', array_slice( $st['left'], 0, 4 ) ) . ( count( $st['left'] ) > 4 ? '…' : '' ) . '.';
}

/**
 * A manager closes a task whose grid is not complete: the reason is kept on the task.
 */
function sap_work_force( $task, $why ) {
	$w          = $task['work'];
	$w['force'] = array( 'by' => get_current_user_id(), 'at' => sap_now(), 'why' => mb_substr( sanitize_text_field( (string) $why ), 0, 300 ) );
	sap_task_save( array( 'work' => $w ), $task['id'] );
	sap_comment_add( $task['project_id'], 'task', $task['id'], '⚠️ بستن کار با چک‌لیست ناقص: ' . $w['force']['why'] );
}

/**
 * The grid as report lines: «✓ کفش مدل X — https://…».
 */
function sap_work_report( $w ) {
	$st    = sap_work_stats( $w );
	$lines = array( sprintf( 'چک‌لیست «%s»: %s', $w['name'], $st['rows'] ? sprintf( '%s از %s %s کامل', sap_num( $st['rows_ok'] ), sap_num( $st['rows'] ), $w['unit'] ) : ( $st['complete'] ? 'همه موارد انجام شد' : 'ناقص' ) ) );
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
			return new WP_Error( 'sap_forbidden', 'فقط مدیر یا مدیر پروژه چک‌لیست کار را عوض می‌کند.', array( 'status' => 403 ) );
		}
		if ( 'remove' === $do ) {
			sap_task_save( array( 'work' => null ), $task['id'] );
			return array( 'msg' => 'چک‌لیست از این کار برداشته شد.', 'work' => null );
		}
		if ( 'apply' === $do ) {
			$names = preg_split( '/\R/u', sanitize_textarea_field( (string) ( $p['names'] ?? '' ) ) );
			$w     = sap_work_apply( $task['id'], (string) ( $p['sid'] ?? '' ), (int) sap_quality_num( (string) ( $p['n'] ?? '1' ) ), $names );
			return is_wp_error( $w ) ? $w : array( 'msg' => 'چک‌لیست «' . $w['name'] . '» روی کار گذاشته شد.', 'work' => $w );
		}
	}
	$w = $task['work'];
	if ( ! $w ) {
		return new WP_Error( 'sap_std', 'این کار چک‌لیست ندارد.' );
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
					$files = $req->get_file_params();
					if ( ! empty( $files['file']['tmp_name'] ) ) {
						$unit = $req->get_param( 'unit' );
						$got  = sap_std_import_file( $files['file']['tmp_name'], (string) $files['file']['name'], (string) $req->get_param( 'name' ), null === $unit ? null : sanitize_text_field( (string) $unit ) );
						if ( is_wp_error( $got ) ) {
							return $got;
						}
						return array( 'ok' => true, 'id' => $got[0]['id'], 'msg' => 1 < count( $got ) ? sap_num( count( $got ) ) . ' چک‌لیست ساخته یا به‌روز شد.' : 'چک‌لیست ذخیره شد.' );
					}					$items = $req->get_param( 'items' );
					$steps = null;
					if ( null !== $items ) {
						$steps = array_map( function ( $t ) {
							return sap_std_step( $t );
						}, sap_std_lines( (string) $items ) );
						if ( ! $steps ) {
							return new WP_Error( 'sap_std', 'موارد چک‌لیست را بنویسید (هر خط یک مورد) یا فایل اکسل بدهید.' );
						}
					}
					$s = sap_std_save( $id, (array) $req->get_params(), $steps );
					return is_wp_error( $s ) ? $s : array( 'ok' => true, 'id' => $s['id'], 'msg' => 'ذخیره شد.' );
				case 'step':
					$s = sap_std_step_edit( $id, sanitize_key( (string) $req->get_param( 'op' ) ), (array) $req->get_param( 'args' ) );
					return is_wp_error( $s ) ? $s : array( 'ok' => true, 'msg' => 'ذخیره شد.' );
				case 'delete':
					if ( ! sap_can() ) {
						return new WP_Error( 'sap_std', 'حذف چک‌لیست فقط با مدیر است.', array( 'status' => 403 ) );
					}
					$all = sap_standards();
					unset( $all[ $id ] );
					sap_standards_put( $all );
					return array( 'ok' => true, 'msg' => 'چک‌لیست حذف شد؛ کارهایی که از آن ساخته شده‌اند چک‌لیستشان را نگه می‌دارند.' );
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
