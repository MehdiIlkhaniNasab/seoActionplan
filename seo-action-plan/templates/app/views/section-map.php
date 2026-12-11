<?php
/**
 * Overview › graph of the project's sections. The project sits in the middle;
 * each section is a node whose ring shows its work at a glance (done, in
 * progress, waiting, late, not started) and whose dots are its tasks. Below,
 * the tasks of the picked section in three lanes: in progress, to do, done.
 * Drawn on the server as one SVG — no chart library, nothing heavy to load.
 *
 * @package SeoActionPlan
 * @var array         $project
 * @var callable|null $keep     Only these tasks (a project manager's own).
 * @var callable|null $task_url Link of a task (default: the action plan).
 * @var string        $base     Page URL for the month switch (default: overview).
 */

defined( 'ABSPATH' ) || exit;

$pid      = $project['id'];
$secs     = sap_sections( $project );
$all      = isset( $_GET['mm'] ) && 'all' === $_GET['mm']; // phpcs:ignore WordPress.Security.NonceVerification
$period   = sap_period_current( $pid );
$nodes    = sap_section_map( $project, $all ? '' : $period, $keep ?? null );
$base     = isset( $base ) && $base ? $base : sap_project_url( $pid );
$task_url = isset( $task_url ) && $task_url ? $task_url : function ( $t ) use ( $pid ) {
	return sap_project_url( $pid, 'plan', array( 'task' => $t['id'] ) );
};
$today    = current_time( 'Y-m-d' );
$state    = function ( $t ) use ( $today ) {
	if ( 'done' === $t['status'] ) {
		return 'done';
	}
	if ( $t['due_date'] && $t['due_date'] < $today ) {
		return 'late';
	}
	if ( in_array( $t['status'], array( 'doing', 'review' ), true ) ) {
		return 'doing';
	}
	return 'waiting' === $t['status'] ? 'waiting' : 'todo';
};
$colors   = array( 'done' => '#0F8A4B', 'doing' => '#2563EB', 'waiting' => '#D97706', 'late' => '#DC3B3B', 'todo' => '#CBD5E1' );
$labels   = array( 'done' => 'انجام شد', 'doing' => 'در حال انجام', 'waiting' => 'در انتظار', 'late' => 'عقب‌افتاده', 'todo' => 'شروع نشده' );
$total    = 0;
$done_all = 0;
foreach ( $nodes as &$n ) {
	$n['by'] = array_fill_keys( array_keys( $colors ), 0 );
	foreach ( $n['tasks'] as $t ) {
		++$n['by'][ $state( $t ) ];
	}
	$total    += count( $n['tasks'] );
	$done_all += $n['by']['done'];
}
unset( $n );
// Geometry.
$W  = 960;
$H  = 580;
$cx = $W / 2;
$cy = $H / 2;
$k  = count( $nodes );
$R1 = $k <= 1 ? 230 : ( $k <= 3 ? 205 : 215 );
$f  = function ( $v ) {
	return round( $v, 1 );
};
$ring = function ( $x, $y, $r, $by, $sw ) use ( $colors, $f ) {
	$sum = array_sum( $by );
	$c   = 2 * M_PI * $r;
	$out = '<circle cx="' . $f( $x ) . '" cy="' . $f( $y ) . '" r="' . $r . '" fill="none" stroke="#EEF2F7" stroke-width="' . $sw . '"/>';
	if ( ! $sum ) {
		return $out;
	}
	$off = 0;
	foreach ( $by as $s => $v ) {
		if ( ! $v ) {
			continue;
		}
		$len  = $c * $v / $sum;
		$out .= '<circle cx="' . $f( $x ) . '" cy="' . $f( $y ) . '" r="' . $r . '" fill="none" stroke="' . $colors[ $s ] . '" stroke-width="' . $sw . '" stroke-dasharray="' . $f( max( 0, $len - 1.5 ) ) . ' ' . $f( $c ) . '" stroke-dashoffset="' . $f( -$off ) . '" transform="rotate(-90 ' . $f( $x ) . ' ' . $f( $y ) . ')"/>';
		$off += $len;
	}
	return $out;
};
?>
<section class="sap-panel sap-mm-panel" id="sections-map" data-sap-graph>
	<header class="sap-mm-head">
		<div>
			<h2>نقشه بخش‌های پروژه</h2>
			<p class="sap-muted sap-small"><?php echo $secs ? 'هر دایره یک بخش است؛ حلقه‌اش وضعیت کارها و نقطه‌ها خود کارها. روی بخش بزنید تا کارهایش را ببینید.' : 'برای پروژه بخش تعریف کنید (مثلاً طراحی سایت، ترب، باسلام) تا کارهای هر بخش جدا دیده شود.'; ?></p>
		</div>
		<nav class="sap-seg-mini" aria-label="بازه">
			<a class="<?php echo $all ? '' : 'is-active'; ?>" href="<?php echo esc_url( remove_query_arg( 'mm', $base ) . '#sections-map' ); ?>"><?php echo esc_html( sap_period_label( $period ) ); ?></a>
			<a class="<?php echo $all ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'mm', 'all', $base ) . '#sections-map' ); ?>">همه ماه‌ها</a>
		</nav>
	</header>

	<?php if ( ! $total ) : ?>
		<p class="sap-muted">در این بازه کاری نیست.</p>
	<?php else : ?>
		<div class="sap-graph-wrap">
			<svg class="sap-graph" viewBox="0 0 <?php echo (int) $W; ?> <?php echo (int) $H; ?>" role="img" aria-label="<?php echo esc_attr( sprintf( 'نقشه بخش‌ها: %s از %s کار انجام شده', sap_num( $done_all ), sap_num( $total ) ) ); ?>">
				<?php
				$pos = array();
				foreach ( $nodes as $i => $n ) {
					$a         = $k <= 1 ? M_PI : -M_PI / 2 + 2 * M_PI * $i / $k;
					$cnt       = count( $n['tasks'] );
					$r         = (int) round( 30 + min( 14, sqrt( $cnt ) * 3.5 ) );
					$pos[ $i ] = array( $cx + $R1 * cos( $a ), $cy + $R1 * sin( $a ), $a, $r );
				}
				// Edges first, under the nodes; thicker for sections with more work.
				foreach ( $nodes as $i => $n ) {
					list( $x, $y ) = $pos[ $i ];
					$mx = ( $cx + $x ) / 2 + ( $y - $cy ) * 0.12;
					$my = ( $cy + $y ) / 2 - ( $x - $cx ) * 0.12;
					echo '<path class="sap-g-edge" data-sec="' . esc_attr( $n['key'] ?: 'none' ) . '" d="M' . $f( $cx ) . ' ' . $f( $cy ) . ' Q' . $f( $mx ) . ' ' . $f( $my ) . ' ' . $f( $x ) . ' ' . $f( $y ) . '" stroke="' . esc_attr( $n['color'] ) . '" stroke-width="' . $f( 2 + min( 5, count( $n['tasks'] ) / 4 ) ) . '"/>'; // phpcs:ignore
				}
				// Center: the project and its overall progress.
				$pc = $total ? $done_all / $total : 0;
				echo '<g class="sap-g-center">';
				echo '<circle cx="' . $f( $cx ) . '" cy="' . $f( $cy ) . '" r="70" class="sap-g-core"/>'; // phpcs:ignore
				echo '<circle cx="' . $f( $cx ) . '" cy="' . $f( $cy ) . '" r="78" fill="none" stroke="#E2E8F0" stroke-width="6"/>'; // phpcs:ignore
				echo '<circle cx="' . $f( $cx ) . '" cy="' . $f( $cy ) . '" r="78" fill="none" stroke="#0F8A4B" stroke-width="6" stroke-linecap="round" stroke-dasharray="' . $f( 2 * M_PI * 78 * $pc ) . ' 999" transform="rotate(-90 ' . $f( $cx ) . ' ' . $f( $cy ) . ')"/>'; // phpcs:ignore
				echo '<text x="' . $f( $cx ) . '" y="' . $f( $cy - 8 ) . '" class="sap-g-title">' . esc_html( mb_strimwidth( $project['name'], 0, 18, '…' ) ) . '</text>';
				echo '<text x="' . $f( $cx ) . '" y="' . $f( $cy + 18 ) . '" class="sap-g-sub">' . esc_html( sap_num( (int) round( 100 * $pc ) ) . '٪ · ' . sap_num( $done_all ) . ' از ' . sap_num( $total ) ) . '</text>';
				echo '</g>';
				// Sections: ring of states, count inside, name toward the center, task dots outside.
				foreach ( $nodes as $i => $n ) {
					list( $x, $y, $a, $r ) = $pos[ $i ];
					$key = $n['key'] ?: 'none';
					$cnt = count( $n['tasks'] );
					echo '<g class="sap-g-node" data-sec="' . esc_attr( $key ) . '" tabindex="0" role="button" aria-label="' . esc_attr( $n['name'] . ': ' . sap_num( $n['by']['done'] ) . ' انجام، ' . sap_num( $cnt - $n['by']['done'] ) . ' مانده' ) . '">';
					echo '<circle cx="' . $f( $x ) . '" cy="' . $f( $y ) . '" r="' . ( $r - 5 ) . '" fill="#fff" stroke="' . esc_attr( $n['color'] ) . '" stroke-width="1.5" class="sap-g-disc"/>'; // phpcs:ignore
					echo $ring( $x, $y, $r, $n['by'], 8 ); // phpcs:ignore
					echo '<text x="' . $f( $x ) . '" y="' . $f( $y + 1 ) . '" class="sap-g-count">' . esc_html( sap_num( $n['by']['done'] ) . '/' . sap_num( $cnt ) ) . '</text>';
					$lo = $r + 20 + abs( cos( $a ) ) * 30; // Sideways names need more room than names above / below.
					$lx = $x - cos( $a ) * $lo;
					$ly = $y - sin( $a ) * ( $r + 20 ) + 4;
					echo '<text x="' . $f( $lx ) . '" y="' . $f( $ly ) . '" class="sap-g-name" fill="' . esc_attr( $n['color'] ) . '">' . esc_html( mb_strimwidth( $n['name'], 0, 20, '…' ) ) . '</text>';
					// Task dots on two arcs facing outward.
					foreach ( array_slice( $n['tasks'], 0, 18 ) as $j => $t ) {
						$ringn = $j < 9 ? 0 : 1;
						$m     = $ringn ? $j - 9 : $j;
						$step  = $ringn ? 0.27 : 0.33;
						$cntr  = min( 9, $ringn ? max( 0, min( 18, count( $n['tasks'] ) ) - 9 ) : min( 9, count( $n['tasks'] ) ) );
						$ang   = $a + ( $m - ( $cntr - 1 ) / 2 ) * $step;
						$dist  = $r + ( $ringn ? 46 : 26 );
						$st    = $state( $t );
						echo '<a href="' . esc_url( $task_url( $t ) ) . '" class="sap-g-dot is-' . $st . '"><circle cx="' . $f( $x + cos( $ang ) * $dist ) . '" cy="' . $f( $y + sin( $ang ) * $dist ) . '" r="6.5" fill="' . $colors[ $st ] . '"><title>' . esc_html( $t['title'] . ' — ' . $labels[ $st ] . ( $t['due_date'] ? ' · ' . sap_jdate( $t['due_date'], 'day' ) : '' ) ) . '</title></circle></a>'; // phpcs:ignore
					}
					if ( count( $n['tasks'] ) > 18 ) {
						$ox = $x + cos( $a ) * ( $r + 68 );
						$oy = $y + sin( $a ) * ( $r + 68 ) + 4;
						echo '<text x="' . $f( $ox ) . '" y="' . $f( $oy ) . '" class="sap-g-more">+' . esc_html( sap_num( count( $n['tasks'] ) - 18 ) ) . '</text>';
					}
					echo '</g>';
				}
				?>
			</svg>
		</div>
		<p class="sap-mm-legend sap-small"><?php foreach ( $labels as $s => $l ) : ?><span style="--c:<?php echo esc_attr( $colors[ $s ] ); ?>"><?php echo esc_html( $l ); ?></span><?php endforeach; ?></p>

		<div class="sap-g-detail">
			<div class="sap-sections sap-g-pick" role="tablist" aria-label="بخش">
				<button type="button" class="is-active" data-sap-g-pick="" role="tab" aria-selected="true">همه بخش‌ها <em><?php echo esc_html( sap_num( $total ) ); ?></em></button>
				<?php foreach ( $nodes as $n ) : ?>
					<button type="button" data-sap-g-pick="<?php echo esc_attr( $n['key'] ?: 'none' ); ?>" style="--c:<?php echo esc_attr( $n['color'] ); ?>" role="tab" aria-selected="false"><i></i><?php echo esc_html( $n['name'] ); ?> <em><?php echo esc_html( sap_num( count( $n['tasks'] ) ) ); ?></em></button>
				<?php endforeach; ?>
			</div>
			<div class="sap-g-lanes">
				<?php
				$lanes = array( 'doing' => 'در حال انجام', 'todo' => 'باقی‌مانده', 'done' => 'انجام شد' );
				foreach ( $lanes as $lane => $lt ) :
					?>
					<div class="sap-g-lane is-<?php echo esc_attr( $lane ); ?>">
						<h3><?php echo esc_html( $lt ); ?></h3>
						<ul>
							<?php foreach ( $nodes as $n ) : ?>
								<?php foreach ( $n['tasks'] as $t ) : ?>
									<?php
									$st = $state( $t );
									$ln = 'done' === $st ? 'done' : ( in_array( $st, array( 'doing', 'waiting' ), true ) ? 'doing' : 'todo' );
									if ( $ln !== $lane ) {
										continue;
									}
									?>
									<li data-sec="<?php echo esc_attr( $n['key'] ?: 'none' ); ?>" class="is-<?php echo esc_attr( $st ); ?>">
										<a href="<?php echo esc_url( $task_url( $t ) ); ?>"><i style="background:<?php echo esc_attr( $colors[ $st ] ); ?>"></i><span><?php echo esc_html( $t['title'] ); ?></span></a>
										<?php if ( $t['checklist'] ) : ?>
											<?php $cp = sap_checklist_progress( $t ); ?>
											<details class="sap-g-check"><summary><?php echo esc_html( sprintf( 'چک‌لیست %s از %s', sap_num( $cp['done'] ), sap_num( $cp['total'] ) ) ); ?></summary><ul><?php foreach ( $t['checklist'] as $ci ) : ?><li class="<?php echo ! empty( $ci['d'] ) ? 'is-done' : ''; ?>"><?php echo ! empty( $ci['d'] ) ? '✓' : '○'; ?> <?php echo esc_html( $ci['t'] ); ?></li><?php endforeach; ?></ul></details>
										<?php endif; ?>
										<small><b style="color:<?php echo esc_attr( $n['color'] ); ?>"><?php echo esc_html( $n['name'] ); ?></b><?php echo $t['assignee'] ? ' · ' . esc_html( sap_first_name( sap_user_name( $t['assignee'] ) ) ) : ''; ?><?php echo $t['due_date'] && 'done' !== $st ? ' · ' . esc_html( sap_jdate( $t['due_date'], 'day' ) ) : ''; ?><?php echo 'late' === $st ? ' · <em>عقب‌افتاده</em>' : ( 'waiting' === $st ? ' · در انتظار' : '' ); // phpcs:ignore ?></small>
									</li>
								<?php endforeach; ?>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</section>
