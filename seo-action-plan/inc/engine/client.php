<?php
/**
 * Client portal (Pilot) bridge.
 *
 *  - «نیاز به تأیید کارفرما»: a tick on a task. Ticked tasks are sent to the
 *    client in Pilot before they are done; unticked tasks need no approval.
 *    While the client decides the task waits («در انتظار: تأیید کارفرما»);
 *    approval sends it back to «اقدام بعدی», a revision request is noted on
 *    the task for the team.
 *  - Client requests from Pilot arrive as proposed tasks (source «pilot») in
 *    their own section of the manager's desk («درخواست‌های کارفرما»); approving
 *    and assigning them there is what Pilot shows the client as «در حال انجام».
 *  - Same WordPress: Pilot listens to the actions below and calls
 *    sap_task_client_status(). Another WordPress: the REST API at the end,
 *    authorised with the project's API key (the same key as the report link).
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

/**
 * Client approval states shown on a task.
 */
function sap_client_statuses() {
	return array(
		''          => array( 'در صف ارسال برای کارفرما', 'is-soft', '🛡' ),
		'pending'   => array( 'منتظر تأیید کارفرما', 'is-warn', '🛡' ),
		'approved'  => array( 'کارفرما تأیید کرد', 'is-good', '✅' ),
		'changes'   => array( 'کارفرما اصلاح خواست', 'is-bad', '✍️' ),
		'withdrawn' => array( 'درخواست تأیید پس گرفته شد', 'is-soft', '↩️' ),
	);
}

/**
 * Chip of a task's client approval ('' when the task needs none).
 */
function sap_client_chip( $t ) {
	if ( empty( $t['needs_client'] ) && '' === (string) $t['client_status'] ) {
		return '';
	}
	$s = sap_client_statuses()[ (string) $t['client_status'] ] ?? sap_client_statuses()[''];
	return '<span class="sap-chip ' . esc_attr( $s[1] ) . '" title="پورتال کارفرما (پایلوت)">' . esc_html( $s[2] . ' ' . $s[0] ) . '</span>';
}

/**
 * Is a task a client request from Pilot?
 */
function sap_is_client_request( $t ) {
	return 'pilot' === (string) ( $t['source'] ?? '' );
}

/**
 * Ticking / unticking «نیاز به تأیید کارفرما» tells the client portal.
 */
add_action( 'sap_task_saved', function ( $before, $after ) {
	if ( ! $after ) {
		return;
	}
	$was = $before ? (int) $before['needs_client'] : 0;
	$now = (int) $after['needs_client'];
	if ( ! $was && $now ) {
		do_action( 'sap_client_approval_requested', $after );
	} elseif ( $was && ! $now && in_array( $after['client_status'], array( '', 'pending', 'changes' ), true ) ) {
		do_action( 'sap_client_approval_withdrawn', $after );
		if ( '' !== $after['client_status'] ) {
			sap_task_client_status( $after['id'], 'withdrawn' ); // Stop waiting for the client.
		}
	}
}, 30, 2 );

/**
 * Set the client's decision (or the portal's state) on a task.
 *
 * @param string $status pending | approved | changes | withdrawn.
 * @return array|WP_Error The task.
 */
function sap_task_client_status( $id, $status, $note = '', $who = '' ) {
	$t = sap_task( (int) $id );
	if ( ! $t ) {
		return new WP_Error( 'sap_task', 'کار یافت نشد.', array( 'status' => 404 ) );
	}
	$status = sanitize_key( (string) $status );
	if ( ! array_key_exists( $status, sap_client_statuses() ) || '' === $status ) {
		return new WP_Error( 'sap_client', 'وضعیت نامعتبر است.', array( 'status' => 400 ) );
	}
	$note = trim( sanitize_textarea_field( (string) $note ) );
	$who  = trim( sanitize_text_field( (string) $who ) );
	$data = array( 'client_status' => $status, 'client_note' => $note );
	$open = ! in_array( $t['status'], array( 'done', 'dropped' ), true );
	if ( 'pending' === $status ) {
		$data['needs_client'] = 1;
		if ( $open ) {
			$data['status']      = 'waiting';
			$data['waiting_for'] = 'تأیید کارفرما (پایلوت)';
		}
		$msg = '🛡 برای تأیید کارفرما در پایلوت ارسال شد.';
	} elseif ( 'approved' === $status ) {
		if ( $open && 'waiting' === $t['status'] ) {
			$data['status']      = 'next';
			$data['waiting_for'] = '';
		}
		$msg = '✅ کارفرما' . ( $who ? ' (' . $who . ')' : '' ) . ' تأیید کرد' . ( $note ? ': «' . $note . '»' : '.' ) . ' کار را انجام دهید.';
	} elseif ( 'changes' === $status ) {
		$msg = '✍️ کارفرما' . ( $who ? ' (' . $who . ')' : '' ) . ' درخواست اصلاح داد: «' . $note . '»';
	} else {
		$data['needs_client'] = 0;
		if ( $open && 'waiting' === $t['status'] ) {
			$data['status']      = 'next';
			$data['waiting_for'] = '';
		}
		$msg = '↩️ درخواست تأیید کارفرما پس گرفته شد.';
	}
	sap_task_save( $data, $t['id'] );
	sap_comment_add( $t['project_id'], 'task', $t['id'], $msg );
	if ( in_array( $status, array( 'approved', 'changes' ), true ) ) {
		$p     = sap_project( $t['project_id'] );
		$title = 'approved' === $status ? '✅ کارفرما «' . $t['title'] . '» را تأیید کرد' : '✍️ کارفرما برای «' . $t['title'] . '» اصلاح خواست';
		$link  = sap_project_url( $t['project_id'], 'plan', array( 'task' => $t['id'] ) ) . '#task-' . $t['id'];
		$users = array_unique( array_filter( array_merge( array( (int) $t['assignee'] ), wp_list_pluck( sap_full_users(), 'ID' ) ) ) );
		foreach ( $users as $uid ) {
			sap_notice_add( $uid, array( 'icon' => 'approved' === $status ? '✅' : '✍️', 'title' => $title, 'text' => ( $p['name'] ?? '' ) . ( $note ? ' · ' . $note : '' ), 'url' => $link ) );
		}
		if ( 'changes' === $status ) {
			sap_notify_full( $title, array(
				'title'  => 'کارفرما درخواست اصلاح داد',
				'badge'  => '✍️ پایلوت · ' . ( $p['name'] ?? '' ),
				'tone'   => '#D97706',
				'intro'  => 'کارفرما پیش از اجرای این کار، اصلاحی خواسته است. نسخه اصلاح‌شده را از پایلوت دوباره برای تأیید بفرستید.',
				'rows'   => array( 'کار' => $t['title'], 'نظر کارفرما' => $note, 'کارفرما' => $who ),
				'button' => array( 'دیدن کار در سکان', $link ),
			) );
		}
	}
	return sap_task( $t['id'] );
}

/**
 * Create a client request (proposed task, source «pilot») on the desk.
 *
 * @return int|WP_Error Task id.
 */
function sap_client_request_add( $project_id, $data ) {
	$p = sap_project( (int) $project_id );
	if ( ! $p ) {
		return new WP_Error( 'sap_project', 'پروژه یافت نشد.', array( 'status' => 404 ) );
	}
	$title = trim( sanitize_text_field( (string) ( $data['title'] ?? '' ) ) );
	if ( '' === $title ) {
		return new WP_Error( 'sap_title', 'عنوان درخواست الزامی است.', array( 'status' => 400 ) );
	}
	$ctx    = sanitize_key( (string) ( $data['context'] ?? 'management' ) );
	$urgent = ! empty( $data['urgent'] );
	$disp   = function_exists( 'sap_client_dispatcher' ) ? sap_client_dispatcher( $p['id'] ) : 0;
	$pick   = absint( $data['assignee'] ?? 0 );
	// Only a member of the project (or the dispatcher) can be chosen by the client.
	if ( $pick && ! isset( sap_project_members( $p['id'] )[ $pick ] ) && $pick !== $disp ) {
		$pick = 0;
	}
	$hours = max( 0.5, min( 80, (float) ( $data['effort'] ?? 1 ) ) );
	$due   = sap_parse_date( (string) ( $data['due_date'] ?? '' ) );
	$atts  = array();
	foreach ( (array) ( $data['attachments'] ?? array() ) as $a ) {
		$url = esc_url_raw( is_array( $a ) ? (string) ( $a['url'] ?? '' ) : (string) $a );
		if ( '' !== $url ) {
			$atts[] = array( 'url' => $url, 'name' => sanitize_text_field( is_array( $a ) ? (string) ( $a['name'] ?? '' ) : basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ), 'type' => preg_match( '/\.(png|jpe?g|webp|gif)$/i', $url ) ? 'image' : 'file' );
		}
	}
	$task = array(
		'project_id'  => $p['id'],
		'title'       => ( $urgent ? '🚨 ' : '' ) . ( 0 === strpos( $title, 'درخواست کارفرما' ) ? $title : 'درخواست کارفرما: ' . $title ),
		'notes'       => (string) ( $data['notes'] ?? '' ),
		'context'     => array_key_exists( $ctx, sap_contexts_all() ) ? $ctx : 'management',
		'status'      => 'proposed',
		'period'      => sap_period_current( $p['id'] ),
		'source'      => 'pilot',
		'url'         => (string) ( $data['url'] ?? '' ),
		'client_link' => (string) ( $data['client_link'] ?? '' ),
		'client_note' => trim( (string) ( $data['client_name'] ?? '' ) ),
		'created_by'  => absint( $data['created_by'] ?? 0 ),
		'effort'      => $hours,
		'score'       => $urgent ? 999 : 50,
		'attachments' => $atts,
	);
	// Every client request waits on the SEO manager's desk until it is approved
	// there; the person the client chose and Pilot's delivery estimate are only
	// suggestions the manager can change.
	$task['assignee'] = $pick ?: 0;
	$task['due_date'] = $due ?: '';
	$task['progress'] = array( array( 'u' => 0, 'at' => sap_now(), 'text' => '📥 کارفرما' . ( '' !== $task['client_note'] ? ' (' . $task['client_note'] . ')' : '' ) . ' این کار را در پایلوت ثبت کرد' . ( $pick ? ' و پیشنهاد داد ' . sap_user_name( $pick ) . ' انجام دهد' : '' ) . '؛ منتظر تأیید مدیر سئو.', 'state' => 'progress', 'why' => '', 'kind' => 'client' ) );
	$id = sap_task_save( $task );
	if ( $id && $urgent ) {
		foreach ( array_unique( array_filter( array_merge( array( (int) $disp, (int) $pick ), array_map( function ( $u ) {
			return (int) $u->ID;
		}, sap_full_users() ) ) ) ) as $uid ) {
			sap_notice_add( $uid, array( 'icon' => '🚨', 'title' => 'مشکل فوری از کارفرمای ' . $p['name'], 'text' => $title, 'url' => sap_url( 'desk' ) . '#client' ) );
		}
	}
	if ( $id && ! $urgent ) {
		foreach ( array_unique( array_filter( array_merge( array( (int) $disp ), array_map( function ( $u ) {
			return (int) $u->ID;
		}, sap_full_users() ) ) ) ) as $uid ) {
			sap_notice_add( $uid, array( 'icon' => '🧑‍💼', 'title' => 'درخواست تازه از کارفرمای ' . $p['name'], 'text' => $title . ' · منتظر تأیید شما', 'url' => sap_url( 'desk' ) . '#client' ) );
		}
	}
	return $id ? (int) $id : new WP_Error( 'sap_task', 'ثبت درخواست ناموفق بود.', array( 'status' => 500 ) );
}

/**
 * What a remote Pilot needs: the state of given tasks, open tasks (for the
 * approval tick list) and tasks ticked for the client but not sent yet.
 */
function sap_client_sync_payload( $project, $ids = array() ) {
	$row = function ( $t ) {
		return array(
			'id'            => $t['id'],
			'title'         => $t['title'],
			'url'           => $t['url'],
			'status'        => $t['status'],
			'status_label'  => sap_task_statuses()[ $t['status'] ] ?? $t['status'],
			'assignee'      => (int) $t['assignee'],
			'assignee_name' => sap_user_name( $t['assignee'] ),
			'outcome'       => $t['outcome'],
			'needs_client'  => (int) $t['needs_client'],
			'client_status' => $t['client_status'],
			'done_at'       => (string) $t['done_at'],
			'stage'         => function_exists( 'sap_client_stage' ) ? sap_client_stage( $t ) : '',
			'last_msg'      => function_exists( 'sap_client_messages' ) ? ( function ( $m ) {
				$m = $m ? end( $m ) : null;
				return $m ? array( 'id' => $m['id'], 'side' => $m['side'], 'who' => $m['who'], 'text' => mb_substr( $m['text'], 0, 280 ) ) : null;
			} )( sap_client_messages( $t['id'] ) ) : null,
		);
	};
	$tasks = array();
	foreach ( array_slice( array_unique( array_map( 'absint', (array) $ids ) ), 0, 200 ) as $id ) {
		$t = $id ? sap_task( $id ) : null;
		if ( $t && (int) $t['project_id'] === (int) $project['id'] ) {
			$tasks[] = $row( $t );
		}
	}
	$open = array_map( $row, sap_tasks( array( 'project_id' => $project['id'], 'status' => array( 'inbox', 'next', 'doing', 'waiting' ) ) ) );
	return array(
		'sokan'    => SAP_VERSION,
		'desk_url' => sap_url( 'desk' ) . '#client',
		'tasks'    => $tasks,
		'open'     => $open,
		'to_send'  => array_values( array_filter( $open, function ( $t ) {
			return $t['needs_client'] && '' === $t['client_status'];
		} ) ),
	);
}

/**
 * What the client portal shows of a project beyond single tasks: the team with
 * their roles, every active focus (goal, KPI, keyword map, its tasks with the
 * person doing them) and the strongest open findings (for growth ideas).
 * Internal categories and notes never leave Sokan.
 */
function sap_client_insights( $project ) {
	$pid     = (int) $project['id'];
	$roles   = sap_member_roles();
	$members = sap_project_members( $pid );
	$people  = array();
	$person  = function ( $uid, $role = '' ) use ( &$people, $roles ) {
		$uid = (int) $uid;
		if ( ! $uid || isset( $people[ $uid ] ) ) {
			return;
		}
		$m = sap_member( $uid );
		if ( ! $m ) {
			return;
		}
		$people[ $uid ] = array(
			'id'         => $uid,
			'name'       => $m['name'],
			'email'      => $m['email'],
			'role'       => $role,
			'role_label' => $roles[ $role ] ?? ( $m['manager'] ? 'مدیر سئو' : '' ),
			'title'      => $m['title'],
			'avatar'     => get_avatar_url( $uid, array( 'size' => 96 ) ),
			'manager'    => (bool) $m['manager'],
		);
	};
	foreach ( $members as $uid => $role ) {
		$person( $uid, $role );
	}
	$period = sap_period_current();
	$tasks  = sap_tasks( array( 'project_id' => $pid, 'status' => array( 'next', 'doing', 'waiting', 'review', 'done' ) ) );
	foreach ( $tasks as $t ) {
		$person( $t['assignee'] );
	}

	$ctx     = sap_focus_context( $pid );
	$map     = sap_keymap( $pid );
	$focuses = array();
	foreach ( $ctx as $f ) {
		$k      = sap_focus_kpis( $f, $pid );
		$metric = $f['kpi_metric'];
		$kws    = array();
		$pages  = array();
		foreach ( $map as $m ) {
			if ( ! sap_keymap_has_kw( $m['status'] ) || '' === $m['primary_kw'] ) {
				continue;
			}
			$in = (int) $m['focus_id'] === (int) $f['id'] || ( ! $m['focus_id'] && sap_focus_match( array( $f ), $m['url'], $m['primary_kw'] )[0] );
			if ( $in ) {
				$kws[ sap_kw_key( $m['primary_kw'] ) ] = $m['primary_kw'];
				if ( count( $pages ) < 30 ) {
					$pages[] = array( 'url' => $m['url'], 'title' => $m['title'] ?: sap_page_title( $pid, $m['url'] ), 'keyword' => $m['primary_kw'], 'secondary' => array_slice( (array) $m['secondary'], 0, 5 ) );
				}
			}
		}
		foreach ( $f['keywords'] as $kw ) {
			$kws[ sap_kw_key( $kw ) ] = $kw;
		}
		$open = array();
		$done = array();
		foreach ( $tasks as $t ) {
			if ( (int) $t['focus_id'] !== (int) $f['id'] ) {
				continue;
			}
			$row = array(
				'id'            => (int) $t['id'],
				'title'         => $t['title'],
				'url'           => $t['url'],
				'status'        => $t['status'],
				'status_label'  => sap_task_statuses()[ $t['status'] ] ?? $t['status'],
				'assignee'      => (int) $t['assignee'],
				'assignee_name' => sap_user_name( $t['assignee'] ),
				'category'      => $t['context'],
				'period'        => $t['period'],
				'done_at'       => (string) $t['done_at'],
				'outcome'       => (string) ( $t['outcome'] ?? '' ),
			);
			if ( 'done' === $t['status'] ) {
				$done[] = $row;
			} elseif ( $t['period'] <= sap_period_shift( $period, 1 ) ) {
				$open[] = $row;
			}
		}
		usort( $done, function ( $a, $b ) {
			return strcmp( $b['done_at'], $a['done_at'] );
		} );
		$focuses[] = array(
			'id'           => (int) $f['id'],
			'name'         => $f['name'],
			'goal'         => $f['goal'],
			'metric'       => $metric,
			'metric_label' => sap_kpi_metrics()[ $metric ] ?? $metric,
			'baseline'     => $f['kpi_baseline'],
			'target'       => $f['kpi_target'],
			'current'      => $k ? $k[ $metric ] : null,
			'progress'     => $k ? sap_focus_progress( $f, $k[ $metric ] ) : null,
			'kpis'         => $k,
			'deadline'     => $f['deadline'],
			'keywords'     => array_slice( array_values( $kws ), 0, 60 ),
			'pages'        => $pages,
			'open'         => array_slice( $open, 0, 30 ),
			'done'         => array_slice( $done, 0, 30 ),
		);
	}

	$fnames   = wp_list_pluck( $ctx, 'name', 'id' );
	$findings = array();
	foreach ( array_slice( sap_findings( $pid, array( 'status' => 'open', 'limit' => 40 ) ), 0, 40 ) as $x ) {
		if ( $x['task_id'] ) {
			continue;
		}
		$findings[] = array(
			'id'       => (int) $x['id'],
			'title'    => $x['title'],
			'detail'   => wp_trim_words( wp_strip_all_tags( (string) $x['detail'] ), 40, '…' ),
			'category' => $x['context'],
			'url'      => (string) $x['url'],
			'keyword'  => (string) $x['keyword'],
			'impact'   => (float) $x['impact'],
			'score'    => (float) $x['score'],
			'focus'    => $fnames[ $x['focus_id'] ] ?? '',
		);
		if ( count( $findings ) >= 15 ) {
			break;
		}
	}
	usort( $findings, function ( $a, $b ) {
		return $b['score'] <=> $a['score'];
	} );
	return array(
		'sokan'    => SAP_VERSION,
		'period'   => array( 'key' => $period, 'label' => sap_period_label( $period ) ),
		'team'     => array_values( $people ),
		'focuses'  => $focuses,
		'findings' => $findings,
		'scope'    => sap_client_scope( $project ),
	);
}

/**
 * The contract as the client sees it (charter): what we deliver per service and
 * phase with its progress, what the client must hand over and by when, and what
 * is out of scope. No internal notes, hours or people.
 *
 * @return array|null
 */
function sap_client_scope( $project ) {
	if ( ! function_exists( 'sap_charter' ) ) {
		return null;
	}
	$c = sap_charter( $project );
	if ( '' === (string) $c['start'] || ! $c['services'] ) {
		return null;
	}
	$map   = (array) ( $c['created']['map'] ?? array() );
	$tasks = $map ? sap_tasks_by_ids( array_values( $map ) ) : array();
	$deliv = array();
	foreach ( (array) ( $c['plan']['tasks'] ?? array() ) as $pt ) {
		if ( empty( $pt['on'] ) || 'کارفرما' === $pt['role'] ) {
			continue;
		}
		$t    = isset( $map[ $pt['id'] ] ) ? ( $tasks[ $map[ $pt['id'] ] ] ?? null ) : null;
		$k    = $pt['service'] . '|' . $pt['phase'];
		if ( ! isset( $deliv[ $k ] ) ) {
			$deliv[ $k ] = array( 'service' => $pt['service'], 'phase' => $pt['phase'], 'n' => 0, 'done' => 0, 'items' => array() );
		}
		++$deliv[ $k ]['n'];
		$done = $t && 'done' === $t['status'];
		$deliv[ $k ]['done'] += $done ? 1 : 0;
		$deliv[ $k ]['items'][] = array( 't' => $pt['title'], 'done' => $done, 'due' => $t ? (string) $t['due_date'] : sap_charter_week_due( $c, $pt['week'] ) );
	}
	$pr = sap_charter_progress( $project );
	return array(
		'start'    => $c['start'],
		'end'      => sap_charter_end( $c ),
		'months'   => (int) $c['months'],
		'goal'     => $c['goal'],
		'time_pct' => $pr['time_pct'],
		'services' => array_map( function ( $s ) {
			return array( 'name' => $s['name'], 'n' => $s['n'], 'done' => $s['done'], 'pct' => $s['pct'] );
		}, $pr['services'] ),
		'deliver'  => array_values( $deliv ),
		'client'   => $pr['client'],
		'out'      => array_values( array_filter( array_map( 'trim', preg_split( '/\n+/u', (string) $c['out'] ) ), 'strlen' ) ),
	);
}

add_action( 'rest_api_init', function () {
	$ns   = 'seoactionplan/v1';
	$perm = 'sap_rest_key_permission';
	$task = function ( WP_REST_Request $req ) {
		$t = sap_task( (int) $req['id'] );
		return $t && (int) $t['project_id'] === (int) $req['project'] ? $t : null;
	};

	// Pilot → a client request lands on the desk.
	register_rest_route( $ns, '/client/(?P<project>\d+)/request', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$j  = (array) $req->get_json_params();
			$id = sap_client_request_add( (int) $req['project'], $j );
			return is_wp_error( $id ) ? $id : array( 'ok' => true, 'id' => $id, 'desk_url' => sap_url( 'desk' ) . '#client' );
		},
	) );

	// Pilot ← team, focuses (goal, keyword map, tasks) and top findings.
	register_rest_route( $ns, '/client/(?P<project>\d+)/insights', array(
		'methods'             => 'GET',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$p = sap_project( (int) $req['project'] );
			return $p ? sap_client_insights( $p ) : new WP_Error( 'sap_project', 'پروژه یافت نشد.', array( 'status' => 404 ) );
		},
	) );

	// Pilot ← states of its tasks, the open plan and tasks ticked for approval.
	register_rest_route( $ns, '/client/(?P<project>\d+)/sync', array(
		'methods'             => 'GET',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) {
			$ids = array_filter( array_map( 'absint', explode( ',', (string) $req->get_param( 'ids' ) ) ) );
			return sap_client_sync_payload( sap_project( (int) $req['project'] ), $ids );
		},
	) );

	// Pilot → tick «نیاز به تأیید کارفرما» from the portal console.
	register_rest_route( $ns, '/client/(?P<project>\d+)/task/(?P<id>\d+)/flag', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) use ( $task ) {
			$t = $task( $req );
			if ( ! $t ) {
				return new WP_Error( 'sap_task', 'کار یافت نشد.', array( 'status' => 404 ) );
			}
			sap_task_save( array( 'needs_client' => $req->get_param( 'needs_client' ) ? 1 : 0 ), $t['id'] );
			return array( 'ok' => true );
		},
	) );

	// Pilot → the client's decision (or pending / withdrawn).
	register_rest_route( $ns, '/client/(?P<project>\d+)/task/(?P<id>\d+)/approval', array(
		'methods'             => 'POST',
		'permission_callback' => $perm,
		'callback'            => function ( WP_REST_Request $req ) use ( $task ) {
			if ( ! $task( $req ) ) {
				return new WP_Error( 'sap_task', 'کار یافت نشد.', array( 'status' => 404 ) );
			}
			$r = sap_task_client_status( (int) $req['id'], (string) $req->get_param( 'status' ), (string) $req->get_param( 'note' ), (string) $req->get_param( 'who' ) );
			return is_wp_error( $r ) ? $r : array( 'ok' => true, 'status' => $r['status'], 'client_status' => $r['client_status'] );
		},
	) );
} );
