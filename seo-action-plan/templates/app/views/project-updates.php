<?php
/**
 * Content pillar › «آپدیت محتوا»: the month's committed updates, and the update
 * strategy — pages of the keyword map ordered by the clicks an update can win,
 * each with where it stands, where it should get and a ready brief.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid     = $project['id'];
$plays   = sap_upd_plays();
$types   = sap_upd_types();
$ds      = sap_dataset( $pid, 'upd_pages' );
$meta    = (array) ( $ds['meta'] ?? array() );
$cards   = array_filter( $ds ? (array) $ds['payload']['cards'] : array(), function ( $c ) use ( $plays ) {
	return isset( $plays[ $c['play'] ?? '' ] ); // Cards of an older version are ignored until the next analysis.
} );
$period  = sap_period_current( $pid );
$months  = sap_period_options( 0, 2 );
$planned = array();
foreach ( sap_updates( $pid, array( 'period' => $period ) ) as $u ) {
	if ( 'cancelled' !== $u['status'] ) {
		$planned[ sap_norm_url( $u['url'] ) ] = $u;
	}
}
// Pages handled recently (open update, updated in the last 90 days, or changed on
// the site) are not suggested again; they are listed apart so you can see why.
sap_plan_roll_maybe( $project );
sap_update_reconcile_maybe( $pid );
$handled = sap_cplan_handled( $pid );
$resting = array();
foreach ( $cards as $k => $c ) {
	if ( isset( $handled[ $k ] ) || isset( $planned[ $k ] ) ) {
		$resting[ $k ] = $c + array( 'label' => isset( $planned[ $k ] ) ? 'در آپدیت‌های ' . sap_period_label( $period ) : $handled[ $k ]['label'] );
		unset( $cards[ $k ] );
	}
}
$by_play = array();
foreach ( $cards as $c ) {
	$by_play[ $c['play'] ]['n']    = ( $by_play[ $c['play'] ]['n'] ?? 0 ) + 1;
	$by_play[ $c['play'] ]['gain'] = ( $by_play[ $c['play'] ]['gain'] ?? 0 ) + $c['gain'];
}
uasort( $by_play, function ( $a, $b ) {
	return $b['gain'] <=> $a['gain'];
} );
$gain    = array_sum( array_column( $cards, 'gain' ) );
$commit  = sap_commit( $project )['content_upd'];
$need    = min( count( $cards ), max( 0, $commit - count( $planned ) ) );
$ai      = (array) get_option( 'sap_upd_ai_' . $pid, array() );
$keymap  = sap_project_url( $pid, 'keywords' );
?>
<?php sap_view( 'content-slots', array( 'project' => $project, 'kind' => 'upd' ) ); ?>

<section class="sap-panel sap-upd" data-sap-upd="<?php echo esc_attr( $pid ); ?>" data-period="<?php echo esc_attr( $period ); ?>">
	<header class="sap-upd-head">
		<div>
			<h2>استراتژی آپدیت صفحات</h2>
			<?php if ( $cards ) : ?>
				<p class="sap-upd-lead"><?php echo esc_html( sprintf( 'با آپدیت %s صفحه از نقشه محتوایی، حدود %s کلیک بیشتر در ماه در دسترس است.', sap_num( count( $cards ) ), sap_num( $gain ) ) ); ?></p>
			<?php else : ?>
				<p class="sap-upd-lead">صفحه‌های نقشه محتوایی با داده سرچ کنسول سنجیده می‌شوند و هر صفحه یک برنامه روشن می‌گیرد.</p>
			<?php endif; ?>
		</div>
		<div class="sap-upd-tools">
			<?php if ( $cards ) : ?><label class="sap-upd-type"><span class="screen-reader-text">نوع صفحه</span><select data-sap-upd-type><option value="">همه نوع صفحه</option><?php foreach ( $types as $t => $l ) : ?><option value="<?php echo esc_attr( $t ); ?>"><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label><?php endif; ?>
			<button type="button" class="sap-btn <?php echo $ds ? 'is-soft' : 'is-primary'; ?>" data-sap-upd-refresh><?php echo sap_icon( 'refresh', 16 ); // phpcs:ignore ?><span><?php echo $ds ? 'تحلیل دوباره' : 'تحلیل صفحات'; ?></span></button>
		</div>
	</header>

	<?php if ( ! $ds ) : ?>
		<div class="sap-empty"><p>هنوز تحلیلی انجام نشده. «تحلیل صفحات» را بزنید؛ سکان جایگاه و کلیک هر صفحه، متن آن و وضعیت ایندکسش را می‌خواند (۳۰ تا ۹۰ ثانیه).</p></div>
	<?php elseif ( ! $cards ) : ?>
		<div class="sap-empty"><p><?php echo empty( $meta['pages'] ) ? 'در نقشه محتوایی صفحه‌ای با کلمه هدف نیست. اول برای صفحه‌های مهم کلمه هدف بگذارید.' : 'فعلاً صفحه‌ای نیست که آپدیتش کلیک قابل توجهی اضافه کند.'; ?></p><a class="sap-btn is-small is-soft" href="<?php echo esc_url( $keymap ); ?>">باز کردن نقشه محتوایی</a></div>
	<?php else : ?>
		<div class="sap-upd-plays" role="group" aria-label="استراتژی">
			<button type="button" class="is-active" data-sap-upd-play="" aria-pressed="true"><b>همه</b><small><?php echo esc_html( sap_num( count( $cards ) ) ); ?> صفحه</small></button>
			<?php foreach ( $by_play as $p => $x ) : ?>
				<button type="button" data-sap-upd-play="<?php echo esc_attr( $p ); ?>" aria-pressed="false" title="<?php echo esc_attr( $plays[ $p ]['when'] ); ?>"><b><?php echo esc_html( $plays[ $p ]['name'] ); ?></b><small><?php echo esc_html( sap_num( $x['n'] ) . ' صفحه' . ( $x['gain'] ? '، ' . sap_num( $x['gain'] ) . ' کلیک' : '' ) ); ?></small></button>
			<?php endforeach; ?>
		</div>

		<?php if ( $need ) : ?>
			<div class="sap-upd-pick" data-sap-upd-pick>
				<p><?php echo esc_html( sprintf( 'برای کامل شدن تعهد %s، %s صفحه اول این فهرست بیشترین اثر را دارند.', sap_period_label( $period ), sap_num( $need ) ) ); ?></p>
				<button type="button" class="sap-btn is-small is-primary" data-sap-upd-bulk="<?php echo esc_attr( $need ); ?>">افزودن هر <?php echo esc_html( sap_num( $need ) ); ?> صفحه به تقویم</button>
			</div>
		<?php endif; ?>

		<div class="sap-upd-list" data-sap-upd-list>
			<div class="sap-upd-cols" aria-hidden="true"><span>صفحه و کلمه هدف</span><span class="sap-upd-scale"><i>۳۰</i><i>۱۰</i><i>۳</i><i>۱</i></span><span>کلیک بیشتر</span></div>
			<?php $i = 0; foreach ( $cards as $k => $c ) : ?>
				<?php sap_view( 'upd-row', array( 'c' => $c, 'plays' => $plays, 'months' => $months, 'period' => $period, 'top' => $i < $need, 'a' => $ai[ $k ] ?? null, 'hide' => $i >= 25 ) ); ?>
				<?php ++$i; ?>
			<?php endforeach; ?>
			<p class="sap-muted sap-upd-none" data-sap-upd-none hidden>با این فیلتر صفحه‌ای نیست.</p>
			<?php if ( count( $cards ) > 25 ) : ?><button type="button" class="sap-btn is-small is-soft" data-sap-upd-more>نمایش <?php echo esc_html( sap_num( count( $cards ) - 25 ) ); ?> صفحه دیگر</button><?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $ds ) : ?>
		<footer class="sap-upd-foot">
			<p><?php echo esc_html( sprintf( 'تحلیل %s روی %s صفحه نقشه محتوایی.', sap_jdate( $ds['fetched_at'] ), sap_num( (int) ( $meta['pages'] ?? 0 ) ) ) . ( ! empty( $meta['healthy'] ) ? ' ' . sprintf( '%s صفحه وضعیت خوبی دارد و آپدیت لازم ندارد.', sap_num( $meta['healthy'] ) ) : '' ) . ( ! empty( $meta['demand'] ) ? ' ' . sprintf( 'افت %s صفحه فقط از کم شدن جستجوی مردم است و با آپدیت برنمی‌گردد.', sap_num( $meta['demand'] ) ) : '' ) ); ?></p>
			<?php if ( ! empty( $meta['unmapped'] ) ) : ?><p><?php echo esc_html( sprintf( '%s صفحه پرنمایش هنوز کلمه هدف ندارد و سنجیده نشده.', sap_num( $meta['unmapped'] ) ) ); ?> <a href="<?php echo esc_url( $keymap ); ?>">تعیین کلمه در نقشه محتوایی</a></p><?php endif; ?>
			<?php if ( ! empty( $meta['notes'] ) ) : ?><p><?php echo esc_html( implode( '؛ ', $meta['notes'] ) ); ?></p><?php endif; ?>
			<?php if ( $resting ) : ?>
				<details>
					<summary><?php echo esc_html( sprintf( '%s صفحه در برنامه است یا تازه آپدیت شده', sap_num( count( $resting ) ) ) ); ?></summary>
					<ul><?php foreach ( $resting as $x ) : ?><li><a href="<?php echo esc_url( $x['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $x['title'] ); ?></a> <small><?php echo esc_html( $x['label'] ); ?></small></li><?php endforeach; ?></ul>
				</details>
			<?php endif; ?>
		</footer>
	<?php endif; ?>
</section>
