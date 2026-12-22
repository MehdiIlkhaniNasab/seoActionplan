<?php
/**
 * One page of the update strategy: a row (page, position ruler, clicks to win)
 * that opens into the brief, the searches and the «add to calendar» form.
 *
 * @package SeoActionPlan
 * @var array      $c      Card of sap_upd_cards().
 * @var array      $plays
 * @var array      $months
 * @var string     $period
 * @var bool       $top    Among the pages suggested for this month.
 * @var array|null $a      Ready texts of the AI.
 * @var bool       $hide
 */

defined( 'ABSPATH' ) || exit;

$kinds = sap_update_kinds();
$fit_l = array( 'own' => 'کلمه همین صفحه', 'fit' => 'مرتبط', 'other' => 'مال صفحه دیگر', 'info' => 'جایش مقاله است', 'buy' => 'جایش دسته است' );
// Ruler: 1–3, 4–10 and 11–30 each get a readable share of the width (right = far, left = first).
$x_of  = function ( $p ) {
	$p = max( 1, min( 30, (float) $p ) );
	return round( $p <= 3 ? ( $p - 1 ) / 2 * 24 : ( $p <= 10 ? 24 + ( $p - 3 ) / 7 * 36 : 60 + ( $p - 10 ) / 20 * 40 ), 1 );
};
$text  = sap_upd_brief_text( $c['brief'] ) . ( $a ? "\n\n■ متن‌های آماده\n- " . implode( "\n- ", sap_upd_ai_lines( $a ) ) : '' );
?>
<details class="sap-upd-row<?php echo $top ? ' is-top' : ''; ?><?php echo $hide ? ' is-more' : ''; ?>" data-play="<?php echo esc_attr( $c['play'] ); ?>" data-type="<?php echo esc_attr( $c['type'] ); ?>" data-url="<?php echo esc_attr( $c['url'] ); ?>" <?php echo $hide ? 'hidden' : ''; ?>>
	<summary>
		<span class="sap-upd-page">
			<b><?php echo esc_html( $c['title'] ); ?></b>
			<small><span class="sap-ptype is-<?php echo esc_attr( $c['type'] ); ?>"><?php echo esc_html( $kinds[ $c['type'] ] ?? '' ); ?></span><span><?php echo esc_html( $c['kw'] ); ?></span></small>
		</span>
		<span class="sap-upd-pos">
			<?php if ( null !== $c['pos'] ) : ?>
				<?php $now = $x_of( $c['pos'] ); $to = $x_of( $c['goal_pos'] ); ?>
				<span class="sap-upd-ruler" style="--now:<?php echo esc_attr( $now ); ?>%;--to:<?php echo esc_attr( min( $now, $to ) ); ?>%" role="img" aria-label="<?php echo esc_attr( sprintf( 'جایگاه %s، هدف %s', sap_num( $c['pos'], 1 ), sap_num( $c['goal_pos'] ) ) ); ?>"><i></i></span>
				<em><?php echo esc_html( $now - $to < 1 ? sprintf( 'جایگاه %s، کلیک کم', sap_num( $c['pos'], 1 ) ) : sprintf( 'از %s به %s', sap_num( $c['pos'], 1 ), sap_num( $c['goal_pos'] ) ) ); ?></em>
			<?php else : ?>
				<span class="sap-upd-ruler is-none"></span><em>در گوگل دیده نمی‌شود</em>
			<?php endif; ?>
		</span>
		<span class="sap-upd-gain"><?php if ( $c['gain'] ) : ?><b><bdi dir="ltr">+<?php echo esc_html( sap_num( $c['gain'] ) ); ?></bdi></b><?php endif; ?><small><?php echo esc_html( $plays[ $c['play'] ]['name'] ); ?></small></span>
	</summary>

	<div class="sap-upd-body">
		<div class="sap-upd-why">
			<p><?php echo esc_html( $c['why'] ); ?></p>
			<p class="sap-upd-goal"><b>هدف</b> <?php echo esc_html( $c['goal'] ); ?></p>
		</div>

		<div class="sap-upd-brief">
			<?php foreach ( $c['brief'] as $b ) : ?>
				<section class="<?php echo 'دست نزنید' === $b['t'] ? 'is-safe' : ''; ?>"><h4><?php echo esc_html( $b['t'] ); ?></h4><ul><?php foreach ( $b['items'] as $it ) : ?><li><?php echo esc_html( $it ); ?></li><?php endforeach; ?></ul></section>
			<?php endforeach; ?>
		</div>

		<div data-sap-upd-ai-box><?php if ( $a ) { sap_view( 'upd-ai', array( 'a' => $a ) ); } ?></div>

		<div class="sap-upd-acts">
			<button type="button" class="sap-btn is-small is-primary" data-sap-upd-add><?php echo sap_icon( 'plus', 14 ); // phpcs:ignore ?>افزودن به <?php echo esc_html( sap_period_label( $period ) ); ?></button>
			<button type="button" class="sap-btn is-small is-soft" data-sap-upd-ai <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 14 ); // phpcs:ignore ?><span><?php echo $a ? 'نوشتن دوباره متن‌ها' : 'نوشتن تایتل، متا و متن بخش‌ها'; ?></span></button>
			<a class="sap-btn is-small is-ghost" href="<?php echo esc_url( $c['url'] ); ?>" target="_blank" rel="noopener">دیدن صفحه</a>
		</div>

		<details class="sap-upd-more">
			<summary>ویرایش برنامه قبل از افزودن</summary>
			<form data-sap-upd-form>
				<input type="hidden" name="url" value="<?php echo esc_attr( $c['url'] ); ?>">
				<div class="sap-grid-3">
					<label>کلمه اصلی<input type="text" name="keyword" value="<?php echo esc_attr( $c['kw'] ); ?>"></label>
					<label>کلمات فرعی<input type="text" name="secondary" value="<?php echo esc_attr( implode( '، ', $c['secondary'] ) ); ?>"></label>
					<label>ماه<select name="period"><?php foreach ( $months as $mk => $ml ) : ?><option value="<?php echo esc_attr( $mk ); ?>" <?php selected( $mk, $period ); ?>><?php echo esc_html( $ml ); ?></option><?php endforeach; ?></select></label>
				</div>
				<label>هدف<input type="text" name="goal" value="<?php echo esc_attr( $c['goal'] ); ?>"></label>
				<label>برنامه برای نویسنده<textarea name="todo" rows="10" data-sap-upd-todo><?php echo esc_textarea( $text ); ?></textarea></label>
				<button type="submit" class="sap-btn is-small is-primary">ثبت در تقویم</button>
			</form>
		</details>

		<?php if ( $c['queries'] ) : ?>
			<details class="sap-upd-more">
				<summary>جستجوهای این صفحه در سرچ کنسول (<?php echo esc_html( sap_num( count( $c['queries'] ) ) ); ?>)</summary>
				<div class="sap-table-wrap"><table class="sap-table is-compact">
					<thead><tr><th>جستجو</th><th>نمایش</th><th>کلیک</th><th>نرخ کلیک</th><th>جایگاه</th><th>در متن</th><th>نسبت با صفحه</th></tr></thead>
					<tbody>
						<?php foreach ( $c['queries'] as $q ) : ?>
							<tr class="<?php echo in_array( $q['fit'], array( 'own', 'fit' ), true ) ? '' : 'is-muted'; ?>">
								<td><?php echo esc_html( $q['q'] ); ?></td><td><?php echo esc_html( sap_num( $q['impr'] ) ); ?></td><td><?php echo esc_html( sap_num( $q['clicks'] ) ); ?></td><td><?php echo esc_html( sap_num( $q['ctr'], 1 ) ); ?>٪</td><td><?php echo esc_html( sap_num( $q['pos'], 1 ) ); ?></td>
								<td><?php echo esc_html( null === $q['in_text'] ? 'نامشخص' : ( ! $q['in_text'] ? 'نیست' : ( $q['in_head'] ? 'در تیتر' : 'فقط در متن' ) ) ); ?></td>
								<td><?php echo esc_html( $fit_l[ $q['fit'] ] ?? '' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
			</details>
		<?php endif; ?>
	</div>
</details>
