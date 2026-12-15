<?php
/**
 * «استانداردهای کار»: how each kind of work is done right. A rail of standards;
 * the chosen one in three parts (before, for every unit, after), each step
 * required or optional, waiting or not — edited in place, with a live preview of
 * the grid a task gets. All standards live in one Google Sheet, a tab each:
 * Sokan writes every change; a tab edited in the sheet can be read back.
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
$parts = sap_std_parts();
?>
<header class="sap-head sap-pb-headline">
	<div>
		<h1>استانداردهای کار</h1>
		<p class="sap-muted">تعریف «درست انجام شده» برای هر نوع کار. روی هر تسک گذاشته می‌شود و تا مراحل ضروری کامل نشود، کار بسته نمی‌شود.</p>
	</div>
	<span class="sap-std-headacts">
		<a class="sap-btn is-ghost" href="<?php echo esc_url( sap_url( 'services' ) ); ?>">خدمات و چک‌لیست‌ها</a>
		<a class="sap-btn is-primary" href="<?php echo esc_url( sap_url( 'standards', array( 'new' => 1 ) ) ); ?>"><?php echo sap_icon( 'plus', 16 ); // phpcs:ignore ?>استاندارد جدید</a>
	</span>
</header>

<div class="sap-pb">
	<nav class="sap-pb-rail" aria-label="استانداردها">
		<?php foreach ( $stds as $s ) : ?>
			<a class="sap-pb-svc<?php echo $s['id'] === $cur_id && ! $adding ? ' is-on' : ''; ?>" href="<?php echo esc_url( sap_url( 'standards', array( 's' => $s['id'] ) ) ); ?>" <?php echo $s['id'] === $cur_id && ! $adding ? 'aria-current="page"' : ''; ?>>
				<b><?php echo esc_html( $s['name'] ); ?></b>
				<span><?php echo esc_html( sap_num( count( $s['steps'] ) ) . ' مرحله · ' . ( '' !== $s['unit'] ? 'برای هر ' . $s['unit'] : 'یک‌باره' ) ); ?></span>
			</a>
		<?php endforeach; ?>
		<div class="sap-std-railfoot">
			<?php if ( $sheet ) : ?>
				<a class="sap-btn is-small is-ghost" href="<?php echo esc_url( 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit' ); ?>" target="_blank" rel="noopener">گوگل شیت استانداردها</a>
			<?php elseif ( $sheet_ok ) : ?>
				<button type="button" class="sap-btn is-small is-soft" data-sap-std-global="sheet">ساخت گوگل شیت</button>
			<?php endif; ?>
			<button type="button" class="sap-linkbtn" data-sap-std-global="restore" title="استانداردهای پیش‌فرضی که حذف شده‌اند برمی‌گردند؛ ویرایش‌ها دست نمی‌خورند">بازگردانی پیش‌فرض‌ها</button>
		</div>
	</nav>

	<div class="sap-pb-main">
		<?php if ( $adding ) : ?>
			<section class="sap-pb-new">
				<h2>استاندارد جدید</h2>
				<p class="sap-muted">اسم و واحد را بدهید و مراحل را همین‌جا اضافه کنید، یا فایل اکسل یا CSV با ستون‌های «مرحله، بخش، ضروری، منتظر» بارگذاری کنید. «بخش» یکی از «قبل از شروع»، «برای هر واحد» یا «بعد از پایان» است.</p>
				<form class="sap-form" data-sap-std-form>
					<div class="sap-grid-2">
						<label>نام استاندارد<input type="text" name="name" required maxlength="80" placeholder="مثلاً: آپلود محصول دیجی‌کالا"></label>
						<label>واحد (برای کار تکرارشونده)<input type="text" name="unit" maxlength="20" placeholder="محصول، مقاله، صفحه… — خالی یعنی یک‌باره"></label>
					</div>
					<label>کلمات تشخیص از عنوان تسک (با ویرگول)<input type="text" name="match" maxlength="300" placeholder="آپلود محصول دیجی‌کالا, ثبت کالا دیجی‌کالا"></label>
					<label class="sap-pb-drop"><input type="file" name="file" accept=".xlsx,.csv"><span><?php echo sap_icon( 'log', 22 ); // phpcs:ignore ?><b>فایل مراحل (اختیاری)</b><small data-sap-file-name>بکشید و رها کنید یا کلیک کنید</small></span></label>
					<div class="sap-form-foot"><button type="submit" class="sap-btn is-primary">ساخت استاندارد</button></div>
				</form>
			</section>
		<?php else : ?>
			<?php $per = '' !== $cur['unit']; ?>
			<section class="sap-pb-doc sap-std-doc" data-sap-std="<?php echo esc_attr( $cur['id'] ); ?>">
				<header class="sap-pb-doc-head">
					<div class="sap-pb-title">
						<input type="text" class="sap-pb-name" value="<?php echo esc_attr( $cur['name'] ); ?>" data-sap-std-f="name" aria-label="نام استاندارد" maxlength="80">
						<input type="text" class="sap-pb-desc" value="<?php echo esc_attr( (string) $cur['desc'] ); ?>" data-sap-std-f="desc" placeholder="یک جمله: این استاندارد چه چیزی را تضمین می‌کند؟" aria-label="شرح" maxlength="300">
					</div>
				</header>

				<div class="sap-std-rules">
					<label class="sap-std-unit"><span>واحد</span><input type="text" value="<?php echo esc_attr( $cur['unit'] ); ?>" data-sap-std-f="unit" placeholder="یک‌باره" maxlength="20" title="محصول، مقاله، صفحه… خالی یعنی کار یک‌باره (بدون جدول)"></label>
					<label class="sap-std-match"><span>تشخیص از عنوان</span><input type="text" value="<?php echo esc_attr( $cur['match'] ); ?>" data-sap-std-f="match" placeholder="کلمات با ویرگول" maxlength="300"></label>
					<?php if ( $per ) : ?>
						<label class="sap-check"><input type="checkbox" data-sap-std-f="link" <?php checked( ! empty( $cur['link'] ) ); ?>> لینک خروجی هر <?php echo esc_html( $cur['unit'] ); ?> لازم است</label>
						<label class="sap-check"><input type="checkbox" data-sap-std-f="sample" <?php checked( ! empty( $cur['sample'] ) ); ?>> نمونه اول تأیید شود</label>
					<?php endif; ?>
				</div>

				<div class="sap-pb-sheet">
					<?php if ( $sheet ) : ?>
						<span class="sap-pb-sheet-on"><i></i>گوگل شیت همگام است<?php echo get_option( 'sap_std_sheet_at' ) ? ' · ' . esc_html( sap_jdate( substr( get_option( 'sap_std_sheet_at' ), 0, 10 ), 'day' ) . ' ' . sap_fa( substr( get_option( 'sap_std_sheet_at' ), 11, 5 ) ) ) : ''; ?></span>
						<a class="sap-btn is-small is-ghost" href="<?php echo esc_url( 'https://docs.google.com/spreadsheets/d/' . $sheet . '/edit' ); ?>" target="_blank" rel="noopener">باز کردن تب</a>
						<button type="button" class="sap-btn is-small is-soft" data-sap-std-op="pull" title="مراحل این استاندارد از تب گوگل شیتش خوانده و جایگزین می‌شود">دریافت تغییرات از شیت</button>
						<button type="button" class="sap-btn is-small is-ghost" data-sap-std-op="sheet">نوشتن در شیت</button>
					<?php elseif ( $sheet_ok ) : ?>
						<span class="sap-muted sap-small">استانداردها هنوز گوگل شیت ندارند.</span>
						<button type="button" class="sap-btn is-small is-soft" data-sap-std-op="sheet">ساخت گوگل شیت</button>
					<?php else : ?>
						<span class="sap-muted sap-small">برای گوگل شیت، حساب گوگل را در تنظیمات وصل کنید.</span>
					<?php endif; ?>
				</div>

				<?php foreach ( $parts as $part => $plabel ) : ?>
					<?php
					if ( 'row' === $part && ! $per ) {
						continue;
					}
					$steps = sap_std_steps( $cur, $part );
					$title = 'row' === $part ? 'برای هر ' . $cur['unit'] : ( $per ? $plabel : ( 'pre' === $part ? 'قبل از شروع' : 'مراحل' ) );
					?>
					<section class="sap-std-part is-<?php echo esc_attr( $part ); ?>">
						<h3><?php echo esc_html( $title ); ?> <small><?php echo esc_html( 'row' === $part ? 'هر مرحله یک ستون جدول کار است' : ( 'pre' === $part ? 'یک بار، پیش از کار اصلی' : 'یک بار، در پایان' ) ); ?></small></h3>
						<ol class="sap-std-steps">
							<?php foreach ( $steps as $s ) : ?>
								<li class="sap-std-step<?php echo $s['req'] ? '' : ' is-opt'; ?><?php echo $s['wait'] ? ' is-wait' : ''; ?>" data-sap-std-step="<?php echo esc_attr( $s['id'] ); ?>">
									<input type="text" value="<?php echo esc_attr( $s['t'] ); ?>" data-k="t" aria-label="متن مرحله">
									<label class="sap-std-flag" title="بدون این مرحله کار بسته نمی‌شود"><input type="checkbox" data-k="req" <?php checked( $s['req'] ); ?>> ضروری</label>
									<label class="sap-std-flag is-w" title="منتظر کارفرما یا یک نهاد بیرونی؛ کار را «در انتظار» می‌برد"><input type="checkbox" data-k="wait" <?php checked( $s['wait'] ); ?>> منتظر</label>
									<select data-k="s" aria-label="بخش"><?php foreach ( $parts as $pk => $pl ) : ?><?php if ( 'row' === $pk && ! $per ) { continue; } ?><option value="<?php echo esc_attr( $pk ); ?>" <?php selected( $pk, $part ); ?>><?php echo esc_html( 'row' === $pk ? 'برای هر ' . $cur['unit'] : $pl ); ?></option><?php endforeach; ?></select>
									<span class="sap-pb-tools">
										<button type="button" class="sap-icon-btn" data-sap-std-op="move" data-dir="up" title="بالاتر">↑</button>
										<button type="button" class="sap-icon-btn" data-sap-std-op="move" data-dir="down" title="پایین‌تر">↓</button>
										<button type="button" class="sap-icon-btn is-danger" data-sap-std-op="remove" title="حذف مرحله"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button>
									</span>
								</li>
							<?php endforeach; ?>
						</ol>
						<form class="sap-pb-add" data-sap-std-add="<?php echo esc_attr( $part ); ?>">
							<input type="text" name="t" placeholder="مرحله تازه…" aria-label="مرحله تازه" required>
							<label class="sap-std-flag"><input type="checkbox" name="req" checked> ضروری</label>
							<label class="sap-std-flag is-w"><input type="checkbox" name="wait"> منتظر</label>
							<button type="submit" class="sap-btn is-small">افزودن</button>
						</form>
					</section>
				<?php endforeach; ?>

				<section class="sap-std-preview">
					<h3>روی تسک این‌طور دیده می‌شود <small>نمونه با ۳ <?php echo esc_html( $per ? $cur['unit'] : 'مرحله' ); ?></small></h3>
					<div inert>
						<?php
						$demo = sap_work_build( $cur, 3, $per ? array( $cur['unit'] . ' نمونه ۱', $cur['unit'] . ' نمونه ۲', $cur['unit'] . ' نمونه ۳' ) : array() );
						if ( $demo['rows'] ) {
							$demo['rows'][0]['c'] = array_column( sap_work_steps( $demo, 'row' ), 'id' );
							$demo['rows'][0]['link'] = $demo['link'] ? 'https://example.com/sample' : '';
							$demo['smp'] = 'ok';
						}
						sap_view( 'work-grid', array( 't' => array( 'id' => 0, 'project_id' => 0, 'status' => 'done', 'assignee' => 0, 'created_by' => 0, 'submitted_at' => '', 'work' => $demo ) ) );
						?>
					</div>
				</section>

				<details class="sap-pb-danger">
					<summary><?php echo sap_can() ? 'جایگزینی با فایل یا حذف استاندارد' : 'جایگزینی با فایل'; ?></summary>
					<form class="sap-form" data-sap-std-form>
						<input type="hidden" name="id" value="<?php echo esc_attr( $cur['id'] ); ?>">
						<input type="hidden" name="name" value="<?php echo esc_attr( $cur['name'] ); ?>">
						<label>فایل جدید (همه مراحل جایگزین می‌شوند)<input type="file" name="file" accept=".xlsx,.csv" required></label>
						<div class="sap-form-foot">
							<button type="submit" class="sap-btn">جایگزینی مراحل</button>
							<?php if ( sap_can() ) : ?><button type="button" class="sap-btn is-ghost is-danger" data-sap-std-op="delete">حذف این استاندارد</button><?php endif; ?>
						</div>
					</form>
				</details>
			</section>
		<?php endif; ?>
	</div>
</div>
