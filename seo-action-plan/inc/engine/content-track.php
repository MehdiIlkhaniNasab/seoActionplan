<?php
/**
 * Content results: what a new article and an update actually brought.
 *
 *  - New content: from its publish date — impressions, clicks, average position of
 *    the page and of its main keyword in Search Console.
 *  - Update: 28 days before the update against the days after it (per 28 days,
 *    so a fresh update is comparable) — clicks, impressions, position.
 *
 * Measured once a day (and on demand) for the calendar's items; a task finished
 * by the team also finishes its calendar item.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stored results of a project: «i{id}» for ideas, «u{id}» for updates.
 */
function sap_track_all( $project_id ) {
	$t = get_option( 'sap_track_' . (int) $project_id, array() );
	return is_array( $t ) ? $t : array();
}

/**
 * Remember the day a calendar article was published.
 */
function sap_track_published( $project_id, $idea_id, $date = '' ) {
	$all                      = sap_track_all( $project_id );
	$all[ 'i' . $idea_id ]    = array_merge( (array) ( $all[ 'i' . $idea_id ] ?? array() ), array( 'pub' => $date ?: current_time( 'Y-m-d' ) ) );
	update_option( 'sap_track_' . (int) $project_id, $all, false );
}

/**
 * Last day Search Console has final data for.
 */
function sap_track_last_day() {
	return gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -3 days' ) );
}

/**
 * Search Console rows for a set of pages (one request per few dozen pages: the
 * pages go in a regex filter that matches their stored form, encoded or not, with
 * or without the trailing slash). Rows come back keyed by normalised page.
 *
 * @return array|WP_Error normalised url => rows
 */
function sap_track_rows( $project, $urls, $start, $end, $dims ) {
	$out = array();
	foreach ( sap_focus_regexes( array_values( array_unique( $urls ) ), array() ) as $re ) {
		$rows = sap_gsc_query( $project['gsc_property'], $start, $end, $dims, 25000, array( 'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'page', 'operator' => 'includingRegex', 'expression' => $re ) ) ) ) ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		foreach ( $rows as $r ) {
			$out[ sap_norm_url( (string) $r['page'] ) ][] = $r;
		}
	}
	return $out;
}

/**
 * Clicks, impressions and impression-weighted position of rows (optionally only
 * the days between two dates).
 *
 * @return array {clicks, impr, pos}
 */
function sap_track_sum( $rows, $from = '', $to = '' ) {
	$c = 0;
	$i = 0;
	$w = 0.0;
	foreach ( (array) $rows as $r ) {
		if ( '' !== $from && ( $r['date'] < $from || $r['date'] > $to ) ) {
			continue;
		}
		$c += (int) $r['clicks'];
		$i += (int) $r['impressions'];
		$w += (float) $r['position'] * (int) $r['impressions'];
	}
	return array( 'clicks' => $c, 'impr' => $i, 'pos' => $i ? round( $w / $i, 1 ) : null );
}

/**
 * Days between two dates, both included.
 */
function sap_track_days( $from, $to ) {
	return max( 1, (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1 );
}

/**
 * A measurement failed: the last good numbers stay, with what went wrong.
 */
function sap_track_failed( $prev, $msg ) {
	return array_merge( (array) $prev, array( 'err' => $msg, 'err_at' => sap_now() ) );
}

/**
 * New articles of a period, measured from their publish date: impressions, clicks
 * and position of the page, and the position of its main keyword — two requests
 * for all of them (pages; pages × queries).
 */
function sap_track_measure_new( $project, $items, &$all ) {
	$last = sap_track_last_day();
	$pubs = array();
	foreach ( $items as $it ) {
		$key  = 'i' . $it['id'];
		$prev = (array) ( $all[ $key ] ?? array() );
		$pub  = (string) ( $it['published_at'] ?? '' ) ?: ( (string) ( $prev['pub'] ?? '' ) ?: ( $it['planned_date'] ?: substr( (string) $it['updated_at'], 0, 10 ) ) );
		if ( $pub > $last ) {
			$all[ $key ] = array( 'pub' => $pub, 'at' => sap_now(), 'wait' => (int) ceil( ( strtotime( $pub ) - strtotime( $last ) ) / DAY_IN_SECONDS ) + 1 );
			continue;
		}
		$pubs[ $key ] = array( $it, $pub );
	}
	if ( ! $pubs ) {
		return 0;
	}
	$urls  = array_map( function ( $x ) {
		return $x[0]['published_url'];
	}, $pubs );
	$start = min( array_column( $pubs, 1 ) );
	$pages = sap_track_rows( $project, $urls, $start, $last, array( 'page' ) );
	$kws   = is_wp_error( $pages ) ? $pages : sap_track_rows( $project, $urls, $start, $last, array( 'page', 'query' ) );
	foreach ( $pubs as $key => list( $it, $pub ) ) {
		if ( is_wp_error( $kws ) ) {
			$all[ $key ] = sap_track_failed( $all[ $key ] ?? array( 'pub' => $pub ), $kws->get_error_message() );
			continue;
		}
		// The page did not exist before it was published: rows from the earliest date are its own.
		$k   = sap_norm_url( $it['published_url'] );
		$sum = sap_track_sum( $pages[ $k ] ?? array() );
		$out = array( 'pub' => $pub, 'at' => sap_now(), 'days' => sap_track_days( $pub, $last ), 'clicks' => $sum['clicks'], 'impr' => $sum['impr'], 'pos' => $sum['pos'] );
		if ( '' !== (string) $it['keyword'] ) {
			$want = sap_kw_key( $it['keyword'] );
			$q    = array_values( array_filter( $kws[ $k ] ?? array(), function ( $r ) use ( $want ) {
				return sap_kw_key( (string) $r['query'] ) === $want;
			} ) );
			$out['kw_pos'] = sap_track_sum( $q )['pos'];
		}
		$all[ $key ] = $out;
	}
	return count( $pubs );
}

/**
 * Updates of a period: 28 days before against the days after (scaled to 28), all
 * from one request of daily rows for their pages.
 */
function sap_track_measure_updates( $project, $ups, &$all ) {
	$last = sap_track_last_day();
	$todo = array();
	foreach ( $ups as $u ) {
		$key  = 'u' . $u['id'];
		$done = substr( (string) $u['done_at'], 0, 10 );
		$a0   = gmdate( 'Y-m-d', strtotime( $done . ' +1 day' ) );
		$a1   = min( $last, gmdate( 'Y-m-d', strtotime( $done . ' +28 days' ) ) );
		$days = $a1 >= $a0 ? sap_track_days( $a0, $a1 ) : 0;
		if ( $days < 5 ) {
			$all[ $key ] = array( 'done' => $done, 'at' => sap_now(), 'wait' => 5 - $days );
			continue;
		}
		$todo[ $key ] = array( $u, $done, $a0, $a1, $days );
	}
	if ( ! $todo ) {
		return 0;
	}
	$from = gmdate( 'Y-m-d', strtotime( min( array_column( $todo, 1 ) ) . ' -28 days' ) );
	$to   = max( array_column( $todo, 3 ) );
	$rows = sap_track_rows( $project, array_map( function ( $x ) {
		return $x[0]['url'];
	}, $todo ), $from, $to, array( 'page', 'date' ) );
	foreach ( $todo as $key => list( $u, $done, $a0, $a1, $days ) ) {
		if ( is_wp_error( $rows ) ) {
			$all[ $key ] = sap_track_failed( $all[ $key ] ?? array( 'done' => $done ), $rows->get_error_message() );
			continue;
		}
		$mine  = $rows[ sap_norm_url( $u['url'] ) ] ?? array();
		$b     = sap_track_sum( $mine, gmdate( 'Y-m-d', strtotime( $done . ' -28 days' ) ), gmdate( 'Y-m-d', strtotime( $done . ' -1 day' ) ) );
		$a     = sap_track_sum( $mine, $a0, $a1 );
		$scale = 28 / $days;
		$all[ $key ] = array(
			'done'   => $done,
			'at'     => sap_now(),
			'days'   => $days,
			'before' => array( 'clicks' => $b['clicks'], 'impr' => $b['impr'], 'pos' => $b['pos'] ),
			'after'  => array( 'clicks' => (int) round( $a['clicks'] * $scale ), 'impr' => (int) round( $a['impr'] * $scale ), 'pos' => $a['pos'] ),
		);
	}
	return count( $todo );
}

/**
 * Measure the calendar items of a period (and keep the rest).
 *
 * @return array {n: items measured, err: items that failed}
 */
function sap_track_refresh( $project, $period, $force = false ) {
	$res = array( 'n' => 0, 'err' => 0 );
	if ( '' === (string) $project['gsc_property'] || ! sap_google_connected() ) {
		return $res;
	}
	$pid   = $project['id'];
	$all   = sap_track_all( $pid );
	$fresh = function ( $r ) use ( $force ) {
		return ! $force && ! empty( $r['at'] ) && substr( $r['at'], 0, 10 ) === current_time( 'Y-m-d' ) && empty( $r['err'] );
	};
	$news = array_filter( sap_calendar_items( $pid, $period ), function ( $it ) use ( $all, $fresh ) {
		return 'published' === $it['status'] && '' !== (string) $it['published_url'] && ! $fresh( $all[ 'i' . $it['id'] ] ?? array() );
	} );
	$ups  = array_filter( sap_updates( $pid, array( 'period' => $period, 'status' => array( 'done' ) ) ), function ( $u ) use ( $all, $fresh ) {
		return $u['done_at'] && '' !== (string) $u['url'] && ! $fresh( $all[ 'u' . $u['id'] ] ?? array() );
	} );
	if ( ! $news && ! $ups ) {
		return $res;
	}
	$res['n'] = sap_track_measure_new( $project, array_slice( $news, 0, 60 ), $all ) + sap_track_measure_updates( $project, array_slice( $ups, 0, 60 ), $all );
	$keys = array_merge( array_map( function ( $it ) {
		return 'i' . $it['id'];
	}, $news ), array_map( function ( $u ) {
		return 'u' . $u['id'];
	}, $ups ) );
	foreach ( $keys as $k ) {
		if ( ! empty( $all[ $k ]['err'] ) && ( $all[ $k ]['err_at'] ?? '' ) >= current_time( 'Y-m-d' ) ) {
			++$res['err']; // Failed in this run.
		}
	}
	update_option( 'sap_track_' . $pid, $all, false );
	return $res;
}

/**
 * One line of result for the calendar.
 *
 * @return array {text, tone}
 */
function sap_track_line( $r, $kind ) {
	if ( ! $r ) {
		return array( 'text' => '', 'tone' => '' );
	}
	if ( ! empty( $r['err'] ) && ! isset( $r['impr'] ) && ! isset( $r['before'] ) ) {
		return array( 'text' => 'هنوز سنجیده نشده: اتصال به سرچ کنسول برقرار نشد؛ خودکار دوباره امتحان می‌شود.', 'tone' => 'is-warn', 'detail' => $r['err'] );
	}
	if ( ! empty( $r['wait'] ) ) {
		return array( 'text' => sprintf( 'منتظر داده سرچ کنسول (حدود %s روز دیگر)', sap_num( $r['wait'] ) ), 'tone' => '' );
	}
	if ( 'new' === $kind ) {
		if ( ! isset( $r['impr'] ) ) {
			return array( 'text' => '', 'tone' => '' );
		}
		$t = sprintf( '%s روز از انتشار: %s نمایش · %s کلیک', sap_num( $r['days'] ), sap_num( $r['impr'] ), sap_num( $r['clicks'] ) );
		if ( isset( $r['kw_pos'] ) && null !== $r['kw_pos'] ) {
			$t .= ' · جایگاه کلمه اصلی ' . sap_num( $r['kw_pos'], 1 );
		}
		return sap_track_stale( $r, array( 'text' => $t, 'tone' => $r['impr'] ? ( $r['clicks'] ? 'is-good' : 'is-info' ) : 'is-warn' ) );
	}
	if ( ! isset( $r['before'] ) ) {
		return array( 'text' => '', 'tone' => '' );
	}
	$b  = $r['before'];
	$a  = $r['after'];
	$pc = $b['clicks'] ? round( 100 * ( $a['clicks'] - $b['clicks'] ) / $b['clicks'] ) : null;
	$t  = sprintf( 'کلیک ۲۸ روزه %s → %s%s', sap_num( $b['clicks'] ), sap_num( $a['clicks'] ), null !== $pc ? ' (' . ( $pc > 0 ? '+' : '' ) . sap_num( $pc ) . '٪)' : '' );
	if ( $b['pos'] && $a['pos'] ) {
		$t .= ' · جایگاه ' . sap_num( $b['pos'], 1 ) . ' → ' . sap_num( $a['pos'], 1 );
	}
	$t .= sprintf( ' · %s روز بعد از آپدیت', sap_num( $r['days'] ) );
	return sap_track_stale( $r, array( 'text' => $t, 'tone' => $a['clicks'] > $b['clicks'] * 1.05 ? 'is-good' : ( $a['clicks'] < $b['clicks'] * 0.9 ? 'is-bad' : '' ) ) );
}

/**
 * Numbers from an earlier day whose refresh failed: shown with their date.
 */
function sap_track_stale( $r, $line ) {
	if ( ! empty( $r['err'] ) && ! empty( $r['at'] ) ) {
		$line['text']  .= ' (آخرین سنجش ' . sap_jdate( substr( $r['at'], 0, 10 ), 'day' ) . '؛ به‌روزرسانی بعدی خودکار)';
		$line['detail'] = $r['err'];
	}
	return $line;
}

/**
 * A finished task finishes its calendar item: an update is done; an article is
 * published when the task carries the published link.
 */
add_action( 'sap_task_saved', function ( $before, $after ) {
	if ( ! $after || 'done' !== $after['status'] || ( $before && 'done' === $before['status'] ) ) {
		return;
	}
	global $wpdb;
	$uid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . sap_table( 'updates' ) . " WHERE task_id = %d AND status <> 'done'", $after['id'] ) ); // phpcs:ignore
	if ( $uid ) {
		sap_update_save( array( 'status' => 'done' ), $uid );
	}
	$iid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . sap_table( 'ideas' ) . " WHERE task_id = %d AND status = 'scheduled'", $after['id'] ) ); // phpcs:ignore
	if ( $iid && preg_match( '#https?://\S+#u', (string) $after['result'] . ' ' . (string) $after['url'], $m ) ) {
		sap_idea_save( array( 'status' => 'published', 'published_url' => esc_url_raw( rtrim( $m[0], '.,)،' ) ) ), $iid );
		sap_track_published( $after['project_id'], $iid );
	}
}, 10, 2 );

/**
 * Once a day (after the daily-check hour): measure this and last period's items.
 */
add_action( 'sap_hourly', function () {
	if ( (int) current_time( 'G' ) < (int) sap_setting( 'alert_hour', 9 ) ) {
		return;
	}
	$today = current_time( 'Y-m-d' );
	foreach ( sap_projects() as $p ) {
		$st = (array) get_option( 'sap_track_day_' . $p['id'], array() );
		if ( ! sap_project_is_seo( $p ) || ( ( $st['d'] ?? '' ) === $today && ( empty( $st['err'] ) || ( $st['tries'] ?? 0 ) >= 3 ) ) ) {
			continue;
		}
		$cur  = sap_period_current( $p['id'] );
		$err  = 0;
		// This and last month, and one older month a day in turn (2 to 6 months back) so the
		// archive tab's «since publishing» numbers keep growing too.
		foreach ( array( $cur, sap_period_shift( $cur, -1 ), sap_period_shift( $cur, -2 - ( (int) current_time( 'j' ) % 5 ) ) ) as $period ) {
			$err += sap_track_refresh( $p, $period )['err'];
		}
		// Google out of reach this time: try again next hour (three times a day at most).
		update_option( 'sap_track_day_' . $p['id'], array( 'd' => $today, 'err' => $err, 'tries' => ( ( $st['d'] ?? '' ) === $today ? (int) ( $st['tries'] ?? 0 ) : 0 ) + 1 ), false );
	}
} );

add_action( 'rest_api_init', function () {
	register_rest_route( 'seoactionplan/v1', '/track/(?P<project>\d+)', array(
		'methods'             => 'POST',
		'permission_callback' => 'sap_can',
		'callback'            => function ( WP_REST_Request $req ) {
			$p = sap_project( (int) $req['project'] );
			if ( ! $p ) {
				return new WP_Error( 'sap_track', 'پروژه پیدا نشد.', array( 'status' => 404 ) );
			}
			if ( '' === (string) $p['gsc_property'] || ! sap_google_connected() ) {
				return new WP_Error( 'sap_track', 'برای سنجش نتیجه، سرچ کنسول باید وصل باشد.' );
			}
			sap_period_project( $p['id'] );
			$r = sap_track_refresh( $p, sap_period_sanitize( (string) $req->get_param( 'period' ) ), true );
			if ( $r['err'] ) {
				return new WP_Error( 'sap_track', sprintf( 'اتصال به سرچ کنسول برقرار نشد (سه بار امتحان شد)؛ نتیجه‌های قبلی سر جایشان ماندند. کمی بعد دوباره بزنید؛ سکان هم هر ساعت خودش دوباره امتحان می‌کند.' ) );
			}
			return array( 'ok' => true, 'msg' => $r['n'] ? sprintf( 'نتیجه %s مورد از سرچ کنسول به‌روز شد.', sap_num( $r['n'] ) ) : 'موردی برای سنجش نیست (مقاله منتشرشده با لینک یا آپدیت انجام‌شده).' );
		},
	) );
} );
