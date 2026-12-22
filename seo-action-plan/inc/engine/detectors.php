<?php
/**
 * Rule engine over the project's datasets.
 *
 * Only technical problems are stored as findings (sap_detectors()); content work
 * comes from the update strategy of the keyword map (update-strategies.php).
 *
 * Every detector reads the analysis context and returns findings:
 *   detector, key (stable id), context (work area), title, detail, url, keyword,
 *   evidence {cols, items}, impact (est. extra clicks / month) or severity (0–100),
 *   confidence (0–1), effort (hours), focus_id, weight.
 * A detector only runs when its datasets exist, and only detectors that ran may
 * auto-resolve their old findings.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Detector registry (technical only): id => [label, required datasets].
 */
function sap_detectors() {
	return array(
		'sitemaps'       => array( 'سلامت سایت‌مپ‌ها', array( 'gsc_sitemaps' ) ),
		'crawl_4xx'      => array( 'خطای 4xx', array( 'crawl' ) ),
		'crawl_5xx'      => array( 'خطای 5xx', array( 'crawl' ) ),
		'crawl_3xx'      => array( 'ریدایرکت‌های داخلی', array( 'crawl' ) ),
		'broken_links'   => array( 'لینک‌های داخلی شکسته', array( 'crawl_links' ) ),
		'links_to_redirect' => array( 'لینک داخلی به ریدایرکت', array( 'crawl_links', 'crawl' ) ),
		'orphans'        => array( 'صفحات مهم بدون لینک از متن', array( 'crawl_links', 'crawl' ) ),
		'redirect_chain' => array( 'زنجیره و حلقه ریدایرکت', array( 'crawl' ) ),
		'redirect_temp'  => array( 'ریدایرکت موقت به‌جای دائمی', array( 'crawl' ) ),
		'redirect_manager' => array( 'قوانین افزونه ریدایرکت (رنک‌مث)', array( 'site_redirects' ) ),
		'hits_404'       => array( '404 با بازدید (مانیتور 404)', array( 'site_redirects' ) ),
		'crawl_meta'     => array( 'تایتل / متا / H1', array( 'crawl' ) ),
		'weak_links'     => array( 'لینک داخلی ضعیف', array( 'crawl', 'gsc_qp' ) ),
		'noindex_impr'   => array( 'صفحات غیرقابل‌ایندکس با نمایش', array( 'crawl', 'gsc_qp' ) ),
		'slow'           => array( 'پاسخ کند سرور', array( 'crawl', 'gsc_qp' ) ),
		'schema'         => array( 'اسکیمای جاافتاده یا خراب', array( 'pages' ) ),
		'cwv'            => array( 'Core Web Vitals ضعیف', array( 'cwv' ) ),
		'robots'         => array( 'robots.txt', array( 'robots' ) ),
		'sitemap_check'  => array( 'بررسی فایل سایت‌مپ', array( 'sitemap_check' ) ),
		'index_inspect'  => array( 'ایندکس صفحات مهم (URL Inspection)', array( 'gsc_inspect' ) ),
	);
}

/**
 * Content signals: computed when an analysis asks for them, never stored.
 *
 * @param string[] $ids cannibal | kw_unowned | cl_no_page | gap.
 * @return array[] Detector output with 'detector' set.
 */
function sap_signals( $ctx, $ids ) {
	$need = array( 'cannibal' => array( 'gsc_qp' ), 'kw_unowned' => array( 'gsc_qp', 'keymap' ), 'cl_no_page' => array( 'sheet_clusters', 'gsc_qp' ), 'gap' => array( 'ss_compare' ) );
	$out  = array();
	foreach ( $ids as $id ) {
		if ( ! isset( $need[ $id ] ) || array_diff( $need[ $id ], array_keys( array_filter( $ctx['have'] ) ) ) ) {
			continue;
		}
		foreach ( (array) call_user_func( 'sap_detect_' . $id, $ctx ) as $f ) {
			$out[] = array( 'detector' => $id ) + $f;
		}
	}
	return $out;
}

/**
 * Expected CTR for an average position (Persian SERPs, conservative curve).
 */
function sap_ctr_expected( $pos ) {
	$pos   = (float) $pos;
	$curve = array( 1 => 0.28, 2 => 0.15, 3 => 0.10, 4 => 0.07, 5 => 0.055, 6 => 0.045, 7 => 0.035, 8 => 0.03, 9 => 0.025, 10 => 0.02 );
	if ( $pos <= 0 ) {
		return 0;
	}
	if ( $pos <= 10 ) {
		return $curve[ max( 1, (int) round( $pos ) ) ];
	}
	return $pos <= 20 ? 0.01 : 0.003;
}

/**
 * Build the analysis context: datasets + indexes shared by detectors.
 */
function sap_analysis_context( $project ) {
	$pid = $project['id'];
	$ctx = array(
		'project'  => $project,
		'focuses'  => sap_focus_context( $pid ),
		'have'     => array(),
		'settings' => sap_settings(),
	);
	foreach ( array_keys( sap_dataset_labels() ) as $src ) {
		$d = sap_dataset( $pid, $src );
		if ( $d ) {
			$ctx['have'][ $src ] = true;
			$ctx[ $src ]         = $d['payload'];
			$ctx[ $src . '_meta' ] = $d['meta'];
		}
	}
	// Query × page indexes.
	$ctx['by_page']  = array();
	$ctx['by_query'] = array();
	$ctx['page_url'] = array();
	foreach ( (array) ( $ctx['gsc_qp']['rows'] ?? array() ) as $r ) {
		$p                       = sap_norm_url( $r['page'] );
		$q                       = sap_kw_key( $r['query'] );
		$ctx['page_url'][ $p ]   = $r['page'];
		$ctx['by_page'][ $p ][]  = $r;
		$ctx['by_query'][ $q ][] = $r;
	}
	$ctx['page_impr'] = array();
	foreach ( $ctx['by_page'] as $p => $rows ) {
		$ctx['page_impr'][ $p ] = array_sum( array_column( $rows, 'impressions' ) );
	}
	// Volumes from SEO Signal.
	$ctx['volumes'] = (array) ( $ctx['ss_volumes']['volumes'] ?? array() );
	// Crawl by URL.
	$ctx['crawl_by_url'] = array();
	foreach ( (array) ( $ctx['crawl']['rows'] ?? array() ) as $r ) {
		$ctx['crawl_by_url'][ sap_norm_url( $r['url'] ) ] = $r;
	}
	// Keyword map: what each page is meant to rank for.
	$ctx['keymap']    = sap_keymap( $pid );
	$ctx['kw_index']  = sap_keymap_index( $ctx['keymap'] );
	if ( $ctx['keymap'] ) {
		$ctx['have']['keymap'] = true;
	}
	$ctx['has_focus'] = ! empty( $ctx['focuses'] );
	return $ctx;
}

/**
 * Search volume of a keyword (0 when unknown).
 */
function sap_ctx_volume( $ctx, $keyword ) {
	return (int) ( $ctx['volumes'][ sap_kw_key( $keyword ) ]['volume'] ?? 0 );
}

/**
 * Best GSC row of a keyword (most impressions; ties → best position).
 */
function sap_ctx_best( $ctx, $keyword, $page = '' ) {
	$best = null;
	foreach ( (array) ( $ctx['by_query'][ sap_kw_key( $keyword ) ] ?? array() ) as $r ) {
		if ( '' !== $page && sap_norm_url( $r['page'] ) !== sap_norm_url( $page ) ) {
			continue;
		}
		if ( ! $best || $r['impressions'] > $best['impressions'] || ( $r['impressions'] === $best['impressions'] && $r['position'] < $best['position'] ) ) {
			$best = $r;
		}
	}
	return $best;
}

/**
 * Attach focus + weight to a finding.
 */
function sap_tag_focus( $ctx, $f ) {
	if ( array_key_exists( 'focus_id', $f ) ) {
		// The detector already decided (per-focus split lists).
		$fid = (int) $f['focus_id'];
		$w   = $ctx['has_focus'] ? ( ( (float) ( $f['severity'] ?? 0 ) >= 70 ) ? 1.0 : 0.8 ) : 1.0;
		foreach ( $ctx['focuses'] as $fc ) {
			if ( $fc['id'] === $fid ) {
				$w = $fc['weight'];
			}
		}
		$f['focus_id'] = $fid;
		$f['weight']   = $w;
		return $f;
	}
	list( $fid, $w ) = sap_focus_match( $ctx['focuses'], $f['url'] ?? '', $f['keyword'] ?? '' );
	if ( ! $fid && ! empty( $f['evidence']['items'] ) ) {
		// Grouped finding: belongs to a focus when most of its items do.
		$hits = array();
		foreach ( $f['evidence']['items'] as $it ) {
			list( $ifid ) = sap_focus_match( $ctx['focuses'], $it['url'] ?? '', $it['q'] ?? ( $it['kw'] ?? '' ) );
			$hits[ $ifid ] = ( $hits[ $ifid ] ?? 0 ) + 1;
		}
		arsort( $hits );
		$top = (int) array_key_first( $hits );
		if ( $top && $hits[ $top ] * 2 >= count( $f['evidence']['items'] ) ) {
			foreach ( $ctx['focuses'] as $fc ) {
				if ( $fc['id'] === $top ) {
					$fid = $top;
					$w   = $fc['weight'];
				}
			}
		}
	}
	if ( ! $fid && $ctx['has_focus'] ) {
		// Out-of-focus work is deprioritized, except critical site-wide problems.
		$w = ( (float) ( $f['severity'] ?? 0 ) >= 70 ) ? 1.0 : 0.8;
	}
	$f['focus_id'] = $fid;
	$f['weight']   = $w;
	return $f;
}

/**
 * Split list items by focus so each focus gets its own finding
 * ("site-wide problems that affect the focus").
 *
 * @return array focus_id => items
 */
function sap_split_by_focus( $ctx, $items ) {
	$out = array();
	foreach ( $items as $it ) {
		list( $fid ) = sap_focus_match( $ctx['focuses'], $it['url'] ?? '', $it['q'] ?? ( $it['kw'] ?? '' ) );
		$out[ $fid ][] = $it;
	}
	return $out;
}

/**
 * Focus name by id.
 */
function sap_ctx_focus_name( $ctx, $fid ) {
	foreach ( $ctx['focuses'] as $f ) {
		if ( $f['id'] === (int) $fid ) {
			return $f['name'];
		}
	}
	return '';
}

/**
 * Run all applicable detectors.
 *
 * @return array{findings: array, ran: string[], skipped: string[]}
 */
function sap_run_detectors( $project ) {
	$ctx      = sap_analysis_context( $project );
	$findings = array();
	$ran      = array();
	$skipped  = array();
	foreach ( sap_detectors() as $id => $def ) {
		foreach ( $def[1] as $need ) {
			if ( empty( $ctx['have'][ $need ] ) ) {
				$skipped[] = $id;
				continue 2;
			}
		}
		$fn = 'sap_detect_' . $id;
		if ( ! function_exists( $fn ) ) {
			continue;
		}
		foreach ( (array) call_user_func( $fn, $ctx ) as $f ) {
			$f['detector'] = $id;
			$findings[]    = sap_tag_focus( $ctx, $f );
		}
		$ran[] = $id;
	}
	return array( 'findings' => $findings, 'ran' => $ran, 'skipped' => $skipped, 'ctx' => $ctx );
}

/* ---------------------------------------------------------------------------
 * Search Console detectors
 * ------------------------------------------------------------------------- */

/**
 * One query, several pages competing for it.
 */
function sap_detect_cannibal( $ctx ) {
	$min = (int) $ctx['settings']['min_impressions'] * 2;
	$map = $ctx['keymap'];
	$idx = $ctx['kw_index'];
	$out = array();
	$seen_core = array();
	$queries   = array_values( $ctx['by_query'] );
	usort( $queries, function ( $a, $b ) {
		return array_sum( array_column( $b, 'impressions' ) ) <=> array_sum( array_column( $a, 'impressions' ) );
	} );
	foreach ( $queries as $rows ) {
		if ( count( $rows ) < 2 ) {
			continue;
		}
		$total = array_sum( array_column( $rows, 'impressions' ) );
		if ( $total < $min || sap_is_brand( $rows[0]['query'], $ctx['project'] ) ) {
			continue;
		}
		$comp = array_filter( $rows, function ( $r ) use ( $total ) {
			return $r['impressions'] >= 0.1 * $total && $r['position'] <= 30;
		} );
		if ( count( $comp ) < 2 ) {
			continue;
		}
		// Navigational: the home page already ranks top 3 (brand / site-name searches show home + shop).
		$home_top = false;
		foreach ( $comp as $r ) {
			$path = trim( (string) wp_parse_url( $r['page'], PHP_URL_PATH ), '/' );
			if ( '' === $path && $r['position'] <= 3 ) {
				$home_top = true;
			}
		}
		if ( $home_top ) {
			continue;
		}
		$q    = $rows[0]['query'];
		$core = sap_kw_core( $q );
		$comp = sap_sort( array_values( $comp ), 'impressions' );

		// Role of each competing page for this query, from the keyword map:
		// its primary keyword (100), a secondary keyword (50), or a long-tail of
		// its primary keyword (number of words). The most specific page owns it.
		$qw    = explode( ' ', $core );
		$spec  = array();
		$mapped = 0;
		$items = array();
		$roles = array();
		foreach ( $comp as $i => $r ) {
			$k    = sap_norm_url( $r['page'] );
			$role = 'side';
			$sc   = 0;
			if ( isset( $map[ $k ] ) && '' !== $map[ $k ]['core'] ) {
				++$mapped;
				$pw = explode( ' ', $map[ $k ]['core'] );
				if ( $map[ $k ]['core'] === $core ) {
					$role = 'primary';
					$sc   = 100;
				} elseif ( in_array( $k, (array) ( $idx['secondary'][ $core ] ?? array() ), true ) ) {
					$role = 'secondary';
					$sc   = 50;
				} elseif ( ! array_diff( $pw, $qw ) ) {
					$role = 'variant';
					$sc   = count( $pw );
				}
			}
			$spec[ $i ]  = $sc;
			$roles[ $i ] = $role;
			$items[]     = array(
				'url'    => $r['page'],
				'page'   => sap_ctx_title( $ctx, $r['page'] ),
				'kw'     => isset( $map[ $k ] ) ? $map[ $k ]['primary_kw'] : '—',
				'role'   => array( 'primary' => 'کلمه اصلی همین صفحه', 'secondary' => 'کلمه فرعی همین صفحه', 'variant' => 'نسخه بلندتر کلمه اصلی صفحه', 'side' => 'نمایش جانبی' )[ $role ],
				'pos'    => round( $r['position'], 1 ),
				'impr'   => $r['impressions'],
				'clicks' => $r['clicks'],
			);
		}
		$cols = array( 'page' => 'صفحه', 'kw' => 'کلمه اصلی صفحه', 'role' => 'نقش این کوئری', 'pos' => 'جایگاه', 'impr' => 'نمایش', 'clicks' => 'کلیک' );
		$prim = array();
		foreach ( $roles as $i => $role ) {
			if ( 'primary' === $role ) {
				$prim[] = $comp[ $i ];
			}
		}
		$owners = array();
		if ( max( $spec ) > 0 ) {
			$owners[] = $comp[ array_search( max( $spec ), $spec, true ) ];
		}

		if ( count( $prim ) >= 2 ) {
			// Two pages are built for the same keyword: real cannibalization (once per topic).
			if ( isset( $seen_core[ $core ] ) ) {
				continue;
			}
			$seen_core[ $core ] = true;
			$out[] = array(
				'key'        => sap_kw_key( $q ),
				'context'    => 'content_update',
				'title'      => sprintf( 'کنیبالیزیشن واقعی: «%s» کلمه اصلی %s صفحه است', $q, sap_num( count( $prim ) ) ),
				'detail'     => sprintf( 'طبق نقشه محتوایی، «%s» کلمه اصلی بیش از یک صفحه است و گوگل نمایش را بینشان تقسیم کرده. یک صفحه را صاحب این کلمه نگه دارید (معمولاً «%s»)، صفحه دیگر را روی کلمه متفاوتی (مثلاً یک زیرموضوع) متمایز کنید یا ادغام و ریدایرکت 301 کنید، و از صفحه دیگر با انکر همین کلمه به صفحه اصلی لینک بدهید.', $q, sap_ctx_title( $ctx, $prim[0]['page'] ) ),
				'url'        => $prim[0]['page'],
				'keyword'    => $q,
				'evidence'   => array( 'cols' => $cols, 'items' => $items, 'kind' => 'same_primary' ),
				'impact'     => $total * 0.04,
				'confidence' => 0.85,
				'effort'     => 2,
			);
			continue;
		}
		if ( $owners ) {
			// One page owns the keyword; the others are double / side results.
			// It is a problem only when another page outranks the owner.
			$own   = $owners[0];
			$rival = null;
			foreach ( $comp as $r ) {
				if ( sap_norm_url( $r['page'] ) !== sap_norm_url( $own['page'] ) && $r['position'] + 1 < $own['position'] && $r['impressions'] >= 0.3 * $total ) {
					$rival = $r;
					break;
				}
			}
			if ( ! $rival || ( $own['position'] <= 10 && $rival['position'] <= 10 ) ) {
				continue; // Double result (both on page one) or the owner leads: fine.
			}
			$out[] = array(
				'key'        => sap_kw_key( $q ),
				'context'    => 'content_update',
				'title'      => sprintf( '«%s»: صفحه «%s» جای صفحه اصلی این کلمه رتبه گرفته', $q, sap_ctx_title( $ctx, $rival['page'] ) ),
				'detail'     => sprintf( 'صاحب این کلمه در نقشه محتوایی «%s» است (جایگاه %s)، ولی گوگل «%s» را بالاتر (جایگاه %s) نشان می‌دهد. سیگنال صفحه اصلی را قوی کنید: کلمه در تایتل و H1، پوشش کامل موضوع، و لینک از صفحه رقیب با انکر «%s» به صفحه اصلی. در صفحه رقیب تمرکز را روی کلمه اصلی خودش نگه دارید.', sap_ctx_title( $ctx, $own['page'] ), sap_num( $own['position'], 1 ), sap_ctx_title( $ctx, $rival['page'] ), sap_num( $rival['position'], 1 ), $q ),
				'url'        => $own['page'],
				'keyword'    => $q,
				'evidence'   => array( 'cols' => $cols, 'items' => $items, 'kind' => 'wrong_page' ),
				'impact'     => $total * 0.02,
				'confidence' => 0.7,
				'effort'     => 1.5,
			);
			continue;
		}
		if ( $mapped >= count( $comp ) ) {
			continue; // Every page has a different primary keyword: side impressions, reported by kw_unowned.
		}
		// Pages without a known primary keyword: the old heuristic, with low confidence.
		$out[] = array(
			'key'        => sap_kw_key( $q ),
			'context'    => 'content_update',
			'title'      => sprintf( 'کنیبالیزیشن احتمالی: «%s» بین %s صفحه تقسیم شده', $q, sap_num( count( $comp ) ) ),
			'detail'     => 'چند صفحه برای این کوئری نمایش می‌گیرند ولی کلمه اصلی همه آن‌ها در نقشه محتوایی مشخص نیست. اول در تب «نقشه محتوایی» کلمه اصلی این صفحات را تأیید کنید تا مشخص شود کنیبال واقعی است یا نمایش جانبی (دابل ریزالت).',
			'url'        => $comp[0]['page'],
			'keyword'    => $q,
			'evidence'   => array( 'cols' => $cols, 'items' => $items, 'kind' => 'unknown' ),
			'impact'     => $total * 0.01,
			'confidence' => 0.4,
			'effort'     => 2,
		);
	}
	return array_slice( sap_sort( $out, 'impact' ), 0, 40 );
}

/**
 * Queries with real impressions that no page owns: pages show up for them only
 * as a side effect (e.g. «کفی» on the «کفی ورزشی» category). Not cannibalization
 * but an opportunity: give the keyword an owner (an existing parent page or a new one).
 */
function sap_detect_kw_unowned( $ctx ) {
	$min = (int) $ctx['settings']['min_impressions'] * 3;
	$out = array();
	foreach ( $ctx['by_query'] as $rows ) {
		$q     = $rows[0]['query'];
		$total = array_sum( array_column( $rows, 'impressions' ) );
		if ( $total < $min || sap_is_brand( $q, $ctx['project'] ) ) {
			continue;
		}
		$core = sap_kw_core( $q );
		if ( isset( $ctx['kw_index']['primary'][ $core ] ) || isset( $ctx['kw_index']['secondary'][ $core ] ) ) {
			continue;
		}
		$best = min( array_column( $rows, 'position' ) );
		if ( $best <= 3 ) {
			continue; // Already ranking well without an owner.
		}
		$rows  = sap_sort( $rows, 'impressions' );
		$items = array();
		foreach ( array_slice( $rows, 0, 4 ) as $r ) {
			$k       = sap_norm_url( $r['page'] );
			$items[] = array( 'url' => $r['page'], 'page' => sap_ctx_title( $ctx, $r['page'] ), 'kw' => $ctx['keymap'][ $k ]['primary_kw'] ?? '—', 'pos' => round( $r['position'], 1 ), 'impr' => $r['impressions'] );
		}
		$broader = false;
		$variant = false;
		$qw      = explode( ' ', $core );
		foreach ( $rows as $r ) {
			$m = $ctx['keymap'][ sap_norm_url( $r['page'] ) ] ?? null;
			if ( ! $m || '' === $m['core'] ) {
				continue;
			}
			$pw = explode( ' ', $m['core'] );
			if ( ! array_diff( $pw, $qw ) ) {
				$variant = true; // «کفی ورزشی نایک» is a long-tail of «کفی ورزشی»: that page owns it.
			} elseif ( ! array_diff( $qw, $pw ) ) {
				$broader = true; // «کفی» is part of «کفی ورزشی»: a broader, parent keyword.
			}
		}
		if ( $variant || ( ! $broader && count( $rows ) < 2 ) ) {
			continue;
		}
		$out[] = array(
			'key'        => sap_kw_key( $q ),
			'context'    => 'research',
			'title'      => sprintf( '«%s» (%s نمایش) صفحه اختصاصی ندارد', $q, sap_num( $total ) ),
			'detail'     => ( $broader
				? sprintf( '«%s» کلمه‌ای کلی‌تر از کلمه اصلی صفحاتی است که برایش نمایش می‌گیرند؛ این کنیبال نیست، نمایش جانبی است. اگر این کلمه برای کسب‌وکار ارزش دارد، صاحب مناسبش را مشخص کنید: دسته والد (اگر هست) یا یک صفحه/مقاله جامع جدید، و آن را در نقشه محتوایی ثبت کنید.', $q )
				: sprintf( 'هیچ صفحه‌ای در نقشه محتوایی صاحب «%s» نیست و صفحات فعلی فقط به‌صورت جانبی نمایش می‌گیرند (بهترین جایگاه %s). آن را به‌عنوان کلمه فرعی به مرتبط‌ترین صفحه بدهید و در متن پوشش دهید، یا اگر نیت جداگانه‌ای دارد، صفحه جدید بسازید.', $q, sap_num( $best, 1 ) ) ),
			'url'        => '',
			'keyword'    => $q,
			'evidence'   => array( 'cols' => array( 'page' => 'صفحه نمایش‌گرفته', 'kw' => 'کلمه اصلی آن صفحه', 'pos' => 'جایگاه', 'impr' => 'نمایش' ), 'items' => $items ),
			'impact'     => $total * sap_ctr_expected( 5 ) * 0.5,
			'confidence' => 0.55,
			'effort'     => 2,
		);
	}
	return array_slice( sap_sort( $out, 'impact' ), 0, 25 );
}

/**
 * Human title of a page (keyword map → page reader → crawl → short URL).
 */
function sap_ctx_title( $ctx, $url ) {
	$k = sap_norm_url( $url );
	if ( '' !== ( $ctx['keymap'][ $k ]['title'] ?? '' ) ) {
		return $ctx['keymap'][ $k ]['title'];
	}
	$p = $ctx['pages']['pages'][ $k ] ?? ( $ctx['pages'][ $k ] ?? null );
	if ( is_array( $p ) && isset( $p['title'] ) ) {
		$t = sap_clean_title( $p['title'], $p['h1'][0] ?? '' );
		if ( '' !== $t ) {
			return $t;
		}
	}
	$c = $ctx['crawl_by_url'][ $k ] ?? null;
	if ( $c ) {
		$t = sap_clean_title( $c['title'] ?? '', $c['h1'] ?? '' );
		if ( '' !== $t ) {
			return $t;
		}
	}
	return sap_short_url( $url, 60 );
}

/**
 * Sitemaps: missing, errors, warnings, not read recently.
 */
function sap_detect_sitemaps( $ctx ) {
	$maps = (array) ( $ctx['gsc_sitemaps']['sitemaps'] ?? array() );
	if ( empty( $maps ) ) {
		return array( array(
			'key'      => 'none',
			'context'  => 'technical',
			'title'    => 'هیچ سایت‌مپی در سرچ کنسول ثبت نشده است',
			'detail'   => "گوگل از روی سایت‌مپ صفحات تازه را زودتر پیدا می‌کند.\n۱. در مرورگر آدرس /sitemap_index.xml سایت را باز کنید و مطمئن شوید فهرست صفحات را نشان می‌دهد.\n۲. در سرچ کنسول از منوی سمت چپ Sitemaps را باز کنید.\n۳. sitemap_index.xml را وارد و Submit کنید.",
			'severity' => 70,
			'effort'   => 0.25,
		) );
	}
	$out = array();
	foreach ( $maps as $m ) {
		$age = $m['last_downloaded'] ? ( time() - strtotime( $m['last_downloaded'] ) ) / DAY_IN_SECONDS : 999;
		if ( $m['errors'] > 0 || $m['warnings'] > 0 ) {
			$out[] = array(
				'key'      => 'err:' . $m['path'],
				'context'  => 'technical',
				'title'    => sprintf( 'سایت‌مپ %s دارای %s خطا و %s هشدار است', sap_short_url( $m['path'], 50 ), sap_num( $m['errors'] ), sap_num( $m['warnings'] ) ),
				'detail'   => "گوگل هنگام خواندن این سایت‌مپ به آدرس مشکل‌دار رسیده؛ بیشتر وقت‌ها آدرس ریدایرکت، ۴۰۴ یا noindex داخل سایت‌مپ است.\n۱. در سرچ کنسول › Sitemaps روی همین سایت‌مپ بزنید و متن خطا را ببینید.\n۲. اگر یک نوع محتوا مشکل دارد، در رنک‌مث › تنظیمات سایت‌مپ آن را اصلاح یا خاموش کنید.\n۳. سایت‌مپ را دوباره Submit کنید.",
				'url'      => $m['path'],
				'severity' => $m['errors'] > 0 ? 65 : 35,
				'effort'   => 1,
			);
		}
		if ( $age > 30 ) {
			$out[] = array(
				'key'      => 'stale:' . $m['path'],
				'context'  => 'technical',
				'title'    => sprintf( 'گوگل سایت‌مپ %s را بیش از ۳۰ روز است نخوانده', sap_short_url( $m['path'], 50 ) ),
				'detail'   => "تا گوگل سایت‌مپ را نخواند، صفحات تازه دیرتر ایندکس می‌شوند.\n۱. آدرس سایت‌مپ را در مرورگر باز کنید؛ باید بدون خطا باز شود.\n۲. در هاست یا Cloudflare مطمئن شوید Googlebot مسدود نیست.\n۳. در سرچ کنسول › Sitemaps آن را دوباره Submit کنید.",
				'url'      => $m['path'],
				'severity' => 40,
				'effort'   => 0.5,
			);
		}
	}
	return $out;
}

/* ---------------------------------------------------------------------------
 * Google Sheets detectors (content calendar + clustering)
 * ------------------------------------------------------------------------- */

/**
 * Coverage of every clustering keyword (also written back to the sheet).
 *
 * @return array sheet row => [status, label, best row, volume]
 */
function sap_cluster_coverage( $ctx ) {
	$out = array();
	foreach ( (array) ( $ctx['sheet_clusters']['rows'] ?? array() ) as $r ) {
		$best   = sap_ctx_best( $ctx, $r['keyword'] );
		$target = sap_norm_url( $r['target'] ?? '' );
		$on_tgt = $target && $best ? sap_ctx_best( $ctx, $r['keyword'], $r['target'] ) : null;
		if ( ! $best ) {
			$status = $target ? 'target_none' : 'no_page';
		} elseif ( $target && ! $on_tgt ) {
			$status = 'wrong_page';
		} else {
			$row    = $on_tgt ?: $best;
			$status = $row['position'] <= 10 ? 'covered' : ( $row['position'] <= 30 ? 'opportunity' : 'weak' );
			$best   = $row;
		}
		$labels             = array(
			'covered'     => 'پوشش‌داده‌شده (صفحه اول)',
			'opportunity' => 'فرصت (جایگاه ۱۱ تا ۳۰)',
			'weak'        => 'ضعیف (بعد از ۳۰)',
			'wrong_page'  => 'رتبه با صفحه اشتباه',
			'target_none' => 'صفحه هدف رتبه ندارد',
			'no_page'     => 'بدون صفحه',
		);
		$out[ $r['_row'] ] = array(
			'status' => $status,
			'label'  => $labels[ $status ],
			'best'   => $best,
			'volume' => sap_ctx_volume( $ctx, $r['keyword'] ),
			'row'    => $r,
		);
	}
	return $out;
}

/**
 * Cluster keywords without any ranking page, grouped by cluster / subcluster.
 */
function sap_detect_cl_no_page( $ctx ) {
	$groups = array();
	foreach ( sap_cluster_coverage( $ctx ) as $c ) {
		if ( 'no_page' !== $c['status'] ) {
			continue;
		}
		$r                                                     = $c['row'];
		$g                                                     = $r['cluster'] . ( $r['subcluster'] ? ' › ' . $r['subcluster'] : '' );
		$groups[ $g ][] = array( 'kw' => $r['keyword'], 'vol' => $c['volume'], 'role' => $r['role'] ?? '' );
	}
	$out = array();
	foreach ( $groups as $g => $items ) {
		$items = sap_sort( $items, 'vol' );
		$vol   = array_sum( array_column( $items, 'vol' ) );
		$out[] = array(
			'key'        => sap_kw_key( $g ),
			'context'    => 'content_new',
			'title'      => sprintf( 'ایجاد محتوا برای «%s» (%s کلمه بدون صفحه)', $g, sap_num( count( $items ) ) ),
			'detail'     => 'هیچ صفحه‌ای از سایت برای این کلمات کلاستر رتبه ندارد و صفحه هدفی هم برایشان تعیین نشده. تصمیم بگیرید یک صفحه جدید (مقاله/لندینگ/دسته) بسازید یا آن‌ها را به صفحه موجود اضافه کنید؛ سپس ردیف آن را در تقویم محتوا و ستون «صفحه هدف» کلاسترینگ ثبت کنید.',
			'keyword'    => $items[0]['kw'],
			'evidence'   => array( 'cols' => array( 'kw' => 'کلمه', 'vol' => 'حجم جستجو', 'role' => 'نقش' ), 'items' => array_slice( $items, 0, 25 ) ),
			'impact'     => $vol * 0.05,
			'severity'   => 40,
			'confidence' => 0.6,
			'effort'     => 4,
		);
	}
	return $out;
}

/* ---------------------------------------------------------------------------
 * SEO Signal detectors
 * ------------------------------------------------------------------------- */

/**
 * Generic terms ignored when deciding whether a keyword belongs to a focus.
 */
function sap_stop_terms() {
	return array( 'خرید', 'قیمت', 'بهترین', 'ارزان', 'انواع', 'مدل', 'برای', 'فروش', 'نمایندگی', 'آنلاین', 'جدید', 'لیست', 'مشخصات', 'چیست', 'کدام', 'راهنمای', 'راهنما', 'تهران', 'ایران' );
}

/**
 * Core terms of a focus (from its name and clusters).
 */
function sap_focus_terms( $focus ) {
	$terms = array();
	foreach ( array_merge( array( $focus['name'] ), $focus['clusters'] ) as $t ) {
		foreach ( sap_tokens( $t ) as $w ) {
			if ( mb_strlen( $w ) >= 3 && ! in_array( $w, sap_stop_terms(), true ) ) {
				$terms[ $w ] = true;
			}
		}
	}
	return array_keys( $terms );
}

/**
 * Does a keyword contain one of the focus terms?
 */
function sap_kw_in_focus( $keyword, $terms ) {
	$t = ' ' . sap_norm_text( $keyword ) . ' ';
	foreach ( $terms as $term ) {
		if ( false !== mb_strpos( $t, $term ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Known keywords (both sheets) — gap ideas exclude them.
 */
function sap_ctx_known_keywords( $ctx ) {
	$known = array();
	foreach ( (array) ( $ctx['sheet_clusters']['rows'] ?? array() ) as $r ) {
		$known[ sap_kw_key( $r['keyword'] ) ] = true;
	}
	foreach ( (array) ( $ctx['sheet_calendar']['rows'] ?? array() ) as $r ) {
		$known[ sap_kw_key( $r['keyword'] ) ] = true;
		foreach ( $r['related_list'] as $k ) {
			$known[ sap_kw_key( $k ) ] = true;
		}
	}
	return $known;
}

/**
 * Keywords competitors rank for (top 10) and we don't: new keyword ideas.
 */
function sap_detect_gap( $ctx ) {
	$known = sap_ctx_known_keywords( $ctx );
	$out   = array();
	foreach ( (array) ( $ctx['ss_compare']['competitors'] ?? array() ) as $comp => $data ) {
		$rows = array();
		foreach ( (array) ( $data['gap'] ?? array() ) as $r ) {
			$cr = (int) ( $r['rank2'] ?: $r['rank1'] );
			if ( $cr > 0 && $cr <= 10 && $r['volume'] >= 30 && ! isset( $known[ sap_kw_key( $r['word'] ) ] ) ) {
				$rows[] = array( 'kw' => $r['word'], 'vol' => $r['volume'], 'comp' => $cr );
			}
		}
		$rows   = sap_sort( $rows, 'vol' );
		$groups = array( 0 => $rows );
		foreach ( $ctx['focuses'] as $f ) {
			$terms           = sap_focus_terms( $f );
			$groups[ $f['id'] ] = array_values( array_filter( $rows, function ( $r ) use ( $terms ) {
				return sap_kw_in_focus( $r['kw'], $terms );
			} ) );
		}
		foreach ( $groups as $fid => $items ) {
			if ( count( $items ) < 3 ) {
				continue;
			}
			$fname = $fid ? sap_ctx_focus_name( $ctx, $fid ) : '';
			$out[] = array(
				'key'        => $comp . ':' . $fid,
				'context'    => 'research',
				'title'      => $fid ? sprintf( 'ایده کلمات جدید «%s» از گپ رقیب %s (%s کلمه)', $fname, $comp, sap_num( count( $items ) ) ) : sprintf( 'گپ کلمات کلیدی با رقیب %s (%s کلمه)', $comp, sap_num( count( $items ) ) ),
				'detail'     => 'رقیب برای این کلمات در صفحه اول گوگل است و سایت شما رتبه‌ای ندارد (از مقایسه سایت سئو سیگنال). کلمات مرتبط را به شیت کلاسترینگ اضافه کنید، صفحه هدفشان را تعیین کنید و برای کلمات بدون صفحه، ردیف تقویم محتوا بسازید.',
				'keyword'    => $items[0]['kw'],
				'evidence'   => array( 'cols' => array( 'kw' => 'کلمه', 'vol' => 'حجم', 'comp' => 'رتبه رقیب' ), 'items' => array_slice( $items, 0, 30 ), 'focus_hint' => $fid ),
				'impact'     => array_sum( array_column( array_slice( $items, 0, 30 ), 'vol' ) ) * 0.02,
				'severity'   => 35,
				'confidence' => 0.5,
				'effort'     => 2,
				'focus_id'   => $fid,
			);
		}
	}
	return $out;
}

/**
 * Main page of a focus: the pillar target in the clustering sheet, else the
 * matching page with most impressions.
 */
function sap_focus_pillar( $ctx, $fid ) {
	$focus = null;
	foreach ( $ctx['focuses'] as $f ) {
		if ( $f['id'] === $fid ) {
			$focus = $f;
		}
	}
	if ( ! $focus ) {
		return '';
	}
	$clusters = array_map( 'sap_kw_key', $focus['clusters'] );
	foreach ( (array) ( $ctx['sheet_clusters']['rows'] ?? array() ) as $r ) {
		if ( '' !== ( $r['target'] ?? '' ) && in_array( sap_kw_key( $r['cluster'] ), $clusters, true ) && false !== mb_strpos( sap_norm_text( $r['role'] ?? '' ), 'پیلار' ) ) {
			return $r['target'];
		}
	}
	$best = '';
	$max  = -1;
	foreach ( $ctx['page_impr'] as $p => $impr ) {
		if ( $impr > $max && sap_url_matches( $ctx['page_url'][ $p ], $focus['url_patterns'] ) ) {
			$best = $ctx['page_url'][ $p ];
			$max  = $impr;
		}
	}
	return $best;
}

/* ---------------------------------------------------------------------------
 * Crawl (Screaming Frog) detectors
 * ------------------------------------------------------------------------- */

/**
 * Indexable HTML 200 pages of the crawl.
 */
function sap_crawl_pages( $ctx ) {
	$pid = $ctx['project']['id'];
	// Real pages only: no filter / paginated / cart / canonicalised / noindex URLs.
	return array_filter( (array) ( $ctx['crawl']['rows'] ?? array() ), function ( $r ) use ( $pid ) {
		return 200 === $r['code'] && $r['idx'] && false !== strpos( $r['type'], 'html' ) && '' === sap_url_skip_reason( $pid, $r['url'], $r['title'] );
	} );
}

/**
 * Emit one finding per focus for a list of crawl URLs.
 */
function sap_crawl_list_findings( $ctx, $items, $base ) {
	$out = array();
	// Pages that matter (traffic, money pages, focus) are the finding; the rest is a minor note.
	$pid   = $ctx['project']['id'];
	$minor = array();
	$items = array_values( array_filter( $items, function ( $i ) use ( $pid, &$minor ) {
		if ( 'low' === sap_url_importance( $pid, $i['url'] ) ) {
			$minor[] = $i;
			return false;
		}
		return true;
	} ) );
	if ( $minor ) {
		$f             = $base;
		$f['key']      = $base['key'] . ':minor';
		$f['title']    = sprintf( $base['title'], sap_num( count( $minor ) ) ) . ' (صفحات کم‌بازدید)';
		$f['detail']   = $base['detail'] . "\nاین صفحات در ۲۸ روز اخیر در گوگل دیده نشده‌اند؛ عجله‌ای نیست.";
		$f['severity'] = min( 12, (float) $base['severity'] * 0.3 );
		$f['evidence'] = array( 'cols' => $base['cols'], 'items' => array_slice( $minor, 0, 100 ), 'tier' => 'minor' );
		$f['effort']   = min( 4, max( 0.25, $base['per_item'] * count( $minor ) ) );
		unset( $f['cols'], $f['per_item'] );
		$out[] = $f;
	}
	foreach ( sap_split_by_focus( $ctx, $items ) as $fid => $list ) {
		$list = sap_sort( $list, 'impr' );
		$f    = $base;
		$name = $fid ? sap_ctx_focus_name( $ctx, $fid ) : '';
		$f['key']      = $base['key'] . ':' . $fid;
		$f['title']    = sprintf( $base['title'], sap_num( count( $list ) ) ) . ( $name ? ' — ' . $name : '' );
		$f['evidence'] = array( 'cols' => $base['cols'], 'items' => array_slice( $list, 0, 100 ) );
		$f['focus_id'] = $fid;
		$f['effort']   = min( 8, max( 0.5, $base['per_item'] * count( $list ) ) );
		unset( $f['cols'], $f['per_item'] );
		$out[] = $f;
	}
	return $out;
}

/**
 * Impressions of a URL in the GSC window.
 */
function sap_ctx_impr( $ctx, $url ) {
	return (int) ( $ctx['page_impr'][ sap_norm_url( $url ) ] ?? 0 );
}

/**
 * Internal 4xx URLs.
 */
function sap_detect_crawl_4xx( $ctx ) {
	$items = array();
	// Pages already reported with their linking pages by «broken_links» are not repeated here.
	$linked = array();
	foreach ( (array) ( $ctx['crawl_links']['broken'] ?? array() ) as $l ) {
		$linked[ sap_norm_url( $l['d'] ) ] = true;
	}
	foreach ( (array) ( $ctx['crawl']['rows'] ?? array() ) as $r ) {
		if ( $r['code'] >= 400 && $r['code'] < 500 && ! isset( $linked[ sap_norm_url( $r['url'] ) ] ) ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_short_url( $r['url'], 70 ), 'code' => $r['code'], 'suggest' => count( $items ) < 100 ? sap_similar_page( $ctx['project'], $r['url'] ) : '', 'impr' => sap_ctx_impr( $ctx, $r['url'] ) );
		}
	}
	if ( ! $items ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => '4xx',
		'context'  => 'technical',
		'title'    => '%s آدرس سایت خطای ۴۰۴ می‌دهد',
		'detail'   => "این آدرس‌ها دیگر وجود ندارند و بازدیدکننده به صفحه خطا می‌رسد.\n۱. آدرس را باز کنید و مطمئن شوید صفحه واقعاً حذف شده است.\n۲. اگر جایگزین دارد، در رنک‌مث › تغییر مسیرها یک ریدایرکت ۳۰۱ به آن بسازید؛ «مقصد پیشنهادی» هر ردیف نزدیک‌ترین صفحه زنده سایت است.\n۳. اگر جایگزین ندارد، همان‌جا نوع را ۴۱۰ بگذارید.",
		'severity' => 70,
		'cols'     => array( 'code' => 'کد خطا', 'suggest' => 'مقصد پیشنهادی', 'impr' => 'نمایش' ),
		'per_item' => 0.1,
	) );
}

/**
 * Internal 5xx URLs.
 */
function sap_detect_crawl_5xx( $ctx ) {
	$items = array();
	foreach ( (array) ( $ctx['crawl']['rows'] ?? array() ) as $r ) {
		if ( $r['code'] >= 500 ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_short_url( $r['url'], 70 ), 'code' => $r['code'], 'impr' => sap_ctx_impr( $ctx, $r['url'] ) );
		}
	}
	if ( ! $items ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => '5xx',
		'context'  => 'technical',
		'title'    => '%s آدرس خطای سرور (۵۰۰) می‌دهد',
		'detail'   => "صفحه موقع باز شدن خطای سرور می‌دهد؛ نه مشتری آن را می‌بیند نه گوگل.\n۱. آدرس را باز کنید؛ اگر الان سالم است، خطا موقتی بوده و «حل شد» را بزنید.\n۲. اگر خطا ماند، لاگ خطای PHP را در کنترل‌پنل هاست ببینید؛ نام افزونه یا قالب مشکل‌دار در آن نوشته شده.\n۳. همان افزونه را بروز یا موقتاً غیرفعال کنید و صفحه را دوباره باز کنید.",
		'severity' => 85,
		'cols'     => array( 'code' => 'کد خطا', 'suggest' => 'مقصد پیشنهادی', 'impr' => 'نمایش' ),
		'per_item' => 0.2,
	) );
}

/**
 * Internal URLs that redirect (internal links pointing to redirects).
 */
function sap_detect_crawl_3xx( $ctx ) {
	if ( ! empty( $ctx['crawl_links'] ) ) {
		return array(); // links_to_redirect shows each link with its page and anchor.
	}
	$items = array();
	foreach ( (array) ( $ctx['crawl']['rows'] ?? array() ) as $r ) {
		if ( $r['code'] >= 300 && $r['code'] < 400 ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_short_url( $r['url'], 55 ), 'to' => $r['redirect'], 'code' => $r['code'], 'impr' => 0 );
		}
	}
	if ( count( $items ) < 5 ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => '3xx',
		'context'  => 'technical',
		'title'    => 'لینک‌های سایت به %s آدرس ریدایرکت‌شده می‌روند',
		'detail'   => "لینک‌های داخل سایت هنوز به آدرس قدیمی می‌روند و هر بار یک پرش اضافه ساخته می‌شود.\n۱. صفحه‌ای را که لینک در آن است باز کنید (منو: نمایش › فهرست‌ها).\n۲. آدرس لینک را با «مقصد» همان ردیف عوض کنید.",
		'severity' => 35,
		'cols'     => array( 'to' => 'مقصد', 'code' => 'کد' ),
		'per_item' => 0.05,
	) );
}

/**
 * Titles, meta descriptions and H1s: missing or duplicated.
 */
function sap_detect_crawl_meta( $ctx ) {
	$pages  = sap_crawl_pages( $ctx );
	$titles = array();
	foreach ( $pages as $r ) {
		if ( '' !== $r['title'] ) {
			$titles[ sap_norm_text( $r['title'] ) ][] = $r;
		}
	}
	$checks = array(
		'no_title' => array( 'صفحه عنوان سئو ندارد', 55, 0.15 ),
		'dup'      => array( 'صفحه عنوان سئوی تکراری دارند', 40, 0.1 ),
		'no_meta'  => array( 'صفحه توضیح متا ندارد', 30, 0.1 ),
		'no_h1'    => array( 'صفحه تیتر اصلی (H1) ندارد', 35, 0.1 ),
		'multi_h1' => array( 'صفحه بیش از یک تیتر اصلی (H1) دارد', 20, 0.05 ),
		'long'     => array( 'صفحه عنوان سئوی طولانی دارد', 15, 0.05 ),
	);
	$lists  = array_fill_keys( array_keys( $checks ), array() );
	foreach ( $pages as $r ) {
		$base = array( 'url' => $r['url'], 'page' => sap_ctx_title( $ctx, $r['url'] ), 'title' => mb_substr( $r['title'], 0, 120 ), 'impr' => sap_ctx_impr( $ctx, $r['url'] ) );
		if ( '' === $r['title'] ) {
			$lists['no_title'][] = $base;
		} elseif ( count( $titles[ sap_norm_text( $r['title'] ) ] ) > 1 ) {
			$lists['dup'][] = $base;
		}
		if ( '' === $r['meta'] ) {
			$lists['no_meta'][] = $base;
		}
		if ( '' === $r['h1'] ) {
			$lists['no_h1'][] = $base;
		} elseif ( '' !== $r['h1_2'] ) {
			$lists['multi_h1'][] = $base;
		}
		if ( $r['title_px'] > 580 || ( ! $r['title_px'] && $r['title_len'] > 60 ) ) {
			$lists['long'][] = $base;
		}
	}
	$details = array(
		'no_title' => "این صفحات در نتیجه گوگل عنوان مشخصی ندارند.\n۱. با «ویرایش در وردپرس» صفحه را باز کنید.\n۲. در جعبه رنک‌مث «ویرایش اسنیپت» را بزنید و عنوانی بنویسید که با کلمه اصلی شروع شود (تا ۶۰ حرف).",
		'dup'      => "چند صفحه عنوان سئوی یکسان دارند و گوگل نمی‌داند کدام را نشان بدهد.\n۱. ردیف‌های با «عنوان فعلی» یکسان را کنار هم ببینید.\n۲. صفحه اصلیِ موضوع عنوان فعلی را نگه دارد.\n۳. برای بقیه در رنک‌مث › ویرایش اسنیپت عنوان متفاوتی متناسب با محتوای خودشان بنویسید.",
		'no_meta'  => "گوگل زیر عنوان این صفحات یک تکه متن تصادفی نشان می‌دهد.\n۱. صفحه را ویرایش کنید و در رنک‌مث «ویرایش اسنیپت» را بزنید.\n۲. توضیحی ۱۲۰ تا ۱۵۵ حرفی بنویسید که مزیت صفحه و دلیل کلیک را بگوید.\n۳. از صفحات پرنمایش بالای فهرست شروع کنید.",
		'no_h1'    => "این صفحات تیتر اصلی (H1) ندارند.\n۱. صفحه را ویرایش کنید؛ اگر با المنتور است، اولین تیتر را انتخاب و تگ HTML آن را H1 کنید.\n۲. در دسته و محصول ووکامرس H1 همان عنوان صفحه است؛ اگر نیست، تنظیم قالب آن را مخفی کرده.",
		'multi_h1' => "هر صفحه فقط یک تیتر اصلی لازم دارد.\n۱. در صفحه ویرایش، تیترهای H1 اضافه را به H2 تغییر دهید.\n۲. اگر در همه صفحات تکرار شده، لوگو یا ابزارک قالب H1 گرفته و باید یک بار در قالب اصلاح شود.",
		'long'     => "گوگل انتهای این عنوان‌ها را می‌بُرد.\n۱. در رنک‌مث › ویرایش اسنیپت عنوان را تا ۶۰ حرف کوتاه کنید.\n۲. کلمه اصلی و مزیت مهم را اول بیاورید و نام سایت یا کلمات تکراری آخر را بردارید.",
	);
	$out = array();
	foreach ( $checks as $k => $def ) {
		if ( empty( $lists[ $k ] ) ) {
			continue;
		}
		$out = array_merge( $out, sap_crawl_list_findings( $ctx, $lists[ $k ], array(
			'key'      => $k,
			'context'  => 'onpage',
			'title'    => '%s ' . $def[0],
			'detail'   => $details[ $k ],
			'severity' => $def[1],
			'cols'     => array( 'title' => 'عنوان فعلی', 'impr' => 'نمایش' ),
			'per_item' => $def[2],
		) ) );
	}
	return $out;
}

/**
 * Pages with demand but weak internal linking (≤ 2 unique inlinks or depth ≥ 4).
 */
function sap_detect_weak_links( $ctx ) {
	$min   = (int) $ctx['settings']['min_impressions'] * 2;
	$items = array();
	foreach ( sap_crawl_pages( $ctx ) as $r ) {
		$impr = sap_ctx_impr( $ctx, $r['url'] );
		// With the inlinks export only links inside the content count (menus and footers are on every page).
		$ci   = sap_content_inlinks( $ctx, $r['url'] );
		$in   = null === $ci ? $r['inlinks'] : $ci;
		if ( $impr >= $min && ( null === $ci ? $in <= 2 : ( $in >= 1 && $in <= 2 ) ) || ( $impr >= $min && $r['depth'] >= 4 ) ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_ctx_title( $ctx, $r['url'] ), 'inlinks' => $in, 'depth' => $r['depth'], 'impr' => $impr );
		}
	}
	if ( ! $items ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => 'weak',
		'context'  => 'internal_links',
		'title'    => '%s صفحه پربازدید لینک داخلی کمی دارد',
		'detail'   => "این صفحات در گوگل دیده می‌شوند ولی از داخل سایت لینک کمی می‌گیرند.\n۱. دو یا سه نوشته یا دسته هم‌موضوع را پیدا کنید (تب اتوماسیون › لینک داخلی پیشنهاد آماده دارد).\n۲. داخل متن همان‌ها، روی کلمه اصلی صفحه لینک بدهید.\n۳. اگر عمق صفحه ۴ یا بیشتر است، آن را به دسته والد یا منو اضافه کنید.",
		'severity' => 40,
		'cols'     => array( 'inlinks' => empty( $ctx['crawl_links'] ) ? 'لینک ورودی' : 'لینک از متن', 'depth' => 'فاصله از صفحه اصلی (کلیک)', 'impr' => 'نمایش' ),
		'per_item' => 0.25,
	) );
}

/**
 * Non-indexable pages (noindex / canonicalised) that still get impressions.
 */
function sap_detect_noindex_impr( $ctx ) {
	$min   = (int) $ctx['settings']['min_impressions'];
	$items = array();
	foreach ( (array) ( $ctx['crawl']['rows'] ?? array() ) as $r ) {
		if ( 200 !== $r['code'] || $r['idx'] || false === strpos( $r['type'], 'html' ) ) {
			continue;
		}
		$impr = sap_ctx_impr( $ctx, $r['url'] );
		if ( $impr >= $min ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_short_url( $r['url'], 55 ), 'why' => $r['idx_why'], 'impr' => $impr );
		}
	}
	if ( ! $items ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'        => 'noidx',
		'context'    => 'technical',
		'title'      => '%s صفحه noindex است ولی در گوگل دیده می‌شود',
		'detail'     => "این صفحات noindex یا کنونیکال به آدرس دیگری دارند ولی هنوز در گوگل دیده می‌شوند.\n۱. ببینید این صفحه باید در گوگل باشد یا نه.\n۲. اگر باید باشد: صفحه را ویرایش کنید، در جعبه رنک‌مث زبانه «پیشرفته» را باز کنید و Robots Meta را روی Index بگذارید (کنونیکال هم خالی یا آدرس خودش باشد).\n۳. اگر عمدی است، «مشکل نیست» را بزنید تا دوباره نیاید.",
		'severity'   => 40,
		'confidence' => 0.5,
		'cols'       => array( 'why' => 'دلیل', 'impr' => 'نمایش' ),
		'per_item'   => 0.1,
	) );
}

/**
 * Slow server responses (> 1.5 s) on pages with demand.
 */
function sap_detect_slow( $ctx ) {
	$items = array();
	foreach ( sap_crawl_pages( $ctx ) as $r ) {
		$impr = sap_ctx_impr( $ctx, $r['url'] );
		if ( $r['rt'] > 1.5 && $impr > 0 ) {
			$items[] = array( 'url' => $r['url'], 'page' => sap_short_url( $r['url'], 60 ), 'rt' => round( $r['rt'], 2 ), 'impr' => $impr );
		}
	}
	if ( count( $items ) < 3 ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => 'slow',
		'context'  => 'technical',
		'title'    => 'سرور برای %s صفحه کند پاسخ می‌دهد',
		'detail'   => "سرور برای شروع ارسال این صفحات بیشتر از ۱٫۵ ثانیه وقت می‌گیرد.\n۱. افزونه کش (LiteSpeed Cache یا WP Rocket) را روشن کنید و مطمئن شوید این آدرس‌ها استثنا نشده‌اند.\n۲. از هاست بخواهید Redis Object Cache را فعال کند.\n۳. اگر فقط همین صفحات کندند، ابزارک یا شورت‌کد سنگین آن‌ها را پیدا کنید.",
		'severity' => 30,
		'cols'     => array( 'rt' => 'زمان پاسخ (ثانیه)', 'impr' => 'نمایش' ),
		'per_item' => 0.05,
	) );
}


/* ---------------------------------------------------------------------------
 * Page content detectors (page reader)
 * ------------------------------------------------------------------------- */

/**
 * Expected schema types by page kind (from the URL).
 */
function sap_expected_schema( $url ) {
	$path = strtolower( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
	if ( preg_match( '#/(product|shop/[^/]+/[^/]+|p)/[^/]+#', $path ) && false === strpos( $path, 'product-category' ) ) {
		return array( 'Product', 'BreadcrumbList' );
	}
	if ( preg_match( '#/(blog|mag|article|news|\d{4}/\d{2})/#', $path ) ) {
		return array( 'Article', 'BreadcrumbList' );
	}
	if ( false !== strpos( $path, 'product-category' ) || false !== strpos( $path, '/category/' ) ) {
		return array( 'BreadcrumbList' );
	}
	return array();
}

/**
 * Key pages missing the schema their page type needs, or with broken JSON-LD.
 */
function sap_detect_schema( $ctx ) {
	$items = array();
	foreach ( (array) ( $ctx['pages']['pages'] ?? array() ) as $p ) {
		$have    = array_map( 'strtolower', $p['schema'] );
		$missing = array();
		foreach ( sap_expected_schema( $p['url'] ) as $type ) {
			$found = false;
			foreach ( $have as $h ) {
				if ( false !== strpos( $h, strtolower( $type ) ) || ( 'Article' === $type && ( false !== strpos( $h, 'blogposting' ) || false !== strpos( $h, 'newsarticle' ) ) ) ) {
					$found = true;
				}
			}
			if ( ! $found ) {
				$missing[] = $type;
			}
		}
		if ( $missing || ! empty( $p['schema_errors'] ) ) {
			$items[] = array( 'url' => $p['url'], 'page' => sap_short_url( $p['url'], 60 ), 'missing' => implode( '، ', $missing ), 'errors' => ( $p['schema_errors'] ?? 0 ), 'have' => implode( '، ', array_slice( $p['schema'], 0, 5 ) ), 'impr' => sap_ctx_impr( $ctx, $p['url'] ) );
		}
	}
	if ( ! $items ) {
		return array();
	}
	return sap_crawl_list_findings( $ctx, $items, array(
		'key'      => 'schema',
		'context'  => 'onpage',
		'title'    => '%s صفحه اسکیمای لازم را ندارد',
		'detail'   => "گوگل با اسکیما نوع صفحه را می‌فهمد و ستاره، قیمت و مسیر صفحه را در نتایج نشان می‌دهد.\n۱. تب اتوماسیون › اسکیما را باز کنید و آدرس صفحه را بدهید؛ کد آماده می‌شود و با یک کلیک در صفحه قرار می‌گیرد.\n۲. راه دستی: صفحه را ویرایش کنید، رنک‌مث › Schema و نوع لازم همان ردیف را بسازید.\n۳. آدرس را در Rich Results Test گوگل بررسی کنید.",
		'severity' => 40,
		'cols'     => array( 'missing' => 'اسکیمای لازم', 'have' => 'اسکیمای فعلی', 'errors' => 'خطای JSON-LD' ),
		'per_item' => 0.25,
	) );
}

/**
 * Key pages whose Core Web Vitals (real users, else lab) are poor.
 */
function sap_detect_cwv( $ctx ) {
	$out = array();
	foreach ( (array) ( $ctx['cwv']['pages'] ?? array() ) as $c ) {
		$field = $c['field'] ?: $c['origin'];
		$bad   = array();
		if ( $field ) {
			foreach ( array( 'lcp' => 'LCP', 'inp' => 'INP', 'cls' => 'CLS' ) as $k => $label ) {
				$m = $field[ $k ] ?? null;
				if ( $m && in_array( $m['cat'], array( 'SLOW', 'AVERAGE' ), true ) ) {
					$bad[] = array( 'm' => $label, 'v' => 'cls' === $k ? $m['p75'] : sap_num( $m['p75'] ) . ' ms', 'cat' => 'SLOW' === $m['cat'] ? 'ضعیف' : 'نیاز به بهبود' );
				}
			}
		} elseif ( null !== $c['score'] && $c['score'] < 50 ) {
			$bad[] = array( 'm' => 'امتیاز Lighthouse', 'v' => $c['score'], 'cat' => 'ضعیف' );
		}
		if ( ! $bad ) {
			continue;
		}
		$poor  = count( array_filter( $bad, function ( $b ) {
			return 'ضعیف' === $b['cat'];
		} ) );
		$out[] = array(
			'key'      => sap_norm_url( $c['url'] ),
			'context'  => 'technical',
			'title'    => sprintf( 'سرعت موبایل %s ضعیف است (%s)', '«' . sap_ctx_title( $ctx, $c['url'] ) . '»', implode( '، ', array_column( $bad, 'm' ) ) ),
			'detail'   => "صفحه روی موبایل دیر آماده می‌شود یا هنگام باز شدن جابه‌جا می‌شود.\n۱. LCP (نمایش محتوای اصلی): تصویر بالای صفحه را WebP و کم‌حجم کنید و lazy load آن را بردارید.\n۲. INP (پاسخ به لمس): اسکریپت چت، پاپ‌آپ و افزونه‌های اضافه را حذف یا با تأخیر بارگذاری کنید.\n۳. CLS (جابه‌جایی): برای تصویرها و بنرها عرض و ارتفاع مشخص بگذارید.",
			'url'      => $c['url'],
			'evidence' => array( 'cols' => array( 'm' => 'شاخص', 'v' => 'مقدار (p75)', 'cat' => 'وضعیت' ), 'items' => $bad ),
			'severity' => $poor ? 55 : 35,
			'effort'   => 3,
		);
	}
	return $out;
}

