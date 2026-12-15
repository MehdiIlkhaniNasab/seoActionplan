<?php
/**
 * A task's work standard: the once-steps before and after, and the grid of
 * units × steps (every product, every article) with the published link of each.
 * Rows past the first wait for the sample to be approved; a reviewer sees three
 * picked rows to check and can send any row back with a note.
 *
 * @package SeoActionPlan
 * @var array $t Task.
 */

defined( 'ABSPATH' ) || exit;

$w = $t['work'];
if ( ! $w ) {
	return;
}
$st      = sap_work_stats( $w );
$cols    = sap_work_steps( $w, 'row' );
$review  = sap_can_review( $t );
$mine    = (int) $t['assignee'] === get_current_user_id();
$closed  = in_array( $t['status'], array( 'done', 'dropped' ), true );
$frozen  = $closed || 'review' === $t['status'] || ( ! $mine && ! $review );
$checks  = 'review' === $t['status'] && $review && $w['rows'] ? array_flip( sap_work_sample_rows( $t ) ) : array();
$unit    = $w['unit'];
$once    = function ( $part, $label ) use ( $w, $frozen, $t ) {
	$steps = sap_work_steps( $w, $part );
	if ( ! $steps ) {
		return;
	}
	?>
	<div class="sap-wg-once">
		<h4><?php echo esc_html( $label ); ?></h4>
		<ul>
			<?php foreach ( $steps as $s ) : ?>
				<?php $d = $w['once'][ $s['id'] ] ?? null; ?>
				<li class="<?php echo $d ? 'is-done' : ''; ?><?php echo $s['wait'] ? ' is-wait' : ''; ?>">
					<label><input type="checkbox" data-sap-wg="tick" data-step="<?php echo esc_attr( $s['id'] ); ?>" data-row="-1" <?php checked( (bool) $d ); ?> <?php disabled( $frozen ); ?>><span><?php echo esc_html( $s['t'] ); ?></span></label>
					<?php if ( $s['req'] ) : ?><em class="sap-wg-req" title="ضروری: بدون آن کار بسته نمی‌شود">ضروری</em><?php endif; ?>
					<?php if ( $s['wait'] && ! $d && ! $frozen && 'waiting' !== $t['status'] ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="wait" data-step="<?php echo esc_attr( $s['id'] ); ?>" title="کار به «در انتظار» می‌رود و عقب‌افتاده حساب نمی‌شود">⏳ منتظرم</button><?php endif; ?>
					<?php if ( $d ) : ?><small class="sap-muted"><?php echo esc_html( sap_first_name( sap_user_name( $d['by'] ) ) . ' · ' . sap_jdate( substr( $d['at'], 0, 10 ), 'day' ) ); ?></small><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
};
?>
<section class="sap-wg<?php echo $st['complete'] ? ' is-complete' : ''; ?>" data-sap-work="<?php echo esc_attr( $t['id'] ); ?>" aria-label="استاندارد کار">
	<header class="sap-wg-head">
		<div>
			<span class="sap-wg-kicker">استاندارد کار</span>
			<b><?php echo esc_html( $w['name'] ); ?></b>
		</div>
		<div class="sap-wg-score">
			<?php if ( $st['rows'] ) : ?>
				<strong><?php echo esc_html( sap_num( $st['rows_ok'] ) ); ?></strong><span><?php echo esc_html( 'از ' . sap_num( $st['rows'] ) . ' ' . $unit . ' کامل' ); ?></span>
			<?php else : ?>
				<strong><?php echo esc_html( sap_num( $st['pct'] ) ); ?>٪</strong><span>انجام شده</span>
			<?php endif; ?>
		</div>
	</header>
	<div class="sap-wg-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $st['pct'] ); ?>"><i style="width:<?php echo esc_attr( $st['pct'] ); ?>%"></i></div>

	<?php if ( ! empty( $w['force'] ) ) : ?>
		<p class="sap-wg-note is-bad">بسته شد با استاندارد ناقص — <?php echo esc_html( $w['force']['why'] ); ?></p>
	<?php endif; ?>

	<?php $once( 'pre', 'قبل از شروع' ); ?>

	<?php if ( $w['rows'] ) : ?>
		<?php if ( ! empty( $w['sample'] ) && 'ok' !== $w['smp'] ) : ?>
			<div class="sap-wg-gate<?php echo 'sent' === $w['smp'] ? ' is-sent' : ''; ?>">
				<?php if ( 'sent' === $w['smp'] ) : ?>
					<p><b>نمونه اول منتظر تأیید است.</b> بقیه ردیف‌ها بعد از تأیید باز می‌شوند.</p>
					<?php if ( $review ) : ?>
						<span class="sap-wg-gate-act">
							<button type="button" class="sap-btn is-primary is-small" data-sap-wg="sample_ok">تأیید نمونه</button>
							<button type="button" class="sap-btn is-ghost is-small" data-sap-wg="sample_back">برگشت با یادداشت</button>
						</span>
					<?php endif; ?>
				<?php else : ?>
					<p><b>اول یک <?php echo esc_html( $unit ); ?> را کامل کنید</b> و برای تأیید بفرستید؛ یک اشتباه در نمونه، در همه ردیف‌ها تکرار نمی‌شود.</p>
					<?php if ( ! $frozen ) : ?><button type="button" class="sap-btn is-soft is-small" data-sap-wg="sample" <?php disabled( ! sap_work_row_ok( $w, $w['rows'][0] ) ); ?>>ارسال نمونه برای تأیید</button><?php endif; ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<ol class="sap-wg-legend">
			<?php foreach ( $cols as $ci => $c ) : ?>
				<li><i><?php echo esc_html( sap_fa( $ci + 1 ) ); ?></i><?php echo esc_html( $c['t'] ); ?><?php echo $c['req'] ? '' : ' <small>(اختیاری)</small>'; ?></li>
			<?php endforeach; ?>
		</ol>

		<div class="sap-wg-scroll">
			<table class="sap-wg-table">
				<thead>
					<tr>
						<th scope="col" class="sap-wg-name"><?php echo esc_html( $unit ); ?></th>
						<?php foreach ( $cols as $ci => $c ) : ?>
							<th scope="col" title="<?php echo esc_attr( $c['t'] ); ?>" class="<?php echo $c['req'] ? '' : 'is-opt'; ?>"><?php echo esc_html( sap_fa( $ci + 1 ) ); ?></th>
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
							<?php foreach ( $cols as $ci => $c ) : ?>
								<?php $on = in_array( $c['id'], (array) $r['c'], true ); ?>
								<td><button type="button" class="sap-wg-cell<?php echo $on ? ' is-on' : ''; ?>" data-sap-wg="tick" data-step="<?php echo esc_attr( $c['id'] ); ?>" aria-pressed="<?php echo $on ? 'true' : 'false'; ?>" aria-label="<?php echo esc_attr( $label . ': ' . $c['t'] ); ?>" <?php disabled( $off ); ?>></button></td>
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
									<span class="sap-wg-back" title="<?php echo esc_attr( $r['back'] ); ?>">برگشت: <?php echo esc_html( $r['back'] ); ?></span>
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

	<?php $once( 'post', $w['rows'] ? 'بعد از پایان' : 'مراحل' ); ?>

	<?php if ( ! $st['complete'] && ! $closed ) : ?>
		<p class="sap-wg-left"><b>تا بسته شدن کار:</b> <?php echo esc_html( implode( '؛ ', array_slice( $st['left'], 0, 3 ) ) . ( count( $st['left'] ) > 3 ? '…' : '' ) ); ?></p>
	<?php endif; ?>

	<?php if ( ( $review || sap_is_pm() ) && ! $closed ) : ?>
		<details class="sap-wg-admin">
			<summary>تنظیم استاندارد این کار</summary>
			<?php if ( $w['rows'] ) : ?>
				<form data-sap-wg-rows>
					<label>تعداد <?php echo esc_html( $unit ); ?><input type="number" name="n" min="1" max="500" value="<?php echo esc_attr( count( $w['rows'] ) ); ?>"></label>
					<label>نام‌ها (هر خط یکی، به ترتیب ردیف‌ها)<textarea name="names" rows="4"><?php echo esc_textarea( implode( "\n", array_column( $w['rows'], 'n' ) ) ); ?></textarea></label>
					<button type="submit" class="sap-btn is-small">به‌روزرسانی ردیف‌ها</button>
				</form>
			<?php endif; ?>
			<button type="button" class="sap-linkbtn is-danger" data-sap-wg="remove">برداشتن استاندارد از این کار</button>
		</details>
	<?php endif; ?>
</section>
