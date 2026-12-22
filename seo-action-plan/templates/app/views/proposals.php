<?php
/**
 * Problems and suggestions that enter the monthly plan only when approved
 * (technical and off-page). Each one opens to: why it matters, the steps, and
 * every page with its place in WordPress and an edit link.
 *
 * @package SeoActionPlan
 * @var array  $project
 * @var array  $items    Findings (open).
 * @var string $title
 * @var string $here     Return URL.
 * @var string $empty    Text when there is nothing.
 * @var array  $sections Optional section key => label.
 */

defined( 'ABSPATH' ) || exit;

$pid      = $project['id'];
$sections = $sections ?? array();
$base     = sap_site_base( $project );
$prio_of  = function ( $f ) {
	return $f['evidence']['priority'] ?? ( $f['score'] >= 60 ? 'high' : ( $f['score'] >= 35 ? 'medium' : 'low' ) );
};
$main     = array_values( array_filter( $items, function ( $f ) {
	return 'minor' !== ( $f['evidence']['tier'] ?? '' );
} ) );
$minor    = array_values( array_filter( $items, function ( $f ) {
	return 'minor' === ( $f['evidence']['tier'] ?? '' );
} ) );
$row      = function ( $f ) use ( $project, $pid, $sections, $base, $prio_of ) {
	$p     = $prio_of( $f );
	$ev    = (array) $f['evidence'];
	$sec   = $ev['section'] ?? sap_tech_section_of( $f );
	$pages = array_values( array_filter( (array) ( $ev['items'] ?? array() ), 'is_array' ) );
	$cols  = array_diff_key( (array) ( $ev['cols'] ?? array() ), array( 'page' => 1, 'url' => 1 ) );
	if ( ! array_filter( array_column( $pages, 'url' ) ) && '' !== (string) $f['url'] ) {
		array_unshift( $pages, array( 'url' => $f['url'] ) );
	}
	$nc = count( sap_comments( 'finding', $f['id'] ) );
	?>
	<li class="sap-proposal sap-issue is-<?php echo esc_attr( $p ); ?>">
		<input type="checkbox" name="ids[]" value="<?php echo esc_attr( $f['id'] ); ?>" aria-label="انتخاب «<?php echo esc_attr( $f['title'] ); ?>»">
		<details>
			<summary>
				<b><?php echo esc_html( $f['title'] ); ?></b>
				<span class="sap-issue-meta">
					<?php if ( 'high' === $p ) : ?><span class="sap-chip is-bad">مهم</span><?php endif; ?>
					<?php if ( $sec && isset( $sections[ $sec ] ) ) : ?><span><?php echo esc_html( $sections[ $sec ] ); ?></span><?php endif; ?>
					<?php if ( count( $pages ) > 1 ) : ?><span><?php echo esc_html( sap_num( count( $pages ) ) ); ?> ردیف</span><?php endif; ?>
					<?php if ( $nc ) : ?><span><?php echo esc_html( sap_num( $nc ) ); ?> یادداشت</span><?php endif; ?>
				</span>
			</summary>
			<div class="sap-issue-body">
				<div class="sap-issue-how">
					<?php echo sap_steps_html( $f['detail'], $base ); // phpcs:ignore ?>
					<?php if ( ! empty( $ev['deliverable'] ) ) : ?><div class="sap-deliverable"><?php echo sap_steps_html( $ev['deliverable'], $base ); // phpcs:ignore ?></div><?php endif; ?>
					<?php if ( ! empty( $ev['triage'] ) ) : ?><p class="sap-issue-note"><?php echo sap_icon( 'spark', 14 ); // phpcs:ignore ?><span><?php echo esc_html( $ev['triage'] ); ?></span></p><?php endif; ?>
				</div>
				<?php if ( $pages ) : ?>
					<ul class="sap-where-list">
						<?php foreach ( $pages as $i => $it ) : ?>
							<li <?php echo $i >= 10 ? 'class="is-more" hidden' : ''; ?>><?php sap_view( 'where-row', array( 'project' => $project, 'item' => $it, 'cols' => $cols ) ); ?></li>
						<?php endforeach; ?>
					</ul>
					<?php if ( count( $pages ) > 10 ) : ?>
						<button type="button" class="sap-btn is-ghost is-small" data-sap-more-rows>نمایش <?php echo esc_html( sap_num( count( $pages ) - 10 ) ); ?> ردیف دیگر</button>
					<?php endif; ?>
				<?php endif; ?>
				<div class="sap-issue-acts">
					<button class="sap-btn is-small is-primary" type="submit" name="quick" value="plan:<?php echo esc_attr( $f['id'] ); ?>">افزودن به اکشن پلن</button>
					<button class="sap-btn is-small is-soft" type="submit" name="quick" value="resolve:<?php echo esc_attr( $f['id'] ); ?>" title="۳۰ روز دوباره نشان داده نمی‌شود">حل شد</button>
					<button class="sap-btn is-small is-ghost" type="submit" name="quick" value="dismiss:<?php echo esc_attr( $f['id'] ); ?>" title="دیگر نشان داده نمی‌شود">مشکل نیست</button>
					<details class="sap-proposal-notes" <?php echo $nc ? 'open' : ''; ?>>
						<summary>یادداشت</summary>
						<?php sap_view( 'comments', array( 'type' => 'finding', 'object_id' => $f['id'], 'project_id' => $pid ) ); ?>
					</details>
				</div>
			</div>
		</details>
	</li>
	<?php
};
?>
<section class="sap-panel sap-proposals">
	<div class="sap-panel-head">
		<h2><?php echo esc_html( $title ); ?><?php if ( $items ) : ?><small><?php echo esc_html( sap_num( count( $main ) ) ); ?> مورد</small><?php endif; ?></h2>
	</div>
	<?php if ( ! $items ) : ?>
		<p class="sap-empty-good"><?php echo esc_html( $empty ?? 'موردی نیست.' ); ?></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php sap_form_fields( 'sap_findings', array( 'project_id' => $pid, '_return' => $here ) ); ?>
			<div class="sap-issue-bar">
				<label class="sap-check"><input type="checkbox" data-sap-check-all> همه</label>
				<label class="sap-issue-month">ماه اکشن پلن
					<select name="period">
						<?php foreach ( sap_period_options( 2, 1 ) as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, sap_period_current() ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button class="sap-btn is-small is-primary" type="submit" name="do" value="plan">افزودن انتخاب‌شده‌ها</button>
				<button class="sap-btn is-small is-ghost" type="submit" name="do" value="resolve">حل شد</button>
				<button class="sap-btn is-small is-ghost" type="submit" name="do" value="dismiss">مشکل نیست</button>
			</div>
			<?php if ( $main ) : ?>
				<ul class="sap-proposal-list"><?php array_map( $row, $main ); ?></ul>
			<?php endif; ?>
			<?php if ( $minor ) : ?>
				<details class="sap-issue-minor" <?php echo $main ? '' : 'open'; ?>>
					<summary>موارد کم‌اهمیت (<?php echo esc_html( sap_num( count( $minor ) ) ); ?>)</summary>
					<ul class="sap-proposal-list"><?php array_map( $row, $minor ); ?></ul>
				</details>
			<?php endif; ?>
		</form>
	<?php endif; ?>
</section>
