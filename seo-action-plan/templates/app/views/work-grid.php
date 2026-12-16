<?php
/**
 * A task's checklist. One unit (or none): a short list, each line one tap.
 * Several units (every article, every product): one folding row per unit with
 * its progress; open it to tick its items, fill its link, or mark it all done
 * in one tap. Hints stay hidden until asked for. A reviewer sees the picked
 * rows to check and can send any row back with a note. (Checklists from 0.43
 * may still carry once-steps before and after the units, and a first sample to
 * approve.)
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
$many   = $w['rows'] && ! $single;
$checks = 'review' === $t['status'] && $review && $many ? array_flip( sap_work_sample_rows( $t ) ) : array();
$hints  = (bool) array_filter( array_map( 'strval', array_column( (array) $w['steps'], 'h' ) ), 'strlen' );

// One line to tick: the whole line is the button.
$item = function ( $s, $done, $off, $who = null ) {
	?>
	<li>
		<button type="button" class="sap-wg-item<?php echo $done ? ' is-done' : ''; ?>" data-sap-wg="tick" data-step="<?php echo esc_attr( $s['id'] ); ?>" aria-pressed="<?php echo $done ? 'true' : 'false'; ?>" <?php disabled( $off ); ?>>
			<i class="sap-wg-box" aria-hidden="true"></i>
			<span class="sap-wg-t"><?php echo esc_html( $s['t'] ); ?><?php echo $s['req'] ? '' : ' <em>اختیاری</em>'; ?></span>
			<?php if ( '' !== (string) ( $s['h'] ?? '' ) ) : ?><small class="sap-wg-h"><?php echo esc_html( $s['h'] ); ?></small><?php endif; ?>
			<?php if ( $who ) : ?><small class="sap-wg-who"><?php echo esc_html( sap_first_name( sap_user_name( $who['by'] ) ) . ' · ' . sap_jdate( substr( $who['at'], 0, 10 ), 'day' ) ); ?></small><?php endif; ?>
		</button>
	</li>
	<?php
};
$once = function ( $part, $label ) use ( $w, $frozen, $item, $t ) {
	$steps = sap_work_steps( $w, $part );
	if ( ! $steps ) {
		return;
	}
	echo $label ? '<h4 class="sap-wg-sub">' . esc_html( $label ) . '</h4>' : '';
	echo '<ul class="sap-wg-list" data-row="-1">';
	foreach ( $steps as $s ) {
		$d = $w['once'][ $s['id'] ] ?? null;
		$item( $s, (bool) $d, $frozen, $d );
		if ( ! empty( $s['wait'] ) && ! $d && ! $frozen && 'waiting' !== $t['status'] ) {
			echo '<li class="sap-wg-wait"><button type="button" class="sap-linkbtn" data-sap-wg="wait" data-step="' . esc_attr( $s['id'] ) . '">منتظر این مرحله‌ام</button></li>';
		}
	}
	echo '</ul>';
};
// Tick (or untick) every item of one unit.
$all = function ( $r ) use ( $cols ) {
	$full = count( array_intersect( array_column( $cols, 'id' ), (array) $r['c'] ) ) === count( $cols );
	?>
	<button type="button" class="sap-btn is-small <?php echo $full ? 'is-ghost' : 'is-soft'; ?>" data-sap-wg="all" data-on="<?php echo $full ? '' : '1'; ?>"><?php echo $full ? 'برداشتن همه تیک‌ها' : 'همه انجام شد'; ?></button>
	<?php
};
$link_field = function ( $r, $label, $off ) use ( $unit ) {
	if ( $off ) {
		echo '' !== $r['link'] ? '<a class="sap-wg-url" href="' . esc_url( $r['link'] ) . '" target="_blank" rel="noopener" dir="ltr">' . esc_html( sap_short_url( $r['link'], 48 ) ) . '</a>' : '<span class="sap-muted sap-small">لینک ثبت نشده</span>';
		return;
	}
	echo '<label class="sap-wg-field"><span>لینک ' . esc_html( $unit ) . '</span><input type="url" dir="ltr" value="' . esc_attr( $r['link'] ) . '" placeholder="https://" data-sap-wg="link" aria-label="' . esc_attr( 'لینک ' . $label ) . '"></label>';
};
// The unit to open first: the first one still to do.
$open_at = -1;
if ( $many && ! $frozen ) {
	foreach ( $w['rows'] as $ri => $r ) {
		if ( ! sap_work_row_ok( $w, $r ) && ! sap_work_locked( $w, $ri ) ) {
			$open_at = $ri;
			break;
		}
	}
}
?>
<section class="sap-wg<?php echo $st['complete'] ? ' is-complete' : ''; ?>" data-sap-work="<?php echo esc_attr( $t['id'] ); ?>" aria-label="چک‌لیست کار">
	<header class="sap-wg-head">
		<h3><?php echo esc_html( $w['name'] ); ?></h3>
		<span class="sap-wg-score"><?php echo esc_html( $many ? sap_num( $st['rows_ok'] ) . ' از ' . sap_num( $st['rows'] ) . ' ' . $unit . ' کامل' : sap_num( $st['done'] ) . ' از ' . sap_num( $st['cells'] ) ); ?></span>
		<?php if ( $hints ) : ?><button type="button" class="sap-linkbtn sap-wg-hints" data-sap-wg-hints aria-pressed="false">توضیحات</button><?php endif; ?>
	</header>
	<div class="sap-wg-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $st['pct'] ); ?>"><i style="width:<?php echo esc_attr( $st['pct'] ); ?>%"></i></div>

	<?php if ( ! empty( $w['force'] ) ) : ?>
		<p class="sap-wg-note">با چک‌لیست ناقص بسته شد: <?php echo esc_html( $w['force']['why'] ); ?></p>
	<?php endif; ?>

	<?php $once( 'pre', $w['rows'] ? 'قبل از شروع' : '' ); ?>

	<?php if ( $single ) : ?>
		<?php
		$r    = $w['rows'][0];
		$back = '' !== (string) $r['back'];
		?>
		<div data-row="0">
			<?php if ( $back ) : ?>
				<p class="sap-wg-note">برگشت خورده: <?php echo esc_html( $r['back'] ); ?> <?php if ( ! $frozen ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="fixed">اصلاح شد</button><?php endif; ?></p>
			<?php endif; ?>
			<ul class="sap-wg-list">
				<?php foreach ( $cols as $c ) : ?>
					<?php $item( $c, in_array( $c['id'], (array) $r['c'], true ), $frozen ); ?>
				<?php endforeach; ?>
			</ul>
			<div class="sap-wg-foot">
				<?php if ( $w['link'] ) : ?><?php $link_field( $r, $unit, $frozen ); ?><?php endif; ?>
				<?php if ( ! $frozen ) : ?><?php $all( $r ); ?><?php endif; ?>
				<?php if ( $review && ! $back && ! $closed && sap_work_row_ok( $w, $r ) ) : ?><button type="button" class="sap-linkbtn is-danger" data-sap-wg="flag">برگشت با یادداشت</button><?php endif; ?>
			</div>
		</div>
	<?php elseif ( $many ) : ?>
		<?php if ( ! empty( $w['sample'] ) && 'ok' !== $w['smp'] ) : ?>
			<div class="sap-wg-gate">
				<?php if ( 'sent' === $w['smp'] ) : ?>
					<p>نمونه اول منتظر تأیید است؛ بقیه بعد از تأیید باز می‌شوند.</p>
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

		<div class="sap-wg-units">
			<?php foreach ( $w['rows'] as $ri => $r ) : ?>
				<?php
				$locked = sap_work_locked( $w, $ri );
				$ok     = sap_work_row_ok( $w, $r );
				$back   = '' !== (string) $r['back'];
				$off    = $frozen || $locked;
				$label  = '' !== $r['n'] ? $r['n'] : $unit . ' ' . sap_fa( $ri + 1 );
				$n      = count( array_intersect( array_column( $cols, 'id' ), (array) $r['c'] ) );
				$cls    = $ok ? 'is-ok' : ( $back ? 'is-back' : ( $n ? 'is-part' : '' ) );
				?>
				<details class="sap-wg-unit <?php echo esc_attr( $cls ); ?><?php echo $locked ? ' is-locked' : ''; ?><?php echo isset( $checks[ $ri ] ) ? ' is-check' : ''; ?>" data-row="<?php echo esc_attr( $ri ); ?>" <?php echo $ri === $open_at ? 'open' : ''; ?>>
					<summary>
						<i class="sap-wg-dot" style="--p:<?php echo esc_attr( round( 100 * $n / max( 1, count( $cols ) ) ) ); ?>%" aria-hidden="true"></i>
						<b><?php echo esc_html( $label ); ?></b>
						<?php if ( isset( $checks[ $ri ] ) ) : ?><em class="sap-wg-pick">بررسی کنید</em><?php endif; ?>
						<?php if ( $back ) : ?><em class="sap-wg-backtag">برگشت خورده</em><?php elseif ( $locked ) : ?><em class="sap-muted">بعد از تأیید نمونه</em><?php endif; ?>
						<span class="sap-wg-n"><?php echo esc_html( sap_num( $n ) . '/' . sap_num( count( $cols ) ) ); ?></span>
					</summary>
					<div class="sap-wg-unit-body">
						<?php if ( $back ) : ?>
							<p class="sap-wg-note"><?php echo esc_html( $r['back'] ); ?> <?php if ( ! $frozen ) : ?><button type="button" class="sap-linkbtn" data-sap-wg="fixed">اصلاح شد</button><?php endif; ?></p>
						<?php endif; ?>
						<?php if ( ! $off || $w['link'] ) : ?>
							<div class="sap-wg-fields">
								<?php if ( ! $off ) : ?><label class="sap-wg-field"><span>نام</span><input type="text" value="<?php echo esc_attr( $r['n'] ); ?>" placeholder="<?php echo esc_attr( $label ); ?>" data-sap-wg="name"></label><?php endif; ?>
								<?php if ( $w['link'] ) : ?><?php $link_field( $r, $label, $off ); ?><?php endif; ?>
							</div>
						<?php endif; ?>
						<ul class="sap-wg-list is-cols">
							<?php foreach ( $cols as $c ) : ?>
								<?php $item( $c, in_array( $c['id'], (array) $r['c'], true ), $off ); ?>
							<?php endforeach; ?>
						</ul>
						<?php if ( ! $off || ( $review && ! $back && $ok && ! $closed ) ) : ?>
							<div class="sap-wg-foot">
								<?php if ( ! $off ) : ?><?php $all( $r ); ?><?php endif; ?>
								<?php if ( $review && ! $back && $ok && ! $closed ) : ?><button type="button" class="sap-linkbtn is-danger" data-sap-wg="flag">برگشت با یادداشت</button><?php endif; ?>
							</div>
						<?php endif; ?>
					</div>
				</details>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php $once( 'post', $w['rows'] ? 'بعد از پایان' : '' ); ?>

	<?php if ( ( $review || sap_is_pm() ) && ! $closed ) : ?>
		<details class="sap-wg-admin">
			<summary>تنظیم</summary>
			<?php if ( $w['rows'] ) : ?>
				<form data-sap-wg-rows>
					<label>تعداد <?php echo esc_html( $unit ?: 'ردیف' ); ?><input type="number" name="n" min="1" max="500" value="<?php echo esc_attr( count( $w['rows'] ) ); ?>"></label>
					<label>نام‌ها (هر خط یکی)<textarea name="names" rows="3"><?php echo esc_textarea( implode( "\n", array_column( $w['rows'], 'n' ) ) ); ?></textarea></label>
					<button type="submit" class="sap-btn is-small">ذخیره</button>
				</form>
			<?php endif; ?>
			<button type="button" class="sap-linkbtn is-danger" data-sap-wg="remove">برداشتن چک‌لیست از این کار</button>
		</details>
	<?php endif; ?>
</section>
