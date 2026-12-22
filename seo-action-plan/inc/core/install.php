<?php
/**
 * Database tables, roles and scheduled sync.
 *
 * All tables use the {prefix}sap_ prefix so the plugin never collides with
 * SeoReport or anything else installed on the same WordPress.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Table name helper.
 */
function sap_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'sap_' . $name;
}

/**
 * Create / upgrade tables, grant capabilities, schedule the sync.
 */
function sap_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();

	dbDelta( 'CREATE TABLE ' . sap_table( 'projects' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(190) NOT NULL DEFAULT '',
		site_url varchar(255) NOT NULL DEFAULT '',
		gsc_property varchar(255) NOT NULL DEFAULT '',
		sheet_id varchar(190) NOT NULL DEFAULT '',
		sheet_calendar_tab varchar(190) NOT NULL DEFAULT '',
		sheet_cluster_tab varchar(190) NOT NULL DEFAULT '',
		ss_project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		ss_device varchar(10) NOT NULL DEFAULT 'mobile',
		competitors text NULL,
		brand_terms text NULL,
		capacity_hours decimal(6,2) NOT NULL DEFAULT 40,
		api_key varchar(64) NOT NULL DEFAULT '',
		options longtext NULL,
		status varchar(20) NOT NULL DEFAULT 'active',
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'focuses' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		name varchar(190) NOT NULL DEFAULT '',
		url_patterns text NULL,
		clusters text NULL,
		keywords text NULL,
		goal text NULL,
		kpi_metric varchar(20) NOT NULL DEFAULT 'clicks',
		kpi_baseline decimal(14,2) NOT NULL DEFAULT 0,
		kpi_target decimal(14,2) NOT NULL DEFAULT 0,
		deadline date NULL,
		weight decimal(4,2) NOT NULL DEFAULT 1.5,
		ai_meta longtext NULL,
		scope longtext NULL,
		measure longtext NULL,
		started_on date NULL,
		status varchar(20) NOT NULL DEFAULT 'active',
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY project_id (project_id)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'datasets' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		source varchar(64) NOT NULL DEFAULT '',
		payload longtext NULL,
		meta text NULL,
		fetched_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		UNIQUE KEY project_source (project_id,source)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'findings' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		detector varchar(40) NOT NULL DEFAULT '',
		fingerprint varchar(64) NOT NULL DEFAULT '',
		context varchar(30) NOT NULL DEFAULT '',
		title varchar(255) NOT NULL DEFAULT '',
		detail text NULL,
		url text NULL,
		keyword varchar(255) NOT NULL DEFAULT '',
		evidence longtext NULL,
		impact decimal(12,2) NOT NULL DEFAULT 0,
		confidence decimal(4,2) NOT NULL DEFAULT 0.7,
		effort decimal(6,2) NOT NULL DEFAULT 1,
		score decimal(6,2) NOT NULL DEFAULT 0,
		status varchar(20) NOT NULL DEFAULT 'open',
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		first_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		UNIQUE KEY project_fp (project_id,fingerprint),
		KEY project_status (project_id,status)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'tasks' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		finding_id bigint(20) unsigned NOT NULL DEFAULT 0,
		title varchar(255) NOT NULL DEFAULT '',
		notes text NULL,
		result text NULL,
		context varchar(30) NOT NULL DEFAULT 'management',
		status varchar(20) NOT NULL DEFAULT 'inbox',
		period varchar(7) NOT NULL DEFAULT '',
		carried_from varchar(7) NOT NULL DEFAULT '',
		section varchar(40) NOT NULL DEFAULT '',
		assignee bigint(20) unsigned NOT NULL DEFAULT 0,
		waiting_for varchar(190) NOT NULL DEFAULT '',
		due_date date NULL,
		effort decimal(6,2) NOT NULL DEFAULT 1,
		score decimal(6,2) NOT NULL DEFAULT 0,
		url text NULL,
		keyword varchar(255) NOT NULL DEFAULT '',
		recurring varchar(64) NOT NULL DEFAULT '',
		source varchar(20) NOT NULL DEFAULT 'manual',
		ai_ref varchar(64) NOT NULL DEFAULT '',
		ai_output longtext NULL,
		outcome text NULL,
		spent decimal(6,2) NOT NULL DEFAULT 0,
		review_note text NULL,
		attachments longtext NULL,
		checklist longtext NULL,
		progress longtext NULL,
		work longtext NULL,
		started_at datetime NULL,
		repeat_every varchar(10) NOT NULL DEFAULT '',
		repeat_next bigint(20) unsigned NOT NULL DEFAULT 0,
		nudged_at datetime NULL,
		nudged_by bigint(20) unsigned NOT NULL DEFAULT 0,
		nudge_note text NULL,
		coord_id bigint(20) unsigned NOT NULL DEFAULT 0,
		start_date date NULL,
		delegated_at datetime NULL,
		created_by bigint(20) unsigned NOT NULL DEFAULT 0,
		submitted_at datetime NULL,
		late_alert datetime NULL,
		needs_client tinyint(1) NOT NULL DEFAULT 0,
		client_status varchar(20) NOT NULL DEFAULT '',
		client_note text NULL,
		client_link text NULL,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		done_at datetime NULL,
		PRIMARY KEY  (id),
		KEY project_period (project_id,period),
		KEY assignee (assignee)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'questions' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		kind varchar(20) NOT NULL DEFAULT 'task',
		title varchar(255) NOT NULL DEFAULT '',
		question text NULL,
		answer text NULL,
		thread longtext NULL,
		answered_by bigint(20) unsigned NOT NULL DEFAULT 0,
		status varchar(20) NOT NULL DEFAULT 'open',
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		answered_at datetime NULL,
		updated_at datetime NULL,
		PRIMARY KEY  (id),
		KEY task_id (task_id),
		KEY user_id (user_id),
		KEY status (status)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'activity' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		category varchar(30) NOT NULL DEFAULT 'management',
		action varchar(40) NOT NULL DEFAULT 'manual',
		title varchar(255) NOT NULL DEFAULT '',
		url text NULL,
		before_value text NULL,
		after_value text NULL,
		source varchar(20) NOT NULL DEFAULT 'manual',
		ref varchar(64) NOT NULL DEFAULT '',
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		happened_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		meta longtext NULL,
		PRIMARY KEY  (id),
		KEY project_time (project_id,happened_at),
		KEY ref (project_id,ref)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'keymap' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		url_key varchar(190) NOT NULL DEFAULT '',
		url text NULL,
		title varchar(255) NOT NULL DEFAULT '',
		primary_kw varchar(190) NOT NULL DEFAULT '',
		secondary text NULL,
		intent varchar(20) NOT NULL DEFAULT '',
		page_type varchar(20) NOT NULL DEFAULT '',
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		source varchar(10) NOT NULL DEFAULT 'auto',
		confirmed tinyint(1) NOT NULL DEFAULT 0,
		reason text NULL,
		status varchar(12) NOT NULL DEFAULT 'target',
		redirect_to text NULL,
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		UNIQUE KEY project_url (project_id,url_key)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'revisions' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		url text NULL,
		title varchar(255) NOT NULL DEFAULT '',
		kind varchar(20) NOT NULL DEFAULT 'content',
		status varchar(20) NOT NULL DEFAULT 'analyzing',
		original longtext NULL,
		audit longtext NULL,
		edits longtext NULL,
		progress text NULL,
		cost decimal(10,5) NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY project_id (project_id)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'comments' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		object_type varchar(20) NOT NULL DEFAULT '',
		object_id bigint(20) unsigned NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		author varchar(120) NOT NULL DEFAULT '',
		body text NULL,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY object (object_type,object_id)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'ideas' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		keyword varchar(190) NOT NULL DEFAULT '',
		secondary text NULL,
		title varchar(255) NOT NULL DEFAULT '',
		brief text NULL,
		goal text NULL,
		intent varchar(20) NOT NULL DEFAULT '',
		cluster varchar(190) NOT NULL DEFAULT '',
		volume int(11) NOT NULL DEFAULT 0,
		kp int(11) NOT NULL DEFAULT 0,
		priority varchar(10) NOT NULL DEFAULT 'medium',
		links longtext NULL,
		outline longtext NULL,
		source_note text NULL,
		evidence text NULL,
		origin varchar(10) NOT NULL DEFAULT 'ai',
		status varchar(20) NOT NULL DEFAULT 'new',
		period varchar(7) NOT NULL DEFAULT '',
		carried_from varchar(7) NOT NULL DEFAULT '',
		slot int(11) NOT NULL DEFAULT 0,
		planned_date date NULL,
		published_url text NULL,
		published_at date NULL,
		my_view text NULL,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		pub_task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		publisher bigint(20) unsigned NOT NULL DEFAULT 0,
		live_links longtext NULL,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY project_status (project_id,status)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'updates' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		focus_id bigint(20) unsigned NOT NULL DEFAULT 0,
		url text NULL,
		title varchar(255) NOT NULL DEFAULT '',
		content_type varchar(20) NOT NULL DEFAULT '',
		keyword varchar(190) NOT NULL DEFAULT '',
		secondary text NULL,
		reason text NULL,
		my_view text NULL,
		brief longtext NULL,
		links longtext NULL,
		source_note text NULL,
		rank_before decimal(6,1) NULL,
		kw_pos_before decimal(6,1) NULL,
		clicks_before int(11) NULL,
		impr_before int(11) NULL,
		baseline_at date NULL,
		priority varchar(10) NOT NULL DEFAULT 'medium',
		status varchar(20) NOT NULL DEFAULT 'planned',
		period varchar(7) NOT NULL DEFAULT '',
		carried_from varchar(7) NOT NULL DEFAULT '',
		planned_date date NULL,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		pub_task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		publisher bigint(20) unsigned NOT NULL DEFAULT 0,
		live_links longtext NULL,
		source varchar(20) NOT NULL DEFAULT 'manual',
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		done_at datetime NULL,
		PRIMARY KEY  (id),
		KEY project_period (project_id,period)
	) $c;" );

	dbDelta( 'CREATE TABLE ' . sap_table( 'months' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		period varchar(7) NOT NULL DEFAULT '',
		data longtext NULL,
		updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		UNIQUE KEY project_period (project_id,period)
	) $c;" );

	// Alerts: one row per condition (fingerprint), reopened / resolved as it comes and goes.
	dbDelta( 'CREATE TABLE ' . sap_table( 'alerts' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		rule varchar(40) NOT NULL DEFAULT '',
		fingerprint varchar(64) NOT NULL DEFAULT '',
		severity varchar(10) NOT NULL DEFAULT 'warning',
		title varchar(255) NOT NULL DEFAULT '',
		detail text NULL,
		url text NULL,
		data longtext NULL,
		status varchar(10) NOT NULL DEFAULT 'open',
		muted_until datetime NULL,
		notified_at datetime NULL,
		notify_count int(11) NOT NULL DEFAULT 0,
		task_id bigint(20) unsigned NOT NULL DEFAULT 0,
		first_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		last_seen datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		resolved_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY project_fp (project_id,fingerprint),
		KEY project_status (project_id,status)
	) $c;" );

	// Daily positions of tracked keywords (SEO Signal + Search Console), kept for good.
	dbDelta( 'CREATE TABLE ' . sap_table( 'ranks' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		keyword varchar(190) NOT NULL DEFAULT '',
		day date NOT NULL,
		source varchar(10) NOT NULL DEFAULT 'ss',
		domain varchar(190) NOT NULL DEFAULT '',
		position decimal(6,2) NULL,
		url text NULL,
		impressions int(11) NOT NULL DEFAULT 0,
		clicks int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY kw_day (project_id,keyword,day,source,domain),
		KEY project_day (project_id,day)
	) $c;" );

	// Project memory: decisions, learnings, client requests, context — read by people and the AI.
	dbDelta( 'CREATE TABLE ' . sap_table( 'memory' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		project_id bigint(20) unsigned NOT NULL DEFAULT 0,
		kind varchar(20) NOT NULL DEFAULT 'note',
		title varchar(255) NOT NULL DEFAULT '',
		body text NULL,
		url text NULL,
		keyword varchar(190) NOT NULL DEFAULT '',
		tags varchar(255) NOT NULL DEFAULT '',
		source varchar(20) NOT NULL DEFAULT 'manual',
		ref varchar(64) NOT NULL DEFAULT '',
		pinned tinyint(1) NOT NULL DEFAULT 0,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
		PRIMARY KEY  (id),
		KEY project_kind (project_id,kind),
		KEY ref (project_id,ref)
	) $c;" );

	foreach ( array( 'administrator' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( $role ) {
			$role->add_cap( SAP_CAP );
			$role->add_cap( SAP_CAP_WORK );
		}
	}
	add_role( 'sap_member', 'عضو تیم سئو', array( 'read' => true, SAP_CAP_WORK => true ) );

	if ( ! wp_next_scheduled( 'sap_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sap_daily' );
	}
	if ( ! wp_next_scheduled( 'sap_hourly' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'sap_hourly' );
	}
	$from = (int) get_option( 'sap_db_version' );
	if ( $from < 22 && function_exists( 'sap_std_drop_seeds' ) ) {
		sap_std_drop_seeds(); // 0.44: no starter checklists.
	}
	if ( $from && $from < 23 ) {
		sap_upgrade_23();
	}
	if ( $from && $from < 24 ) {
		sap_upgrade_24();
	}
	update_option( 'sap_db_version', SAP_DB_VERSION, false );
}

/**
 * 0.47: articles an old row in the Google Sheet had taken from «published» are
 * published again. No e-mails go out for the tasks this touches.
 */
function sap_upgrade_24() {
	add_filter( 'pre_wp_mail', '__return_true' );
	foreach ( sap_projects() as $p ) {
		$n = sap_items_restore( $p );
		if ( $n ) {
			sap_cal_mark_dirty( $p['id'] );
			update_option( 'sap_restored_' . $p['id'], array( 'n' => $n, 'at' => sap_now() ), false );
		}
	}
	remove_filter( 'pre_wp_mail', '__return_true' );
}

/**
 * 0.46: content findings, per-page proposals and non-emergency alerts are gone.
 * Their rows are deleted (tasks made from them stay), then every project is
 * analysed once in the background so the kept rows get the new wording.
 */
function sap_upgrade_23() {
	global $wpdb;
	$t    = sap_table( 'findings' );
	$keep = array_merge( array( 'ai_tech', 'ai_offpage' ), array_keys( sap_detectors() ) );
	$in   = implode( ',', array_map( function ( $d ) use ( $wpdb ) {
		return $wpdb->prepare( '%s', $d );
	}, $keep ) );
	do {
		$ids = $wpdb->get_col( "SELECT id FROM $t WHERE detector NOT IN ($in) AND context <> 'offpage' LIMIT 1000" ); // phpcs:ignore
		if ( $ids ) {
			$l = implode( ',', array_map( 'intval', $ids ) );
			$wpdb->query( 'UPDATE ' . sap_table( 'tasks' ) . " SET finding_id = 0 WHERE finding_id IN ($l)" ); // phpcs:ignore
			$wpdb->query( 'DELETE FROM ' . sap_table( 'comments' ) . " WHERE object_type = 'finding' AND object_id IN ($l)" ); // phpcs:ignore
			$gone = $wpdb->query( "DELETE FROM $t WHERE id IN ($l)" ); // phpcs:ignore
		}
	} while ( $ids && $gone );
	$wpdb->query( "OPTIMIZE TABLE $t" ); // phpcs:ignore
	$wpdb->query( 'DELETE FROM ' . sap_table( 'alerts' ) . " WHERE rule NOT IN ('uptime','ssl','pages','blocked') OR severity NOT IN ('critical','warning')" ); // phpcs:ignore
	$wpdb->query( 'DELETE FROM ' . sap_table( 'datasets' ) . " WHERE source IN ('ai_content','upd_pages')" ); // phpcs:ignore
	$wpdb->query( "DELETE FROM $wpdb->options WHERE option_name LIKE 'sap\\_links\\_dropped\\_%'" ); // phpcs:ignore
	foreach ( sap_projects() as $i => $p ) {
		delete_option( 'sap_alert_state_' . $p['id'] ); // Hashes and averages of the removed rules.
		if ( isset( $p['options']['alert_rules'] ) ) {
			sap_project_set_option( $p['id'], 'alert_rules', array_intersect_key( (array) $p['options']['alert_rules'], sap_alert_rules() ) );
		}
		if ( sap_project_is_seo( $p ) ) {
			wp_schedule_single_event( time() + 60 + 180 * $i, 'sap_reanalyze', array( $p['id'] ) );
		}
	}
}

/**
 * Stop scheduled jobs on deactivation (data is kept).
 */
function sap_deactivate() {
	wp_clear_scheduled_hook( 'sap_daily' );
	wp_clear_scheduled_hook( 'sap_hourly' );
	wp_clear_scheduled_hook( 'sap_sync_project' );
	delete_option( 'sap_rewrite_version' );
	flush_rewrite_rules( false );
}

add_action( 'plugins_loaded', function () {
	if ( get_option( 'sap_db_version' ) !== SAP_DB_VERSION ) {
		sap_install();
	}
} );
