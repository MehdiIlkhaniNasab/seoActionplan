<?php
/**
 * «پیش‌نویس کارها»: half-made tasks of the current person (from the notebook,
 * or a task form saved half-way). Only that person sees them.
 *
 *  - form: under a task form (the project manager's «ثبت کار جدید», a project's
 *    action plan): a click fills the form with the draft, the rest is completed
 *    there; the form can be saved as a draft too.
 *  - desk: on a manager's desk (no task form there): pick the project and
 *    complete the draft in that project's action plan.
 *
 * @package SeoActionPlan
 * @var string $mode       form|desk
 * @var int    $project_id The project of the form (action plan), 0 elsewhere.
 * @var string $auto       Draft to fill on load (opened from the desk).
 */

defined( 'ABSPATH' ) || exit;

if ( ! sap_drafts_allowed() ) {
	return;
}
$mode       = isset( $mode ) && 'desk' === $mode ? 'desk' : 'form';
$project_id = (int) ( $project_id ?? 0 );
$auto       = (string) ( $auto ?? '' );
$drafts     = sap_drafts_all();
$when_l     = array( 'now' => 'امروز', 'soon' => 'این هفته', 'later' => 'بعداً' );
$projects   = array();
foreach ( sap_projects() as $p ) {
	$projects[ (int) $p['id'] ] = $p['name'];
}
if ( 'desk' === $mode && ! $drafts ) {
	echo '<section class="sap-drafts is-desk" id="drafts" data-sap-drafts data-mode="desk" hidden></section>';
	return;
}
?>
<section class="sap-drafts is-<?php echo esc_attr( $mode ); ?>" id="drafts" data-sap-drafts data-mode="<?php echo esc_attr( $mode ); ?>" data-project="<?php echo esc_attr( $project_id ); ?>" data-auto="<?php echo esc_attr( $auto ); ?>" aria-label="پیش‌نویس کارها">
	<header class="sap-drafts-head">
		<h3>پیش‌نویس کارها<?php if ( $drafts ) : ?> <em><?php echo esc_html( sap_num( count( $drafts ) ) ); ?></em><?php endif; ?></h3>
		<?php if ( 'form' === $mode ) : ?>
			<button type="button" class="sap-linkbtn" data-sap-draft-save>فرم را به‌عنوان پیش‌نویس نگه دار</button>
		<?php endif; ?>
	</header>
	<?php if ( ! $drafts ) : ?>
		<p class="sap-drafts-empty">پیش‌نویسی ندارید. در «ذهنت را خالی کن» کنار هر مورد «به پیش‌نویس کار» را بزنید، یا فرم نیمه‌کاره را نگه دارید تا بعداً کاملش کنید.</p>
	<?php else : ?>
		<p class="sap-drafts-hint"><?php echo 'form' === $mode ? 'روی هر پیش‌نویس بزنید تا فرم بالا با آن پر شود؛ مسئول، توضیحات و ددلاین را کامل کنید و ثبت کنید.' : 'پروژه را انتخاب کنید تا پیش‌نویس در اکشن پلن همان پروژه باز شود و آن‌جا کاملش کنید.'; ?></p>
		<ul class="sap-drafts-list">
			<?php foreach ( $drafts as $d ) : ?>
				<?php
				$f    = (array) $d['f'];
				$pid  = (int) ( $f['project_id'] ?? 0 );
				$have = array_filter( array(
					! empty( $f['assignee'] ) && '' !== (string) sap_user_name( (int) $f['assignee'] ) ? 'مسئول: ' . sap_user_name( (int) $f['assignee'] ) : '',
					! empty( $f['due_date'] ) ? 'ددلاین ' . sap_jdate( $f['due_date'], 'day' ) : '',
					! empty( $f['notes'] ) ? 'توضیحات دارد' : '',
				) );
				?>
				<li class="sap-draft<?php echo $auto === $d['id'] ? ' is-on' : ''; ?>" data-id="<?php echo esc_attr( $d['id'] ); ?>" data-f="<?php echo esc_attr( wp_json_encode( $f, JSON_UNESCAPED_UNICODE ) ); ?>">
					<?php if ( 'form' === $mode ) : ?>
						<button type="button" class="sap-draft-main" data-sap-draft-fill>
					<?php else : ?>
						<div class="sap-draft-main">
					<?php endif; ?>
						<b><?php echo esc_html( $f['title'] ?? '' ); ?></b>
						<span class="sap-draft-meta">
							<?php if ( ! empty( $d['when'] ) ) : ?><i class="sap-draft-when is-<?php echo esc_attr( $d['when'] ); ?>"><?php echo esc_html( $when_l[ $d['when'] ] ); ?></i><?php endif; ?>
							<?php if ( $pid && isset( $projects[ $pid ] ) ) : ?><i class="sap-draft-proj<?php echo $project_id && $project_id !== $pid ? ' is-other' : ''; ?>"><?php echo esc_html( $projects[ $pid ] ); ?></i><?php endif; ?>
							<small><?php echo esc_html( ( ! empty( $d['from'] ) ? 'از ذهن‌ریزی، ' : 'نیمه‌کاره، ' ) . sap_jdate( substr( (string) $d['at'], 0, 10 ), 'day' ) ); ?></small>
							<?php if ( $have ) : ?><small class="sap-draft-have"><?php echo esc_html( implode( '، ', $have ) ); ?></small><?php endif; ?>
						</span>
					<?php echo 'form' === $mode ? '</button>' : '</div>'; ?>
					<?php if ( 'desk' === $mode ) : ?>
						<span class="sap-draft-go">
							<label class="screen-reader-text" for="sap-draft-p-<?php echo esc_attr( $d['id'] ); ?>">پروژه</label>
							<select id="sap-draft-p-<?php echo esc_attr( $d['id'] ); ?>" data-sap-draft-proj>
								<?php foreach ( $projects as $k => $name ) : ?>
									<option value="<?php echo esc_url( sap_project_url( $k, 'plan', array( 'draft' => $d['id'] ) ) . '#capture' ); ?>" <?php selected( $k, $pid ); ?>><?php echo esc_html( $name ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="button" class="sap-btn is-small" data-sap-draft-go>تکمیل در اکشن پلن</button>
						</span>
					<?php endif; ?>
					<button type="button" class="sap-icon-btn sap-draft-del" data-sap-draft-del title="حذف پیش‌نویس" aria-label="حذف پیش‌نویس «<?php echo esc_attr( $f['title'] ?? '' ); ?>»"><?php echo sap_icon( 'x', 14 ); // phpcs:ignore ?></button>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
