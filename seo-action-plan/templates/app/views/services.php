<?php
/**
 * «خدمات»: the agency's services, each with its full checklist (imported from the
 * Excel layout). Every item can say who does it, whether it is counted (product,
 * article…) and how long one takes — the planner builds on these numbers.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

$services = sap_services();
$roles    = sap_service_roles();
?>
<header class="sap-head">
	<div>
		<p class="sap-eyebrow">سُکان</p>
		<h1>خدمات و چک‌لیست‌ها</h1>
		<p class="sap-muted">هر خدمت (طراحی سایت، بهینه‌سازی ترب، باسلام…) یک چک‌لیست کامل صفر تا صد دارد. در شناسنامه هر پروژه خدمت را اضافه می‌کنید، آیتم‌های لازم نداشته را کنار می‌گذارید و تعدادها را می‌دهید؛ برنامه‌ریز از روی همین‌ها کارها را می‌سازد.</p>
	</div>
</header>

<section class="sap-panel sap-svc-new">
	<h2>خدمت جدید</h2>
	<form class="sap-form" data-sap-svc-form>
		<input type="hidden" name="id" value="">
		<div class="sap-grid-2">
			<label>نام خدمت<input type="text" name="name" required maxlength="80" placeholder="مثلاً: بهینه‌سازی ترب"></label>
			<label>فایل چک‌لیست (اکسل یا CSV)<input type="file" name="file" accept=".xlsx,.csv" required></label>
		</div>
		<label>شرح کوتاه (اختیاری)<input type="text" name="desc" maxlength="600" placeholder="چه چیزی تحویل می‌شود؟"></label>
		<p class="sap-muted sap-small">قالب فایل همان قالب چک‌لیست طراحی سایت است: ستون‌های «عنوان تسک ها، مسئول، ددلاین، توضیحات، منابع، وضعیت» و یک ردیف «فاز N — …» در شروع هر فاز.</p>
		<div class="sap-form-foot"><button type="submit" class="sap-btn is-primary">افزودن خدمت</button></div>
	</form>
</section>

<?php if ( ! $services ) : ?>
	<div class="sap-empty"><p>هنوز خدمتی تعریف نشده. اولین چک‌لیست را از بالا بارگذاری کنید.</p></div>
<?php endif; ?>

<?php foreach ( $services as $sv ) : ?>
	<?php $items = sap_service_items( $sv ); ?>
	<details class="sap-panel sap-svc" id="svc-<?php echo esc_attr( $sv['id'] ); ?>" data-sap-svc="<?php echo esc_attr( $sv['id'] ); ?>">
		<summary>
			<b><?php echo esc_html( $sv['name'] ); ?></b>
			<small class="sap-muted"><?php echo esc_html( sprintf( '%s فاز · %s آیتم · %s آیتم شمارشی', sap_num( count( $sv['phases'] ) ), sap_num( count( $items ) ), sap_num( count( array_filter( $items, function ( $i ) { return '' !== $i['unit']; } ) ) ) ) ); ?></small>
		</summary>
		<?php if ( '' !== (string) ( $sv['desc'] ?? '' ) ) : ?><p class="sap-muted"><?php echo esc_html( $sv['desc'] ); ?></p><?php endif; ?>
		<p class="sap-muted sap-small">«واحد» یعنی کار شمارشی است (مثلاً محصول) و تعدادش در شناسنامه هر پروژه پرسیده می‌شود؛ خالی = یک‌بار انجام می‌شود. «دقیقه» زمان یک واحد (یا کل آیتم) است و پایه زمان‌بندی است.</p>
		<?php foreach ( $sv['phases'] as $ph ) : ?>
			<h3 class="sap-svc-phase"><?php echo esc_html( $ph['name'] ); ?> <small><?php echo esc_html( sap_num( count( $ph['items'] ) ) ); ?></small></h3>
			<div class="sap-table-wrap">
				<table class="sap-table sap-svc-items">
					<thead><tr><th>آیتم</th><th>نقش</th><th>واحد</th><th>دقیقه</th><th><span class="screen-reader-text">حذف</span></th></tr></thead>
					<tbody>
						<?php foreach ( $ph['items'] as $it ) : ?>
							<tr data-sap-svc-item="<?php echo esc_attr( $it['id'] ); ?>">
								<td><b><?php echo esc_html( $it['t'] ); ?></b><?php if ( '' !== $it['notes'] ) : ?><small class="sap-muted"><?php echo esc_html( $it['notes'] ); ?></small><?php endif; ?></td>
								<td><select data-f="role" aria-label="نقش"><?php foreach ( array_unique( array_merge( $roles, array( $it['role'] ) ) ) as $r ) : ?><option <?php selected( $r, $it['role'] ); ?>><?php echo esc_html( $r ); ?></option><?php endforeach; ?></select></td>
								<td><input type="text" data-f="unit" value="<?php echo esc_attr( $it['unit'] ); ?>" class="is-tiny" placeholder="—" aria-label="واحد"></td>
								<td><input type="number" data-f="min" value="<?php echo esc_attr( (int) $it['min'] ); ?>" min="5" step="5" class="is-tiny" aria-label="دقیقه"></td>
								<td><button type="button" class="sap-icon-btn" data-sap-svc-rm title="حذف آیتم"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endforeach; ?>
		<form class="sap-form sap-svc-replace" data-sap-svc-form>
			<input type="hidden" name="id" value="<?php echo esc_attr( $sv['id'] ); ?>">
			<div class="sap-grid-2">
				<label>نام<input type="text" name="name" value="<?php echo esc_attr( $sv['name'] ); ?>" required></label>
				<label>جایگزینی چک‌لیست با فایل جدید (اختیاری)<input type="file" name="file" accept=".xlsx,.csv"></label>
			</div>
			<input type="hidden" name="desc" value="<?php echo esc_attr( (string) ( $sv['desc'] ?? '' ) ); ?>">
			<div class="sap-form-foot">
				<button type="submit" class="sap-btn">ذخیره</button>
				<button type="button" class="sap-btn is-ghost" data-sap-svc-del>حذف خدمت</button>
			</div>
		</form>
	</details>
<?php endforeach; ?>
