<?php
/**
 * «چک‌لیست‌های کار»: the agency's own checklists, one per kind of work. A rail
 * of checklists; the chosen one as a plain numbered list, edited in place like a
 * document. New ones are typed (one item per line) or come from an Excel file,
 * a checklist per tab. All live in one Google Sheet, a tab each.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

$stds     = sap_standards();
// phpcs:ignore WordPress.Security.NonceVerification
$cur_id   = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : (string) array_key_first( $stds );
$cur      = $stds[ $cur_id ] ?? null;
$adding   = ! $cur || isset( $_GET['new'] ); // phpcs:ignore WordPress.Security.NonceVerification
$sheet_ok = sap_google_connected() && sap_google_has_sheets();
$sheet    = sap_std_sheet_id();
if ( $sheet && $sheet_ok && ( $d = get_transient( 'sap_std_dirty' ) ) && time() - (int) $d > 120 ) {
	do_action( 'sap_std_sheet_push' ); // WP-Cron missed it.
}
$sheet_url = $sheet ? 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit' : '';
$meta      = function ( $s ) {
	return sap_num( count( $s['steps'] ) ) . ' مورد' . ( '' !== $s['unit'] ? ' · برای هر ' . $s['unit'] : '' );
};
?>
<header class="sap-ck-top">
	<div>
		<h1>چک‌لیست‌های کار</h1>
		<p>برای هر نوع کار یک چک‌لیست. روی تسک گذاشته می‌شود و تا موارد اجباری تیک نخورند، کار بسته نمی‌شود.</p>
	</div>
	<?php if ( $stds ) : ?>
		<a class="sap-btn is-primary" href="<?php echo esc_url( sap_url( 'standards', array( 'new' => 1 ) ) ); ?>"><?php echo sap_icon( 'plus', 16 ); // phpcs:ignore ?>چک‌لیست جدید</a>
	<?php endif; ?>
</header>

<div class="sap-ck<?php echo $stds ? '' : ' is-empty'; ?>">
	<?php if ( $stds ) : ?>
		<nav class="sap-pb-rail" aria-label="چک‌لیست‌ها">
			<?php foreach ( $stds as $s ) : ?>
				<?php $on = $s['id'] === $cur_id && ! $adding; ?>
				<a class="sap-pb-svc<?php echo $on ? ' is-on' : ''; ?>" href="<?php echo esc_url( sap_url( 'standards', array( 's' => $s['id'] ) ) ); ?>" <?php echo $on ? 'aria-current="page"' : ''; ?>>
					<b><?php echo esc_html( $s['name'] ); ?></b>
					<span><?php echo esc_html( $meta( $s ) ); ?></span>
				</a>
			<?php endforeach; ?>
			<?php if ( $sheet_url ) : ?>
				<a class="sap-ck-sheet" href="<?php echo esc_url( $sheet_url ); ?>" target="_blank" rel="noopener">گوگل شیت چک‌لیست‌ها ↗</a>
			<?php endif; ?>
		</nav>
	<?php endif; ?>

	<?php if ( $adding ) : ?>
		<section class="sap-ck-doc sap-ck-new">
			<h2><?php echo $stds ? 'چک‌لیست جدید' : 'اولین چک‌لیست را بسازید'; ?></h2>
			<p class="sap-ck-lead">موارد را بنویسید، هر خط یک مورد. یا فایل اکسل بدهید تا هر تب آن یک چک‌لیست شود.</p>
			<form class="sap-ck-form" data-sap-std-form>
				<label class="sap-ck-field"><span>نام</span><input type="text" name="name" maxlength="80" placeholder="مثلاً: انتشار محتوا" autocomplete="off"></label>
				<label class="sap-ck-field"><span>تکرار برای هر</span><input type="text" name="unit" maxlength="20" placeholder="مقاله، محصول… یا خالی" autocomplete="off"></label>
				<label class="sap-ck-field is-wide"><span>موارد</span><textarea name="items" rows="7" placeholder="نوشتن عنوان و متادیسکریپشن&#10;بهینه‌سازی تصاویر&#10;لینک داخلی به صفحه هدف"></textarea></label>
				<label class="sap-ck-drop is-wide">
					<input type="file" name="file" accept=".xlsx,.csv">
					<b>یا فایل اکسل</b>
					<small data-sap-file-name>ستون‌ها: «مورد»، «توضیح»، «ضروری» · نام تب: «انتشار محتوا (هر مقاله)»</small>
				</label>
				<div class="sap-ck-actions is-wide">
					<button type="submit" class="sap-btn is-primary">ساخت چک‌لیست</button>
					<?php if ( $stds ) : ?><a class="sap-btn is-ghost" href="<?php echo esc_url( sap_url( 'standards' ) ); ?>">انصراف</a><?php endif; ?>
				</div>
			</form>
		</section>
	<?php else : ?>
		<?php $per = '' !== $cur['unit']; ?>
		<section class="sap-ck-doc" data-sap-std="<?php echo esc_attr( $cur['id'] ); ?>">
			<input type="text" class="sap-ck-title" value="<?php echo esc_attr( $cur['name'] ); ?>" data-sap-std-f="name" aria-label="نام چک‌لیست" maxlength="80">
			<div class="sap-ck-rules">
				<label class="sap-ck-unit">تکرار برای هر <input type="text" value="<?php echo esc_attr( $cur['unit'] ); ?>" data-sap-std-f="unit" placeholder="یک‌بار" maxlength="20" aria-label="واحد تکرار"></label>
				<?php if ( $per ) : ?>
					<label class="sap-ck-opt"><input type="checkbox" data-sap-std-f="link" <?php checked( ! empty( $cur['link'] ) ); ?>> لینک هر <?php echo esc_html( $cur['unit'] ); ?> ثبت شود</label>
				<?php endif; ?>
			</div>

			<ol class="sap-ck-list">
				<?php foreach ( $cur['steps'] as $s ) : ?>
					<li class="<?php echo $s['req'] ? '' : 'is-opt'; ?>" data-sap-std-step="<?php echo esc_attr( $s['id'] ); ?>">
						<div class="sap-ck-text">
							<input type="text" value="<?php echo esc_attr( $s['t'] ); ?>" data-k="t" aria-label="متن مورد">
							<input type="text" class="sap-ck-hint" value="<?php echo esc_attr( (string) ( $s['h'] ?? '' ) ); ?>" data-k="h" placeholder="توضیح (اختیاری)" aria-label="توضیح مورد">
						</div>
						<button type="button" class="sap-ck-req" data-sap-std-op="req" aria-pressed="<?php echo $s['req'] ? 'false' : 'true'; ?>" title="مورد اجباری باید تیک بخورد تا کار بسته شود؛ برای تغییر کلیک کنید"><?php echo $s['req'] ? 'اجباری' : 'اختیاری'; ?></button>
						<span class="sap-ck-tools">
							<button type="button" data-sap-std-op="move" data-dir="up" aria-label="بالاتر">↑</button>
							<button type="button" data-sap-std-op="move" data-dir="down" aria-label="پایین‌تر">↓</button>
							<button type="button" class="is-danger" data-sap-std-op="remove" aria-label="حذف"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button>
						</span>
					</li>
				<?php endforeach; ?>
			</ol>
			<form class="sap-ck-add" data-sap-std-add>
				<span aria-hidden="true">+</span>
				<input type="text" name="t" placeholder="مورد تازه… (چند خط را یک‌جا Paste کنید)" aria-label="مورد تازه" autocomplete="off">
			</form>

			<footer class="sap-ck-foot">
				<?php if ( $sheet_url ) : ?>
					<span class="sap-ck-sync"><i></i>همگام با گوگل شیت</span>
					<button type="button" class="sap-linkbtn" data-sap-std-op="pull" title="موارد این چک‌لیست از تب گوگل شیتش خوانده و جایگزین می‌شود">دریافت تغییرات از شیت</button>
				<?php elseif ( $sheet_ok ) : ?>
					<button type="button" class="sap-linkbtn" data-sap-std-op="sheet">ساخت گوگل شیت</button>
				<?php endif; ?>
				<label class="sap-linkbtn">جایگزینی با فایل اکسل<input type="file" accept=".xlsx,.csv" data-sap-std-replace hidden></label>
				<?php if ( sap_can() ) : ?><button type="button" class="sap-linkbtn is-danger" data-sap-std-op="delete">حذف چک‌لیست</button><?php endif; ?>
			</footer>
		</section>
	<?php endif; ?>
</div>
