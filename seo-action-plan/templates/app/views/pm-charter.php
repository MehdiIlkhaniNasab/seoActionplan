<?php
/**
 * Project charters for project managers: pick a project, read and edit its
 * charter (contract, team and hours, services) and run the planner.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

$projects = sap_projects();
$pid      = absint( $_GET['p'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
if ( ! $pid && $projects ) {
	$pid = (int) $projects[0]['id'];
}
$project = $pid ? sap_project( $pid ) : null;
?>
<header class="sap-head sap-pb-headline">
	<div>
		<h1>شناسنامه پروژه‌ها</h1>
		<p class="sap-muted">قرارداد، تیم و ساعت هر نفر، و خدمات هر پروژه؛ برنامه‌ریز کارها را از روی همین‌ها می‌سازد.</p>
	</div>
	<?php if ( $projects ) : ?>
		<form method="get" class="sap-pchart-pick">
			<select name="p" aria-label="پروژه" onchange="this.form.submit()">
				<?php foreach ( $projects as $p ) : ?>
					<option value="<?php echo esc_attr( $p['id'] ); ?>" <?php selected( (int) $p['id'], $pid ); ?>><?php echo esc_html( $p['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><button type="submit" class="sap-btn">نمایش</button></noscript>
		</form>
	<?php endif; ?>
</header>
<?php if ( $project ) : ?>
	<?php sap_view( 'project-charter', array( 'project' => $project ) ); ?>
<?php else : ?>
	<p class="sap-card sap-muted">هنوز پروژه‌ای ساخته نشده است.</p>
<?php endif; ?>
