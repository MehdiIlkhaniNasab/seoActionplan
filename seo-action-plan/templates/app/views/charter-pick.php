<?php
/**
 * The month's work from the checklists: choose the month and its date range, tick
 * the items it needs, and each one becomes a task of that month's action plan.
 * Items already in the chosen month show their state instead of a tick.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid     = (int) $project['id'];
$c       = sap_charter( $project );
$lists   = sap_charter_lists( $c );
$library = array_diff_key( sap_services(), array_flip( array_column( $c['services'], 'sid' ) ) );
$history = sap_charter_history( $c );
$now     = sap_period_current( $pid );
$want    = sap_period_sanitize( sanitize_text_field( wp_unslash( $_GET['m'] ?? '' ) ) ?: $now ); // phpcs:ignore WordPress.Security.NonceVerification
$months  = array();
for ( $i = -1; $i <= 6; $i++ ) {
	$k                 = sap_period_shift( $now, $i );
	list( $from, $to ) = sap_period_range( $k, $pid );
	$months[]          = array( 'k' => $k, 'label' => sap_period_label( $k ), 'prev' => sap_period_shift( $k, -1 ), 'prevLabel' => sap_period_label( sap_period_shift( $k, -1 ) ), 'from' => $from, 'to' => $to );
}
$sel      = array_search( $want, array_column( $months, 'k' ), true );
$sel      = false === $sel ? 1 : $sel;
$statuses = sap_task_statuses();
$who      = function ( $role ) use ( $c ) {
	$uid = (int) ( $c['team'][ 'کارفرما' === $role ? 'مدیر پروژه' : $role ] ?? 0 );
	return $uid ? sap_user_name( $uid ) : '';
};
?>
<section class="sap-panel sap-tick" data-sap-tick="<?php echo esc_attr( $pid ); ?>" data-months="<?php echo esc_attr( wp_json_encode( $months ) ); ?>" data-capacity="<?php echo esc_attr( array_sum( sap_charter_people( $c ) ) ); ?>">
	<header class="sap-tick-head">
		<div>
			<h2>کارهای ماه از چک‌لیست</h2>
			<p class="sap-muted sap-small">موارد لازم این ماه را تیک بزنید. هر مورد، یک کار با همین بازه در اکشن پلن می‌شود.</p>
		</div>
		<?php if ( $library ) : ?>
			<select data-sap-tick-attach aria-label="افزودن چک‌لیست به پروژه">
				<option value="">افزودن چک‌لیست به پروژه…</option>
				<?php foreach ( $library as $sv ) : ?><option value="<?php echo esc_attr( $sv['id'] ); ?>"><?php echo esc_html( $sv['name'] ); ?></option><?php endforeach; ?>
			</select>
		<?php endif; ?>
	</header>

	<?php if ( ! $lists ) : ?>
		<div class="sap-tick-empty">
			<?php if ( $library ) : ?>
				<p>این پروژه هنوز چک‌لیستی ندارد. کدام را اضافه کنیم؟</p>
				<div><?php foreach ( $library as $sv ) : ?><button type="button" class="sap-btn" data-sap-tick-attach-btn="<?php echo esc_attr( $sv['id'] ); ?>"><?php echo sap_icon( 'plus', 14 ); // phpcs:ignore ?><?php echo esc_html( $sv['name'] ); ?></button><?php endforeach; ?></div>
			<?php else : ?>
				<p>هنوز چک‌لیستی در سکان نیست. فایل اکسل چک‌لیست را وارد کنید تا اینجا قابل انتخاب شود.</p>
				<div><a class="sap-btn is-primary" href="<?php echo esc_url( sap_url( 'services', array( 'new' => 1 ) ) ); ?>">وارد کردن چک‌لیست</a></div>
			<?php endif; ?>
		</div>
		</section>
		<?php return; ?>
	<?php endif; ?>

	<div class="sap-tick-range">
		<label>ماه<select data-sap-tick-month><?php foreach ( $months as $i => $m ) : ?><option value="<?php echo esc_attr( $m['k'] ); ?>" <?php selected( $i, $sel ); ?>><?php echo esc_html( $m['label'] . ( $m['k'] === $now ? ' (ماه جاری)' : '' ) ); ?></option><?php endforeach; ?></select></label>
		<label>شروع<input type="date" data-sap-tick-start value="<?php echo esc_attr( $months[ $sel ]['from'] ); ?>"></label>
		<label>پایان<input type="date" data-sap-tick-end value="<?php echo esc_attr( $months[ $sel ]['to'] ); ?>"></label>
		<label>ددلاین کارها<select data-sap-tick-spread><option value="">همه تا پایان بازه</option><option value="1">پخش در طول بازه</option></select></label>
		<label>مسئول<select data-sap-tick-who><option value="0">طبق نقش هر مورد</option><?php foreach ( sap_team_users() as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option><?php endforeach; ?></select></label>
	</div>

	<div class="sap-tick-bar">
		<?php if ( count( $lists ) > 1 ) : ?>
			<div class="sap-tick-tabs" role="tablist" aria-label="چک‌لیست‌ها">
				<?php foreach ( $lists as $i => $l ) : ?>
					<button type="button" role="tab" id="tick-tab-<?php echo esc_attr( $l['sid'] ); ?>" aria-controls="tick-<?php echo esc_attr( $l['sid'] ); ?>" aria-selected="<?php echo $i ? 'false' : 'true'; ?>"><?php echo esc_html( $l['name'] ); ?><b data-n></b></button>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<b class="sap-tick-one"><?php echo esc_html( $lists[0]['name'] ); ?></b>
		<?php endif; ?>
		<div class="sap-tick-quick">
			<button type="button" class="sap-linkbtn" data-sap-tick-prev hidden></button>
			<button type="button" class="sap-linkbtn" data-sap-tick-rep hidden></button>
			<button type="button" class="sap-linkbtn" data-sap-tick-clear hidden>برداشتن همه تیک‌ها</button>
		</div>
	</div>

	<?php foreach ( $lists as $i => $l ) : ?>
		<div class="sap-tick-list" id="tick-<?php echo esc_attr( $l['sid'] ); ?>" data-list="<?php echo esc_attr( $l['sid'] ); ?>" <?php echo count( $lists ) > 1 ? 'role="tabpanel" aria-labelledby="tick-tab-' . esc_attr( $l['sid'] ) . '"' : ''; ?> <?php echo $i ? 'hidden' : ''; ?>>
			<?php foreach ( $l['phases'] as $pi => $ph ) : ?>
				<details class="sap-tick-phase" <?php echo $pi ? '' : 'open'; ?>>
					<summary>
						<input type="checkbox" data-sap-tick-all aria-label="<?php echo esc_attr( 'انتخاب همه موارد ' . $ph['name'] ); ?>">
						<b><?php echo esc_html( $ph['name'] ); ?></b>
						<small data-count></small>
					</summary>
					<ul>
						<?php foreach ( $ph['items'] as $it ) : ?>
							<?php
							$past = $history[ $it['key'] ] ?? array();
							$h    = array_map( function ( $x ) use ( $statuses ) {
								return array( 'p' => $x['period'], 'l' => sap_period_label( $x['period'] ), 'id' => $x['id'], 's' => 'done' === $x['status'] ? 'انجام شد' : ( $statuses[ $x['status'] ] ?? '' ), 'done' => 'done' === $x['status'], 'free' => $x['untouched'] );
							}, $past );
							$last = end( $past );
							$n    = $last && $last['n'] ? $last['n'] : $it['n'];
							$name = $who( $it['role'] );
							$sub  = array_filter( array(
								sap_service_rep_label( $it['rep'] ),
								$it['check'] ? sap_num( count( $it['check'] ) ) . ' چک‌باکس داخل یک کار' : '',
								( $std = sap_standard_by_name( $it['std'] ) ) ? 'با چک‌لیست «' . $std['name'] . '»' : '',
								'' !== $it['prior'] ? 'قبل از قرارداد انجام شده' : '',
							) );
							?>
							<li data-key="<?php echo esc_attr( $it['key'] ); ?>" data-min="<?php echo esc_attr( (int) $it['min'] ); ?>" data-rep="<?php echo esc_attr( $it['rep'] ); ?>" data-hist="<?php echo esc_attr( wp_json_encode( $h ) ); ?>">
								<label class="sap-check"><input type="checkbox" data-sap-tick-item><span><?php echo esc_html( $it['t'] ); ?><?php if ( $sub ) : ?><small><?php echo esc_html( implode( '، ', $sub ) ); ?></small><?php endif; ?></span></label>
								<span class="sap-tick-last" data-last></span>
								<span class="sap-tick-who<?php echo '' === $name ? ' is-none' : ''; ?>" title="<?php echo esc_attr( $it['role'] ); ?>"><?php echo esc_html( '' !== $name ? $name : $it['role'] . ' (بدون مسئول)' ); ?></span>
								<?php if ( '' !== $it['unit'] ) : ?><label class="sap-tick-qty"><input type="number" min="1" inputmode="numeric" data-sap-tick-n value="<?php echo esc_attr( $n ?: '' ); ?>" placeholder="تعداد" aria-label="<?php echo esc_attr( 'تعداد ' . $it['unit'] . ' برای ' . $it['t'] ); ?>"><em><?php echo esc_html( $it['unit'] ); ?></em></label><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</details>
			<?php endforeach; ?>
			<?php if ( 'x' !== $l['sid'] ) : ?>
				<p class="sap-tick-foot"><a href="<?php echo esc_url( sap_url( 'services', array( 's' => $l['sid'] ) ) ); ?>">ویرایش این چک‌لیست</a><button type="button" class="sap-linkbtn" data-sap-tick-detach="<?php echo esc_attr( $l['sid'] ); ?>">برداشتن از این پروژه</button></p>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>

	<footer class="sap-tick-go">
		<p aria-live="polite"><b data-sum>هنوز موردی تیک نخورده</b><small data-load></small></p>
		<button type="button" class="sap-btn is-primary" data-sap-tick-add disabled>افزودن به اکشن پلن</button>
	</footer>
</section>
