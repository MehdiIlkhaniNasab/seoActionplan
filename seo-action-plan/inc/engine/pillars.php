<?php
/**
 * The three pillars of SEO (technical, content, off-page) and «proposals».
 *
 * A proposal is an actionable suggestion of the technical or off-page pillar —
 * from a rule (finding) or from an AI analysis — that waits for the specialist's
 * approval (content work comes from the update strategy instead). Approving it turns it
 * into a task of the chosen month (GTD «clarify»); dismissing it keeps it out
 * of future suggestions. AI suggestions are stored as findings with detector
 * "ai_<source>", so they share the inbox, scoring, focus weight and the
 * existing approve / dismiss flow, and are replaced when the analysis re-runs.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pillars: label, icon, work areas (contexts).
 */
function sap_pillars() {
	return array(
		'technical' => array( 'سئو تکنیکال', 'settings', array( 'technical' ) ),
		'content'   => array( 'سئو محتوا', 'log', array( 'content_new', 'content_update', 'onpage', 'internal_links', 'research', 'cro' ) ),
		'offpage'   => array( 'سئو آف‌پیج', 'link', array( 'offpage' ) ),
	);
}

/**
 * Pillar of a work area.
 */
function sap_pillar_of_context( $context ) {
	foreach ( sap_pillars() as $k => $p ) {
		if ( in_array( $context, $p[2], true ) ) {
			return $k;
		}
	}
	return 'content';
}

/**
 * Store an AI analysis' suggestions as proposals (replacing that source's old
 * open ones; approved / dismissed ones keep their status).
 *
 * @param string $source  tech or offpage.
 * @param array  $items   [key, title, detail, context, url, keyword, priority (high|medium|low),
 *                         effort (hours), section, deliverable, steps[], kind].
 * @return int Proposals stored.
 */
function sap_proposals_put( $project, $source, $items ) {
	$fc       = sap_focus_context( $project['id'] );
	$sev      = array( 'high' => 80, 'medium' => 55, 'low' => 30 );
	$findings = array();
	foreach ( $items as $i ) {
		$i = wp_parse_args( $i, array( 'key' => '', 'title' => '', 'detail' => '', 'context' => 'content_update', 'url' => '', 'keyword' => '', 'priority' => 'medium', 'effort' => 1, 'section' => '', 'deliverable' => '', 'steps' => array(), 'kind' => '', 'meta' => array(), 'pages' => array() ) );
		if ( '' === trim( (string) $i['title'] ) ) {
			continue;
		}
		// Not doable or not worth it: vague (no page, no detail, no ready output) or low impact for long work.
		if ( ( '' === (string) $i['url'] && mb_strlen( trim( (string) $i['detail'] ) ) < 30 && '' === trim( (string) $i['deliverable'] ) ) || ( 'low' === $i['priority'] && (float) $i['effort'] > 3 ) ) {
			continue;
		}
		$i['effort'] = min( 8, (float) $i['effort'] );
		// The same kind of work on this page was done / planned / changed on the site recently: don't suggest it again.
		if ( '' !== (string) $i['url'] && ( '' !== $i['kind'] || 'technical' !== $i['context'] ) && sap_recently_handled( $project['id'], (string) $i['url'], (string) $i['kind'], (string) $i['context'] ) ) {
			continue;
		}
		list( $fid, $w ) = sap_focus_match( $fc, (string) $i['url'], (string) $i['keyword'] );
		// The same page with the same kind of work keeps one stable proposal across runs, however
		// the AI words it this time (its status — planned, dismissed — sticks).
		$stable = '' !== (string) $i['url'] ? ( ( $i['kind'] ?: $i['context'] ) . '|' . sap_norm_url( $i['url'] ) ) : ( $i['section'] . '|' . $i['context'] . '|' . sap_title_sig( $i['title'] ) );
		$findings[]      = array(
			'detector'   => 'ai_' . $source,
			'key'        => $i['key'] ?: md5( $stable ),
			'context'    => array_key_exists( $i['context'], sap_contexts() ) ? $i['context'] : 'content_update',
			'title'      => (string) $i['title'],
			'detail'     => trim( (string) $i['detail'] . ( $i['steps'] ? "\n" . implode( "\n", array_map( function ( $s, $n ) {
				return sap_fa( $n + 1 ) . '. ' . $s;
			}, (array) $i['steps'], array_keys( (array) $i['steps'] ) ) ) : '' ) ),
			'url'        => (string) $i['url'],
			'keyword'    => (string) $i['keyword'],
			'severity'   => $sev[ $i['priority'] ] ?? 55,
			'confidence' => 0.75,
			'effort'     => max( 0.25, (float) $i['effort'] ),
			'focus_id'   => $fid,
			'weight'     => $w,
			'evidence'   => array_filter( array(
				'section'     => (string) $i['section'],
				'kind'        => (string) $i['kind'],
				'priority'    => (string) $i['priority'],
				'deliverable' => (string) $i['deliverable'],
				'source'      => $source,
				'meta'        => $i['meta'],
				'items'       => array_map( function ( $u ) {
					return array( 'url' => $u );
				}, array_slice( (array) $i['pages'], 0, 30 ) ),
			) ),
		);
	}
	// A manageable list: the strongest proposals of this run (by priority, then effort).
	$rank = array( 80 => 0, 55 => 1, 30 => 2 );
	usort( $findings, function ( $a, $b ) use ( $rank ) {
		return array( $rank[ $a['severity'] ] ?? 1, $a['effort'] ) <=> array( $rank[ $b['severity'] ] ?? 1, $b['effort'] );
	} );
	$findings = array_slice( $findings, 0, 40 );
	sap_findings_sync( $project['id'], $findings, array( 'ai_' . $source ) );
	return count( $findings );
}

/**
 * Signature of a title for matching reworded proposals (first meaningful words, normalised).
 */
function sap_title_sig( $title ) {
	$t = sap_norm_text( mb_strtolower( wp_strip_all_tags( (string) $title ) ) );
	$t = preg_replace( '/[^\p{L}\p{N}\s]/u', ' ', $t );
	$w = array_values( array_filter( preg_split( '/\s+/u', $t ), function ( $x ) {
		return mb_strlen( $x ) > 2 && ! in_array( $x, array( 'برای', 'های', 'این', 'صفحه', 'صفحات', 'کردن', 'افزودن', 'بهبود', 'اصلاح' ), true );
	} ) );
	sort( $w );
	return implode( ' ', array_slice( array_unique( $w ), 0, 6 ) );
}

/**
 * Proposals (open findings + AI suggestions) of a pillar, optionally one
 * section / page type / source.
 *
 * @param array $args section, sources (detector list), url, status, limit.
 */
function sap_proposals( $project_id, $pillar, $args = array() ) {
	$args  = wp_parse_args( $args, array( 'section' => '', 'detectors' => array(), 'status' => 'open', 'filter' => null, 'limit' => 300 ) );
	$ctxs  = sap_pillars()[ $pillar ][2] ?? array();
	$out   = array();
	foreach ( sap_findings( $project_id, array( 'status' => $args['status'], 'limit' => 2000 ) ) as $f ) {
		if ( ! in_array( $f['context'], $ctxs, true ) && ! ( 'technical' === $pillar && sap_tech_section_of( $f ) ) ) {
			continue;
		}
		if ( $args['detectors'] && ! in_array( $f['detector'], $args['detectors'], true ) ) {
			continue;
		}
		if ( $args['section'] && ( $f['evidence']['section'] ?? ( 'technical' === $pillar ? sap_tech_section_of( $f ) : '' ) ) !== $args['section'] ) {
			continue;
		}
		if ( $args['filter'] && ! call_user_func( $args['filter'], $f ) ) {
			continue;
		}
		$out[] = $f;
		if ( count( $out ) >= $args['limit'] ) {
			break;
		}
	}
	return $out;
}

/**
 * Convert the AI technical stage answer into proposals.
 */
function sap_tech_ai_to_proposals( $project, $issues ) {
	$area_to_section = array( 'crawl' => 'crawl', 'index' => 'index', 'sitemap' => 'sitemap', 'schema' => 'schema', 'cwv' => 'speed', 'onpage' => 'crawl', 'robots' => 'robots', 'pages' => 'pages' );
	$effort          = array( 'high' => 2, 'medium' => 1, 'low' => 0.5 );
	$items           = array();
	foreach ( $issues as $i ) {
		$urls    = array_values( array_filter( array_map( function ( $u ) use ( $project ) {
			return sap_full_url( $project, $u );
		}, (array) $i['urls'] ), 'strlen' ) );
		$items[] = array(
			'key'      => md5( $i['area'] . '|' . ( $urls ? sap_norm_url( $urls[0] ) : sap_title_sig( $i['title'] ) ) ),
			'title'    => $i['title'],
			'detail'   => $i['detail'],
			'steps'    => array_slice( array_values( array_filter( array_map( 'trim', (array) $i['steps'] ), 'strlen' ) ), 0, 6 ),
			'context'  => 'technical',
			'url'      => $urls[0] ?? '',
			'priority' => $i['priority'],
			'effort'   => $effort[ $i['priority'] ] ?? 1,
			'section'  => $area_to_section[ $i['area'] ] ?? 'crawl',
			'pages'    => $urls,
		);
	}
	return sap_proposals_put( $project, 'tech', $items );
}

/**
 * Internal links a page already has (target url key => anchor), from the pages
 * read for the analysis, or read now.
 */
function sap_page_outlinks( $project, $url ) {
	static $cache = array();
	$k = sap_norm_url( $url );
	if ( isset( $cache[ $k ] ) ) {
		return $cache[ $k ];
	}
	$p = sap_dataset_payload( $project['id'], 'pages' )['pages'][ $k ] ?? null;
	if ( ! $p && count( $cache ) < 12 ) {
		$p = sap_page_fetch( $url );
		$p = is_wp_error( $p ) ? null : $p;
	}
	$out = array();
	foreach ( (array) ( $p['links'] ?? array() ) as $l ) {
		$out[ sap_norm_url( sap_full_url( $project, (string) $l[0] ) ) ] = (string) ( $l[1] ?? '' );
	}
	return $cache[ $k ] = $out;
}

/**
 * Is a link suggestion sound? Returns '' or why it is dropped.
 */
function sap_link_check( $project, $source, $target, $anchor ) {
	$sk = sap_norm_url( $source );
	$tk = sap_norm_url( $target );
	if ( '' === $sk || '' === $tk || $sk === $tk ) {
		return 'مبدأ و مقصد یکی است';
	}
	// Pruned or redirected pages neither give nor take links.
	$tt = sap_link_target( $project['id'], $target );
	if ( 'ok' !== $tt['state'] ) {
		return 'صفحه مقصد دیگر زنده نیست (' . $tt['why'] . ')' . ( 'moved' === $tt['state'] ? '؛ به مقصد ریدایرکت لینک بدهید: ' . sap_short_url( $tt['url'], 50 ) : '' );
	}
	if ( ! sap_link_ok( $project['id'], $source ) ) {
		return 'صفحه مبدأ دیگر زنده نیست (' . sap_link_target( $project['id'], $source )['why'] . ')';
	}
	$have = sap_page_outlinks( $project, $source );
	if ( isset( $have[ $tk ] ) ) {
		return 'صفحه مبدأ همین الان به مقصد لینک دارد (انکر «' . $have[ $tk ] . '»)';
	}
	$map  = sap_keymap( $project['id'] );
	$tm   = $map[ $tk ] ?? null;
	$sm   = $map[ $sk ] ?? null;
	$a    = sap_kw_core( $anchor );
	if ( '' === $a ) {
		return 'انکر خالی است';
	}
	if ( $sm && '' !== $sm['primary_kw'] && sap_kw_core( $sm['primary_kw'] ) === $a && ( ! $tm || sap_kw_core( $tm['primary_kw'] ) !== $a ) ) {
		return 'انکر کلمه اصلی خود صفحه مبدأ است';
	}
	// The anchor names the target: its keyword, a secondary keyword, its title or a real query.
	$words = array();
	foreach ( array_filter( array_merge( $tm ? array( $tm['primary_kw'], $tm['title'] ) : array(), $tm ? (array) $tm['secondary'] : array(), array( sap_page_title( $project['id'], $target ) ) ) ) as $t ) {
		$words = array_merge( $words, sap_tokens( sap_kw_core( (string) $t ) ) );
	}
	if ( $words && ! array_intersect( sap_tokens( $a ), $words ) ) {
		return 'انکر به موضوع صفحه مقصد ربطی ندارد';
	}
	foreach ( $map as $k => $m ) {
		if ( $k !== $tk && '' !== $m['primary_kw'] && sap_kw_core( $m['primary_kw'] ) === $a && sap_link_ok( $project['id'], $m['url'] ) ) {
			return 'انکر کلمه اصلی صفحه دیگری است (' . ( $m['title'] ?: sap_short_url( $m['url'], 40 ) ) . ')';
		}
	}
	return '';
}

/**
 * Keep the sound links of the AI internal-links answer: full addresses, one link
 * per source → target, no self-links, links that already exist or anchors that
 * do not name the target.
 */
function sap_links_clean( $project, $links ) {
	$out = array();
	foreach ( $links as $l ) {
		$l = wp_parse_args( array_map( 'strval', array_filter( $l, 'is_scalar' ) ), array( 'source_url' => '', 'target_url' => '', 'anchor' => '', 'placement' => '', 'reason' => '' ) );
		if ( '' === $l['source_url'] || '' === $l['target_url'] ) {
			continue;
		}
		$l['source_url'] = sap_full_url( $project, $l['source_url'] );
		$l['target_url'] = sap_full_url( $project, $l['target_url'] );
		if ( '' === sap_link_check( $project, $l['source_url'], $l['target_url'], $l['anchor'] ) ) {
			$out[ sap_norm_url( $l['source_url'] ) . '>' . sap_norm_url( $l['target_url'] ) ] = $l;
		}
	}
	return array_values( $out );
}
