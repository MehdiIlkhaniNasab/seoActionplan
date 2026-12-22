<?php
/**
 * Content update strategy («آپدیت محتوا»).
 *
 * The pages come from the keyword map (نقشه محتوایی): every live page that has a
 * target keyword. Search Console says where each one stands, and each page gets
 * one main play — the move that wins back the most clicks — plus a brief the
 * writer can follow block by block:
 *
 *  clash    two of our own pages compete for the same search → one owner
 *  decay    the page lost rank or clicks (falling demand alone is not an update)
 *  snippet  good position, weak click rate → title and meta
 *  push     positions 4–10 → top three
 *  climb    page two and three → page one
 *  gap      Google shows the page for searches its text does not answer
 *  index    Google does not show the page at all
 *
 * The click rate a page «should» have is this site's own curve (non-brand
 * searches), so a site with many rich results or ads is judged by itself.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * The plays: name, one-line meaning, what the work is.
 */
function sap_upd_plays() {
	return array(
		'push'    => array( 'name' => 'رسیدن به ۳ نتیجه اول', 'when' => 'جایگاه ۴ تا ۱۰؛ نزدیک‌ترین رشد', 'work' => 'کامل‌تر کردن بخش اصلی و لینک داخلی' ),
		'climb'   => array( 'name' => 'ورود به صفحه اول', 'when' => 'جایگاه ۱۱ تا ۳۰ با نمایش قابل توجه', 'work' => 'بخش جدید برای همان جستجو و لینک داخلی قوی' ),
		'snippet' => array( 'name' => 'گرفتن کلیک بیشتر', 'when' => 'جایگاه خوب، ولی کلیک کمتر از معمول همین سایت', 'work' => 'بازنویسی تایتل و متا' ),
		'gap'     => array( 'name' => 'پاسخ به جستجوهای بی‌جواب', 'when' => 'گوگل صفحه را نشان می‌دهد ولی متن جوابی ندارد', 'work' => 'تیتر و پاسخ مستقیم برای هر جستجو' ),
		'decay'   => array( 'name' => 'برگرداندن رتبه ازدست‌رفته', 'when' => 'رتبه یا نرخ کلیک نسبت به دوره قبل افت کرده', 'work' => 'تازه‌سازی محتوا روی جستجوهای افت‌کرده' ),
		'clash'   => array( 'name' => 'رفع رقابت صفحات خودی', 'when' => 'دو صفحه سایت برای یک جستجو رقابت می‌کنند', 'work' => 'تعیین یک صاحب؛ ادغام یا تمایز' ),
		'index'   => array( 'name' => 'دیده‌شدن در گوگل', 'when' => 'صفحه نقشه محتوایی هیچ نمایشی ندارد', 'work' => 'غنی‌سازی، لینک داخلی و درخواست ایندکس' ),
	);
}

/**
 * Pages that are not content (cart, account, feeds, paging, parameters).
 */
function sap_upd_is_junk( $url ) {
	$u = strtolower( rawurldecode( (string) $url ) );
	return (bool) preg_match( '#/(cart|checkout|my-account|wp-json|wp-admin|feed|tag/[^/]+/feed|page/\d+)(/|$)|\?|/(سبد-خرید|تسویه-حساب|حساب-کاربری)/#u', $u );
}

/**
 * Page title for a URL (inventory → keyword map → crawl → path).
 */
function sap_upd_title( $project_id, $url ) {
	$it = sap_site_item( $project_id, $url );
	return $it ? $it['title'] : ( sap_page_title( $project_id, $url ) ?: sap_short_url( $url, 60 ) );
}

/**
 * Text of a page for coverage checks: page reader dataset, then this module's cache,
 * then a live read (at most $budget new reads per run).
 */
function sap_upd_page( $project_id, $url, &$budget ) {
	$k = sap_norm_url( $url );
	$p = sap_dataset_payload( $project_id, 'pages' )['pages'][ $k ] ?? null;
	if ( $p ) {
		return $p;
	}
	$cache = get_option( 'sap_upd_pages_' . $project_id, array() );
	if ( isset( $cache[ $k ] ) ) {
		return $cache[ $k ];
	}
	if ( $budget <= 0 ) {
		return null;
	}
	--$budget;
	$p = sap_page_fetch( $url );
	if ( is_wp_error( $p ) ) {
		return null;
	}
	$keep        = array( 'title' => $p['title'], 'meta' => $p['meta'], 'h1' => $p['h1'], 'h2' => array_slice( (array) $p['h2'], 0, 30 ), 'h3' => array_slice( (array) ( $p['h3'] ?? array() ), 0, 40 ), 'text' => mb_substr( (string) $p['text'], 0, 12000 ), 'words' => $p['words'] );
	$cache[ $k ] = $keep;
	update_option( 'sap_upd_pages_' . $project_id, array_slice( $cache, -60, null, true ), false );
	return $keep;
}

/* ---------------------------------------------------------------------------
 * Page universe, keyword ownership and query fit
 * ------------------------------------------------------------------------- */

/**
 * Page types the update tab works with.
 */
function sap_upd_types() {
	return array( 'cat' => 'دسته‌بندی‌ها', 'product' => 'محصولات', 'post' => 'مقالات' );
}

/**
 * Pages that can be updated: categories / brands, products and articles (no
 * home, contact, about, cart … pages), with their keyword-map keyword and focus.
 *
 * @return array normalized url => {url, title, type, ctype, kw, secondary, focus}
 */
function sap_upd_universe( $project ) {
	$pid   = $project['id'];
	$inv   = sap_site_inventory( $pid );
	$map   = sap_keymap( $pid );
	$fpage = array();
	foreach ( sap_focuses( $pid, true ) as $f ) {
		foreach ( sap_focus_page_set( $pid, $f ) as $k => $u ) {
			$fpage[ $k ] = $f['name'];
		}
	}
	$type_of = array( 'product_cat' => 'cat', 'brand' => 'cat', 'product_tag' => 'cat', 'product' => 'product', 'post' => 'post' );
	$out     = array();
	foreach ( $inv as $k => $it ) {
		$t = $type_of[ $it['ctype'] ] ?? '';
		if ( ! $t || '' !== (string) $it['redirect'] || $it['noindex'] || sap_upd_is_junk( $it['url'] ) || ! sap_link_ok( $pid, $it['url'] ) ) {
			continue; // Pruned (410 / 301 / noindex) or gone pages are not update candidates.
		}
		$m         = $map[ $k ] ?? null;
		$out[ $k ] = array( 'url' => $it['url'], 'title' => $it['title'], 'type' => $t, 'ctype' => $it['ctype'], 'kw' => $m ? (string) $m['primary_kw'] : (string) ( $it['seo']['focus_keyword'] ?? '' ), 'secondary' => $m ? (array) $m['secondary'] : array(), 'focus' => $fpage[ $k ] ?? '', 'words' => (int) $it['words'] );
	}
	if ( ! $inv ) {
		// No WordPress list: the keyword map's pages.
		$mt = array( 'category' => 'cat', 'product' => 'product', 'article' => 'post' );
		foreach ( $map as $k => $m ) {
			$t = $mt[ $m['page_type'] ] ?? '';
			if ( $t && ! sap_upd_is_junk( $m['url'] ) && ! in_array( $m['status'], array( 'prune_410', 'prune_301', 'noindex' ), true ) && sap_link_ok( $pid, $m['url'] ) ) {
				$out[ $k ] = array( 'url' => $m['url'], 'title' => $m['title'] ?: sap_short_url( $m['url'], 60 ), 'type' => $t, 'ctype' => $m['page_type'], 'kw' => (string) $m['primary_kw'], 'secondary' => (array) $m['secondary'], 'focus' => $fpage[ $k ] ?? '', 'words' => 0 );
			}
		}
	}
	return $out;
}

/**
 * Pages of the keyword map that can be updated: live, and with a target keyword.
 *
 * @return array [pages, unmapped] — unmapped: normalized urls that have no keyword yet.
 */
function sap_upd_scope( $project ) {
	$map  = sap_keymap( $project['id'] );
	$in   = array();
	$out  = array();
	foreach ( sap_upd_universe( $project ) as $k => $p ) {
		$m = $map[ $k ] ?? null;
		if ( $m && '' !== (string) $m['primary_kw'] && sap_keymap_has_kw( $m['status'] ) ) {
			$in[ $k ] = $p;
		} elseif ( ! $m || '' === (string) $m['primary_kw'] ) {
			$out[ $k ] = $p;
		}
	}
	return array( $in, $out );
}

/**
 * Which page owns a keyword in the keyword map (primary first, then secondary).
 *
 * @return array kw key => normalized url
 */
function sap_upd_owners( $project_id ) {
	$own = array();
	foreach ( sap_keymap( $project_id ) as $k => $m ) {
		foreach ( (array) $m['secondary'] as $s ) {
			$own[ sap_kw_key( $s ) ] = $own[ sap_kw_key( $s ) ] ?? $k;
		}
	}
	foreach ( sap_keymap( $project_id ) as $k => $m ) {
		if ( '' !== (string) $m['primary_kw'] ) {
			$own[ sap_kw_key( $m['primary_kw'] ) ] = $k; // Primary wins.
		}
	}
	unset( $own[''] );
	return $own;
}

/**
 * Brand query? The project's brand terms plus its name and domain.
 */
function sap_upd_is_brand( $q, $project ) {
	static $terms = array();
	$pid = $project['id'];
	if ( ! isset( $terms[ $pid ] ) ) {
		$t   = (array) $project['brand_terms'];
		$t[] = $project['name'];
		$t[] = preg_replace( '/\.[a-z.]+$/', '', sap_project_domain( $project ) );
		$terms[ $pid ] = array_values( array_filter( array_unique( array_map( 'sap_kw_key', $t ) ), function ( $x ) {
			return mb_strlen( $x ) >= 4;
		} ) );
	}
	$qk = sap_kw_key( $q );
	foreach ( $terms[ $pid ] as $b ) {
		if ( false !== mb_strpos( $qk, $b ) || false !== mb_strpos( $b, $qk ) && mb_strlen( $qk ) >= 4 ) {
			return true;
		}
	}
	return false;
}

/**
 * How a query relates to a page: «own» (its keyword-map keyword), «fit» (free and
 * matches the page's intent), «other» (another page owns it), «brand», «info»
 * (informational on a shop page → an article) or «buy» (a buying search on an
 * article → the category).
 */
function sap_upd_fit( $q, $k, $page, $owners, $project ) {
	if ( sap_upd_is_brand( $q, $project ) ) {
		return array( 'brand', '' );
	}
	$owner = $owners[ sap_kw_key( $q ) ] ?? '';
	if ( $owner ) {
		return $owner === $k ? array( 'own', '' ) : array( 'other', $owner );
	}
	$intent = sap_kw_intent( $q );
	if ( in_array( $page['type'], array( 'cat', 'product' ), true ) && 'informational' === $intent ) {
		return array( 'info', '' );
	}
	if ( 'post' === $page['type'] && preg_match( '/(^|\s)(خرید|قیمت|فروش|سفارش|ارزان|عمده|فروشگاه|تخفیف)(\s|$)/u', $q ) ) {
		return array( 'buy', '' );
	}
	return array( 'fit', '' );
}

/* ---------------------------------------------------------------------------
 * Search Console readings
 * ------------------------------------------------------------------------- */

/**
 * Click rate per position (1–10) of this site's own non-brand searches; where the
 * site has too little data, and beyond page one, the general curve is used.
 *
 * @return array position => ratio
 */
function sap_upd_curve( $project, $rows ) {
	$sum = array();
	foreach ( $rows as $r ) {
		$p = (int) round( (float) $r['position'] );
		if ( $p < 1 || $p > 10 || sap_upd_is_brand( $r['query'], $project ) ) {
			continue;
		}
		$sum[ $p ][] = array( (int) $r['impressions'], (int) $r['clicks'] );
	}
	$out  = array();
	$last = 1.0;
	for ( $p = 1; $p <= 10; $p++ ) {
		$base = sap_ctr_expected( $p );
		$impr = array_sum( array_column( $sum[ $p ] ?? array(), 0 ) );
		$own  = $impr >= 1000 && count( $sum[ $p ] ) >= 5 ? array_sum( array_column( $sum[ $p ], 1 ) ) / $impr : $base;
		// The site's own rate, kept within sane bounds and never rising as the position falls.
		$last      = min( $last, max( 0.6 * $base, min( 1.6 * $base, $own ) ) );
		$out[ $p ] = $last;
	}
	return $out;
}

/**
 * Expected click rate at a position.
 */
function sap_upd_ctr( $curve, $pos ) {
	return $pos <= 10.4 ? $curve[ max( 1, (int) round( $pos ) ) ] : sap_ctr_expected( $pos );
}

/**
 * A realistic next position (not «rank 1 for everything»).
 */
function sap_upd_goal_pos( $pos ) {
	if ( $pos <= 3.4 ) {
		return max( 1, (int) floor( $pos ) );
	}
	return $pos <= 6.4 ? 3 : ( $pos <= 10.4 ? 5 : ( $pos <= 15 ? 7 : 10 ) );
}

/**
 * Why did a page lose clicks: rank, click rate, or only demand?
 *
 * @return array|null {kind rank|ctr|demand, lost (clicks a month), was, is, pos_was, pos_is, span}
 */
function sap_upd_decay( $x ) {
	list( $was, $is, $months ) = isset( $x['prev90'], $x['cur90'] ) ? array( $x['prev90'], $x['cur90'], 3 ) : array( $x['prev'] ?? null, $x['cur'] ?? null, 1 );
	if ( ! $was || ! $is || $was['clicks'] < 10 ) {
		return null;
	}
	$lost = ( $was['clicks'] - $is['clicks'] ) / $months;
	if ( $lost < 5 || $is['clicks'] > 0.8 * $was['clicks'] ) {
		return null;
	}
	$ctr_was = $was['impressions'] ? $was['clicks'] / $was['impressions'] : 0;
	$ctr_is  = $is['impressions'] ? $is['clicks'] / $is['impressions'] : 0;
	$slip    = (float) $is['position'] - (float) $was['position'];
	$kind    = $slip >= 1 ? 'rank' : ( $ctr_was && $ctr_is < 0.8 * $ctr_was ? 'ctr' : 'demand' );
	return array( 'kind' => $kind, 'lost' => (int) round( $lost ), 'was' => (int) round( $was['clicks'] / $months ), 'is' => (int) round( $is['clicks'] / $months ), 'pos_was' => round( $was['position'], 1 ), 'pos_is' => round( $is['position'], 1 ), 'span' => 3 === $months ? 90 : 28 );
}

/**
 * Our own pages that take a page's keywords: same search, a real share of the
 * impressions. Verdicts of the AI review («not a conflict») are respected.
 *
 * @param array $by_q  Query key => rows of every page.
 * @return array[] {q, url, title, pos, own_pos, share, same_type, better}
 */
function sap_upd_rivals( $pid, $k, $page, $queries, $by_q, $uni, $cleared ) {
	$out = array();
	foreach ( $queries as $q ) {
		$qk = sap_kw_key( $q['q'] );
		if ( 'own' !== $q['fit'] || isset( $cleared[ $qk ] ) ) {
			continue;
		}
		$rows  = $by_q[ $qk ] ?? array();
		$total = array_sum( array_column( $rows, 'impressions' ) );
		foreach ( $rows as $r ) {
			$rk = sap_norm_url( $r['page'] );
			if ( $rk === $k || ! isset( $uni[ $rk ] ) || $total < 100 || $r['impressions'] < 0.25 * $total || $r['position'] > 30 ) {
				continue;
			}
			// Two different kinds of page (category + product) may both show; it is a problem
			// only when the wrong one leads or takes much of the impressions.
			$same   = $uni[ $rk ]['type'] === $page['type'];
			$better = $r['position'] < $q['pos'] - 1;
			if ( ! $same && ! $better && $r['impressions'] < 0.4 * $total ) {
				continue;
			}
			if ( isset( $out[ $rk ] ) && $out[ $rk ]['impr'] >= $r['impressions'] ) {
				continue;
			}
			$out[ $rk ] = array( 'q' => $q['q'], 'url' => $r['page'], 'title' => $uni[ $rk ]['title'], 'impr' => (int) $r['impressions'], 'pos' => round( $r['position'], 1 ), 'own_pos' => $q['pos'], 'share' => (int) round( 100 * $r['impressions'] / $total ), 'same_type' => $same, 'better' => $better );
		}
	}
	return array_slice( sap_sort( array_values( $out ), 'impr' ), 0, 2 );
}

/**
 * Pages that should link to this one and do not: the same subject or focus, the
 * busiest first, each with its own anchor.
 *
 * @return array[] {url, title, anchor}
 */
function sap_upd_sources( $pid, $k, $page, $uni, $clicks ) {
	static $links = array(), $words = array(), $common = array();
	if ( ! isset( $links[ $pid ] ) ) {
		$links[ $pid ] = (array) ( sap_dataset_payload( $pid, 'crawl_links' )['pages'] ?? array() );
		$count         = array();
		foreach ( $uni as $sk => $s ) {
			$words[ $pid ][ $sk ] = array_flip( sap_tokens( $s['kw'] . ' ' . $s['title'] ) );
			foreach ( $words[ $pid ][ $sk ] as $w => $_ ) {
				$count[ $w ] = ( $count[ $w ] ?? 0 ) + 1;
			}
		}
		// A word on every third page («کفش» in a shoe shop) says nothing about closeness.
		$common[ $pid ] = array_filter( $count, function ( $n ) use ( $uni ) {
			return count( $uni ) >= 8 && $n > count( $uni ) / 3;
		} );
	}
	$have = array_flip( array_map( 'sap_norm_url', (array) ( $links[ $pid ][ $k ]['s'] ?? array() ) ) );
	$core = array_diff_key( array_flip( sap_tokens( sap_kw_core( $page['kw'] ) ) ), $common[ $pid ] );
	$rank = array();
	foreach ( $uni as $sk => $s ) {
		if ( $sk === $k || isset( $have[ $sk ] ) ) {
			continue;
		}
		$shared = count( array_intersect_key( $core, $words[ $pid ][ $sk ] ?? array() ) );
		$near   = 2 * $shared / max( 1, count( $core ) ) + ( $page['focus'] && $s['focus'] === $page['focus'] ? 0.6 : 0 );
		if ( $near < 0.6 ) {
			continue;
		}
		$rank[ $sk ] = $near + min( 1, ( $clicks[ $sk ] ?? 0 ) / 200 ) + ( 'post' === $s['type'] ? 0.3 : 0 );
	}
	arsort( $rank );
	$anchors = array_values( array_unique( array_filter( array_merge( array( $page['kw'] ), $page['secondary'] ) ) ) );
	$out     = array();
	foreach ( array_slice( array_keys( $rank ), 0, 3 ) as $i => $sk ) {
		$out[] = array( 'url' => $uni[ $sk ]['url'], 'title' => $uni[ $sk ]['title'], 'anchor' => $anchors[ $i % max( 1, count( $anchors ) ) ] ?? $page['title'] );
	}
	return $out;
}

/* ---------------------------------------------------------------------------
 * Analysis
 * ------------------------------------------------------------------------- */

/**
 * Pull the data the plays need and build one card per page.
 *
 * @return array|WP_Error {counts, notes}
 */
function sap_upd_refresh( $project ) {
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( 300 ); // phpcs:ignore
	}
	$pid   = $project['id'];
	$live  = '' !== (string) $project['gsc_property'] && sap_google_connected();
	$notes = array();
	sap_period_project( $pid );
	if ( $live ) { // Season against season: a month alone is too noisy for «the page fell».
		$end  = sap_gsc_windows()['cur'][1];
		$c0   = gmdate( 'Y-m-d', strtotime( $end . ' -89 days' ) );
		$p1   = gmdate( 'Y-m-d', strtotime( $c0 . ' -1 day' ) );
		$p0   = gmdate( 'Y-m-d', strtotime( $p1 . ' -89 days' ) );
		$cur  = sap_gsc_query( $project['gsc_property'], $c0, $end, array( 'page' ), 10000 );
		$prev = is_wp_error( $cur ) ? $cur : sap_gsc_query( $project['gsc_property'], $p0, $p1, array( 'page' ), 10000 );
		if ( ! is_wp_error( $prev ) ) {
			sap_dataset_put( $pid, 'gsc_pages_90', array( 'cur' => $cur, 'prev' => $prev ), array( 'cur' => array( $c0, $end ), 'prev' => array( $p0, $p1 ) ) );
		} else {
			$notes[] = 'مقایسه ۹۰ روزه: ' . $prev->get_error_message();
		}
	}
	list( $uni, $unmapped ) = sap_upd_scope( $project );
	$owners = sap_upd_owners( $pid );
	$rows   = (array) ( sap_dataset_payload( $pid, 'gsc_qp' )['rows'] ?? array() );
	$curve  = sap_upd_curve( $project, $rows );
	$by_p   = array();
	$by_q   = array();
	foreach ( $rows as $r ) {
		$by_p[ sap_norm_url( $r['page'] ) ][]  = $r;
		$by_q[ sap_kw_key( $r['query'] ) ][] = $r;
	}
	$g28 = sap_dataset( $pid, 'gsc_pages' );
	$g90 = sap_dataset( $pid, 'gsc_pages_90' );
	$pg  = array();
	foreach ( array( 'cur', 'prev' ) as $w ) {
		foreach ( array( '' => $g28, '90' => $g90 ) as $suffix => $d ) {
			foreach ( (array) ( $d['payload'][ $w ] ?? array() ) as $r ) {
				$pg[ sap_norm_url( $r['page'] ) ][ $w . $suffix ] = $r;
			}
		}
	}
	$impr = function ( $k ) use ( $pg ) {
		return (int) ( $pg[ $k ]['cur']['impressions'] ?? 0 );
	};
	$clicks = array();
	foreach ( $pg as $k => $x ) {
		$clicks[ $k ] = (int) ( $x['cur']['clicks'] ?? 0 );
	}
	$cleared = array(); // Searches the AI review judged «not a conflict».
	foreach ( (array) ( sap_dataset_payload( $pid, 'ai_cannibal' )['items'] ?? array() ) as $i ) {
		if ( 'not_cannibal' === ( $i['verdict'] ?? '' ) ) {
			$cleared[ sap_kw_key( $i['query'] ) ] = true;
		}
	}
	$insp = sap_upd_inspections( $pid );
	uksort( $uni, function ( $a, $b ) use ( $impr ) {
		return $impr( $b ) <=> $impr( $a );
	} );
	$budget  = 20; // New page reads per run; the busiest pages first.
	$cards   = array();
	$healthy = 0;
	$demand  = 0;
	foreach ( $uni as $k => $page ) {
		$queries = array();
		$text    = isset( $by_p[ $k ] ) ? sap_upd_page( $pid, $page['url'], $budget ) : null;
		$heads   = $text ? implode( ' ', array_merge( (array) $text['h1'], (array) $text['h2'], (array) ( $text['h3'] ?? array() ) ) ) : '';
		$w_t     = sap_signals_words( $text['title'] ?? $page['title'] );
		$w_h     = sap_signals_words( $heads );
		$w_x     = $text ? sap_signals_words( $text['text'] . ' ' . $heads ) : array();
		foreach ( array_slice( sap_sort( (array) ( $by_p[ $k ] ?? array() ), 'impressions' ), 0, 40 ) as $r ) {
			list( $fit, $owner ) = sap_upd_fit( $r['query'], $k, $page, $owners, $project );
			if ( 'brand' === $fit ) {
				continue;
			}
			$n   = (int) $r['impressions'];
			$pos = round( (float) $r['position'], 1 );
			$row = array( 'q' => $r['query'], 'impr' => $n, 'clicks' => (int) $r['clicks'], 'ctr' => $n ? round( 100 * $r['clicks'] / $n, 1 ) : 0, 'pos' => $pos, 'fit' => $fit, 'owner' => $owner, 'in_title' => (bool) sap_signals_covers( $w_t, $r['query'] ), 'in_head' => $w_h ? (bool) sap_signals_covers( $w_h, sap_kw_core( $r['query'] ) ) : null, 'in_text' => $w_x ? (bool) sap_signals_covers( $w_x, sap_kw_core( $r['query'] ) ) : null, 'gain' => 0 );
			if ( in_array( $fit, array( 'own', 'fit' ), true ) && $n >= 20 && $pos <= 30.4 ) {
				// Cautious: not every search reaches its goal, so 60% of the distance counts.
				$at             = $n * sap_upd_ctr( $curve, $pos );
				$want           = $pos <= 3.4 ? $at : $n * sap_upd_ctr( $curve, sap_upd_goal_pos( $pos ) );
				$row['gain']    = max( 0, (int) round( 0.6 * ( $want - $r['clicks'] ) ) );
				$row['gain_c']  = $pos <= 10.4 && $r['clicks'] < 0.7 * $at ? min( $row['gain'], (int) round( 0.6 * ( $at - $r['clicks'] ) ) ) : 0;
				$row['exp']     = round( 100 * sap_upd_ctr( $curve, $pos ), 1 );
				$row['goal']    = sap_upd_goal_pos( $pos );
				$row['missing'] = false === $row['in_text'] || ( false === $row['in_head'] && $pos > 5 );
			}
			$queries[] = $row;
		}
		$card = sap_upd_card( $pid, $k, $page, $queries, $pg[ $k ] ?? array(), sap_upd_rivals( $pid, $k, $page, $queries, $by_q, $uni, $cleared ), $insp[ $k ] ?? null, $text );
		if ( ! $card ) {
			++$healthy;
		} elseif ( 'demand' === $card['play'] ) {
			++$demand;
		} else {
			$cards[ $k ] = $card;
		}
	}
	// Which searches fell on the decaying pages (Search Console, page by page).
	if ( $live ) {
		$win = $g90 ? $g90['meta'] : $g28['meta'];
		foreach ( array_slice( array_keys( array_filter( $cards, function ( $c ) {
			return ! empty( $c['decay'] );
		} ) ), 0, 10 ) as $k ) {
			$fell = sap_upd_fallen( $project, $cards[ $k ]['url'], $win, $k, $uni[ $k ], $owners );
			if ( is_wp_error( $fell ) ) {
				$notes[] = 'جستجوهای افت‌کرده: ' . $fell->get_error_message();
				break;
			}
			$cards[ $k ]['decay']['queries'] = $fell;
		}
		$cards = sap_upd_check_index( $project, $cards, $notes );
	}
	$weight = array( 'cat' => 1.3, 'product' => 1.1, 'post' => 1.0 ); // Sales pages first when the gain is equal.
	foreach ( $cards as $k => &$c ) {
		$c['value'] = max( 1, $c['gain'] ) * $weight[ $c['type'] ] * ( $c['focus'] ? 1.3 : 1 );
		$c         += sap_upd_brief( $c, 'index' === $c['play'] || $c['gain'] ? sap_upd_sources( $pid, $k, $uni[ $k ], $uni, $clicks ) : array() );
	}
	unset( $c );
	uasort( $cards, function ( $a, $b ) {
		return $b['value'] <=> $a['value'];
	} );
	$loose = count( array_filter( array_keys( $unmapped ), function ( $k ) use ( $impr ) {
		return $impr( $k ) >= 100;
	} ) );
	$counts = array_count_values( array_column( $cards, 'play' ) );
	sap_dataset_put( $pid, 'upd_pages', array( 'cards' => $cards ), array( 'notes' => $notes, 'counts' => $counts, 'pages' => count( $uni ), 'healthy' => $healthy, 'demand' => $demand, 'unmapped' => $loose, 'gain' => array_sum( array_column( $cards, 'gain' ) ) ) );
	return array( 'counts' => $counts, 'gain' => array_sum( array_column( $cards, 'gain' ) ), 'notes' => $notes );
}

/**
 * One page: its readings and the play that pays most. Null = nothing worth doing.
 */
function sap_upd_card( $pid, $k, $page, $queries, $x, $rivals, $insp, $text ) {
	$mine = array_values( array_filter( $queries, function ( $q ) {
		return in_array( $q['fit'], array( 'own', 'fit' ), true );
	} ) );
	$card = array( 'url' => $page['url'], 'title' => $page['title'], 'type' => $page['type'], 'kw' => $page['kw'], 'focus' => $page['focus'], 'words' => (int) $page['words'], 'queries' => array_slice( $queries, 0, 20 ), 'rivals' => $rivals, 'clicks' => (int) ( $x['cur']['clicks'] ?? 0 ), 'impr' => (int) ( $x['cur']['impressions'] ?? 0 ), 'read' => $text ? array( 'title' => (string) $text['title'], 'meta' => (string) $text['meta'], 'h1' => (string) ( $text['h1'][0] ?? '' ) ) : null, 'gain' => 0, 'pos' => null, 'goal_pos' => null, 'lead' => '', 'decay' => null );
	// Not shown at all.
	$cov    = (string) ( $insp['coverage'] ?? '' );
	$not_ix = '' !== $cov && in_array( $insp['verdict'] ?? '', array( 'NEUTRAL', 'FAIL' ), true );
	if ( $not_ix || ! $card['impr'] && ! (int) ( $x['cur90']['impressions'] ?? 0 ) ) {
		$card['play'] = 'index';
		$card['cov']  = $cov;
		return $card;
	}
	if ( ! $mine ) {
		return null;
	}
	// The search that stands for the page: its target keyword if Google shows it, else the biggest one.
	$lead = $mine[0];
	$kwk  = sap_kw_core( $page['kw'] );
	foreach ( $mine as $q ) {
		if ( sap_kw_core( $q['q'] ) === $kwk ) {
			$lead = $q;
			break;
		}
	}
	$card['lead']     = $lead['q'];
	$card['pos']      = $lead['pos'];
	$card['goal_pos'] = sap_upd_goal_pos( $lead['pos'] );
	$sum = array( 'snippet' => 0, 'push' => 0, 'climb' => 0, 'gap' => 0 );
	foreach ( $mine as $q ) {
		if ( empty( $q['gain'] ) ) {
			continue;
		}
		$card['gain']   += $q['gain'];
		$sum['snippet'] += $q['gain_c'];
		$rest            = $q['gain'] - $q['gain_c'];
		if ( $q['missing'] ) {
			$sum['gap'] += $rest;
		} else {
			$sum[ $q['pos'] <= 10.4 ? 'push' : 'climb' ] += $rest;
		}
	}
	// A missing answer on the page's own lead search is a climb, not a «gap».
	if ( ! empty( $lead['missing'] ) && ! empty( $lead['gain'] ) ) {
		$rest        = $lead['gain'] - $lead['gain_c'];
		$sum['gap'] -= $rest;
		$sum[ $lead['pos'] <= 10.4 ? 'push' : 'climb' ] += $rest;
	}
	$decay = sap_upd_decay( $x );
	arsort( $sum );
	$play = key( $sum );
	if ( $rivals && ( $rivals[0]['same_type'] || $rivals[0]['better'] ) ) {
		$play = 'clash';
	} elseif ( $decay && 'demand' !== $decay['kind'] && $decay['lost'] >= 0.2 * $card['gain'] ) {
		$play = 'decay';
	}
	if ( $decay && 'demand' !== $decay['kind'] ) {
		$card['decay'] = $decay;
		$card['gain']  = max( $card['gain'], $decay['lost'] );
	}
	if ( $card['gain'] < 5 ) {
		$card['play'] = 'demand';
		return $decay && 'demand' === $decay['kind'] ? $card : null;
	}
	$card['play'] = $play;
	if ( 'snippet' === $play ) { // The ruler shows the search whose clicks are missing.
		$w                = sap_sort( $mine, 'gain_c' )[0];
		$card['lead']     = $w['q'];
		$card['pos']      = $w['pos'];
		$card['goal_pos'] = $w['pos'];
	}
	return $card;
}

/**
 * Searches of a page that lost impressions between two windows.
 *
 * @return array|WP_Error {q, was, is, pos_was, pos_is}[]
 */
function sap_upd_fallen( $project, $url, $win, $k, $page, $owners ) {
	$flt  = array( 'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'equals', 'expression' => $url ) ) ) ) );
	$now  = sap_gsc_query( $project['gsc_property'], $win['cur'][0], $win['cur'][1], array( 'query' ), 300, $flt );
	$then = is_wp_error( $now ) ? $now : sap_gsc_query( $project['gsc_property'], $win['prev'][0], $win['prev'][1], array( 'query' ), 300, $flt );
	if ( is_wp_error( $then ) ) {
		return $then;
	}
	$n = array();
	foreach ( $now as $r ) {
		$n[ sap_kw_key( $r['query'] ) ] = $r;
	}
	$out = array();
	foreach ( $then as $r ) {
		$is  = $n[ sap_kw_key( $r['query'] ) ] ?? null;
		$fit = sap_upd_fit( $r['query'], $k, $page, $owners, $project )[0];
		$was = (int) $r['impressions'];
		$cnt = (int) ( $is['impressions'] ?? 0 );
		if ( in_array( $fit, array( 'own', 'fit' ), true ) && ( $was - $cnt >= 20 || ( $is && $is['position'] - $r['position'] >= 2 && $was >= 50 ) ) ) {
			$out[] = array( 'q' => $r['query'], 'was' => $was, 'is' => $cnt, 'pos_was' => round( $r['position'], 1 ), 'pos_is' => $is ? round( $is['position'], 1 ) : null, 'd' => $was - $cnt );
		}
	}
	return array_slice( sap_sort( $out, 'd' ), 0, 5 );
}

/**
 * Index status of pages: Search Console inspections of the crawl step + this module's own.
 */
function sap_upd_inspections( $pid ) {
	$out = array();
	foreach ( (array) ( sap_dataset_payload( $pid, 'gsc_inspect' )['rows'] ?? array() ) as $r ) {
		$out[ sap_norm_url( $r['url'] ) ] = $r;
	}
	return $out + (array) get_option( 'sap_upd_inspect_' . $pid, array() );
}

/**
 * Ask Search Console about unseen pages (at most 12 a run); indexed ones need no «index» play.
 */
function sap_upd_check_index( $project, $cards, &$notes ) {
	$pid   = $project['id'];
	$cache = (array) get_option( 'sap_upd_inspect_' . $pid, array() );
	$left  = 12;
	foreach ( $cards as $k => $c ) {
		if ( 'index' !== $c['play'] || '' !== $c['cov'] || ! $left-- ) {
			continue;
		}
		$res = sap_google_request( 'POST', 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array( 'inspectionUrl' => $c['url'], 'siteUrl' => $project['gsc_property'], 'languageCode' => 'fa' ), 40 );
		if ( is_wp_error( $res ) ) {
			$notes[] = 'بررسی ایندکس: ' . $res->get_error_message();
			break;
		}
		$i                  = (array) ( $res['inspectionResult']['indexStatusResult'] ?? array() );
		$cards[ $k ]['cov'] = (string) ( $i['coverageState'] ?? '' );
		$cards[ $k ]['ixd'] = 'PASS' === ( $i['verdict'] ?? '' ); // Indexed, yet never shown: a content problem.
		$cache[ $k ]        = array( 'coverage' => $cards[ $k ]['cov'], 'verdict' => (string) ( $i['verdict'] ?? '' ), 'at' => sap_now() );
	}
	update_option( 'sap_upd_inspect_' . $pid, array_slice( $cache, -300, null, true ), false );
	return $cards;
}

/* ---------------------------------------------------------------------------
 * The brief
 * ------------------------------------------------------------------------- */

/**
 * The heading a section for a search should carry.
 */
function sap_upd_heading( $q, $type ) {
	if ( preg_match( '/^(خرید|سفارش|فروش)\s+/u', $q ) ) {
		return 'راهنمای ' . preg_replace( '/^(سفارش|فروش)\s+/u', 'خرید ', $q );
	}
	if ( preg_match( '/^(قیمت|هزینه)\s+/u', $q ) ) {
		return 'چه چیزهایی روی ' . $q . ' اثر دارد؟';
	}
	return $q;
}

/**
 * Turn a card into words: why, the measurable goal and the brief in blocks.
 *
 * @param array $sources Pages that should link here.
 * @return array {why, goal, brief: {t, items[]}[], todo[], secondary[]}
 */
function sap_upd_brief( $c, $sources ) {
	$mine = array_values( array_filter( $c['queries'], function ( $q ) {
		return in_array( $q['fit'], array( 'own', 'fit' ), true );
	} ) );
	$lead = $c['lead'];
	$kw   = $c['kw'];
	$b    = array();
	$add  = function ( $t, $items ) use ( &$b ) {
		$items = array_values( array_filter( $items ) );
		if ( $items ) {
			$b[] = array( 't' => $t, 'items' => $items );
		}
	};
	$lq   = null;
	foreach ( $mine as $q ) {
		$lq = $q['q'] === $lead ? $q : $lq;
	}

	// Own pages in each other's way come first: the rest is wasted until that is settled.
	$add( 'اول رقابت دو صفحه را حل کنید', array_map( function ( $r ) use ( $c ) {
		$who = sprintf( '«%s» را هم این صفحه (جایگاه %s) و هم «%s» (جایگاه %s) هدف گرفته‌اند.', $r['q'], sap_num( $r['own_pos'], 1 ), $r['title'], sap_num( $r['pos'], 1 ) );
		return $r['same_type']
			? $who . ' بخش‌های مفید آن صفحه را به این صفحه بیاورید و اگر چیز مستقلی از آن نماند، به این صفحه ریدایرکت ۳۰۱ کنید؛ اگر موضوعش جداست، این کلمه را از تایتل و H1 آن بردارید.'
			: $who . sprintf( ' نقشه محتوایی این کلمه را مال همین صفحه می‌داند: کلمه را از تایتل و H1 آن صفحه بردارید و از ابتدای متنش با انکر «%s» به این صفحه لینک بدهید.', $r['q'] );
	}, $c['rivals'] ) );

	// Title and meta.
	$t = array();
	if ( $c['read'] ) {
		$len = mb_strlen( $c['read']['title'] );
		if ( '' !== $kw && ! sap_signals_covers( sap_signals_words( $c['read']['title'] ), $kw ) ) {
			$t[] = sprintf( 'کلمه هدف «%s» در تایتل نیست؛ آن را در ابتدای تایتل بیاورید. تایتل فعلی: «%s»', $kw, $c['read']['title'] );
		} elseif ( $len > 65 ) {
			$t[] = sprintf( 'تایتل %s کاراکتر است و در نتایج گوگل بریده می‌شود؛ به زیر ۶۰ برسانید و کلمه هدف را اول نگه دارید.', sap_num( $len ) );
		}
		if ( '' === trim( $c['read']['meta'] ) ) {
			$t[] = sprintf( 'صفحه متادیسکریپشن ندارد؛ ۱۲۰ تا ۱۵۵ کاراکتر با «%s» و یک دلیل روشن برای کلیک بنویسید.', $kw );
		}
	}
	$weak = array_values( array_filter( sap_sort( $mine, 'gain_c' ), function ( $q ) {
		return ! empty( $q['gain_c'] );
	} ) );
	if ( $weak ) {
		$w    = $weak[0];
		$hook = array( 'cat' => 'تنوع مدل‌ها، ارسال و ضمانت', 'product' => 'ویژگی اصلی محصول و مزیت خرید از شما', 'post' => 'نتیجه‌ای که خواننده می‌گیرد' )[ $c['type'] ];
		$t[]  = sprintf( '«%s» در جایگاه %s فقط %s٪ کلیک می‌گیرد؛ معمول این جایگاه حدود %s٪ است. تایتل و متا را با %s جذاب‌تر کنید.', $w['q'], sap_num( $w['pos'], 1 ), sap_num( $w['ctr'], 1 ), sap_num( $w['exp'], 1 ), $hook );
	}
	$add( 'تایتل و متا', $t );

	// H1 and the opening.
	$h = array();
	if ( $c['read'] && '' !== $kw ) {
		if ( '' === trim( $c['read']['h1'] ) ) {
			$h[] = sprintf( 'صفحه H1 ندارد؛ یک H1 با «%s» بگذارید.', $kw );
		} elseif ( ! sap_signals_covers( sap_signals_words( $c['read']['h1'] ), sap_kw_core( $kw ) ) ) {
			$h[] = sprintf( 'H1 فعلی «%s» است؛ «%s» را در آن بیاورید.', $c['read']['h1'], $kw );
		}
	}
	if ( $lq && in_array( $c['play'], array( 'push', 'climb', 'decay', 'clash' ), true ) ) {
		$h[] = sprintf( 'دو سه جمله اول را طوری بنویسید که جواب «%s» همان‌جا داده شود.', $lead );
	}
	if ( 'index' === $c['play'] ) {
		$h[] = sprintf( 'مقدمه را با «%s» از نو بنویسید؛ مشخص کنید این صفحه برای چه کسی و چه نیازی است.', $kw );
	}
	$add( 'H1 و مقدمه', $h );

	// Sections: searches without an answer, close ones under one heading.
	$groups = array();
	$faq    = array();
	foreach ( sap_sort( $mine, 'gain' ) as $q ) {
		if ( empty( $q['missing'] ) || $q['impr'] < 20 ) {
			continue;
		}
		if ( 'post' !== $c['type'] ? sap_is_info_query( $q['q'] ) : (bool) preg_match( '/(چیست|چیه|چقدر|چند|کدام|چرا|آیا)/u', $q['q'] ) ) {
			$faq[] = $q['q'];
			continue;
		}
		$groups[ sap_kw_core( $q['q'] ) ][] = $q;
	}
	$sec = array();
	foreach ( array_slice( $groups, 0, 4 ) as $g ) {
		$sec[] = sprintf( '%s «%s» — برای %s (جایگاه %s، %s نمایش)%s.', $g[0]['pos'] <= 15 ? 'H2' : 'H3', sap_upd_heading( $g[0]['q'], $c['type'] ), '«' . implode( '»، «', array_column( array_slice( $g, 0, 3 ), 'q' ) ) . '»', sap_num( $g[0]['pos'], 1 ), sap_num( array_sum( array_column( $g, 'impr' ) ) ), false === $g[0]['in_text'] ? '؛ الان در متن هیچ پاسخی ندارد' : '؛ در متن هست ولی تیتر ندارد' );
	}
	$add( 'بخش‌هایی که باید اضافه شود', $sec );
	$deep = array();
	foreach ( sap_sort( $mine, 'gain' ) as $q ) {
		$core = sap_kw_core( $q['q'] );
		if ( empty( $q['missing'] ) && $q['gain'] >= 5 && $q['pos'] > 3.4 && count( $deep ) < 2 && ! isset( $deep[ $core ] ) ) {
			$deep[ $core ] = sprintf( sap_kw_core( $kw ) === $core ? 'متن اصلی را برای «%s» کامل‌تر از سه نتیجه اول گوگل کنید: %s (جایگاه %s، هدف %s).' : 'بخش «%s» را کامل‌تر از سه نتیجه اول گوگل کنید: %s (جایگاه %s، هدف %s).', $q['q'], 'post' === $c['type'] ? 'مراحل، تصویر واقعی و جدول مقایسه' : 'جدول مقایسه مدل‌ها و راهنمای انتخاب', sap_num( $q['pos'], 1 ), sap_num( $q['goal'] ) );
		}
	}
	$add( 'بخش‌هایی که باید قوی‌تر شود', $deep );
	if ( $c['decay'] ) {
		$fell = array_map( function ( $d ) {
			return sprintf( '«%s» از %s به %s نمایش رسیده%s؛ همین بخش را با اطلاعات امروز به‌روز کنید.', $d['q'], sap_num( $d['was'] ), sap_num( $d['is'] ), null !== $d['pos_is'] && $d['pos_is'] - $d['pos_was'] >= 1 ? sprintf( ' (جایگاه %s ← %s)', sap_num( $d['pos_was'], 1 ), sap_num( $d['pos_is'], 1 ) ) : '' );
		}, array_slice( (array) ( $c['decay']['queries'] ?? array() ), 0, 3 ) );
		$add( 'آنچه افت کرده', $fell ?: array( 'اطلاعات، تصویرها و مثال‌های قدیمی را به‌روز کنید و بخش‌هایی را که رقبای بالاتر دارند و این صفحه ندارد اضافه کنید.' ) );
	}
	if ( 'index' === $c['play'] ) {
		$add( 'محتوا', array( $c['words'] && $c['words'] < 300 ? sprintf( 'متن صفحه فقط %s کلمه است؛ راهنمای انتخاب، ویژگی‌ها و پاسخ سوال‌های رایج را اضافه کنید.', sap_num( $c['words'] ) ) : 'بخش راهنمای انتخاب و سوالات متداول اضافه کنید تا صفحه با صفحات مشابه سایت فرق روشن داشته باشد.' ) );
	}
	$add( 'سوالات متداول', $faq ? array( 'این سوال‌ها را با پاسخ دو سه جمله‌ای جواب دهید: ' . implode( '، ', array_slice( $faq, 0, 4 ) ) ) : array() );

	// Links in, links out.
	$add( 'لینک داخلی به این صفحه', array_map( function ( $s ) {
		return sprintf( 'از «%s» با انکر «%s»', $s['title'], $s['anchor'] );
	}, $sources ) );
	$out = array();
	foreach ( $c['queries'] as $q ) {
		if ( 'other' === $q['fit'] && $q['impr'] >= 30 && count( $out ) < 2 && ! in_array( $q['owner'], array_map( 'sap_norm_url', array_column( $c['rivals'], 'url' ) ), true ) ) {
			$out[] = sprintf( '«%s» در نقشه محتوایی مال «%s» است؛ با همین انکر به آن لینک بدهید و رویش هدف نگیرید.', $q['q'], sap_upd_title_by_key( $q['owner'] ) );
		} elseif ( 'info' === $q['fit'] && $q['impr'] >= 100 && count( $out ) < 2 ) {
			$out[] = sprintf( '«%s» سوال آموزشی است و جایش مقاله جداست؛ در ایده‌های محتوا ثبت کنید.', $q['q'] );
		} elseif ( 'buy' === $q['fit'] && $q['impr'] >= 100 && count( $out ) < 2 ) {
			$out[] = sprintf( '«%s» جستجوی خرید است؛ از این مقاله به دسته مربوط لینک بدهید.', $q['q'] );
		}
	}
	$add( 'جستجوهایی که جایشان این صفحه نیست', $out );
	if ( 'index' === $c['play'] ) {
		$add( 'بعد از انتشار', array( 'در سرچ کنسول برای این صفحه درخواست ایندکس ثبت کنید.' ) );
	}
	// What already works must survive the rewrite.
	$safe = array_column( array_filter( $mine, function ( $q ) {
		return $q['pos'] <= 3.4 && $q['clicks'] >= 5;
	} ), 'q' );
	$add( 'دست نزنید', $safe ? array( 'صفحه برای این جستجوها جزو سه نتیجه اول است؛ تیتر و متن مربوطشان را حذف نکنید: ' . implode( '، ', array_slice( $safe, 0, 4 ) ) ) : array() );

	$sec_kw = array();
	foreach ( $mine as $q ) {
		if ( sap_kw_key( $q['q'] ) !== sap_kw_key( $kw ) && count( $sec_kw ) < 6 ) {
			$sec_kw[] = $q['q'];
		}
	}
	list( $why, $goal ) = sap_upd_words( $c, $lq, $weak, $groups );
	return array( 'why' => $why, 'goal' => $goal, 'brief' => $b, 'todo' => sap_upd_todo( $b ), 'secondary' => $sec_kw );
}

/**
 * Why this page, and the measurable goal.
 *
 * @return array [why, goal]
 */
function sap_upd_words( $c, $lq, $weak, $groups ) {
	$gain = $c['gain'] ? sprintf( '؛ کل برنامه حدود %s کلیک بیشتر در ماه می‌آورد', sap_num( $c['gain'] ) ) : '';
	$rank = $lq ? sprintf( '«%s» از جایگاه %s به %s برسد%s.', $c['lead'], sap_num( $c['pos'], 1 ), sap_num( $c['goal_pos'] ), $gain ) : '';
	switch ( $c['play'] ) {
		case 'clash':
			$r = $c['rivals'][0];
			return array( sprintf( '«%s» هم این صفحه را نشان می‌دهد هم «%s» را (%s٪ نمایش‌ها)؛ گوگل بین این دو مردد است و هیچ‌کدام بالا نمی‌ماند.', $r['q'], $r['title'], sap_num( $r['share'] ) ), sprintf( 'فقط همین صفحه برای «%s» نمایش بگیرد%s.', $r['q'], $gain ) );
		case 'decay':
			$d = $c['decay'];
			return array( sprintf( 'کلیک ماهانه از %s به %s رسیده. %s', sap_num( $d['was'] ), sap_num( $d['is'] ), 'rank' === $d['kind'] ? sprintf( 'دلیل، افت رتبه است: میانگین جایگاه %s ← %s.', sap_num( $d['pos_was'], 1 ), sap_num( $d['pos_is'], 1 ) ) : 'رتبه تغییری نکرده و نرخ کلیک پایین آمده؛ یعنی تایتل رقبا بهتر شده یا گوگل بخش تازه‌ای بالای نتایج گذاشته.' ), sprintf( 'کلیک ماهانه دوباره به %s برسد (الان %s).', sap_num( $d['was'] ), sap_num( $d['is'] ) ) );
		case 'snippet':
			$w = $weak[0];
			return array( sprintf( 'رتبه خوب است ولی کلیک نه: «%s» در جایگاه %s با %s نمایش فقط %s٪ کلیک گرفته.', $w['q'], sap_num( $w['pos'], 1 ), sap_num( $w['impr'] ), sap_num( $w['ctr'], 1 ) ), sprintf( 'نرخ کلیک «%s» از %s٪ به حدود %s٪ برسد%s.', $w['q'], sap_num( $w['ctr'], 1 ), sap_num( $w['exp'], 1 ), $gain ) );
		case 'gap':
			$n = array_sum( array_map( function ( $g ) {
				return array_sum( array_column( $g, 'impr' ) );
			}, $groups ) );
			return array( sprintf( 'گوگل این صفحه را برای %s موضوع مرتبط نشان می‌دهد (%s نمایش در ماه) که در صفحه پاسخ یا تیتر ندارند.', sap_num( max( 1, count( $groups ) ) ), sap_num( $n ) ), sprintf( 'برای این جستجوها به صفحه اول برسد%s.', $gain ) );
		case 'index':
			$ixd = ! empty( $c['ixd'] );
			return array( ( '' !== $c['cov'] && ! $ixd ? 'وضعیت در سرچ کنسول: ' . $c['cov'] . '. ' : '' ) . ( $ixd ? 'صفحه ایندکس است ولی در سه ماه گذشته برای هیچ جستجویی نشان داده نشده.' : 'صفحه در نقشه محتوایی هست ولی گوگل آن را نشان نمی‌دهد.' ), sprintf( 'صفحه ایندکس شود و برای «%s» نمایش بگیرد.', $c['kw'] ) );
		case 'climb':
			return array( sprintf( '«%s» در صفحه %s گوگل است (جایگاه %s) و تقریباً کسی آن را نمی‌بیند، با اینکه %s نمایش در ماه دارد.', $c['lead'], $c['pos'] > 20 ? 'سوم' : 'دوم', sap_num( $c['pos'], 1 ), sap_num( $lq['impr'] ?? 0 ) ), $rank );
	}
	return array( sprintf( '«%s» با %s نمایش در ماه در جایگاه %s است؛ بیشتر کلیک‌ها به سه نتیجه اول می‌رسد.', $c['lead'], sap_num( $lq['impr'] ?? 0 ), sap_num( $c['pos'], 1 ) ), $rank );
}

/**
 * A brief as flat lines («block: item»).
 */
function sap_upd_todo( $brief ) {
	$out = array();
	foreach ( (array) $brief as $b ) {
		foreach ( $b['items'] as $i ) {
			$out[] = $b['t'] . ': ' . $i;
		}
	}
	return $out;
}

/**
 * A brief as the text the writer edits: a title line per block, «- » per item.
 */
function sap_upd_brief_text( $brief ) {
	return implode( "\n\n", array_map( function ( $b ) {
		return '■ ' . $b['t'] . "\n- " . implode( "\n- ", $b['items'] );
	}, (array) $brief ) );
}

/**
 * Title of a page by its normalized URL key.
 */
function sap_upd_title_by_key( $k ) {
	$pid = sap_period_project();
	$it  = $pid ? ( sap_site_inventory( $pid )[ $k ] ?? null ) : null;
	if ( $it ) {
		return $it['title'];
	}
	$m = $pid ? ( sap_keymap( $pid )[ $k ] ?? null ) : null;
	return $m && $m['title'] ? $m['title'] : $k;
}

/**
 * Cards of the last analysis.
 */
function sap_upd_cards( $project_id ) {
	return (array) ( sap_dataset_payload( $project_id, 'upd_pages' )['cards'] ?? array() );
}

/**
 * The best pages in short form for the AI prompts (plan, diagnosis, keyword tools).
 *
 * @return array[] {title, url, keyword, play, now, goal, gain, work}
 */
function sap_upd_for_ai( $project_id, $limit = 14 ) {
	$plays   = sap_upd_plays();
	$handled = sap_cplan_handled( $project_id );
	$out     = array();
	foreach ( sap_upd_cards( $project_id ) as $k => $c ) {
		if ( isset( $handled[ $k ] ) || ! isset( $plays[ $c['play'] ?? '' ] ) ) {
			continue;
		}
		$out[] = array( 'title' => $c['title'], 'url' => rawurldecode( $c['url'] ), 'keyword' => $c['kw'], 'play' => $plays[ $c['play'] ]['name'], 'now' => $c['why'], 'goal' => $c['goal'], 'gain' => $c['gain'], 'work' => array_slice( $c['todo'], 0, 7 ) );
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/**
 * Put a page in a month's updates: keyword, secondary keywords, goal and the
 * brief (all editable in the form).
 *
 * @return array Result of sap_update_plan_ex().
 */
function sap_upd_approve( $project, $url, $period, $fields = array() ) {
	$c      = sap_upd_cards( $project['id'] )[ sap_norm_url( $url ) ] ?? null;
	$kw     = trim( (string) ( $fields['keyword'] ?? ( $c['kw'] ?? '' ) ) );
	$sec    = isset( $fields['secondary'] ) ? array_values( array_filter( array_map( 'trim', preg_split( '/[،,\n]+/u', (string) $fields['secondary'] ) ) ) ) : (array) ( $c['secondary'] ?? array() );
	$goal   = trim( (string) ( $fields['goal'] ?? ( $c['goal'] ?? '' ) ) );
	$todo   = trim( (string) ( $fields['todo'] ?? sap_upd_brief_text( $c['brief'] ?? array() ) ) );
	$play   = $c ? sap_upd_plays()[ $c['play'] ]['name'] : '';
	$reason = trim( ( '' !== $goal ? 'هدف: ' . $goal . "\n\n" : '' ) . ( '' !== $todo ? "چه کار کنیم:\n" . $todo . "\n\n" : '' ) . ( $c ? 'چرا: ' . $c['why'] . "\nاستراتژی: " . $play : '' ) );
	$high   = $c && $c['gain'] >= 50;
	$r      = sap_update_plan_ex( $project, $url, $period, array( 'reason' => $reason, 'source' => 'strategy', 'priority' => $high ? 'high' : 'medium' ) );
	if ( $r['id'] && 'new' === $r['state'] ) {
		$data = array( 'reason' => $reason, 'secondary' => $sec, 'source' => 'strategy' );
		if ( '' !== $kw ) {
			$data['keyword'] = $kw;
		}
		sap_update_save( $data, $r['id'] );
	} elseif ( $r['id'] && '' !== $kw && '' === (string) $r['update']['keyword'] ) {
		sap_update_save( array( 'keyword' => $kw ), $r['id'] ); // The plan already there is kept; only a missing keyword is filled.
	}
	return $r;
}

/**
 * Ready texts for one page (title, meta, sections …) from the strongest model.
 *
 * @return array|WP_Error
 */
function sap_upd_ai( $project, $url ) {
	if ( ! sap_ai_connected() ) {
		return new WP_Error( 'sap_upd', 'هوش مصنوعی در تنظیمات وصل نشده است.' );
	}
	$pid = $project['id'];
	$k   = sap_norm_url( $url );
	$c   = sap_upd_cards( $pid )[ $k ] ?? null;
	if ( ! $c ) {
		return new WP_Error( 'sap_upd', 'این صفحه در تحلیل آخر نیست؛ تحلیل را دوباره اجرا کنید.' );
	}
	$budget = 1;
	$pg     = sap_upd_page( $pid, $url, $budget );
	$types  = sap_upd_types();
	$play   = sap_upd_plays()[ $c['play'] ];
	$fit_l  = array( 'own' => 'کلمه خود صفحه', 'fit' => 'مرتبط و آزاد', 'other' => 'مال صفحه دیگر — هدف نگیر، فقط لینک بده', 'info' => 'اطلاعاتی — جایش مقاله است', 'buy' => 'خرید — جایش دسته است' );
	$facts  = array(
		'url'       => rawurldecode( $url ),
		'page_type' => $types[ $c['type'] ],
		'keyword'   => $c['kw'],
		'focus'     => $c['focus'],
		'strategy'  => $play['name'] . ' — ' . $play['work'],
		'why'       => $c['why'],
		'goal'      => $c['goal'],
		'brief'     => $c['brief'],
		'queries'   => array_map( function ( $q ) use ( $fit_l ) {
			return sprintf( '%s | %s نمایش | CTR %s٪ | جایگاه %s | %s%s', $q['q'], $q['impr'], $q['ctr'], $q['pos'], $fit_l[ $q['fit'] ] ?? $q['fit'], false === $q['in_text'] ? ' | در متن نیست' : '' );
		}, array_slice( $c['queries'], 0, 15 ) ),
		'title'     => $pg['title'] ?? '',
		'meta'      => $pg['meta'] ?? '',
		'h1'        => implode( ' | ', (array) ( $pg['h1'] ?? array() ) ),
		'headings'  => array_slice( array_merge( (array) ( $pg['h2'] ?? array() ), (array) ( $pg['h3'] ?? array() ) ), 0, 30 ),
		'text'      => mb_substr( (string) ( $pg['text'] ?? '' ), 0, 5000 ),
	);
	$str    = array( 'type' => 'string' );
	$schema = sap_ai_obj( array(
		'diagnosis' => array( 'type' => 'string', 'description' => '۲ تا ۳ جمله ساده: چرا صفحه الان بالاتر نیست و کدام تغییر بیشترین اثر را دارد' ),
		'title'     => array( 'type' => 'string', 'description' => 'تایتل پیشنهادی ≤ ۶۰ کاراکتر با کلمه هدف در ابتدا، یا خالی اگر تایتل خوب است' ),
		'meta'      => array( 'type' => 'string', 'description' => 'متا ۱۲۰ تا ۱۵۵ کاراکتر، یا خالی' ),
		'h1'        => array( 'type' => 'string', 'description' => 'H1 پیشنهادی یا خالی' ),
		'intro'     => array( 'type' => 'string', 'description' => 'مقدمه جدید کوتاه (۲ تا ۳ جمله) یا خالی' ),
		'sections'  => array( 'type' => 'array', 'items' => sap_ai_obj( array(
			'tag'     => array( 'type' => 'string', 'enum' => array( 'h2', 'h3' ) ),
			'heading' => $str,
			'what'    => array( 'type' => 'string', 'description' => 'نکته‌هایی که باید در این بخش نوشته شود و جستجویی که جواب می‌دهد' ),
		) ) ),
		'faq'       => array( 'type' => 'array', 'items' => $str ),
		'links_in'  => array( 'type' => 'array', 'description' => 'لینک‌هایی که باید به این صفحه داده شود: «صفحه مبدأ ← انکر»', 'items' => $str ),
		'new_pages' => array( 'type' => 'array', 'description' => 'جستجوهایی که جایشان محتوای جداست', 'items' => $str ),
	) );
	$system = implode( "\n", array(
		'تو متخصص ارشد سئو محتوا برای سایت فروشگاهی فارسی هستی. این صفحه از نوع «' . $types[ $c['type'] ] . '» از نقشه محتوایی برای آپدیت انتخاب شده است. استراتژی و brief مشخص است؛ متن‌های آماده اجرای همان را بنویس، نه استراتژی تازه.',
		'- فقط روی «کلمه خود صفحه» و «مرتبط و آزاد» هدف بگیر. کلمه صفحه دیگر را هدف نگیر (فقط لینک) و جستجوی اطلاعاتی روی صفحه فروش را به new_pages بفرست.',
		'- بخش‌هایی که در headings هست را دوباره پیشنهاد نده؛ یا بخش تازه بگو یا دقیق بنویس چه چیزی به کدام بخش موجود اضافه شود.',
		'- ماهیت صفحه را رعایت کن: دسته‌بندی = کلمه عمومی خرید، معرفی انواع و راهنمای انتخاب؛ محصول = نام دقیق محصول، ویژگی‌ها، کاربرد؛ مقاله = پاسخ کامل به سوال کاربر و لینک به صفحه فروش.',
		'- قیمت، تخفیف، موجودی و سال ننویس؛ ادعایی که در متن صفحه نیست نساز.',
		'- فارسی روان با نیم‌فاصله درست.',
	) );
	$res = sap_ai_request( $system, wp_json_encode( $facts, JSON_UNESCAPED_UNICODE ), $schema, array( 'purpose' => 'auto', 'max_tokens' => 3500 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$res['at'] = sap_now();
	$all       = (array) get_option( 'sap_upd_ai_' . $pid, array() );
	unset( $all[ $k ] );
	$all[ $k ] = $res;
	update_option( 'sap_upd_ai_' . $pid, array_slice( $all, -80, null, true ), false );
	return $res;
}

/**
 * The AI result as plan lines (added to the plan when approving).
 */
function sap_upd_ai_lines( $a ) {
	$out = array();
	foreach ( array( 'title' => 'تایتل', 'meta' => 'متا', 'h1' => 'H1', 'intro' => 'مقدمه' ) as $f => $l ) {
		if ( '' !== trim( (string) ( $a[ $f ] ?? '' ) ) ) {
			$out[] = $l . ' پیشنهادی: ' . $a[ $f ];
		}
	}
	foreach ( (array) ( $a['sections'] ?? array() ) as $sec ) {
		$out[] = 'افزودن ' . strtoupper( $sec['tag'] ) . ' «' . $sec['heading'] . '»: ' . $sec['what'];
	}
	if ( ! empty( $a['faq'] ) ) {
		$out[] = 'FAQ: ' . implode( ' | ', $a['faq'] );
	}
	if ( ! empty( $a['links_in'] ) ) {
		$out[] = 'لینک داخلی به این صفحه با انکر: ' . implode( '، ', $a['links_in'] );
	}
	return $out;
}

add_action( 'rest_api_init', function () {
	$ns    = 'seoactionplan/v1';
	$route = function ( $cb ) {
		return function ( WP_REST_Request $req ) use ( $cb ) {
			$p = sap_project( (int) $req['project'] );
			if ( ! $p ) {
				return new WP_Error( 'sap_upd', 'پروژه پیدا نشد.', array( 'status' => 404 ) );
			}
			sap_period_project( $p['id'] );
			return $cb( $p, $req );
		};
	};
	register_rest_route( $ns, '/upd/(?P<project>\d+)/refresh', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => $route( function ( $p ) {
			$r = sap_upd_refresh( $p );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			return array( 'ok' => true, 'msg' => sprintf( 'تحلیل انجام شد: %s صفحه برای آپدیت، حدود %s کلیک بیشتر در ماه.', sap_num( array_sum( $r['counts'] ) ), sap_num( $r['gain'] ) ) . ( $r['notes'] ? ' (' . implode( '؛ ', $r['notes'] ) . ')' : '' ) );
		} ),
	) );
	register_rest_route( $ns, '/upd/(?P<project>\d+)/add', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => $route( function ( $p, $req ) {
			$url    = esc_url_raw( (string) $req->get_param( 'url' ) );
			$period = sap_period_sanitize( (string) ( $req->get_param( 'period' ) ?: sap_period_current( $p['id'] ) ) );
			if ( '' === $url ) {
				return new WP_Error( 'sap_upd', 'آدرس صفحه را وارد کنید.', array( 'status' => 400 ) );
			}
			$fields = array();
			foreach ( array( 'keyword', 'secondary', 'goal', 'todo' ) as $f ) {
				if ( null !== $req->get_param( $f ) ) {
					$fields[ $f ] = sanitize_textarea_field( (string) $req->get_param( $f ) );
				}
			}
			$r = sap_upd_approve( $p, $url, $period, $fields );
			$note = sap_update_plan_note( $r, $period );
			return array( 'ok' => true, 'msg' => ( '' !== $note ? $note : 'به آپدیت‌های تقویم ' . sap_period_label( $period ) . ' اضافه شد' ) . sap_calendar_sync_sheet( sap_project( $p['id'] ) ) );
		} ),
	) );
	register_rest_route( $ns, '/upd/(?P<project>\d+)/ai', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => $route( function ( $p, $req ) {
			$r = sap_upd_ai( $p, esc_url_raw( (string) $req->get_param( 'url' ) ) );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			ob_start();
			sap_view( 'upd-ai', array( 'a' => $r ) );
			return array( 'ok' => true, 'html' => (string) ob_get_clean(), 'lines' => sap_upd_ai_lines( $r ) );
		} ),
	) );
} );
