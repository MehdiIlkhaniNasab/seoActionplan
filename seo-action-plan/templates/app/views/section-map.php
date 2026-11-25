<?php
/**
 * Overview › mind map of the project's sections: the project in the middle, a
 * branch per section with its progress, and its tasks as leaves (open first,
 * done ticked). This month by default; «همه ماه‌ها» for the whole project.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid    = $project['id'];
$secs   = sap_sections( $project );
$all    = isset( $_GET['mm'] ) && 'all' === $_GET['mm']; // phpcs:ignore WordPress.Security.NonceVerification
$period = sap_period_current( $pid );
$nodes  = sap_section_map( $project, $all ? '' : $period );
$done   = array_sum( array_column( $nodes, 'done' ) );
$total  = $done + array_sum( array_column( $nodes, 'open' ) );
$plan   = sap_project_url( $pid, 'plan', $all ? array( 'period' => 'all' ) : array() );
$base   = sap_project_url( $pid );
$today  = current_time( 'Y-m-d' );
$max    = 7;
?>
<section class="sap-panel sap-mm-panel" id="sections-map">
	<header class="sap-mm-head">
		<div>
			<h2>نقشه بخش‌های پروژه</h2>
			<p class="sap-muted sap-small"><?php echo $secs ? 'کارهای هر بخش، انجام‌شده و باقی‌مانده' : 'برای پروژه بخش تعریف کنید (مثلاً طراحی سایت، ترب، باسلام) تا کارها زیر هر بخش دیده شوند.'; ?></p>
		</div>
		<nav class="sap-seg-mini" aria-label="بازه">
			<a class="<?php echo $all ? '' : 'is-active'; ?>" href="<?php echo esc_url( $base . '#sections-map' ); ?>"><?php echo esc_html( sap_period_label( $period ) ); ?></a>
			<a class="<?php echo $all ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'mm', 'all', $base ) . '#sections-map' ); ?>">همه ماه‌ها</a>
		</nav>
	</header>

	<?php if ( ! $total ) : ?>
		<p class="sap-muted">در این بازه کاری نیست. <a href="<?php echo esc_url( sap_project_url( $pid, 'plan' ) . '#capture' ); ?>">ثبت کار جدید</a><?php echo $secs ? '' : ' · <a href="' . esc_url( sap_project_url( $pid, 'plan' ) ) . '">تعریف بخش‌ها در اکشن پلن</a>'; ?></p>
	<?php else : ?>
		<div class="sap-mm" role="tree" aria-label="بخش‌ها و کارها">
			<div class="sap-mm-root" role="treeitem" aria-expanded="true">
				<b><?php echo esc_html( $project['name'] ); ?></b>
				<span><?php echo esc_html( sprintf( '%s از %s کار انجام شد', sap_num( $done ), sap_num( $total ) ) ); ?></span>
				<i class="sap-mm-bar"><i style="width:<?php echo esc_attr( $total ? round( 100 * $done / $total ) : 0 ); ?>%"></i></i>
			</div>
			<ul class="sap-mm-branches" role="group">
				<?php foreach ( $nodes as $n ) : ?>
					<?php $cnt = $n['done'] + $n['open']; $pct = $cnt ? round( 100 * $n['done'] / $cnt ) : 0; ?>
					<li class="sap-mm-branch" style="--c:<?php echo esc_attr( $n['color'] ); ?>" role="treeitem" aria-expanded="true">
						<a class="sap-mm-sec<?php echo $cnt && $n['done'] === $cnt ? ' is-complete' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'section', '' === $n['key'] ? 'none' : $n['key'], $plan ) ); ?>">
							<b><?php echo esc_html( $n['name'] ); ?></b>
							<span><?php echo $cnt ? esc_html( sprintf( '%s انجام · %s مانده', sap_num( $n['done'] ), sap_num( $n['open'] ) ) ) : 'کاری ندارد'; ?></span>
							<i class="sap-mm-bar"><i style="width:<?php echo esc_attr( $pct ); ?>%"></i></i>
						</a>
						<?php if ( $n['tasks'] ) : ?>
							<ul class="sap-mm-leaves" role="group">
								<?php foreach ( array_slice( $n['tasks'], 0, $max ) as $t ) : ?>
									<?php
									$is_done = 'done' === $t['status'];
									$late    = ! $is_done && $t['due_date'] && $t['due_date'] < $today;
									$state   = $is_done ? 'is-done' : ( $late ? 'is-late' : ( in_array( $t['status'], array( 'doing', 'review' ), true ) ? 'is-doing' : ( 'waiting' === $t['status'] ? 'is-waiting' : '' ) ) );
									?>
									<li class="sap-mm-leaf <?php echo esc_attr( $state ); ?>" role="treeitem">
										<a href="<?php echo esc_url( sap_project_url( $pid, 'plan', array( 'task' => $t['id'] ) ) ); ?>" title="<?php echo esc_attr( $t['title'] . ' — ' . ( sap_task_statuses()[ $t['status'] ] ?? '' ) . ( $t['due_date'] ? ' · ' . sap_jdate( $t['due_date'], 'day' ) : '' ) ); ?>">
											<i aria-hidden="true"><?php echo $is_done ? '✓' : ''; ?></i><span><?php echo esc_html( $t['title'] ); ?></span><?php if ( $late ) : ?><em>عقب‌افتاده</em><?php endif; ?>
										</a>
									</li>
								<?php endforeach; ?>
								<?php if ( count( $n['tasks'] ) > $max ) : ?>
									<li class="sap-mm-leaf is-more"><a href="<?php echo esc_url( add_query_arg( 'section', '' === $n['key'] ? 'none' : $n['key'], $plan ) ); ?>">+ <?php echo esc_html( sap_num( count( $n['tasks'] ) - $max ) ); ?> کار دیگر</a></li>
								<?php endif; ?>
							</ul>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<p class="sap-mm-legend sap-small"><span class="is-done">انجام شد</span><span class="is-doing">در حال انجام</span><span class="is-waiting">در انتظار</span><span class="is-late">عقب‌افتاده</span><span>اقدام بعدی</span></p>
	<?php endif; ?>
</section>
