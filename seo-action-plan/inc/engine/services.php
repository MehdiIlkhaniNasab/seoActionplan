<?php
/**
 * Services library: the agency's services (website design, Torob optimisation,
 * Basalam…) each with its full checklist, phase by phase. Every month the
 * project's charter ticks the items it needs, and they become that month's tasks.
 *
 * A checklist is imported from an Excel file: either the agency's columns
 * («عنوان تسک ها، مسئول، توضیحات…», a row «فاز N — …» opening each phase), or a
 * plain list with coloured heading rows and «تعداد» beside the counted items.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

const SAP_SERVICES_OPT = 'sap_services';

/**
 * Roles a checklist item can belong to (the «مسئول» column).
 */
function sap_service_roles() {
	return array( 'مدیر پروژه', 'فنی', 'سئو', 'محتوا', 'طراح', 'ادمین', 'کارفرما' );
}

/**
 * Repeat of an item: '' once, 'm' every month (in its last week), 'ms' every month
 * (in its first week). Counted monthly work is spread over the weeks of each month.
 */
function sap_service_rep( $v ) {
	$v = trim( (string) $v );
	if ( in_array( $v, array( 'm', 'ms' ), true ) ) {
		return $v;
	}
	if ( preg_match( '/ماه|month/iu', $v ) ) {
		return preg_match( '/اول|ابتدا|start/iu', $v ) ? 'ms' : 'm';
	}
	return '';
}

function sap_service_rep_label( $rep ) {
	return array( 'm' => 'ماهانه', 'ms' => 'ماهانه (اول ماه)' )[ $rep ] ?? '';
}

/**
 * All services: id => {id, name, desc, phases: [{name, items: [{id, t, role, notes, src, unit, min}]}], at}.
 */
function sap_services() {
	$all = get_option( SAP_SERVICES_OPT, array() );
	return is_array( $all ) ? $all : array();
}

function sap_service( $id ) {
	return sap_services()[ sanitize_key( (string) $id ) ] ?? null;
}

function sap_services_put( $all ) {
	update_option( SAP_SERVICES_OPT, $all, false );
}

/**
 * Items of a service, flat: item id => item + phase.
 */
function sap_service_items( $service ) {
	$out = array();
	foreach ( (array) ( $service['phases'] ?? array() ) as $pi => $ph ) {
		foreach ( (array) $ph['items'] as $it ) {
			$out[ $it['id'] ] = $it + array( 'rep' => '', 'std' => '', 'phase' => $ph['name'], 'pi' => $pi );
		}
	}
	return $out;
}

/**
 * A counted job in an item («آپلود محصولات», «بهینه‌سازی محصول», «نوشتن مقاله»): its unit.
 */
function sap_service_guess_unit( $title ) {
	if ( preg_match( '/\{([^}]+)\}/u', $title, $m ) ) {
		return trim( $m[1] );
	}
	if ( preg_match( '/(آپلود|بارگذاری|درج|ثبت|بهینه|نوشتن|تولید|ادغام|ویرایش|عکاسی|ساخت)[^،.]{0,25}?(محصولات|محصول|مقالات|مقاله|صفحات|صفحه|دسته‌بندی‌ها|دسته‌ها|دسته|تصاویر|تصویر|برندها|برند|پست‌ها|پست|ویدیو)/u', $title, $m ) ) {
		$map = array( 'محصولات' => 'محصول', 'مقالات' => 'مقاله', 'صفحات' => 'صفحه', 'دسته‌بندی‌ها' => 'دسته', 'دسته‌ها' => 'دسته', 'تصاویر' => 'تصویر', 'برندها' => 'برند', 'پست‌ها' => 'پست' );
		return $map[ $m[2] ] ?? $m[2];
	}
	return '';
}

/**
 * What a job marked «تعداد» counts: the first countable thing its title names.
 */
function sap_service_noun( $title ) {
	$nouns = array( 'محصول' => 'محصول', 'ویدئو' => 'ویدیو', 'ویدیو' => 'ویدیو', 'استوری' => 'استوری', 'تصویر' => 'تصویر', 'تصاویر' => 'تصویر', 'مقال' => 'مقاله', 'پست' => 'پست', 'صفح' => 'صفحه', 'دسته' => 'دسته', 'بنر' => 'بنر', 'تبلیغ' => 'تبلیغ' );
	return preg_match( '/' . implode( '|', array_keys( $nouns ) ) . '/u', $title, $m ) ? $nouns[ $m[0] ] : 'مورد';
}

/**
 * Minutes per unit of a counted job (planner's default; editable per item).
 */
function sap_service_unit_minutes( $unit ) {
	$u = sap_quality_units();
	foreach ( $u as $re => $min ) {
		if ( preg_match( '/^(' . $re . ')$/u', (string) $unit ) ) {
			return $min;
		}
	}
	return 30;
}

/**
 * Cell styles of an .xlsx file that have a background colour (white is none).
 *
 * @return array style index => true
 */
function sap_xlsx_filled_styles( $xml ) {
	$x = $xml ? simplexml_load_string( $xml ) : null;
	if ( ! $x ) {
		return array();
	}
	$fills = array();
	foreach ( $x->fills->fill as $f ) {
		$fg      = $f->patternFill->fgColor ?? null;
		$fills[] = 'solid' === (string) $f->patternFill['patternType'] && $fg && '0' !== (string) $fg['theme'] && 'FFFFFF' !== strtoupper( substr( (string) $fg['rgb'], -6 ) );
	}
	$out = array();
	$i   = 0;
	foreach ( $x->cellXfs->xf as $xf ) {
		if ( ! empty( $fills[ (int) $xf['fillId'] ] ) ) {
			$out[ $i ] = true;
		}
		++$i;
	}
	return $out;
}

/**
 * Read an .xlsx file: rows of the first sheet (or the sheet named $want) as arrays of strings.
 *
 * @param array $filled Filled with the indexes of rows whose first written cell is coloured.
 * @return array[]|WP_Error
 */
function sap_xlsx_rows( $path, $want = '', &$filled = array() ) {
	if ( ! class_exists( 'ZipArchive' ) ) {
		return new WP_Error( 'sap_xlsx', 'افزونه ZipArchive روی سرور فعال نیست؛ فایل را به CSV تبدیل و آپلود کنید.' );
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path ) ) {
		return new WP_Error( 'sap_xlsx', 'فایل اکسل باز نشد.' );
	}
	$strings = array();
	$ss      = $zip->getFromName( 'xl/sharedStrings.xml' );
	if ( $ss ) {
		$x = simplexml_load_string( $ss );
		foreach ( $x->si as $si ) {
			$t = '';
			if ( isset( $si->t ) ) {
				$t = (string) $si->t;
			}
			foreach ( $si->r as $r ) {
				$t .= (string) $r->t;
			}
			$strings[] = $t;
		}
	}
	// Which sheet file: by name from workbook.xml + its rels, else the first.
	$file = 'xl/worksheets/sheet1.xml';
	$wb   = $zip->getFromName( 'xl/workbook.xml' );
	$rels = $zip->getFromName( 'xl/_rels/workbook.xml.rels' );
	if ( $wb && $rels ) {
		$w   = simplexml_load_string( $wb );
		$rl  = simplexml_load_string( $rels );
		$map = array();
		foreach ( $rl->Relationship as $r ) {
			$map[ (string) $r['Id'] ] = 'xl/' . ltrim( str_replace( '/xl/', '', (string) $r['Target'] ), '/' );
		}
		$first = '';
		foreach ( $w->sheets->sheet as $sh ) {
			$rid = (string) $sh->attributes( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships' )['id'];
			$first = $first ?: ( $map[ $rid ] ?? '' );
			if ( '' !== $want && trim( (string) $sh['name'] ) === $want && isset( $map[ $rid ] ) ) {
				$first = $map[ $rid ];
				break;
			}
		}
		$file = $first ?: $file;
	}
	$xml    = $zip->getFromName( $file );
	$styles = sap_xlsx_filled_styles( $zip->getFromName( 'xl/styles.xml' ) );
	$filled = array();
	$zip->close();
	if ( ! $xml ) {
		return new WP_Error( 'sap_xlsx', 'برگه اکسل خوانده نشد.' );
	}
	$x    = simplexml_load_string( $xml );
	$rows = array();
	foreach ( $x->sheetData->row as $row ) {
		$line  = array();
		$first = null; // Style of the row's first written cell.
		foreach ( $row->c as $c ) {
			preg_match( '/^([A-Z]+)/', (string) $c['r'], $m );
			$col = 0;
			foreach ( str_split( $m[1] ) as $ch ) {
				$col = $col * 26 + ord( $ch ) - 64;
			}
			$type = (string) $c['t'];
			$v    = 's' === $type ? ( $strings[ (int) $c->v ] ?? '' ) : ( 'inlineStr' === $type ? (string) $c->is->t : (string) $c->v );
			$line[ $col - 1 ] = trim( $v );
			if ( null === $first && '' !== trim( $v ) ) {
				$first = (int) $c['s'];
			}
		}
		if ( $line ) {
			$max  = max( array_keys( $line ) );
			$full = array();
			for ( $i = 0; $i <= $max; $i++ ) {
				$full[] = $line[ $i ] ?? '';
			}
			$rows[] = $full;
			if ( null !== $first && isset( $styles[ $first ] ) ) {
				$filled[] = count( $rows ) - 1;
			}
		}
	}
	return $rows;
}

/**
 * Rows of a checklist file → phases and items.
 *
 * With a header row, its columns say what is what. Without one, the first column
 * is the title and the words beside it are read: «تعداد» makes the item counted,
 * «ماهانه» repeats it, anything else is its note. A phase opens at «فاز N …» or at
 * a coloured row; a phase marked «یک تسک … چک باکس» becomes one item whose rows
 * are its checkboxes.
 *
 * @param array  $rows
 * @param int[]  $filled Indexes of the coloured rows (sap_xlsx_rows).
 * @param string $role   Role of items when the file does not say.
 * @return array phases
 */
function sap_service_parse_rows( $rows, $filled = array(), $role = '' ) {
	$known = sap_service_roles();
	$role  = in_array( $role, $known, true ) ? $role : 'مدیر پروژه';
	$names = array( 'مسئول' => 'role', 'توضیحات' => 'notes', 'منابع' => 'src', 'واحد' => 'unit', 'تکرار' => 'rep' );
	$col   = array();
	$head  = -1;
	foreach ( array_slice( $rows, 0, 5, true ) as $ri => $r ) {
		foreach ( $r as $i => $h ) {
			$h = trim( (string) $h );
			if ( isset( $names[ $h ] ) ) {
				$col[ $names[ $h ] ] = $i;
			} elseif ( preg_match( '/^عنوان/u', $h ) ) {
				$col['t'] = $i;
				$head     = $ri;
			} elseif ( false !== mb_strpos( $h, 'دقیقه' ) && isset( $col['t'] ) ) {
				$col['min'] = $i;
			} elseif ( preg_match( '/^(استاندارد|چک‌لیست کار)/u', $h ) && isset( $col['t'] ) ) {
				$col['std'] = $i;
			}
		}
	}
	$plain = $head < 0;
	$col   = $plain ? array( 't' => 0 ) : $col;
	$cell  = function ( $r, $k ) use ( $col ) {
		return isset( $col[ $k ] ) ? trim( (string) ( $r[ $col[ $k ] ] ?? '' ) ) : '';
	};
	$titled = 0;
	$says   = false; // The file marks its counted items itself: nothing is guessed.
	foreach ( $rows as $r ) {
		$titled += '' !== $cell( $r, 't' ) ? 1 : 0;
		$says    = $says || ( $plain && in_array( 'تعداد', array_map( 'trim', array_slice( $r, 1 ) ), true ) );
	}
	// Colour means «heading» only when few rows have it (not a striped table).
	$filled = count( $filled ) <= 0.4 * $titled ? array_flip( $filled ) : array();
	$phases = array();
	$cur    = -1;
	$n      = 0;
	$box    = false; // Inside a «one task with checkboxes» phase.
	foreach ( $rows as $ri => $r ) {
		$t = $cell( $r, 't' );
		if ( '' === $t || $ri === $head ) {
			continue;
		}
		$said = $plain ? array_values( array_filter( array_map( 'trim', array_slice( $r, 1 ) ), 'strlen' ) ) : array();
		if ( preg_match( '/^فاز\s*[\d۰-۹]+/u', $t ) || ( isset( $filled[ $ri ] ) && '' === $cell( $r, 'role' ) ) ) {
			$phases[] = array( 'name' => mb_substr( $t, 0, 120 ), 'items' => array() );
			$cur      = count( $phases ) - 1;
			$box      = (bool) preg_match( '/چک.?باکس|یک (تسک|کار)/u', implode( ' ', $said ) );
			if ( ! $box ) {
				continue;
			}
			$said = array();
		} elseif ( $box ) {
			$phases[ $cur ]['items'][0]['notes'] .= '- ' . mb_substr( $t, 0, 240 ) . "\n";
			continue;
		}
		if ( $cur < 0 ) {
			$phases[] = array( 'name' => $plain ? 'کارها' : 'فاز ۱', 'items' => array() );
			$cur      = 0;
		}
		$rep   = sap_service_rep( $cell( $r, 'rep' ) );
		$notes = $cell( $r, 'notes' );
		$unit  = isset( $col['unit'] ) || $says ? $cell( $r, 'unit' ) : sap_service_guess_unit( $t );
		foreach ( $said as $w ) {
			if ( 'تعداد' === $w ) {
				$unit = sap_service_noun( $t );
			} elseif ( '' !== sap_service_rep( $w ) && mb_strlen( $w ) < 20 ) {
				$rep = sap_service_rep( $w );
			} else {
				$notes = trim( $notes . "\n" . $w );
			}
		}
		if ( preg_match( '/\{([^}]+)\}/u', $t, $um ) ) {
			$unit = '' !== $unit ? $unit : trim( $um[1] );
			$t    = trim( preg_replace( '/\s*\{[^}]+\}\s*/u', ' ', $t ) );
		}
		$who = $cell( $r, 'role' ) ?: ( $box && false !== mb_strpos( $t, 'کارفرما' ) ? 'کارفرما' : $role );
		$min = (int) sap_quality_num( $cell( $r, 'min' ) );
		$phases[ $cur ]['items'][] = array(
			'id'    => 'i' . substr( md5( $t . '|' . ( ++$n ) ), 0, 8 ),
			't'     => mb_substr( $t, 0, 250 ),
			'role'  => mb_substr( $who, 0, 30 ),
			'notes' => mb_substr( $notes, 0, 4000 ),
			'src'   => esc_url_raw( $cell( $r, 'src' ) ),
			'unit'  => $box ? '' : mb_substr( $unit, 0, 20 ),
			'min'   => $min > 0 ? max( 5, min( 6000, $min ) ) : ( $unit ? ( 'ویدیو' === $unit && preg_match( '/^(آپلود|بارگذاری|درج)/u', $t ) ? 10 : sap_service_unit_minutes( $unit ) ) : 60 ),
			'rep'   => $rep,
			'std'   => sap_std_ref( $cell( $r, 'std' ) ),
		);
	}
	return array_values( array_filter( $phases, function ( $p ) {
		return ! empty( $p['items'] );
	} ) );
}

/**
 * Save a service (new when $id is empty).
 *
 * @return array|WP_Error The service.
 */
function sap_service_save( $id, $name, $desc, $phases = null ) {
	$name = trim( sanitize_text_field( (string) $name ) );
	if ( '' === $name ) {
		return new WP_Error( 'sap_service', 'نام خدمت را بنویسید.' );
	}
	$all = sap_services();
	$id  = sanitize_key( (string) $id );
	if ( '' === $id || ! isset( $all[ $id ] ) ) {
		$id         = 'sv' . substr( md5( $name . microtime() ), 0, 8 );
		$all[ $id ] = array( 'id' => $id, 'phases' => array() );
	}
	$all[ $id ]['name'] = mb_substr( $name, 0, 80 );
	$all[ $id ]['desc'] = mb_substr( trim( sanitize_textarea_field( (string) $desc ) ), 0, 600 );
	if ( null !== $phases ) {
		// A new file for the same service: an item with the same title keeps its id (and so its history in projects).
		$ids = array();
		foreach ( sap_service_items( $all[ $id ] ) as $iid => $it ) {
			$ids[ $it['t'] ][] = $iid;
		}
		foreach ( $phases as &$ph ) {
			foreach ( $ph['items'] as &$it ) {
				if ( ! empty( $ids[ $it['t'] ] ) ) {
					$it['id'] = array_shift( $ids[ $it['t'] ] );
				}
			}
			unset( $it );
		}
		unset( $ph );
		$all[ $id ]['phases'] = $phases;
	}
	$all[ $id ]['at'] = sap_now();
	sap_services_put( $all );
	return $all[ $id ];
}

/**
 * Edit one item's planning fields (role, unit, minutes) or remove it.
 */
function sap_service_item_set( $sid, $iid, $fields ) {
	$all = sap_services();
	if ( ! isset( $all[ $sid ] ) ) {
		return new WP_Error( 'sap_service', 'خدمت پیدا نشد.', array( 'status' => 404 ) );
	}
	foreach ( $all[ $sid ]['phases'] as &$ph ) {
		foreach ( $ph['items'] as $k => &$it ) {
			if ( $it['id'] !== $iid ) {
				continue;
			}
			if ( ! empty( $fields['remove'] ) ) {
				array_splice( $ph['items'], $k, 1 );
				break 2;
			}
			if ( isset( $fields['role'] ) ) {
				$it['role'] = mb_substr( sanitize_text_field( (string) $fields['role'] ), 0, 30 );
			}
			if ( isset( $fields['unit'] ) ) {
				$it['unit'] = mb_substr( sanitize_text_field( (string) $fields['unit'] ), 0, 20 );
			}
			if ( isset( $fields['min'] ) ) {
				$it['min'] = max( 5, min( 6000, (int) $fields['min'] ) );
			}
			if ( isset( $fields['std'] ) ) {
				$it['std'] = sap_standard( $fields['std'] ) ? sanitize_key( $fields['std'] ) : '';
			}
			if ( isset( $fields['rep'] ) ) {
				$it['rep'] = sap_service_rep( $fields['rep'] );
			}
			if ( isset( $fields['notes'] ) ) {
				$it['notes'] = mb_substr( trim( sanitize_textarea_field( (string) $fields['notes'] ) ), 0, 4000 );
			}
			if ( isset( $fields['t'] ) && '' !== trim( (string) $fields['t'] ) ) {
				$it['t'] = mb_substr( sanitize_text_field( (string) $fields['t'] ), 0, 250 );
			}
			break 2;
		}
		unset( $it );
	}
	unset( $ph );
	sap_services_put( $all );
	return true;
}

/**
 * Edit the structure of a service in Sokan: phases (add, rename, delete, move)
 * and items (add, edit, delete, move). The Google Sheet follows.
 *
 * @return array|WP_Error The service.
 */
function sap_service_edit( $sid, $op, $a ) {
	$all = sap_services();
	if ( ! isset( $all[ $sid ] ) ) {
		return new WP_Error( 'sap_service', 'خدمت پیدا نشد.', array( 'status' => 404 ) );
	}
	$ph  = &$all[ $sid ]['phases'];
	$pi  = (int) ( $a['phase'] ?? -1 );
	$txt = function ( $k, $max = 250 ) use ( $a ) {
		return mb_substr( trim( sanitize_text_field( (string) ( $a[ $k ] ?? '' ) ) ), 0, $max );
	};
	switch ( $op ) {
		case 'phase_add':
			$name = $txt( 'name', 120 ) ?: 'فاز ' . sap_fa( count( $ph ) + 1 );
			$ph[] = array( 'name' => $name, 'items' => array() );
			break;
		case 'phase_rename':
			if ( isset( $ph[ $pi ] ) && '' !== $txt( 'name' ) ) {
				$ph[ $pi ]['name'] = $txt( 'name', 120 );
			}
			break;
		case 'phase_delete':
			if ( isset( $ph[ $pi ] ) ) {
				array_splice( $ph, $pi, 1 );
			}
			break;
		case 'phase_move':
			$to = $pi + ( 'up' === ( $a['dir'] ?? '' ) ? -1 : 1 );
			if ( isset( $ph[ $pi ], $ph[ $to ] ) ) {
				$tmp        = $ph[ $to ];
				$ph[ $to ]  = $ph[ $pi ];
				$ph[ $pi ]  = $tmp;
			}
			break;
		case 'item_add':
			$t = $txt( 't' );
			if ( ! isset( $ph[ $pi ] ) || '' === $t ) {
				return new WP_Error( 'sap_service', 'عنوان آیتم را بنویسید.' );
			}
			$unit = sap_service_guess_unit( $t );
			$ph[ $pi ]['items'][] = array( 'id' => 'i' . substr( md5( $t . microtime() ), 0, 8 ), 't' => $t, 'role' => $txt( 'role', 30 ) ?: 'مدیر پروژه', 'notes' => '', 'src' => '', 'unit' => $unit, 'min' => $unit ? sap_service_unit_minutes( $unit ) : 60, 'rep' => sap_service_rep( $a['rep'] ?? '' ) );
			break;
		case 'item_move':
			foreach ( $ph as $k => &$p ) {
				foreach ( $p['items'] as $j => $it ) {
					if ( $it['id'] !== ( $a['item'] ?? '' ) ) {
						continue;
					}
					$to = $j + ( 'up' === ( $a['dir'] ?? '' ) ? -1 : 1 );
					if ( isset( $p['items'][ $to ] ) ) {
						$p['items'][ $j ]  = $p['items'][ $to ];
						$p['items'][ $to ] = $it;
					}
					break 2;
				}
			}
			unset( $p );
			break;
		default:
			return new WP_Error( 'sap_service', 'درخواست نامعتبر.', array( 'status' => 400 ) );
	}
	unset( $ph );
	$all[ $sid ]['at'] = sap_now();
	sap_services_put( $all );
	sap_service_sheet_dirty( $sid );
	return $all[ $sid ];
}

/* ---------------------------------------------------------------------------
 * Google Sheet of a service: made from the checklist once, then kept in step
 * with every change made in Sokan (Sokan is where the checklist is edited).
 * ------------------------------------------------------------------------- */

const SAP_SVC_TAB = 'Action Plan';

/**
 * A change to write to the service's sheet within a minute (one write per burst).
 */
function sap_service_sheet_dirty( $sid ) {
	$svc = sap_service( $sid );
	if ( ! $svc || empty( $svc['sheet'] ) ) {
		return;
	}
	set_transient( 'sap_svc_dirty_' . $sid, time(), DAY_IN_SECONDS );
	if ( ! wp_next_scheduled( 'sap_service_sheet_push', array( $sid ) ) ) {
		wp_schedule_single_event( time() + 45, 'sap_service_sheet_push', array( $sid ) );
	}
}

add_action( 'sap_service_sheet_push', function ( $sid ) {
	if ( get_transient( 'sap_svc_dirty_' . $sid ) ) {
		delete_transient( 'sap_svc_dirty_' . $sid );
		sap_service_sheet_write( $sid );
	}
} );

/**
 * Make (or fill an existing) Google Sheet with the service's checklist in the
 * agency layout, and remember it on the service.
 *
 * @return array|WP_Error {url, msg}
 */
function sap_service_sheet_write( $sid, $existing = '' ) {
	$svc = sap_service( $sid );
	if ( ! $svc ) {
		return new WP_Error( 'sap_service', 'خدمت پیدا نشد.' );
	}
	if ( ! sap_google_connected() || ! sap_google_has_sheets() ) {
		return new WP_Error( 'sap_sheet', 'حساب گوگل با دسترسی Google Sheets متصل نیست (تنظیمات › اتصال حساب گوگل).' );
	}
	$sheet = sap_sheet_id_from_url( $existing ) ?: (string) ( $svc['sheet'] ?? '' );
	if ( '' === $sheet ) {
		if ( 'service' === sap_setting( 'google_auth_mode' ) ) {
			return new WP_Error( 'sap_sheet_sa', sprintf( 'با سرویس اکانت، یک گوگل شیت خالی بسازید، با %s (Editor) به‌اشتراک بگذارید و لینکش را وارد کنید.', sap_google_service_email() ) );
		}
		$res = sap_google_request( 'POST', 'https://sheets.googleapis.com/v4/spreadsheets', array(
			'properties' => array( 'title' => 'سکان · چک‌لیست ' . $svc['name'], 'timeZone' => 'Asia/Tehran' ),
			'sheets'     => array( array( 'properties' => array( 'title' => SAP_SVC_TAB, 'rightToLeft' => true ) ) ),
		), 60 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$sheet = (string) ( $res['spreadsheetId'] ?? '' );
		if ( '' === $sheet ) {
			return new WP_Error( 'sap_sheet', 'گوگل شیت ساخته نشد.' );
		}
	}
	$tabs = null;
	$tid  = sap_gs_ensure_tab( $sheet, SAP_SVC_TAB, $tabs );
	if ( is_wp_error( $tid ) ) {
		return $tid;
	}
	$values = array( array( 'عنوان تسک ها', 'مسئول', 'ددلاین', 'توضیحات', 'منابع', 'وضعیت', 'واحد', 'دقیقه برای هر واحد', 'تکرار', 'چک‌لیست کار' ) );
	$fmt    = sap_gs_reset( $tid, array( 0 => 380, 1 => 110, 2 => 90, 3 => 380, 4 => 220, 5 => 70, 6 => 80, 7 => 110, 8 => 120, 9 => 150 ) );
	$fmt[]  = sap_gs_fmt( $tid, 0, 1, 0, 10, '#0E2A47', '#FFFFFF', true );
	$roles  = array();
	foreach ( $svc['phases'] as $ph ) {
		$r        = count( $values );
		$values[] = array( $ph['name'], '', '', sap_num( count( $ph['items'] ) ) . ' تسک', '', '' );
		$fmt[]    = sap_gs_fmt( $tid, $r, $r + 1, 0, 10, '#E8EEF8', '#0E2A47', true );
		foreach ( $ph['items'] as $it ) {
			$values[] = array( $it['t'], $it['role'], '', $it['notes'], $it['src'], false, $it['unit'], (int) $it['min'], sap_service_rep_label( $it['rep'] ?? '' ), (string) ( sap_standard_by_name( $it['std'] ?? '' )['name'] ?? ( $it['std'] ?? '' ) ) );
			$roles[]  = count( $values ) - 1;
		}
	}
	$res = sap_gs_put_tab( $sheet, SAP_SVC_TAB, $values );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$n     = count( $values );
	$fmt[] = sap_gs_clip( $tid, 1, $n, 0, 10 );
	foreach ( $roles as $r ) {
		$fmt[] = array( 'setDataValidation' => array( 'range' => array( 'sheetId' => $tid, 'startRowIndex' => $r, 'endRowIndex' => $r + 1, 'startColumnIndex' => 5, 'endColumnIndex' => 6 ), 'rule' => array( 'condition' => array( 'type' => 'BOOLEAN' ) ) ) );
	}
	$fmt[] = array( 'updateSheetProperties' => array( 'properties' => array( 'sheetId' => $tid, 'gridProperties' => array( 'frozenRowCount' => 1 ) ), 'fields' => 'gridProperties.frozenRowCount' ) );
	sap_gs_batch( $sheet, $fmt );
	$all = sap_services();
	if ( isset( $all[ $sid ] ) ) {
		$all[ $sid ]['sheet']    = $sheet;
		$all[ $sid ]['sheet_at'] = sap_now();
		sap_services_put( $all );
	}
	return array( 'url' => 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit', 'msg' => 'گوگل شیت چک‌لیست به‌روز شد.' );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/services', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can_plan',
		'callback'            => function ( WP_REST_Request $req ) {
			$do  = sanitize_key( (string) $req->get_param( 'do' ) );
			$sid = sanitize_key( (string) $req->get_param( 'id' ) );
			if ( 'save' === $do || 'import' === $do ) {
				$phases = null;
				$files  = $req->get_file_params();
				if ( ! empty( $files['file']['tmp_name'] ) ) {
					$ext  = strtolower( pathinfo( (string) $files['file']['name'], PATHINFO_EXTENSION ) );
					$fill = array();
					$rows = 'csv' === $ext ? array_map( 'str_getcsv', (array) file( $files['file']['tmp_name'], FILE_IGNORE_NEW_LINES ) ) : sap_xlsx_rows( $files['file']['tmp_name'], 'Action Plan', $fill );
					if ( is_wp_error( $rows ) ) {
						return $rows;
					}
					$phases = sap_service_parse_rows( $rows, $fill, (string) $req->get_param( 'role' ) );
					if ( ! $phases ) {
						return new WP_Error( 'sap_service', 'در فایل ردیف کاری پیدا نشد؛ عنوان کارها باید در ستون اول (یا ستون «عنوان تسک ها») باشد.' );
					}
				}
				$s = sap_service_save( $sid, (string) $req->get_param( 'name' ), (string) $req->get_param( 'desc' ), $phases );
				if ( is_wp_error( $s ) ) {
					return $s;
				}
				// The Google Sheet of the checklist: made once, then kept in step.
				$sheet_msg = '';
				if ( null === $phases ) {
					sap_service_sheet_dirty( $s['id'] ); // Renamed: the sheet follows.
				} elseif ( sap_google_connected() && sap_google_has_sheets() ) {
					$w         = sap_service_sheet_write( $s['id'] );
					$sheet_msg = is_wp_error( $w ) ? ' (گوگل شیت ساخته نشد: ' . $w->get_error_message() . ')' : ' گوگل شیت چک‌لیست هم ساخته شد.';
				}
				$n = count( sap_service_items( $s ) );
				return array( 'ok' => true, 'id' => $s['id'], 'msg' => ( null !== $phases ? sprintf( 'خدمت «%s» با %s فاز و %s آیتم ذخیره شد.', $s['name'], sap_num( count( $s['phases'] ) ), sap_num( $n ) ) : 'ذخیره شد.' ) . $sheet_msg );
			}
			if ( 'item' === $do ) {
				$r = sap_service_item_set( $sid, sanitize_key( (string) $req->get_param( 'item' ) ), (array) $req->get_param( 'fields' ) );
				sap_service_sheet_dirty( $sid );
				return is_wp_error( $r ) ? $r : array( 'ok' => true, 'msg' => 'ذخیره شد.' );
			}
			if ( 'edit' === $do ) {
				$r = sap_service_edit( $sid, sanitize_key( (string) $req->get_param( 'op' ) ), (array) $req->get_param( 'args' ) );
				return is_wp_error( $r ) ? $r : array( 'ok' => true, 'msg' => 'ذخیره شد.' );
			}
			if ( 'sheet' === $do ) {
				$r = sap_service_sheet_write( $sid, (string) $req->get_param( 'existing' ) );
				return is_wp_error( $r ) ? $r : array( 'ok' => true ) + $r;
			}
			if ( 'delete' === $do && ! sap_can() ) {
				return new WP_Error( 'sap_service', 'حذف خدمت فقط با مدیر است.', array( 'status' => 403 ) );
			}
			if ( 'delete' === $do ) {
				$all = sap_services();
				unset( $all[ $sid ] );
				sap_services_put( $all );
				return array( 'ok' => true, 'msg' => 'خدمت حذف شد (پروژه‌هایی که از آن استفاده کرده‌اند کارهایشان را نگه می‌دارند).' );
			}
			return new WP_Error( 'sap_service', 'درخواست نامعتبر.', array( 'status' => 400 ) );
		},
	) );
} );
