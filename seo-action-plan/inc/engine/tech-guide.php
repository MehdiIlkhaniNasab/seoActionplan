<?php
/**
 * Where a page lives in the client's WordPress, and technical problems as
 * readable rows: the page, its place in the dashboard, labelled fields and the
 * steps of the fix. Used by the technical tab, alerts and task notes.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard menu of a WordPress post type / taxonomy: [menu path, single name].
 */
function sap_wp_menu( $type, $kind = 'post' ) {
	$map = array(
		'page'          => array( 'برگه‌ها', 'برگه' ),
		'post'          => array( 'نوشته‌ها', 'نوشته' ),
		'product'       => array( 'محصولات', 'محصول' ),
		'category'      => array( 'نوشته‌ها › دسته‌ها', 'دسته نوشته' ),
		'post_tag'      => array( 'نوشته‌ها › برچسب‌ها', 'برچسب نوشته' ),
		'product_cat'   => array( 'محصولات › دسته‌بندی‌ها', 'دسته محصول' ),
		'product_tag'   => array( 'محصولات › برچسب‌ها', 'برچسب محصول' ),
		'product_brand' => array( 'محصولات › برندها', 'برند' ),
		'attachment'    => array( 'رسانه', 'فایل رسانه' ),
	);
	if ( isset( $map[ $type ] ) ) {
		return $map[ $type ];
	}
	if ( 0 === strpos( $type, 'pa_' ) ) {
		return array( 'محصولات › ویژگی‌ها', 'ویژگی محصول' );
	}
	if ( false !== strpos( $type, 'brand' ) ) {
		return array( 'محصولات › برندها', 'برند' );
	}
	return 'term' === $kind ? array( 'طبقه‌بندی «' . $type . '»', 'دسته' ) : array( 'منوی «' . $type . '»', 'صفحه' );
}

/**
 * Where a URL is in WordPress.
 *
 * @return array {title, url, type (برگه، محصول، …), menu («محصولات › دسته‌بندی‌ها»), edit (URL or ''),
 *                view (bool: opens), editor, state (page|guess|gone|system), find (one sentence)}
 */
function sap_page_where( $project, $url ) {
	static $cache = array();
	$pid = $project['id'];
	$url = sap_full_url( $project, (string) $url );
	$k   = $pid . '|' . sap_norm_url( $url );
	if ( isset( $cache[ $k ] ) ) {
		return $cache[ $k ];
	}
	$base  = sap_site_base( $project );
	$admin = $base . 'wp-admin/';
	$it    = sap_site_item( $pid, $url );
	$path  = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	$slug  = basename( untrailingslashit( $path ) );
	$out   = array( 'title' => sap_page_title( $pid, $url ), 'url' => $url, 'type' => '', 'menu' => '', 'edit' => '', 'editor' => '', 'state' => 'guess', 'find' => '' );
	if ( $it && $it['id'] ) {
		$term          = 'term' === $it['kind'];
		$m             = sap_wp_menu( $it['type'], $it['kind'] );
		$out['title']  = $it['title'] ?: $out['title'];
		$out['state']  = 'page';
		$out['type']   = $m[1];
		$out['menu']   = $m[0];
		$out['editor'] = 'elementor' === $it['editor'] ? 'المنتور' : '';
		$out['edit']   = $admin . ( $term ? 'term.php?taxonomy=' . rawurlencode( $it['type'] ) . '&tag_ID=' . $it['id'] : 'post.php?post=' . $it['id'] . '&action=edit' );
		$out['find']   = sprintf( 'پیشخوان وردپرس › %s، «%s» را باز کنید%s.', $m[0], $out['title'], $out['editor'] ? ' (با المنتور ساخته شده)' : '' );
		return $cache[ $k ] = $out;
	}
	if ( '' === $out['title'] || $out['title'] === sap_short_url( $url, 60 ) ) {
		$out['title'] = '' !== $slug ? str_replace( array( '-', '_' ), ' ', $slug ) : 'صفحه اصلی';
	}
	if ( '' === trim( $path, '/' ) ) {
		return $cache[ $k ] = array_merge( $out, array( 'title' => 'صفحه اصلی', 'type' => 'صفحه اصلی', 'menu' => 'برگه‌ها', 'find' => 'پیشخوان وردپرس › برگه‌ها، برگه‌ای را که جلوی آن «برگه نخست» نوشته باز کنید.' ) );
	}
	if ( preg_match( '#\.(xml|txt|php|js|css)$#i', $path ) ) {
		return $cache[ $k ] = array_merge( $out, array( 'title' => basename( $path ), 'type' => 'فایل سیستمی', 'state' => 'system', 'find' => 'این آدرس فایل است و در برگه‌ها یا نوشته‌ها پیدا نمی‌شود.' ) );
	}
	if ( preg_match( '#^(/[^/]+)*/wp-content/uploads/#', $path ) ) {
		return $cache[ $k ] = array_merge( $out, array( 'type' => 'فایل رسانه', 'menu' => 'رسانه', 'find' => sprintf( 'پیشخوان وردپرس › رسانه، «%s» را جستجو کنید.', $slug ) ) );
	}
	if ( sap_site_inventory( $pid ) ) {
		// The whole site is known and this address is not in it: there is no page to look for.
		$rule          = sap_redirect_rule_of( $pid, $url );
		$out['state']  = 'gone';
		$out['type']   = $rule ? 'فقط ریدایرکت' : 'در وردپرس نیست';
		$out['menu']   = $rule ? 'رنک‌مث › تغییر مسیرها' : '';
		$out['edit']   = $rule ? sap_redirect_admin_url( $base, $rule ) : '';
		$out['find']   = $rule ? sprintf( 'برگه‌ای با این آدرس وجود ندارد؛ فقط قانون ریدایرکت آن در «%s» هست.', $out['menu'] ) : 'برگه، نوشته، محصول یا دسته‌ای با این آدرس در وردپرس نیست؛ حذف شده یا نامکش عوض شده است.';
		return $cache[ $k ] = $out;
	}
	$guess = array( '#/product-category/#' => 'product_cat', '#/product-tag/#' => 'product_tag', '#/(product|shop/.+/.+)/#' => 'product', '#/category/#' => 'category', '#/tag/#' => 'post_tag', '#/(blog|mag|article|news)/.+#' => 'post' );
	$type  = '';
	foreach ( $guess as $re => $t ) {
		if ( preg_match( $re, trailingslashit( $path ) ) ) {
			$type = $t;
			break;
		}
	}
	$m           = $type ? sap_wp_menu( $type ) : array( 'برگه‌ها یا نوشته‌ها', 'صفحه' );
	$out['type'] = $m[1];
	$out['menu'] = $m[0];
	$out['find'] = sprintf( 'پیشخوان وردپرس › %s، «%s» را جستجو کنید.', $m[0], $out['title'] );
	return $cache[ $k ] = $out;
}

/**
 * Redirect manager rule of a URL (from the connector), or null.
 */
function sap_redirect_rule_of( $pid, $url ) {
	static $idx = array();
	if ( ! isset( $idx[ $pid ] ) ) {
		$idx[ $pid ] = array();
		foreach ( (array) ( sap_dataset_payload( $pid, 'site_redirects' )['items'] ?? array() ) as $r ) {
			if ( ! empty( $r['on'] ) && '' !== (string) $r['src_url'] ) {
				$idx[ $pid ][ sap_norm_url( $r['src_url'] ) ] = $r;
			}
		}
	}
	return $idx[ $pid ][ sap_norm_url( $url ) ] ?? null;
}

/**
 * Admin screen of the redirect plugin, filtered to the rule.
 */
function sap_redirect_admin_url( $base, $rule ) {
	$q = rawurlencode( basename( untrailingslashit( rawurldecode( (string) ( $rule['src_url'] ?? $rule['url'] ?? '' ) ) ) ) );
	switch ( $rule['plugin'] ?? '' ) {
		case 'redirection':
			return $base . 'wp-admin/tools.php?page=redirection.php&filterby%5Burl%5D=' . $q;
		case 'yoast':
			return $base . 'wp-admin/admin.php?page=wpseo_redirects';
	}
	return $base . 'wp-admin/admin.php?page=rank-math-redirections&s=' . $q;
}

/**
 * Closest live page to a dead address, by the words of its slug ('' when nothing is close).
 */
function sap_similar_page( $project, $url ) {
	static $idx = array();
	$pid   = $project['id'];
	$words = function ( $s ) {
		return array_values( array_unique( array_filter( preg_split( '/[^\p{L}\p{N}]+/u', sap_norm_text( rawurldecode( $s ) ) ), function ( $w ) {
			return mb_strlen( $w ) > 1;
		} ) ) );
	};
	if ( ! isset( $idx[ $pid ] ) ) {
		$idx[ $pid ] = array();
		foreach ( sap_site_inventory( $pid ) as $it ) {
			if ( ! $it['noindex'] && '' === $it['redirect'] ) {
				$idx[ $pid ][ $it['url'] ] = array_flip( $words( basename( untrailingslashit( (string) wp_parse_url( $it['url'], PHP_URL_PATH ) ) ) . ' ' . $it['title'] ) );
			}
		}
	}
	$want = $words( basename( untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
	$best = '';
	$top  = 0.59;
	foreach ( $want ? $idx[ $pid ] : array() as $u => $have ) {
		$hit = count( array_filter( $want, function ( $w ) use ( $have ) {
			return isset( $have[ $w ] );
		} ) );
		$sc  = $hit / count( $want ) - 0.01 * max( 0, count( $have ) - $hit );
		if ( $sc > $top && sap_norm_url( $u ) !== sap_norm_url( $url ) ) {
			$top  = $sc;
			$best = $u;
		}
	}
	return $best;
}

/**
 * Text with numbered lines («۱. …») as paragraphs and a real ordered list;
 * addresses inside are isolated so the Persian sentence stays readable.
 */
function sap_steps_html( $text, $base = '' ) {
	$out  = '';
	$para = array();
	$list = array();
	$put  = function () use ( &$out, &$para, &$list, $base ) {
		if ( $para ) {
			$out .= '<p>' . sap_rich_text( implode( "\n", $para ), $base ) . '</p>';
		}
		if ( $list ) {
			$out .= '<ol class="sap-fix-steps">' . implode( '', array_map( function ( $l ) use ( $base ) {
				return '<li>' . sap_rich_text( $l, $base ) . '</li>';
			}, $list ) ) . '</ol>';
		}
		$para = array();
		$list = array();
	};
	foreach ( preg_split( '/\r?\n/', trim( (string) $text ) ) as $line ) {
		$line = trim( $line );
		if ( preg_match( '/^[۰-۹0-9]{1,2}\s*[.)\-]\s*(.+)$/u', $line, $m ) ) {
			if ( $para ) {
				$put();
			}
			$list[] = $m[1];
			continue;
		}
		if ( $list ) {
			$put();
		}
		if ( '' !== $line && ! in_array( rtrim( $line, ':' ), array( 'مراحل', 'اجرا' ), true ) ) {
			$para[] = $line;
		}
	}
	$put();
	return $out;
}

/**
 * Value of a finding's field: an address on its own left-to-right line, anything else as text.
 */
function sap_field_value( $v, $base = '' ) {
	$v = trim( (string) $v );
	if ( preg_match( '#^https?://#i', $v ) ) {
		return sap_url_tag( $v, 220 );
	}
	return preg_match( '#^/[^\s]*$#', $v ) && '' !== $base ? sap_url_tag( untrailingslashit( $base ) . $v, 220 ) : '<bdi>' . esc_html( $v ) . '</bdi>';
}
