<?php
/**
 * Where the contracted work stands (charter): time gone, work done per checklist
 * and per month, risks, and what the client still owes. Shown on the charter tab, the
 * project overview and the project manager's projects page.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$c = sap_charter( $project );
if ( ! $c['made'] ) {
	return;
}
$pr = sap_charter_progress( $project );
if ( ! $pr['services'] ) {
	return;
}
?>
<section class="sap-panel sap-charter-prog">
	<header class="sap-charter-prog-head">
		<h2>پیشرفت قرارداد</h2>
		<?php if ( '' !== (string) $c['start'] ) : ?><span class="sap-muted sap-small"><?php echo esc_html( sap_jdate( $c['start'], 'short' ) . ' تا ' . sap_jdate( $pr['end'], 'short' ) ); ?></span><?php endif; ?>
	</header>
	<?php if ( '' !== (string) $c['start'] ) : ?><div class="sap-charter-time"><span>زمان گذشته</span><i style="--p:<?php echo esc_attr( $pr['time_pct'] ); ?>%"></i><b><?php echo esc_html( sap_num( $pr['time_pct'] ) ); ?>٪</b></div><?php endif; ?>
	<?php foreach ( $pr['services'] as $s ) : ?>
		<div class="sap-charter-svc<?php echo $s['late'] ? ' is-behind' : ''; ?>">
			<span><?php echo esc_html( $s['name'] ); ?></span>
			<i style="--p:<?php echo esc_attr( $s['pct'] ); ?>%"></i>
			<b><?php echo esc_html( sap_num( $s['pct'] ) ); ?>٪</b>
			<small><?php echo esc_html( sprintf( '%s از %s کار', sap_num( $s['done'] ), sap_num( $s['n'] ) ) . ( $s['late'] ? '، ' . sap_num( $s['late'] ) . ' عقب‌افتاده' : '' ) ); ?></small>
		</div>
	<?php endforeach; ?>
	<?php if ( $pr['months'] ) : ?>
		<div class="sap-cl">
			<h3>ماه به ماه</h3>
			<?php
			$now = sap_period_current( (int) $project['id'] );
			foreach ( $pr['months'] as $r ) :
				$state = 100 === (int) $r['pct'] ? 'is-done' : ( $r['late'] ? 'is-late' : ( $r['done'] ? 'is-run' : '' ) );
				?>
				<details class="sap-cl-row <?php echo esc_attr( $state ); ?>">
					<summary>
						<span class="sap-cl-name"><?php echo esc_html( '' !== $r['period'] ? sap_period_label( $r['period'] ) : 'بدون ماه' ); ?><?php if ( $r['period'] === $now ) : ?> <small>ماه جاری</small><?php endif; ?></span>
						<i style="--p:<?php echo esc_attr( $r['pct'] ); ?>%"></i>
						<b><?php echo esc_html( sap_num( $r['done'] ) . '/' . sap_num( $r['n'] ) ); ?></b>
					</summary>
					<?php if ( $r['open'] ) : ?>
						<ul>
							<?php foreach ( $r['open'] as $o ) : ?>
								<li<?php echo $o['late'] ? ' class="is-bad"' : ''; ?>><?php echo esc_html( $o['t'] ); ?><?php if ( $o['due'] ) : ?> <small><?php echo esc_html( sap_jdate( $o['due'], 'day' ) ); ?></small><?php endif; ?></li>
							<?php endforeach; ?>
							<?php if ( $r['more'] ) : ?><li class="sap-muted"><?php echo esc_html( sap_num( $r['more'] ) . ' کار دیگر' ); ?></li><?php endif; ?>
						</ul>
					<?php else : ?>
						<p class="sap-small sap-muted">همه کارهای این ماه انجام شده.</p>
					<?php endif; ?>
				</details>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
	<?php foreach ( $pr['risk'] as $r ) : ?><p class="sap-alert is-warn sap-small"><?php echo esc_html( $r ); ?></p><?php endforeach; ?>
	<?php $owe = array_filter( $pr['client'], function ( $x ) { return ! $x['done']; } ); ?>
	<?php if ( $owe ) : ?>
		<details class="sap-charter-owe"><summary>کارفرما باید تحویل بدهد (<?php echo esc_html( sap_num( count( $owe ) ) ); ?>)</summary>
			<ul><?php foreach ( $owe as $x ) : ?><li><?php echo esc_html( $x['t'] ); ?><?php if ( $x['due'] ) : ?> <small class="<?php echo $x['due'] < current_time( 'Y-m-d' ) ? 'is-bad' : 'sap-muted'; ?>"><?php echo esc_html( 'تا ' . sap_jdate( $x['due'], 'day' ) ); ?></small><?php endif; ?></li><?php endforeach; ?></ul>
		</details>
	<?php endif; ?>
</section>
