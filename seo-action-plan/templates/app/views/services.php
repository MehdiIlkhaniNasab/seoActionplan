<?php
/**
 * «خدمات و چک‌لیست‌ها»: the agency's playbooks. A rail of services on one side;
 * the chosen service's checklist on the other, stage by stage, edited in place
 * (stages and items added, renamed, moved, removed). Each service keeps a Google
 * Sheet of its checklist that follows every change.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

$services = sap_services();
$roles    = sap_service_roles();
$stds     = sap_standards();
// phpcs:ignore WordPress.Security.NonceVerification
$cur_id   = isset( $_GET['s'] ) ? sanitize_key( wp_unslash( $_GET['s'] ) ) : (string) array_key_first( $services );
$cur      = $services[ $cur_id ] ?? null;
$adding   = ! $cur || isset( $_GET['new'] ); // phpcs:ignore WordPress.Security.NonceVerification
$sheet_ok = sap_google_connected() && sap_google_has_sheets();
// WP-Cron missed the sheet update (no visits): send it now, once it is two minutes old.
$dirty = $cur ? get_transient( 'sap_svc_dirty_' . $cur_id ) : false;
if ( $dirty && $sheet_ok && time() - (int) $dirty > 120 ) {
	do_action( 'sap_service_sheet_push', $cur_id );
}
$sum      = function ( $sv ) {
	$items = sap_service_items( $sv );
	$min   = 0;
	foreach ( $items as $it ) {
		$min += (int) $it['min'];
	}
	return array( 'n' => count( $items ), 'counted' => count( array_filter( $items, function ( $i ) {
		return '' !== $i['unit'];
	} ) ), 'monthly' => count( array_filter( $items, function ( $i ) {
		return '' !== $i['rep'];
	} ) ), 'hours' => round( $min / 60 ) );
};
?>
<header class="sap-head sap-pb-headline">
	<div>
		<h1>خدمات و چک‌لیست‌ها</h1>
		<p class="sap-muted">چک‌لیست هر خدمت. هر ماه در شناسنامه پروژه، موارد لازم تیک می‌خورند و کارهای همان ماه می‌شوند.</p>
	</div>
	<div class="sap-actions">
	<a class="sap-btn is-ghost" href="<?php echo esc_url( sap_url( 'standards' ) ); ?>">چک‌لیست‌های کار</a>
	<a class="sap-btn is-primary" href="<?php echo esc_url( sap_url( 'services', array( 'new' => 1 ) ) ); ?>"><?php echo sap_icon( 'plus', 16 ); // phpcs:ignore ?>خدمت جدید</a>
	</div>
</header>

<div class="sap-pb">
	<nav class="sap-pb-rail" aria-label="خدمات">
		<?php if ( ! $services ) : ?>
			<p class="sap-muted sap-small">هنوز خدمتی نیست.</p>
		<?php endif; ?>
		<?php foreach ( $services as $sv ) : ?>
			<?php $st = $sum( $sv ); ?>
			<a class="sap-pb-svc<?php echo $sv['id'] === $cur_id && ! $adding ? ' is-on' : ''; ?>" href="<?php echo esc_url( sap_url( 'services', array( 's' => $sv['id'] ) ) ); ?>" <?php echo $sv['id'] === $cur_id && ! $adding ? 'aria-current="page"' : ''; ?>>
				<b><?php echo esc_html( $sv['name'] ); ?></b>
				<span><?php echo esc_html( sprintf( '%s مرحله، %s آیتم', sap_num( count( $sv['phases'] ) ), sap_num( $st['n'] ) ) ); ?></span>
				<?php if ( ! empty( $sv['sheet'] ) ) : ?><i class="sap-pb-sheetdot" title="گوگل شیت دارد"></i><?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="sap-pb-main">
		<?php if ( $adding ) : ?>
			<section class="sap-pb-new">
				<h2>خدمت جدید</h2>
				<p class="sap-muted">عنوان کارها در ستون اول کافی است. ردیف رنگی، سرفصل حساب می‌شود و کلمه «تعداد» جلوی یک کار یعنی هر ماه تعدادش پرسیده شود. فایل‌های ستون‌دار (عنوان، مسئول، توضیحات و ردیف «فاز N») هم خوانده می‌شوند. بعد از ورود همه‌چیز همین‌جا ویرایش می‌شود.</p>
				<form class="sap-form" data-sap-svc-form>
					<input type="hidden" name="id" value="">
					<label>نام خدمت<input type="text" name="name" required maxlength="80" placeholder="مثلاً: بهینه‌سازی ترب"></label>
					<label>شرح کوتاه<input type="text" name="desc" maxlength="600" placeholder="چه چیزی به کارفرما تحویل می‌شود؟"></label>
					<label>مسئول آیتم‌ها، اگر در فایل نیامده<select name="role"><?php foreach ( $roles as $r ) : ?><option><?php echo esc_html( $r ); ?></option><?php endforeach; ?></select></label>
					<label class="sap-pb-drop"><input type="file" name="file" accept=".xlsx,.csv" required><span><?php echo sap_icon( 'log', 22 ); // phpcs:ignore ?><b>فایل اکسل یا CSV چک‌لیست</b><small data-sap-file-name>بکشید و رها کنید یا کلیک کنید</small></span></label>
					<div class="sap-form-foot"><button type="submit" class="sap-btn is-primary">ساخت خدمت از فایل</button></div>
				</form>
			</section>
		<?php else : ?>
			<?php $st = $sum( $cur ); ?>
			<section class="sap-pb-doc" data-sap-svc="<?php echo esc_attr( $cur['id'] ); ?>">
				<header class="sap-pb-doc-head">
					<div class="sap-pb-title">
						<input type="text" class="sap-pb-name" value="<?php echo esc_attr( $cur['name'] ); ?>" data-sap-svc-name aria-label="نام خدمت" maxlength="80">
						<input type="text" class="sap-pb-desc" value="<?php echo esc_attr( (string) ( $cur['desc'] ?? '' ) ); ?>" data-sap-svc-desc placeholder="شرح کوتاه خدمت…" aria-label="شرح خدمت" maxlength="600">
					</div>
					<dl class="sap-pb-stats">
						<div><dt>مرحله</dt><dd><?php echo esc_html( sap_num( count( $cur['phases'] ) ) ); ?></dd></div>
						<div><dt>آیتم</dt><dd><?php echo esc_html( sap_num( $st['n'] ) ); ?></dd></div>
						<div><dt>شمارشی</dt><dd><?php echo esc_html( sap_num( $st['counted'] ) ); ?></dd></div>
						<div><dt>ماهانه</dt><dd><?php echo esc_html( sap_num( $st['monthly'] ) ); ?></dd></div>
						<div><dt>ساعت پایه</dt><dd><?php echo esc_html( sap_num( $st['hours'] ) ); ?></dd></div>
					</dl>
				</header>

				<div class="sap-pb-sheet">
					<?php if ( ! empty( $cur['sheet'] ) ) : ?>
						<span class="sap-pb-sheet-on"><i></i>گوگل شیت همگام است<?php echo ! empty( $cur['sheet_at'] ) ? ' · آخرین نوشتن ' . esc_html( sap_jdate( substr( $cur['sheet_at'], 0, 10 ), 'day' ) . ' ' . sap_fa( substr( $cur['sheet_at'], 11, 5 ) ) ) : ''; ?></span>
						<a class="sap-btn is-small is-ghost" href="<?php echo esc_url( 'https://docs.google.com/spreadsheets/d/' . $cur['sheet'] . '/edit' ); ?>" target="_blank" rel="noopener">باز کردن شیت</a>
						<button type="button" class="sap-btn is-small is-soft" data-sap-svc-sheet>به‌روزرسانی الان</button>
					<?php elseif ( $sheet_ok ) : ?>
						<span class="sap-muted sap-small">این چک‌لیست هنوز گوگل شیت ندارد.</span>
						<button type="button" class="sap-btn is-small is-soft" data-sap-svc-sheet>ساخت گوگل شیت</button>
					<?php else : ?>
						<span class="sap-muted sap-small">برای گوگل شیت چک‌لیست، حساب گوگل را در تنظیمات وصل کنید.</span>
					<?php endif; ?>
					<small class="sap-muted">ویرایش در سکان انجام می‌شود؛ شیت حدود یک دقیقه بعد خودش به‌روز می‌شود.</small>
				</div>

				<ol class="sap-pb-stages">
					<?php foreach ( $cur['phases'] as $pi => $ph ) : ?>
						<?php
						$pmin = 0;
						foreach ( $ph['items'] as $it ) {
							$pmin += (int) $it['min'];
						}
						?>
						<li class="sap-pb-stage<?php echo $pi ? ' is-folded' : ''; ?>" data-pi="<?php echo esc_attr( $pi ); ?>">
							<div class="sap-pb-stage-head">
									<button type="button" class="sap-pb-fold" data-sap-stage-fold aria-expanded="<?php echo $pi ? 'false' : 'true'; ?>" aria-label="باز و بسته کردن مرحله">▾</button>
									<span class="sap-pb-stage-n" aria-hidden="true"><?php echo esc_html( sap_fa( $pi + 1 ) ); ?></span>
									<input type="text" value="<?php echo esc_attr( $ph['name'] ); ?>" data-sap-phase-name aria-label="نام مرحله">
									<small><?php echo esc_html( sprintf( '%s آیتم · %s ساعت', sap_num( count( $ph['items'] ) ), sap_num( round( $pmin / 60, 1 ) ) ) ); ?></small>
									<span class="sap-pb-tools">
										<button type="button" class="sap-icon-btn" data-sap-phase="phase_move" data-dir="up" title="بالاتر" <?php disabled( 0 === $pi ); ?>>↑</button>
										<button type="button" class="sap-icon-btn" data-sap-phase="phase_move" data-dir="down" title="پایین‌تر" <?php disabled( count( $cur['phases'] ) - 1 === $pi ); ?>>↓</button>
										<button type="button" class="sap-icon-btn is-danger" data-sap-phase="phase_delete" title="حذف مرحله"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button>
									</span>
							</div>
							<div class="sap-pb-stage-body">
								<ul class="sap-pb-items">
									<?php foreach ( $ph['items'] as $it ) : ?>
										<?php $it += array( 'rep' => '', 'std' => '' ); ?>
										<li class="sap-pb-item<?php echo '' !== $it['unit'] ? ' is-counted' : ''; ?><?php echo '' !== $it['rep'] ? ' is-monthly' : ''; ?>" data-sap-svc-item="<?php echo esc_attr( $it['id'] ); ?>">
											<div class="sap-pb-item-main">
												<input type="text" class="sap-pb-item-t" data-f="t" value="<?php echo esc_attr( $it['t'] ); ?>" aria-label="عنوان آیتم">
												<textarea class="sap-pb-item-n" data-f="notes" rows="1" placeholder="توضیح (اختیاری)" aria-label="توضیح آیتم"><?php echo esc_textarea( $it['notes'] ); ?></textarea>
											</div>
											<div class="sap-pb-item-meta">
												<label class="sap-pb-chip"><span>مسئول</span><select data-f="role"><?php foreach ( array_unique( array_merge( $roles, array( $it['role'] ) ) ) as $r ) : ?><option <?php selected( $r, $it['role'] ); ?>><?php echo esc_html( $r ); ?></option><?php endforeach; ?></select></label>
												<label class="sap-pb-chip<?php echo '' !== $it['unit'] ? ' is-set' : ''; ?>" title="کار شمارشی؟ واحدش را بنویسید (محصول، مقاله…). خالی یعنی یک کار"><span>واحد</span><input type="text" data-f="unit" value="<?php echo esc_attr( $it['unit'] ); ?>" placeholder="—" size="6"></label>
												<label class="sap-pb-chip<?php echo '' !== $it['rep'] ? ' is-set' : ''; ?>" title="ماهانه: در شناسنامه با یک کلیک همه موارد ماهانه تیک می‌خورند"><span>تکرار</span><select data-f="rep"><?php foreach ( array( '' => 'یک‌بار', 'm' => 'ماهانه', 'ms' => 'ماهانه، اول ماه' ) as $rv => $rl ) : ?><option value="<?php echo esc_attr( $rv ); ?>" <?php selected( $rv, $it['rep'] ); ?>><?php echo esc_html( $rl ); ?></option><?php endforeach; ?></select></label>
												<?php $std_on = (string) ( sap_standard_by_name( $it['std'] )['id'] ?? '' ); ?>
												<label class="sap-pb-chip<?php echo '' !== $std_on ? ' is-set' : ''; ?>" title="چک‌لیستی که روی کارهای این آیتم گذاشته می‌شود"><span>چک‌لیست</span><select data-f="std"><option value="">—</option><?php foreach ( $stds as $sd ) : ?><option value="<?php echo esc_attr( $sd['id'] ); ?>" <?php selected( $sd['id'], $std_on ); ?>><?php echo esc_html( $sd['name'] ); ?></option><?php endforeach; ?></select></label>
												<label class="sap-pb-chip" title="زمان برای هر واحد (یا کل آیتم)"><input type="number" data-f="min" value="<?php echo esc_attr( (int) $it['min'] ); ?>" min="5" step="5"><span>دقیقه</span></label>
												<span class="sap-pb-tools">
													<button type="button" class="sap-icon-btn" data-sap-item-move="up" title="بالاتر">↑</button>
													<button type="button" class="sap-icon-btn" data-sap-item-move="down" title="پایین‌تر">↓</button>
													<button type="button" class="sap-icon-btn is-danger" data-sap-svc-rm title="حذف آیتم"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button>
												</span>
											</div>
										</li>
									<?php endforeach; ?>
								</ul>
								<form class="sap-pb-add" data-sap-item-add>
									<input type="text" name="t" placeholder="آیتم تازه در این مرحله، مثلاً «اتصال درگاه پرداخت و تست خرید»" aria-label="آیتم تازه" required>
									<select name="role" aria-label="نقش"><?php foreach ( $roles as $r ) : ?><option><?php echo esc_html( $r ); ?></option><?php endforeach; ?></select>
									<button type="submit" class="sap-btn is-small">افزودن</button>
								</form>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
				<form class="sap-pb-add is-stage" data-sap-phase-add>
					<input type="text" name="name" placeholder="مرحله تازه، مثلاً «فاز ۱۳ — آموزش پنل به کارفرما»" aria-label="مرحله تازه" required>
					<button type="submit" class="sap-btn is-small is-soft"><?php echo sap_icon( 'plus', 14 ); // phpcs:ignore ?>افزودن مرحله</button>
				</form>

				<details class="sap-pb-danger">
					<summary><?php echo sap_can() ? 'جایگزینی با فایل جدید یا حذف خدمت' : 'جایگزینی با فایل جدید'; ?></summary>
					<form class="sap-form" data-sap-svc-form>
						<input type="hidden" name="id" value="<?php echo esc_attr( $cur['id'] ); ?>">
						<input type="hidden" name="name" value="<?php echo esc_attr( $cur['name'] ); ?>">
						<input type="hidden" name="desc" value="<?php echo esc_attr( (string) ( $cur['desc'] ?? '' ) ); ?>">
						<label>فایل جدید (همه مرحله‌ها و آیتم‌ها جایگزین می‌شوند)<input type="file" name="file" accept=".xlsx,.csv" required></label>
						<div class="sap-form-foot">
							<button type="submit" class="sap-btn">جایگزینی چک‌لیست</button>
							<?php if ( sap_can() ) : ?><button type="button" class="sap-btn is-ghost is-danger" data-sap-svc-del>حذف این خدمت</button><?php endif; ?>
						</div>
					</form>
				</details>
			</section>
		<?php endif; ?>
	</div>
</div>
