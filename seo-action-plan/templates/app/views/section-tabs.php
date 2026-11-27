<?php
/**
 * Manage a project's sections (add, rename, delete) — for the project
 * manager's panel; the action plan has the same control beside its tabs.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

if ( ! sap_can() && ! sap_is_pm() ) {
	return;
}
$secs = sap_sections( $project );
?>
<nav class="sap-sections is-manage" data-sap-sections="<?php echo esc_attr( $project['id'] ); ?>" aria-label="بخش‌های پروژه">
	<span class="sap-sections-label">بخش‌ها:</span>
	<?php foreach ( $secs as $k => $s ) : ?>
		<span class="sap-sections-pill" style="--c:<?php echo esc_attr( $s['color'] ); ?>" data-key="<?php echo esc_attr( $k ); ?>"><i></i><?php echo esc_html( $s['name'] ); ?></span>
	<?php endforeach; ?>
	<details class="sap-sections-add">
		<summary><?php echo sap_icon( 'plus', 14 ); // phpcs:ignore ?><?php echo $secs ? 'بخش' : 'تعریف بخش‌های پروژه'; ?></summary>
		<form data-sap-section-add>
			<input type="text" name="name" required maxlength="40" placeholder="مثلاً: ترب، باسلام، طراحی سایت">
			<button type="submit" class="sap-btn is-small is-primary">افزودن</button>
		</form>
		<?php if ( $secs ) : ?>
			<ul class="sap-sections-edit">
				<?php foreach ( $secs as $k => $s ) : ?>
					<li data-key="<?php echo esc_attr( $k ); ?>"><i style="background:<?php echo esc_attr( $s['color'] ); ?>"></i><input type="text" value="<?php echo esc_attr( $s['name'] ); ?>" data-sap-section-name maxlength="40" aria-label="نام بخش"><button type="button" class="sap-icon-btn" data-sap-section-del title="حذف بخش (کارهایش «بدون بخش» می‌شوند)"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</details>
</nav>
