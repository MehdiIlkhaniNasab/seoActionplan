<?php
/**
 * Alerts of the project: is anything burning right now, what it is and how to
 * put it out, and which of the emergency checks are on.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid    = $project['id'];
$view   = isset( $_GET['v'] ) ? sanitize_key( $_GET['v'] ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification
$status = array( 'open' => array( 'open' ), 'ack' => array( 'ack' ), 'muted' => array( 'muted' ), 'resolved' => array( 'resolved' ) );
$list   = sap_alerts( $pid, array( 'status' => $status[ $view ] ?? array( 'open' ), 'limit' => 200 ) );
$counts = sap_alert_counts( $pid );
$sev    = sap_alert_severities();
$rules  = sap_alert_rules();
$state  = sap_alert_state( $pid );
$bad    = $counts['critical'] + $counts['warning'];
$log    = array_slice( (array) ( $state['uptime_log'] ?? array() ), -30 );
$fails  = count( array_filter( $log, function ( $l ) {
	return ! $l[1] || $l[1] >= 500;
} ) );
$last   = end( $log );
$names  = array( 'email' => 'ایمیل', 'sms' => 'پیامک', 'tg' => 'تلگرام', 'bale' => 'بله' );
$ready  = array_intersect_key( $names, array_filter( array_combine( array_keys( $names ), array_map( 'sap_channel_ready', array_keys( $names ) ) ) ) );
$base   = sap_project_url( $pid, 'alerts' );
$home   = sap_site_base( $project );
?>
<section class="sap-panel">
	<div class="sap-alert-state<?php echo $bad ? ' is-bad' : ''; ?>">
		<div>
			<h2><?php echo esc_html( $bad ? sprintf( '%s مورد اورژانسی باز است', sap_num( $bad ) ) : 'سایت مورد اورژانسی ندارد' ); ?></h2>
			<p>فقط برای این‌ها هشدار می‌آید: باز نشدن سایت، خطای ۵۰۰، صفحه مهمی که ۴۰۴ می‌دهد، مشکل SSL و بیرون ماندن گوگل. افت ترافیک، رتبه و سرعت هشدار نمی‌شود و در گزارش خودش می‌ماند.</p>
		</div>
		<button type="button" class="sap-btn is-primary" data-sap-alerts-check="<?php echo esc_attr( $pid ); ?>"><?php echo sap_icon( 'refresh', 16 ); // phpcs:ignore ?>بررسی همین الان</button>
	</div>
	<div class="sap-alert-facts">
		<?php if ( $last ) : ?><span>آخرین بررسی <b><?php echo esc_html( sap_jdate( $last[0], 'short' ) . '، ' . sap_fa( substr( $last[0], 11, 5 ) ) ); ?></b></span><span>پاسخ سایت <b><?php echo esc_html( $fails ? sprintf( '%s خطا در %s بررسی اخیر', sap_num( $fails ), sap_num( count( $log ) ) ) : 'بدون خطا' ); ?></b></span><?php endif; ?>
		<?php if ( isset( $state['ssl_days'] ) ) : ?><span>گواهی SSL <b><?php echo esc_html( sap_num( (int) $state['ssl_days'] ) ); ?> روز اعتبار</b></span><?php endif; ?>
		<span>اعلان با <b><?php echo esc_html( $ready ? implode( '، ', $ready ) : 'هیچ کانالی' ); ?></b> <a href="<?php echo esc_url( sap_url( 'settings' ) . '#notify' ); ?>">تغییر</a></span>
	</div>
</section>

<nav class="sap-seg" aria-label="وضعیت">
	<?php foreach ( array( 'open' => 'باز', 'ack' => 'دیده‌شده', 'muted' => 'بی‌صدا', 'resolved' => 'حل‌شده' ) as $k => $l ) : ?>
		<a class="<?php echo $k === $view ? 'is-active' : ''; ?>" href="<?php echo esc_url( 'open' === $k ? $base : add_query_arg( 'v', $k, $base ) ); ?>"><?php echo esc_html( $l ); ?></a>
	<?php endforeach; ?>
</nav>

<section class="sap-panel">
	<?php if ( ! $list ) : ?>
		<div class="sap-empty sap-empty-good"><?php echo sap_icon( 'check', 32 ); // phpcs:ignore ?><p><?php echo 'open' === $view ? 'هشدار بازی نیست.' : 'موردی نیست.'; ?></p></div>
	<?php else : ?>
		<ul class="sap-alert-list">
			<?php foreach ( $list as $a ) : ?>
				<li class="sap-alert is-<?php echo esc_attr( $a['severity'] ); ?>" data-sap-alert="<?php echo esc_attr( $a['id'] ); ?>">
					<span class="sap-alert-ico"><?php echo sap_icon( 'critical' === $a['severity'] ? 'alert' : 'bell', 18 ); // phpcs:ignore ?></span>
					<div class="sap-alert-main">
						<p class="sap-alert-top">
							<span class="sap-chip is-<?php echo esc_attr( $sev[ $a['severity'] ][1] ); ?>"><?php echo esc_html( $sev[ $a['severity'] ][0] ); ?></span>
							<b><?php echo esc_html( $a['title'] ); ?></b>
						</p>
						<?php if ( '' !== $a['detail'] ) : ?><div class="sap-alert-detail"><?php echo sap_steps_html( $a['detail'], $home ); // phpcs:ignore ?></div><?php endif; ?>
						<p class="sap-alert-meta">
							<?php if ( '' !== $a['url'] ) : ?><?php echo sap_url_tag( $a['url'], 60 ); // phpcs:ignore ?><?php endif; ?>
							<span><?php echo esc_html( $rules[ $a['rule'] ][0] ?? $a['rule'] ); ?></span>
							<span>اولین بار: <?php echo esc_html( sap_jdate( $a['first_seen'], 'short' ) . ' ' . substr( $a['first_seen'], 11, 5 ) ); ?></span>
							<?php if ( $a['last_seen'] !== $a['first_seen'] ) : ?><span>آخرین بررسی: <?php echo esc_html( sap_jdate( $a['last_seen'], 'short' ) ); ?></span><?php endif; ?>
							<?php if ( $a['notify_count'] ) : ?><span>اعلان: <?php echo esc_html( sap_num( $a['notify_count'] ) ); ?> بار</span><?php endif; ?>
							<?php if ( $a['task_id'] ) : ?><a href="<?php echo esc_url( sap_project_url( $pid, 'plan', array( 'task' => $a['task_id'] ) ) ); ?>">کار اکشن پلن ←</a><?php endif; ?>
						</p>
					</div>
					<div class="sap-alert-acts">
						<?php if ( 'resolved' === $a['status'] || 'muted' === $a['status'] ) : ?>
							<button type="button" class="sap-btn is-small is-ghost" data-sap-alert-do="open">باز کردن</button>
						<?php else : ?>
							<?php if ( ! $a['task_id'] ) : ?><button type="button" class="sap-btn is-small is-soft" data-sap-alert-do="task">افزودن به اکشن پلن</button><?php endif; ?>
							<?php if ( 'open' === $a['status'] ) : ?><button type="button" class="sap-btn is-small is-ghost" data-sap-alert-do="ack">دیدم</button><?php endif; ?>
							<button type="button" class="sap-btn is-small is-ghost is-good" data-sap-alert-do="resolve">✓ حل شد</button>
							<button type="button" class="sap-btn is-small is-ghost" data-sap-alert-do="mute" title="۷ روز اعلان نده">بی‌صدا</button>
						<?php endif; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>

<details class="sap-panel sap-alert-rules">
	<summary><h2>چه چیزهایی بررسی شود؟</h2></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php sap_form_fields( 'sap_alert_rules', array( 'project_id' => $pid ) ); ?>
		<?php foreach ( $rules as $rk => $r ) : ?>
			<?php $cfg = sap_alert_rule_cfg( $project, $rk ); ?>
			<div class="sap-alert-rule">
				<label class="sap-check"><input type="checkbox" name="rules[<?php echo esc_attr( $rk ); ?>][on]" value="1" <?php checked( ! empty( $cfg['on'] ) ); ?>> <b><?php echo esc_html( $r[0] ); ?></b></label>
				<p><?php echo esc_html( $r[1] ); ?></p>
				<?php if ( isset( $cfg['hourly'] ) ) : ?>
					<label class="sap-check sap-alert-opt"><input type="checkbox" name="rules[<?php echo esc_attr( $rk ); ?>][hourly]" value="1" <?php checked( ! empty( $cfg['hourly'] ) ); ?>> هر ساعت بررسی شود (بدون این گزینه، روزی یک بار)</label>
				<?php endif; ?>
				<?php if ( isset( $cfg['days'] ) ) : ?>
					<label class="sap-alert-opt">چند روز قبل از انقضا خبر بده <input type="number" min="1" max="30" name="rules[<?php echo esc_attr( $rk ); ?>][days]" value="<?php echo esc_attr( $cfg['days'] ); ?>"></label>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<button class="sap-btn is-primary" type="submit">ذخیره</button>
	</form>
</details>
