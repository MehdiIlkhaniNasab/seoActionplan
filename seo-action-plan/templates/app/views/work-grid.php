<?php
/**
 * A task's checklist. One unit (or none): a plain list to tick. Several units
 * (every product, every article): a grid of units × items with the published
 * link of each. A reviewer sees three picked rows to check and can send any row
 * back with a note. (Checklists from 0.43 may still carry once-steps before and
 * after the grid, and a first sample to approve.)
 *
 * @package SeoActionPlan
 * @var array $t Task.
 */

defined( 'ABSPATH' ) || exit;

$w = $t['work'];
if ( ! $w ) {
	return;
}
$st     = sap_work_stats( $w );
$cols   = sap_work_steps( $w, 'row' );
$review = sap_can_review( $t );
$mine   = (int) $t['assignee'] === get_current_user_id();
$closed = in_array( $t['status'], array( 'done', 'dropped' ), true );
$frozen = $closed || 'review' === $t['status'] || ( ! $mine && ! $review );
$unit   = $w['unit'];
$single = 1 === count( $w['rows'] );
$checks = 'review' === $t['status'] && $review && count( $w['rows'] ) > 1 ? array_flip( sap_work_sample_rows( $t ) ) : array();

// One item to tick: a once-step (row -1) or an item of the single unit (row 0).
$item = function ( $s, $done, $row, $off, $who = null ) use ( $t ) {
	?>
	<li class="sap-wg-item<?php echo $done ? ' is-done' : ''; ?>" data-row="<?php echo esc_attr( $row ); ?>">
		<button type="button" class="sap-wg-tick" data-sap-wg="tick" data-step="<?php echo esc_attr( $s['id'] ); ?>" aria-pressed="<?php echo $done ? 'true' : 'false'; ?>" <?php disabled( $off ); ?>><span class="screen-reader-text"><?php echo esc_html( $s['t'] ); ?></span></button>
		<div>
			<span><?php echo esc_html( $s['t'] ); ?><?php echo $s['req'] ? '' : ' <em>اختیاری</em>'; ?></span>
			<?php if ( '' !== (string) ( $s['h'] ?? '' ) ) : ?><small><?php echo esc_html( $s['h'] ); ?></small><?php endif; ?>
			<?php if ( $who ) : ?><small class="sap-wg-who"><?php echo esc_html( sap_first_name( sap_user_name( $who['by'] ) ) . ' · ' . sap_jdate( substr( $who['at'], 0, 10 ), 'day' ) ); ?></small><?php endif; ?>
		</div>
		<?php if ( ! empty( $s['wait'] ) && ! $done && ! $off && 'waiting' !== $t['status'] ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="wait" data-step="<?php echo esc_attr( $s['id'] ); ?>" title="کار به «در انتظار» می‌رود">منتظرم</button><?php endif; ?>
	</li>
	<?php
};
$once = function ( $part, $label ) use ( $w, $frozen, $item ) {
	$steps = sap_work_steps( $w, $part );
	if ( ! $steps ) {
		return;
	}
	echo $label ? '<h4 class="sap-wg-sub">' . esc_html( $label ) . '</h4>' : '';
	echo '<ul class="sap-wg-list">';
	foreach ( $steps as $s ) {
		$d = $w['once'][ $s['id'] ] ?? null;
		$item( $s, (bool) $d, -1, $frozen, $d );
	}
	echo '</ul>';
};
$many = $w['rows'] && ! $single;
?>
<section class="sap-wg<?php echo $st['complete'] ? ' is-complete' : ''; ?>" data-sap-work="<?php echo esc_attr( $t['id'] ); ?>" aria-label="چک‌لیست کار">
	<header class="sap-wg-head">
		<h3><?php echo esc_html( $w['name'] ); ?></h3>
		<span class="sap-wg-score">
			<?php if ( $many ) : ?>
				<?php echo esc_html( sap_num( $st['rows_ok'] ) . ' از ' . sap_num( $st['rows'] ) . ' ' . $unit ); ?>
			<?php else : ?>
				<?php echo esc_html( sap_num( $st['done'] ) . ' از ' . sap_num( $st['cells'] ) ); ?>
			<?php endif; ?>
		</span>
	</header>
	<div class="sap-wg-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $st['pct'] ); ?>"><i style="width:<?php echo esc_attr( $st['pct'] ); ?>%"></i></div>

	<?php if ( ! empty( $w['force'] ) ) : ?>
		<p class="sap-wg-note">با چک‌لیست ناقص بسته شد: <?php echo esc_html( $w['force']['why'] ); ?></p>
	<?php endif; ?>

	<?php $once( 'pre', $w['rows'] ? 'قبل از شروع' : '' ); ?>

	<?php if ( $single ) : ?>
		<?php
		$r   = $w['rows'][0];
		$off = $frozen;
		$back = '' !== (string) $r['back'];
		if ( $back ) :
			?>
			<p class="sap-wg-note">برگشت خورده: <?php echo esc_html( $r['back'] ); ?> <?php if ( ! $frozen ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="fixed" data-row="0">اصلاح شد</button><?php endif; ?></p>
		<?php endif; ?>
		<ul class="sap-wg-list">
			<?php foreach ( $cols as $c ) : ?>
				<?php $item( $c, in_array( $c['id'], (array) $r['c'], true ), 0, $off ); ?>
			<?php endforeach; ?>
		</ul>
		<?php if ( $w['link'] ) : ?>
			<div class="sap-wg-linkrow" data-row="0">
				<span>لینک <?php echo esc_html( $unit ); ?></span>
				<?php if ( $off ) : ?>
					<?php echo '' !== $r['link'] ? '<a href="' . esc_url( $r['link'] ) . '" target="_blank" rel="noopener" dir="ltr">' . esc_html( sap_short_url( $r['link'], 48 ) ) . '</a>' : '<span class="sap-muted">ثبت نشده</span>'; ?>
				<?php else : ?>
					<input type="url" dir="ltr" value="<?php echo esc_attr( $r['link'] ); ?>" placeholder="https://" data-sap-wg="link" aria-label="<?php echo esc_attr( 'لینک ' . $unit ); ?>">
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php if ( $review && ! $back && ! $closed && sap_work_row_ok( $w, $r ) ) : ?>
			<button type="button" class="sap-linkbtn is-danger" data-sap-wg="flag" data-row="0">برگشت با یادداشت</button>
		<?php endif; ?>
	<?php elseif ( $many ) : ?>
		<?php if ( ! empty( $w['sample'] ) && 'ok' !== $w['smp'] ) : ?>
			<div class="sap-wg-gate">
				<?php if ( 'sent' === $w['smp'] ) : ?>
					<p>نمونه اول منتظر تأیید است؛ بقیه ردیف‌ها بعد از تأیید باز می‌شوند.</p>
					<?php if ( $review ) : ?>
						<button type="button" class="sap-btn is-primary is-small" data-sap-wg="sample_ok">تأیید نمونه</button>
						<button type="button" class="sap-btn is-ghost is-small" data-sap-wg="sample_back">برگشت با یادداشت</button>
					<?php endif; ?>
				<?php else : ?>
					<p>اول یک <?php echo esc_html( $unit ); ?> را کامل کنید و برای تأیید بفرستید.</p>
					<?php if ( ! $frozen ) : ?><button type="button" class="sap-btn is-soft is-small" data-sap-wg="sample" <?php disabled( ! sap_work_row_ok( $w, $w['rows'][0] ) ); ?>>ارسال نمونه</button><?php endif; ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<ol class="sap-wg-legend">
			<?php foreach ( $cols as $c ) : ?>
				<li><?php echo esc_html( $c['t'] ); ?><?php echo $c['req'] ? '' : ' <em>اختیاری</em>'; ?><?php if ( '' !== (string) ( $c['h'] ?? '' ) ) : ?><small><?php echo esc_html( $c['h'] ); ?></small><?php endif; ?></li>
			<?php endforeach; ?>
		</ol>

		<div class="sap-wg-scroll">
			<table class="sap-wg-table">
				<thead>
					<tr>
						<th scope="col" class="sap-wg-name"><?php echo esc_html( $unit ); ?></th>
						<?php foreach ( $cols as $ci => $c ) : ?>
							<th scope="col" title="<?php echo esc_attr( $c['t'] ); ?>"><?php echo esc_html( sap_fa( $ci + 1 ) ); ?></th>
						<?php endforeach; ?>
						<?php if ( $w['link'] ) : ?><th scope="col" class="sap-wg-link">لینک</th><?php endif; ?>
						<th scope="col" class="sap-wg-state"><span class="screen-reader-text">وضعیت</span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $w['rows'] as $ri => $r ) : ?>
						<?php
						$locked = sap_work_locked( $w, $ri );
						$ok     = sap_work_row_ok( $w, $r );
						$back   = '' !== (string) $r['back'];
						$off    = $frozen || $locked;
						$label  = '' !== $r['n'] ? $r['n'] : $unit . ' ' . sap_fa( $ri + 1 );
						?>
						<tr class="<?php echo $ok ? 'is-ok' : ''; ?><?php echo $locked ? ' is-locked' : ''; ?><?php echo $back ? ' is-back' : ''; ?><?php echo isset( $checks[ $ri ] ) ? ' is-check' : ''; ?>" data-row="<?php echo esc_attr( $ri ); ?>">
							<th scope="row" class="sap-wg-name">
								<?php if ( $off ) : ?>
									<span><?php echo esc_html( $label ); ?></span>
								<?php else : ?>
									<input type="text" value="<?php echo esc_attr( $r['n'] ); ?>" placeholder="<?php echo esc_attr( $label ); ?>" data-sap-wg="name" aria-label="<?php echo esc_attr( 'نام ' . $unit . ' ' . sap_fa( $ri + 1 ) ); ?>">
								<?php endif; ?>
								<?php if ( isset( $checks[ $ri ] ) ) : ?><em class="sap-wg-pick">بررسی کنید</em><?php endif; ?>
							</th>
							<?php foreach ( $cols as $c ) : ?>
								<?php $on = in_array( $c['id'], (array) $r['c'], true ); ?>
								<td><button type="button" class="sap-wg-cell" data-sap-wg="tick" data-step="<?php echo esc_attr( $c['id'] ); ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $label . ': ' . $c['t'] ); ?>" <?php disabled( $off ); ?>></button></td>
							<?php endforeach; ?>
							<?php if ( $w['link'] ) : ?>
								<td class="sap-wg-link">
									<?php if ( $off && '' !== $r['link'] ) : ?>
										<a href="<?php echo esc_url( $r['link'] ); ?>" target="_blank" rel="noopener" dir="ltr"><?php echo esc_html( sap_short_url( $r['link'], 28 ) ); ?></a>
									<?php elseif ( ! $off ) : ?>
										<input type="url" dir="ltr" value="<?php echo esc_attr( $r['link'] ); ?>" placeholder="https://" data-sap-wg="link" aria-label="<?php echo esc_attr( 'لینک ' . $label ); ?>">
									<?php endif; ?>
								</td>
							<?php endif; ?>
							<td class="sap-wg-state">
								<?php if ( $back ) : ?>
									<span class="sap-wg-back" title="<?php echo esc_attr( $r['back'] ); ?>"><?php echo esc_html( $r['back'] ); ?></span>
									<?php if ( ! $frozen ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="fixed">اصلاح شد</button><?php endif; ?>
								<?php elseif ( $locked ) : ?>
									<span class="sap-muted">بعد از تأیید نمونه</span>
								<?php elseif ( ! $off ) : ?>
									<button type="button" class="sap-linkbtn" data-sap-wg="all" data-on="<?php echo $ok ? '' : '1'; ?>"><?php echo $ok ? 'پاک کردن' : 'همه'; ?></button>
								<?php endif; ?>
								<?php if ( $review && ! $back && $ok && ! $closed ) : ?><button type="button" class="sap-linkbtn is-danger" data-sap-wg="flag">برگشت</button><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>

	<?php $once( 'post', $w['rows'] ? 'بعد از پایان' : '' ); ?>

	<?php if ( ( $review || sap_is_pm() ) && ! $closed ) : ?>
		<details class="sap-wg-admin">
			<summary>تنظیم</summary>
			<?php if ( $w['rows'] ) : ?>
				<form data-sap-wg-rows>
					<label>تعداد <?php echo esc_html( $unit ); ?><input type="number" name="n" min="1" max="500" value="<?php echo esc_attr( count( $w['rows'] ) ); ?>"></label>
					<label>نام‌ها (هر خط یکی)<textarea name="names" rows="3"><?php echo esc_textarea( implode( "\n", array_column( $w['rows'], 'n' ) ) ); ?></textarea></label>
					<button type="submit" class="sap-btn is-small">ذخیره</button>
				</form>
			<?php endif; ?>
			<button type="button" class="sap-linkbtn is-danger" data-sap-wg="remove">برداشتن چک‌لیست از این کار</button>
		</details>
	<?php endif; ?>
</section>
