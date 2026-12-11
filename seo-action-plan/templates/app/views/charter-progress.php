<?php
/**
 * Where the contracted work stands (charter): time gone against work done per
 * service, risks, and what the client still owes. Shown on the charter tab, the
 * project overview and the project manager's projects page.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$c = sap_charter( $project );
if ( empty( $c['created']['map'] ) ) {
	return;
}
$pr = sap_charter_progress( $project );
?>
<section class="sap-panel sap-charter-prog">
	<header class="sap-charter-prog-head">
		<h2>پیشرفت قرارداد</h2>
		<span class="sap-muted sap-small"><?php echo esc_html( sap_jdate( $c['start'], 'short' ) . ' تا ' . sap_jdate( $pr['end'], 'short' ) ); ?></span>
	</header>
	<div class="sap-charter-time"><span>زمان گذشته</span><i style="--p:<?php echo esc_attr( $pr['time_pct'] ); ?>%"></i><b><?php echo esc_html( sap_num( $pr['time_pct'] ) ); ?>٪</b></div>
	<?php foreach ( $pr['services'] as $s ) : ?>
		<div class="sap-charter-svc<?php echo $s['pct'] + 15 < $pr['time_pct'] ? ' is-behind' : ''; ?>">
			<span><?php echo esc_html( $s['name'] ); ?></span>
			<i style="--p:<?php echo esc_attr( $s['pct'] ); ?>%"></i>
			<b><?php echo esc_html( sap_num( $s['pct'] ) ); ?>٪</b>
			<small><?php echo esc_html( sprintf( '%s از %s کار', sap_num( $s['done'] ), sap_num( $s['n'] ) ) . ( $s['late'] ? ' · ' . sap_num( $s['late'] ) . ' عقب‌افتاده' : '' ) ); ?></small>
		</div>
	<?php endforeach; ?>
	<?php foreach ( $pr['risk'] as $r ) : ?><p class="sap-alert is-warn sap-small"><?php echo esc_html( $r ); ?></p><?php endforeach; ?>
	<?php $owe = array_filter( $pr['client'], function ( $x ) { return ! $x['done']; } ); ?>
	<?php if ( $owe ) : ?>
		<details class="sap-charter-owe"><summary>کارفرما باید تحویل بدهد (<?php echo esc_html( sap_num( count( $owe ) ) ); ?>)</summary>
			<ul><?php foreach ( $owe as $x ) : ?><li><?php echo esc_html( $x['t'] ); ?><?php if ( $x['due'] ) : ?> <small class="<?php echo $x['due'] < current_time( 'Y-m-d' ) ? 'is-bad' : 'sap-muted'; ?>"><?php echo esc_html( 'تا ' . sap_jdate( $x['due'], 'day' ) ); ?></small><?php endif; ?></li><?php endforeach; ?></ul>
		</details>
	<?php endif; ?>
</section>
