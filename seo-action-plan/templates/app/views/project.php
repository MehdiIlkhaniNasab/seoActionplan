<?php
/**
 * Project screen: header, sync panel, tabs.
 *
 * @package SeoActionPlan
 * @var array  $project
 * @var string $tab
 * @var array  $tabs
 */

defined( 'ABSPATH' ) || exit;

$log = (array) ( $project['options']['sync_log'] ?? array() );
?>
<header class="sap-head">
	<div>
		<p class="sap-eyebrow"><a href="<?php echo esc_url( sap_url() ); ?>">داشبورد</a> / <span dir="ltr"><?php echo esc_html( sap_project_domain( $project ) ); ?></span></p>
		<h1><?php echo esc_html( $project['name'] ); ?></h1>
		<p class="sap-muted">
			<?php
			$last = $project['options']['last_sync'] ?? '';
			if ( ! sap_project_is_seo( $project ) ) {
				$st0 = sap_project_task_stats( $project['id'] );
				echo esc_html( sprintf( '%s کار · %s انجام شده', sap_num( $st0['all'] ), sap_num( $st0['done'] ) ) );
			} else {
				echo $last ? 'آخرین تحلیل: ' . esc_html( sap_jdate( $last ) . ' ' . sap_fa( substr( $last, 11, 5 ) ) ) : 'هنوز تحلیل نشده';
			}
			?>
		</p>
	</div>
	<?php if ( sap_project_is_seo( $project ) ) : ?>
	<div class="sap-actions">
		<div class="sap-mode" title="حالت ساده فقط بخش‌های روزمره را نشان می‌دهد">
			<a class="<?php echo 'simple' === sap_ui_mode() ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'sap_mode', 'simple' ) ); ?>">ساده</a>
			<a class="<?php echo 'pro' === sap_ui_mode() ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'sap_mode', 'pro' ) ); ?>">حرفه‌ای</a>
		</div>
		<button type="button" class="sap-btn is-primary" data-sap-sync="<?php echo esc_attr( $project['id'] ); ?>"><?php echo sap_icon( 'spark' ); // phpcs:ignore ?>تحلیل کامل</button>
		<button type="button" class="sap-btn" data-sap-sync="<?php echo esc_attr( $project['id'] ); ?>" data-force="1" title="داده‌های سئو سیگنال را هم با وجود کش تازه دوباره می‌گیرد (مصرف سهمیه)"><?php echo sap_icon( 'refresh' ); // phpcs:ignore ?>بدون کش</button>
	</div>
	<?php else : ?>
	<div class="sap-actions">
		<span class="sap-chip is-info" title="این پروژه سئو نیست؛ فقط مدیریت کار و گزارش">🧩 پروژه اجرایی · <?php echo esc_html( sap_ops_types()[ $project['options']['ops_type'] ?? 'other' ] ?? '' ); ?></span>
		<a class="sap-btn" href="<?php echo esc_url( sap_project_url( $project['id'], 'report' ) ); ?>"><?php echo sap_icon( 'log' ); // phpcs:ignore ?>گزارش پروژه</a>
	</div>
	<?php endif; ?>
</header>

<?php if ( sap_project_is_seo( $project ) ) : ?>
<section class="sap-panel sap-sync" data-sap-sync-panel hidden>
	<header class="sap-sync-head">
		<div>
			<h2>تحلیل کامل</h2>
			<p data-sap-sync-now>هر مرحله روی نتیجه مرحله قبل ساخته می‌شود.</p>
		</div>
		<b data-sap-sync-pct aria-live="polite"></b>
	</header>
	<div class="sap-sync-track" aria-hidden="true"><i data-sap-sync-bar></i></div>

	<ul class="sap-prereq">
		<?php foreach ( sap_analysis_prereqs( $project ) as $pr ) : ?>
			<li class="<?php echo $pr['ok'] ? ( $pr['warn'] ? 'is-warn' : 'is-ok' ) : 'is-miss'; ?>">
				<b><?php echo esc_html( $pr['label'] ); ?></b><small><?php echo esc_html( $pr['note'] ); ?></small>
				<?php if ( $pr['link'] && ( ! $pr['ok'] || $pr['warn'] ) ) : ?><a href="<?php echo esc_url( $pr['link'] ); ?>"><?php echo esc_html( array( 'crawl' => 'اجرای خزش', 'keymap' => 'باز کردن نقشه' )[ $pr['key'] ] ?? 'اتصال' ); ?></a><?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<label class="sap-check sap-sync-ask"><input type="checkbox" data-sap-sync-ask checked> قبل از مصرف سهمیه سئو سیگنال از من بپرس</label>

	<?php foreach ( sap_sync_phases() as $phase ) : ?>
		<details class="sap-phase" data-sap-phase>
			<summary><span class="sap-phase-dot" aria-hidden="true"></span><b><?php echo esc_html( $phase[0] ); ?></b><small><?php echo esc_html( $phase[1] ); ?></small><em data-sap-phase-n><?php echo esc_html( sap_num( count( $phase[2] ) ) ); ?> مرحله</em></summary>
			<ol>
				<?php foreach ( $phase[2] as $id => $label ) : ?>
					<?php $l = $log[ $id ] ?? null; ?>
					<li data-step="<?php echo esc_attr( $id ); ?>"<?php echo in_array( $id, sap_ss_ask_steps(), true ) ? ' data-ask="1"' : ''; ?>>
						<span class="sap-step-dot"></span><b><?php echo esc_html( $label ); ?></b><small data-msg><?php echo $l ? esc_html( sap_jdate( $l['at'], 'short' ) . ': ' . $l['msg'] ) : ''; ?></small>
					</li>
				<?php endforeach; ?>
			</ol>
		</details>
	<?php endforeach; ?>

	<div class="sap-sync-foot" data-sap-sync-done hidden>
		<a class="sap-btn is-primary" href="<?php echo esc_url( sap_project_url( $project['id'], 'updates' ) ); ?>">دیدن استراتژی آپدیت</a>
		<a class="sap-btn is-soft" href="<?php echo esc_url( sap_project_url( $project['id'], 'technical' ) ); ?>">مشکلات فنی</a>
		<a class="sap-btn is-soft" href="<?php echo esc_url( sap_project_url( $project['id'] ) ); ?>">برنامه ماه</a>
	</div>
</section>

<?php endif; ?>
<?php $ac = sap_alert_counts( $project['id'] ); ?>
<?php if ( $ac['critical'] && 'alerts' !== $tab && sap_project_is_seo( $project ) ) : ?>
	<a class="sap-alertbar" href="<?php echo esc_url( sap_project_url( $project['id'], 'alerts' ) ); ?>"><?php echo sap_icon( 'bell', 16 ); // phpcs:ignore ?><b><?php echo esc_html( sap_num( $ac['critical'] ) ); ?> هشدار بحرانی باز</b><span><?php echo esc_html( sap_alerts( $project['id'], array( 'status' => 'open', 'severity' => 'critical', 'limit' => 1 ) )[0]['title'] ?? '' ); ?></span><em>مشاهده ←</em></a>
<?php endif; ?>
<?php
$cur_group = sap_tab_group( $tab );
$all_tabs  = sap_project_tabs_all();
?>
<nav class="sap-tabs is-groups">
	<?php foreach ( sap_project_groups_for( $project ) as $g => $def ) : ?>
		<?php
		$subs = array_values( array_filter( $def[2], function ( $k ) use ( $tabs ) {
			return isset( $tabs[ $k ] );
		} ) );
		if ( ! $subs ) {
			continue;
		}
		?>
		<?php $pending = in_array( $g, array( 'technical', 'offpage' ), true ) ? count( sap_proposals( $project['id'], $g, array( 'limit' => 500 ) ) ) : 0; ?>
		<?php
		if ( 'home' === $g ) {
			$ac      = sap_alert_counts( $project['id'] );
			$pending = $ac['critical'] + $ac['warning'];
		}
		?>
		<a class="<?php echo $g === $cur_group ? 'is-active' : ''; ?>" href="<?php echo esc_url( sap_project_url( $project['id'], $g === $cur_group ? $tab : $subs[0] ) ); ?>"><?php echo sap_icon( $def[1], 16 ); // phpcs:ignore ?><?php echo esc_html( $def[0] ); ?><?php echo $pending ? '<em class="sap-tab-count" title="' . ( 'home' === $g ? 'هشدار باز' : 'مورد باز' ) . '">' . esc_html( sap_num( $pending ) ) . '</em>' : ''; // phpcs:ignore ?></a>
	<?php endforeach; ?>
	<a class="sap-tab-gear <?php echo 'settings' === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( sap_project_url( $project['id'], 'settings' ) ); ?>" title="تنظیمات پروژه"><?php echo sap_icon( 'settings', 16 ); // phpcs:ignore ?><span>تنظیمات</span></a>
</nav>
<?php
$group_def = sap_project_groups_for( $project )[ $cur_group ] ?? null;
$subs      = $group_def ? array_values( array_filter( $group_def[2], function ( $k ) use ( $tabs, $tab ) {
	return isset( $tabs[ $k ] ) || $k === $tab;
} ) ) : array();
?>
<?php if ( count( $subs ) > 1 ) : ?>
	<nav class="sap-subtabs">
		<?php foreach ( $subs as $k ) : ?>
			<a class="<?php echo $k === $tab ? 'is-active' : ''; ?>" href="<?php echo esc_url( sap_project_url( $project['id'], $k ) ); ?>"><?php echo sap_icon( $all_tabs[ $k ][1], 14 ); // phpcs:ignore ?><?php echo esc_html( 'plan' === $k && ! sap_project_is_seo( $project ) ? 'کارها' : $all_tabs[ $k ][0] ); ?></a>
		<?php endforeach; ?>
	</nav>
<?php endif; ?>

<?php sap_view( 'project-' . $tab, array( 'project' => $project ) ); ?>
