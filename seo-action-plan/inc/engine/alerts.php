<?php
/**
 * Alerts: emergencies only — the site is down or answers 5xx, the SSL
 * certificate is broken or about to expire, an important page answers 404 / 5xx,
 * or Google is locked out (robots.txt, noindex, a page unpublished by hand).
 * Traffic, rankings, speed and the like are shown in their own reports and
 * never raise an alert.
 *
 * Each condition is one alert row (fingerprint): raised once, notified on the
 * channels of its severity, reminded once a day later, and resolved on its own
 * when the condition clears.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Severity labels and tones.
 */
function sap_alert_severities() {
	return array(
		'critical' => array( 'بحرانی', 'bad', '🔴' ),
		'warning'  => array( 'هشدار', 'warn', '🟠' ),
	);
}

/**
 * Rules: key => [label, description, schedule daily|sync, default settings].
 */
function sap_alert_rules() {
	return array(
		'uptime'  => array( 'سایت باز نمی‌شود یا خطای ۵۰۰ می‌دهد', 'صفحه اصلی باز می‌شود؛ اگر پاسخ نداد یا خطای سرور داد، ۲۰ ثانیه بعد دوباره بررسی و بعد هشدار داده می‌شود.', 'daily', array( 'on' => 1, 'hourly' => 0 ) ),
		'ssl'     => array( 'خطای SSL', 'گواهی نامعتبر، منقضی یا نزدیک به انقضا.', 'daily', array( 'on' => 1, 'days' => 7 ) ),
		'pages'   => array( 'صفحه مهم ۴۰۴ یا ۵۰۰ می‌دهد', 'پربازدیدترین صفحات و صفحات Focus هر روز زنده باز می‌شوند. فقط خطای واقعیِ همان لحظه هشدار می‌شود، نه داده قدیمی خزش.', 'daily', array( 'on' => 1 ) ),
		'blocked' => array( 'گوگل از سایت بیرون مانده', 'بسته شدن کل سایت در robots.txt یا noindex شدن صفحه اصلی.', 'daily', array( 'on' => 1 ) ),
		'changes' => array( 'صفحه مهم noindex یا از انتشار خارج شد', 'تغییری که کسی خارج از سکان روی سایت داده و صفحه را از گوگل حذف می‌کند.', 'sync', array( 'on' => 1 ) ),
	);
}

/**
 * Effective settings of a rule in a project.
 */
function sap_alert_rule_cfg( $project, $rule ) {
	$def = sap_alert_rules()[ $rule ][3] ?? array( 'on' => 1 );
	return wp_parse_args( (array) ( $project['options']['alert_rules'][ $rule ] ?? array() ), $def );
}

/**
 * Hydrate an alert row.
 */
function sap_alert_hydrate( $r ) {
	if ( ! $r ) {
		return null;
	}
	$r                 = (array) $r;
	$r['id']           = (int) $r['id'];
	$r['project_id']   = (int) $r['project_id'];
	$r['task_id']      = (int) $r['task_id'];
	$r['notify_count'] = (int) $r['notify_count'];
	$r['data']         = (array) json_decode( (string) $r['data'], true );
	$r['url']          = (string) $r['url'];
	$r['detail']       = (string) $r['detail'];
	return $r;
}

/**
 * Alerts of a project (0 = site-wide ones).
 *
 * @param array $args status (string|array), severity, limit.
 */
function sap_alerts( $project_id, $args = array() ) {
	global $wpdb;
	$args  = wp_parse_args( $args, array( 'status' => array( 'open', 'ack' ), 'severity' => '', 'limit' => 300 ) );
	$where = $wpdb->prepare( 'project_id = %d', $project_id );
	if ( $args['status'] ) {
		$st     = (array) $args['status'];
		$where .= ' AND status IN (' . implode( ',', array_map( function ( $s ) use ( $wpdb ) {
			return $wpdb->prepare( '%s', $s );
		}, $st ) ) . ')';
	}
	if ( $args['severity'] ) {
		$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
	}
	$rows = $wpdb->get_results( 'SELECT * FROM ' . sap_table( 'alerts' ) . " WHERE $where ORDER BY FIELD(severity,'critical','warning'), last_seen DESC LIMIT " . (int) $args['limit'] ); // phpcs:ignore
	return array_map( 'sap_alert_hydrate', (array) $rows );
}

/**
 * One alert.
 */
function sap_alert( $id ) {
	global $wpdb;
	return sap_alert_hydrate( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . sap_table( 'alerts' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore
}

/**
 * Open alert counts by severity.
 */
function sap_alert_counts( $project_id ) {
	global $wpdb;
	$c = array( 'critical' => 0, 'warning' => 0 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT severity, COUNT(*) n FROM ' . sap_table( 'alerts' ) . " WHERE project_id = %d AND status = 'open' GROUP BY severity", $project_id ) ) as $r ) { // phpcs:ignore
		$c[ $r->severity ] = (int) $r->n;
	}
	return $c;
}

/**
 * Raise (or refresh) an alert. Returns the row and whether it is new / reopened.
 */
function sap_alert_raise( $project_id, $rule, $key, $severity, $title, $detail = '', $url = '', $data = array() ) {
	global $wpdb;
	$t   = sap_table( 'alerts' );
	$fp  = substr( hash( 'sha256', $rule . '|' . $key ), 0, 40 );
	$now = sap_now();
	$old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE project_id = %d AND fingerprint = %s", $project_id, $fp ) ); // phpcs:ignore
	$row = array(
		'severity'  => $severity,
		'title'     => mb_substr( $title, 0, 250 ),
		'detail'    => $detail,
		'url'       => (string) $url,
		'data'      => wp_json_encode( $data ),
		'last_seen' => $now,
	);
	if ( $old ) {
		$fresh = 'resolved' === $old->status;
		if ( $fresh ) {
			$row['status']       = 'open';
			$row['first_seen']   = $now;
			$row['resolved_at']  = null;
			$row['notify_count'] = 0;
			$row['notified_at']  = null;
		}
		// A worse severity reopens an acknowledged alert.
		if ( 'ack' === $old->status && 'critical' === $severity && 'critical' !== $old->severity ) {
			$row['status'] = 'open';
			$fresh         = true;
		}
		$wpdb->update( $t, $row, array( 'id' => (int) $old->id ) );
		return array( sap_alert( (int) $old->id ), $fresh );
	}
	$wpdb->insert( $t, $row + array( 'project_id' => (int) $project_id, 'rule' => $rule, 'fingerprint' => $fp, 'status' => 'open', 'first_seen' => $now ) );
	return array( sap_alert( (int) $wpdb->insert_id ), true );
}

/**
 * Change an alert's state: ack | resolved | open | mute (days).
 */
function sap_alert_set( $id, $status, $mute_days = 0 ) {
	global $wpdb;
	$f = array( 'status' => $status );
	if ( 'resolved' === $status ) {
		$f['resolved_at'] = sap_now();
	}
	if ( 'muted' === $status ) {
		$f['muted_until'] = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + max( 1, (int) $mute_days ) * DAY_IN_SECONDS ); // phpcs:ignore
	}
	$wpdb->update( sap_table( 'alerts' ), $f, array( 'id' => (int) $id ) );
}

/**
 * Per-project state the rules compare against (hashes, verdicts, last values).
 */
function sap_alert_state( $project_id, $key = null, $value = null ) {
	$opt   = 'sap_alert_state_' . $project_id;
	$state = (array) get_option( $opt, array() );
	if ( null === $key ) {
		return $state;
	}
	if ( null === $value ) {
		return $state[ $key ] ?? null;
	}
	$state[ $key ] = $value;
	update_option( $opt, $state, false );
	return $value;
}

/* ---------------------------------------------------------------------------
 * Rules
 * ------------------------------------------------------------------------- */

/**
 * Run the rules of a project. Each rule returns the alerts that fire now:
 * [key, severity, title, detail, url, data]; open alerts of a rule that ran
 * without firing them are resolved.
 *
 * @param string[] $only Rules to run (default: all).
 * @return array{new: array[], fired: int}
 */
function sap_alerts_run( $project, $only = array() ) {
	$new   = array();
	$fired = 0;
	foreach ( sap_alert_rules() as $rule => $def ) {
		if ( $only && ! in_array( $rule, $only, true ) ) {
			continue;
		}
		$cfg = sap_alert_rule_cfg( $project, $rule );
		if ( empty( $cfg['on'] ) ) {
			continue;
		}
		$fn = 'sap_alert_rule_' . $rule;
		if ( ! function_exists( $fn ) ) {
			continue;
		}
		$out = call_user_func( $fn, $project, $cfg );
		if ( null === $out ) {
			continue; // Rule could not run (no data): leave its alerts as they are.
		}
		$keep = array();
		foreach ( (array) $out as $a ) {
			list( $row, $fresh ) = sap_alert_raise( $project['id'], $rule, $a[0], $a[1], $a[2], $a[3] ?? '', $a[4] ?? '', $a[5] ?? array() );
			$keep[] = $row['fingerprint'];
			++$fired;
			if ( $fresh && ! ( $row['muted_until'] && strtotime( $row['muted_until'] ) > current_time( 'timestamp' ) ) ) { // phpcs:ignore
				$new[] = $row;
			}
		}
		sap_alerts_resolve_rest( $project['id'], $rule, $keep );
	}
	if ( $new ) {
		sap_alerts_notify( $project, $new );
	}
	sap_alerts_renotify( $project );
	return array( 'new' => $new, 'fired' => $fired );
}

/**
 * Resolve the open alerts of a rule that did not fire this time.
 */
function sap_alerts_resolve_rest( $project_id, $rule, $keep ) {
	global $wpdb;
	$t    = sap_table( 'alerts' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, fingerprint FROM $t WHERE project_id = %d AND rule = %s AND status IN ('open','ack','muted')", $project_id, $rule ) ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		if ( ! in_array( $r->fingerprint, $keep, true ) ) {
			sap_alert_set( (int) $r->id, 'resolved' );
		}
	}
}

/**
 * One light request that ends at the final answer of a URL.
 *
 * @return array {code (0 = no answer), ms, err, fail, body}
 */
function sap_alert_probe( $url ) {
	$t0   = microtime( true );
	$res  = sap_http( $url, array( 'timeout' => 25, 'redirection' => 5, 'user-agent' => 'Mozilla/5.0 (compatible; SokanMonitor/1.0)' ) );
	$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
	return array(
		'code' => $code,
		'ms'   => (int) round( ( microtime( true ) - $t0 ) * 1000 ),
		'fail' => 0 === $code || $code >= 500,
		'err'  => is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . $code,
		'res'  => is_wp_error( $res ) ? null : $res,
	);
}

/**
 * The site is down or answers 5xx (daily; hourly when switched on).
 */
function sap_alert_rule_uptime( $project, $cfg ) {
	$base = sap_site_base( $project );
	if ( '' === $base ) {
		return null;
	}
	$p = sap_alert_probe( $base );
	if ( $p['fail'] ) {
		sleep( 20 ); // A single failed answer is often a network blip.
		$p = sap_alert_probe( $base );
	}
	$log   = (array) sap_alert_state( $project['id'], 'uptime_log' );
	$log[] = array( current_time( 'mysql' ), $p['code'], $p['ms'] );
	sap_alert_state( $project['id'], 'uptime_log', array_slice( $log, -90 ) );
	if ( ! $p['fail'] ) {
		return array();
	}
	if ( $p['code'] ) {
		return array( array( 'down', 'critical', sprintf( 'سایت خطای سرور %s می‌دهد', sap_num( $p['code'] ) ), "صفحه اصلی دو بار با فاصله ۲۰ ثانیه خطای سرور داد.\n۱. لاگ خطای PHP را در کنترل‌پنل هاست باز کنید.\n۲. آخرین افزونه یا قالبی که نصب یا بروز شده را موقتاً غیرفعال کنید.\n۳. اگر خطا ماند، به پشتیبانی هاست خبر بدهید.", $base ) );
	}
	return array( array( 'down', 'critical', 'سایت باز نمی‌شود', "صفحه اصلی دو بار با فاصله ۲۰ ثانیه پاسخ نداد.\n۱. سایت را با اینترنت دیگری باز کنید.\n۲. وضعیت هاست، DNS و فایروال را بررسی کنید.\nپاسخ فنی: " . $p['err'], $base ) );
}

/**
 * Broken, expired or soon-to-expire HTTPS certificate (daily).
 */
function sap_alert_rule_ssl( $project, $cfg ) {
	$base = sap_site_base( $project );
	if ( 0 !== strpos( $base, 'https://' ) || ! function_exists( 'openssl_x509_parse' ) ) {
		return null;
	}
	$host = (string) wp_parse_url( $base, PHP_URL_HOST );
	$ctx  = stream_context_create( array( 'ssl' => array( 'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host ) ) );
	$fp   = @stream_socket_client( 'ssl://' . $host . ':443', $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore
	$cert = null;
	if ( $fp ) {
		$params = stream_context_get_params( $fp );
		fclose( $fp ); // phpcs:ignore
		$cert = ! empty( $params['options']['ssl']['peer_certificate'] ) ? openssl_x509_parse( $params['options']['ssl']['peer_certificate'] ) : null;
	}
	if ( ! $cert || empty( $cert['validTo_time_t'] ) ) {
		return null;
	}
	$days = (int) floor( ( $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS );
	sap_alert_state( $project['id'], 'ssl_days', $days );
	$fix = "\n۱. در کنترل‌پنل هاست بخش SSL را باز کنید.\n۲. گواهی را دوباره صادر یا تمدید کنید (Let's Encrypt رایگان است).\n۳. تمدید خودکار را روشن کنید.";
	if ( $days <= (int) $cfg['days'] ) {
		return array( array( 'expiry', $days <= 3 ? 'critical' : 'warning', $days < 0 ? 'گواهی SSL منقضی شده است' : sprintf( 'گواهی SSL تا %s روز دیگر منقضی می‌شود', sap_num( $days ) ), 'بعد از انقضا مرورگرها به‌جای سایت صفحه هشدار امنیتی نشان می‌دهند.' . $fix, $base, array( 'days' => $days ) ) );
	}
	// Valid dates but refused by browsers: wrong domain, self-signed or an incomplete chain.
	$err = '';
	$res = wp_remote_head( $base, array( 'timeout' => 15, 'sslverify' => true ) );
	if ( is_wp_error( $res ) && preg_match( '/cURL error (51|60)\b/i', $res->get_error_message() ) ) {
		$err = $res->get_error_message();
	}
	return '' === $err ? array() : array( array( 'invalid', 'critical', 'گواهی SSL سایت معتبر نیست', 'گواهی برای این دامنه نیست یا زنجیره آن کامل نصب نشده و مرورگرها خطای امنیتی نشان می‌دهند.' . $fix . "\nپاسخ فنی: " . $err, $base ) );
}

/**
 * Pages that must answer 200: the top pages of Search Console, the focus main
 * pages, and any page the last crawl saw broken while it still has impressions.
 *
 * @return string[] At most 20 URLs.
 */
function sap_alert_page_list( $project ) {
	$pid  = $project['id'];
	$rows = sap_sort( (array) ( sap_dataset_payload( $pid, 'gsc_pages' )['cur'] ?? array() ), 'impressions' );
	$impr = array_column( $rows, 'impressions', 'page' );
	$out  = array();
	foreach ( (array) ( sap_dataset_payload( $pid, 'crawl' )['rows'] ?? array() ) as $r ) {
		if ( (int) $r['code'] >= 400 && ( $impr[ $r['url'] ] ?? 0 ) >= 30 && count( $out ) < 8 ) {
			$out[ sap_norm_url( $r['url'] ) ] = $r['url'];
		}
	}
	$ctx = array( 'focuses' => sap_focus_context( $pid ), 'sheet_clusters' => sap_dataset_payload( $pid, 'sheet_clusters' ), 'page_impr' => array(), 'page_url' => array() );
	foreach ( $rows as $r ) {
		$k                      = sap_norm_url( $r['page'] );
		$ctx['page_impr'][ $k ] = $r['impressions'];
		$ctx['page_url'][ $k ]  = $r['page'];
	}
	foreach ( $ctx['focuses'] as $f ) {
		$u = sap_focus_pillar( $ctx, $f['id'] );
		if ( $u ) {
			$out[ sap_norm_url( $u ) ] = $u;
		}
	}
	foreach ( $rows as $r ) {
		if ( count( $out ) >= 20 ) {
			break;
		}
		$out[ sap_norm_url( $r['page'] ) ] = $r['page'];
	}
	return array_slice( array_values( $out ), 0, 20 );
}

/**
 * Important pages answering 404 / 410 / 5xx right now (daily).
 */
function sap_alert_rule_pages( $project, $cfg ) {
	$urls = sap_alert_page_list( $project );
	if ( ! $urls ) {
		return null;
	}
	$out = array();
	$t0  = microtime( true );
	foreach ( $urls as $u ) {
		if ( microtime( true ) - $t0 > 60 ) {
			break;
		}
		$p = sap_alert_probe( $u );
		if ( ! $p['code'] ) {
			return null; // The site itself is not reachable: that is the «down» rule's job.
		}
		if ( $p['code'] >= 500 ) {
			sleep( 3 );
			$p = sap_alert_probe( $u );
		}
		if ( ! in_array( $p['code'], array( 404, 410 ), true ) && $p['code'] < 500 ) {
			continue;
		}
		$where = sap_page_where( $project, $u );
		$out[] = array(
			'page:' . sap_norm_url( $u ),
			'critical',
			sprintf( 'صفحه «%s» خطای %s می‌دهد', $where['title'], sap_num( $p['code'] ) ),
			$p['code'] >= 500
				? "این صفحه در گوگل دیده می‌شود ولی الان خطای سرور می‌دهد.\n۱. لاگ خطای PHP را در هاست ببینید.\n۲. " . $where['find'] . "\n۳. افزونه یا بخشی از صفحه را که تازه تغییر کرده بردارید و دوباره امتحان کنید."
				: "این صفحه در گوگل دیده می‌شود ولی الان وجود ندارد.\n۱. " . $where['find'] . "\n۲. اگر اشتباهی حذف شده، از زباله‌دان برگردانید.\n۳. اگر عمدی بوده، در رنک‌مث › تغییر مسیرها آن را با ۳۰۱ به نزدیک‌ترین صفحه بفرستید.",
			$u,
			array( 'code' => $p['code'] ),
		);
	}
	return $out;
}

/**
 * Google is locked out of the whole site (daily).
 */
function sap_alert_rule_blocked( $project, $cfg ) {
	$base = sap_site_base( $project );
	if ( '' === $base ) {
		return null;
	}
	$out = array();
	$r   = sap_fetch_public( $base . 'robots.txt', 20 );
	if ( ! is_wp_error( $r ) && 200 === (int) $r['code'] && ! sap_robots_allowed( sap_robots_rules_for( sap_robots_parse( $r['body'] ) ), '/' ) ) {
		$out[] = array( 'robots', 'critical', 'robots.txt کل سایت را برای گوگل بسته است', "قانون Disallow: / فعال است و گوگل هیچ صفحه‌ای را نمی‌خواند.\n۱. رنک‌مث › تنظیمات عمومی › ویرایش robots.txt را باز کنید.\n۲. خط Disallow: / را پاک کنید و ذخیره کنید.", $base . 'robots.txt' );
	}
	$p = sap_alert_probe( $base );
	if ( $p['res'] && 200 === $p['code'] ) {
		$html = (string) wp_remote_retrieve_body( $p['res'] );
		$head = implode( ',', (array) wp_remote_retrieve_header( $p['res'], 'x-robots-tag' ) );
		if ( false !== stripos( $head, 'noindex' ) || preg_match( '#<meta\b(?=[^>]*name=["\'](?:robots|googlebot)["\'])(?=[^>]*noindex)[^>]*>#i', $html ) ) {
			$out[] = array( 'noindex', 'critical', 'صفحه اصلی سایت noindex است', "گوگل صفحه اصلی را از نتایج حذف می‌کند.\n۱. پیشخوان وردپرس › تنظیمات › خواندن را باز کنید.\n۲. تیک «از موتورهای جستجو درخواست کن تا محتوای سایت را بررسی نکنند» را بردارید.\n۳. در رنک‌مث هم تنظیم Robots صفحه اصلی را روی Index بگذارید.", $base );
		}
	}
	return $out;
}

/**
 * A page taken out of Google by hand (from the connector's change feed, right
 * after it is pulled). Raised directly, not by the daily run.
 */
add_action( 'sap_site_change', function ( $project, $c ) {
	$cfg = sap_alert_rule_cfg( $project, 'changes' );
	$url = (string) ( $c['url'] ?? '' );
	if ( empty( $cfg['on'] ) || '' === $url || 'low' === sap_url_importance( $project['id'], $url ) ) {
		return;
	}
	$field = (string) ( $c['field'] ?? '' );
	$new   = (string) ( $c['new'] ?? '' );
	$w     = sap_page_where( $project, $url );
	$who   = '' !== (string) ( $c['user'] ?? '' ) ? "\nتغییر توسط: " . $c['user'] : '';
	if ( ( 'noindex' === $field && in_array( $new, array( '1', 'true', 'yes', 'noindex' ), true ) ) || ( 'robots' === $field && false !== stripos( $new, 'noindex' ) ) ) {
		$a = array( 'صفحه «' . $w['title'] . '» noindex شد', "این صفحه از نتایج گوگل حذف می‌شود.\n۱. " . $w['find'] . "\n۲. در جعبه رنک‌مث، زبانه پیشرفته، گزینه Index را برگردانید." . $who );
	} elseif ( 'status' === $field && 'publish' !== $new ) {
		$a = array( 'صفحه مهم «' . $w['title'] . '» از انتشار خارج شد', "بازدیدکننده و گوگل با خطای ۴۰۴ روبه‌رو می‌شوند.\n۱. " . $w['find'] . "\n۲. اگر عمدی نبوده دوباره منتشر کنید؛ اگر عمدی بوده با ۳۰۱ به نزدیک‌ترین صفحه بفرستید." . $who );
	} else {
		return;
	}
	list( $row, $fresh ) = sap_alert_raise( $project['id'], 'changes', 'chg:' . $field . ':' . sap_norm_url( $url ), 'critical', $a[0], $a[1], $url, array( 'field' => $field ) );
	if ( $fresh ) {
		sap_alerts_notify( $project, array( $row ) );
	}
}, 10, 2 );

/* ---------------------------------------------------------------------------
 * Delivery
 * ------------------------------------------------------------------------- */

/**
 * Notify new alerts on the channels of their severity (one message per channel).
 */
function sap_alerts_notify( $project, $alerts ) {
	$sev   = sap_alert_severities();
	$by_ch = array();
	foreach ( $alerts as $a ) {
		foreach ( sap_list( (string) sap_setting( 'alert_' . $a['severity'], '' ) ) as $ch ) {
			$by_ch[ $ch ][] = $a;
		}
	}
	$link = sap_project_url( $project['id'], 'alerts' );
	foreach ( $by_ch as $ch => $list ) {
		$lines = array_map( function ( $a ) use ( $sev ) {
			return $sev[ $a['severity'] ][2] . ' ' . $a['title'];
		}, $list );
		$head  = sprintf( 'سکان | %s: %s هشدار جدید', $project['name'], sap_num( count( $list ) ) );
		if ( 'sms' === $ch ) {
			$text = $head . "\n" . implode( "\n", array_slice( $lines, 0, 3 ) );
		} elseif ( 'email' === $ch ) {
			$text = '';
		} else {
			$text = '<b>' . esc_html( $head ) . '</b>' . "\n\n" . implode( "\n\n", array_map( function ( $a ) use ( $sev ) {
				return $sev[ $a['severity'] ][2] . ' <b>' . esc_html( $a['title'] ) . '</b>' . "\n" . esc_html( mb_substr( $a['detail'], 0, 300 ) ) . ( $a['url'] ? "\n" . esc_html( rawurldecode( $a['url'] ) ) : '' );
			}, array_slice( $list, 0, 6 ) ) ) . "\n\n" . esc_url( $link );
		}
		sap_notify_manager( array( $ch ), array(
			'count'   => count( $list ),
			'subject' => $head,
			'text'    => $text ?: $head,
			'sms'     => $text,
			'bot'     => $text,
			'email'   => array(
				'title'  => $head,
				'tone'   => 'critical' === $list[0]['severity'] ? '#DC2626' : '#D97706',
				'items'  => array_map( function ( $a ) use ( $sev ) {
					return '<b>' . esc_html( $sev[ $a['severity'] ][2] . ' ' . $a['title'] ) . '</b><br><small>' . esc_html( mb_substr( $a['detail'], 0, 400 ) ) . '</small>';
				}, $list ),
				'button' => array( 'مشاهده هشدارها', $link ),
			),
		) );
	}
	global $wpdb;
	foreach ( $alerts as $a ) {
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . sap_table( 'alerts' ) . ' SET notified_at = %s, notify_count = notify_count + 1 WHERE id = %d', sap_now(), $a['id'] ) ); // phpcs:ignore
	}
}

/**
 * Critical alerts still open: one reminder, a day later.
 */
function sap_alerts_renotify( $project ) {
	$due = array_filter( sap_alerts( $project['id'], array( 'status' => 'open', 'severity' => 'critical' ) ), function ( $a ) {
		return $a['notify_count'] > 0 && $a['notify_count'] < 2 && $a['notified_at'] && strtotime( $a['notified_at'] ) < current_time( 'timestamp' ) - DAY_IN_SECONDS; // phpcs:ignore
	} );
	if ( $due ) {
		sap_alerts_notify( $project, array_values( $due ) );
	}
}

/* ---------------------------------------------------------------------------
 * Schedules
 * ------------------------------------------------------------------------- */

add_action( 'sap_hourly', function () {
	$today = current_time( 'Y-m-d' );
	$daily = (int) current_time( 'G' ) >= (int) sap_setting( 'alert_hour', 9 ) && get_option( 'sap_alerts_daily_on' ) !== $today;
	if ( $daily ) {
		update_option( 'sap_alerts_daily_on', $today, false );
	}
	foreach ( sap_seo_projects() as $p ) {
		if ( $daily ) {
			sap_alerts_run( $p );
			sap_radar_run( $p ); // Competitor events of the radar tab (no alert, no email).
		} elseif ( ! empty( sap_alert_rule_cfg( $p, 'uptime' )['hourly'] ) ) {
			sap_alerts_run( $p, array( 'uptime' ) );
		}
	}
} );

/**
 * Sync step: check the site for emergencies now.
 */
function sap_step_alerts( $project ) {
	$r = sap_alerts_run( $project );
	$n = array_sum( sap_alert_counts( $project['id'] ) );
	return array( 'msg' => $n ? sprintf( '%s مشکل اورژانسی باز است (%s مورد تازه).', sap_num( $n ), sap_num( count( $r['new'] ) ) ) : 'سایت، SSL و صفحات مهم سالم‌اند.' );
}
