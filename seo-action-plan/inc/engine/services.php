<?php
/**
 * Services library: the agency's services (website design, Torob optimisation,
 * Basalam…) each with its full checklist, phase by phase. A project's charter
 * picks services, leaves out the items that project does not need and gives
 * the counts (products, articles…); the planner turns that into tasks.
 *
 * A checklist is imported from the agency's Excel layout: «عنوان تسک ها، مسئول،
 * ددلاین، توضیحات، منابع، وضعیت», a row «فاز N — …» opening each phase.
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
			$out[ $it['id'] ] = $it + array( 'phase' => $ph['name'], 'pi' => $pi );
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
 * Read an .xlsx file: rows of the first sheet (or the sheet named $want) as arrays of strings.
 *
 * @return array[]|WP_Error
 */
function sap_xlsx_rows( $path, $want = '' ) {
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
	$xml = $zip->getFromName( $file );
	$zip->close();
	if ( ! $xml ) {
		return new WP_Error( 'sap_xlsx', 'برگه اکسل خوانده نشد.' );
	}
	$x    = simplexml_load_string( $xml );
	$rows = array();
	foreach ( $x->sheetData->row as $row ) {
		$line = array();
		foreach ( $row->c as $c ) {
			preg_match( '/^([A-Z]+)/', (string) $c['r'], $m );
			$col = 0;
			foreach ( str_split( $m[1] ) as $ch ) {
				$col = $col * 26 + ord( $ch ) - 64;
			}
			$type = (string) $c['t'];
			$v    = 's' === $type ? ( $strings[ (int) $c->v ] ?? '' ) : ( 'inlineStr' === $type ? (string) $c->is->t : (string) $c->v );
			$line[ $col - 1 ] = trim( $v );
		}
		if ( $line ) {
			$max  = max( array_keys( $line ) );
			$full = array();
			for ( $i = 0; $i <= $max; $i++ ) {
				$full[] = $line[ $i ] ?? '';
			}
			$rows[] = $full;
		}
	}
	return $rows;
}

/**
 * Rows of the agency layout → phases and items. A row «فاز …» (or with no role,
 * no description and a following item) opens a phase; every other row with a
 * title is an item.
 *
 * @return array phases
 */
function sap_service_parse_rows( $rows ) {
	$col = array( 't' => 0, 'role' => 1, 'notes' => 3, 'src' => 4 );
	foreach ( array_slice( $rows, 0, 5 ) as $r ) {
		foreach ( $r as $i => $h ) {
			$h = trim( (string) $h );
			if ( false !== mb_strpos( $h, 'عنوان' ) ) {
				$col['t'] = $i;
			} elseif ( 'مسئول' === $h ) {
				$col['role'] = $i;
			} elseif ( 'توضیحات' === $h ) {
				$col['notes'] = $i;
			} elseif ( 'منابع' === $h ) {
				$col['src'] = $i;
			}
		}
	}
	$phases = array();
	$cur    = -1;
	$n      = 0;
	foreach ( $rows as $r ) {
		$t = trim( (string) ( $r[ $col['t'] ] ?? '' ) );
		if ( '' === $t || false !== mb_strpos( $t, 'عنوان تسک' ) ) {
			continue;
		}
		if ( preg_match( '/^فاز\s*[\d۰-۹]+/u', $t ) ) {
			$phases[] = array( 'name' => $t, 'items' => array() );
			$cur      = count( $phases ) - 1;
			continue;
		}
		if ( $cur < 0 ) {
			$phases[] = array( 'name' => 'فاز ۱', 'items' => array() );
			$cur      = 0;
		}
		$role = trim( (string) ( $r[ $col['role'] ] ?? '' ) );
		$unit = sap_service_guess_unit( $t );
		$phases[ $cur ]['items'][] = array(
			'id'    => 'i' . substr( md5( $t . '|' . ( ++$n ) ), 0, 8 ),
			't'     => mb_substr( $t, 0, 250 ),
			'role'  => in_array( $role, sap_service_roles(), true ) ? $role : ( '' !== $role ? mb_substr( $role, 0, 30 ) : 'مدیر پروژه' ),
			'notes' => mb_substr( trim( (string) ( $r[ $col['notes'] ] ?? '' ) ), 0, 1000 ),
			'src'   => esc_url_raw( trim( (string) ( $r[ $col['src'] ] ?? '' ) ) ),
			'unit'  => $unit,
			'min'   => $unit ? sap_service_unit_minutes( $unit ) : 60,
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

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/services', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => function ( WP_REST_Request $req ) {
			$do  = sanitize_key( (string) $req->get_param( 'do' ) );
			$sid = sanitize_key( (string) $req->get_param( 'id' ) );
			if ( 'save' === $do || 'import' === $do ) {
				$phases = null;
				$files  = $req->get_file_params();
				if ( ! empty( $files['file']['tmp_name'] ) ) {
					$ext  = strtolower( pathinfo( (string) $files['file']['name'], PATHINFO_EXTENSION ) );
					$rows = 'csv' === $ext ? array_map( 'str_getcsv', (array) file( $files['file']['tmp_name'], FILE_IGNORE_NEW_LINES ) ) : sap_xlsx_rows( $files['file']['tmp_name'], 'Action Plan' );
					if ( is_wp_error( $rows ) ) {
						return $rows;
					}
					$phases = sap_service_parse_rows( $rows );
					if ( ! $phases ) {
						return new WP_Error( 'sap_service', 'در فایل ردیف تسکی پیدا نشد؛ ستون «عنوان تسک ها» و ردیف‌های «فاز …» را بررسی کنید.' );
					}
				}
				$s = sap_service_save( $sid, (string) $req->get_param( 'name' ), (string) $req->get_param( 'desc' ), $phases );
				if ( is_wp_error( $s ) ) {
					return $s;
				}
				$n = count( sap_service_items( $s ) );
				return array( 'ok' => true, 'id' => $s['id'], 'msg' => null !== $phases ? sprintf( 'خدمت «%s» با %s فاز و %s آیتم ذخیره شد.', $s['name'], sap_num( count( $s['phases'] ) ), sap_num( $n ) ) : 'ذخیره شد.' );
			}
			if ( 'item' === $do ) {
				$r = sap_service_item_set( $sid, sanitize_key( (string) $req->get_param( 'item' ) ), (array) $req->get_param( 'fields' ) );
				return is_wp_error( $r ) ? $r : array( 'ok' => true, 'msg' => 'ذخیره شد.' );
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
