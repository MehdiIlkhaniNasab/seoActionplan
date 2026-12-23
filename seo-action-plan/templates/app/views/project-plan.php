<?php
/**
 * Monthly action plan board.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification
$pid    = $project['id'];
$open   = isset( $_GET['task'] ) ? sap_task( absint( $_GET['task'] ) ) : null;
$period = $open && $open['period'] ? $open['period'] : sap_period_sanitize( sanitize_text_field( wp_unslash( $_GET['period'] ?? '' ) ) );
$ctx    = isset( $_GET['context'] ) && array_key_exists( sanitize_key( $_GET['context'] ), sap_contexts() ) ? sanitize_key( $_GET['context'] ) : '';
$who    = isset( $_GET['who'] ) && '' !== $_GET['who'] ? sanitize_key( $_GET['who'] ) : '';
$due    = isset( $_GET['due'] ) ? sanitize_key( $_GET['due'] ) : '';
$due_on = isset( $_GET['on'] ) ? (string) sap_parse_date( sanitize_text_field( wp_unslash( $_GET['on'] ) ) ) : '';
// phpcs:enable
// Every project opens on the current month (open tasks of past months are carried into
// it); «همه ماه‌ها» shows every month's tasks when picked.
$ops      = ! sap_project_is_seo( $project );
$all_p    = isset( $_GET['period'] ) && 'all' === $_GET['period'] && ! $open; // phpcs:ignore WordPress.Security.NonceVerification
sap_plan_roll_maybe( $project );
$secs     = sap_sections( $project );
$sec      = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$sec      = 'none' === $sec || isset( $secs[ $sec ] ) ? $sec : '';
$tasks   = sap_tasks( array( 'project_id' => $pid, 'period' => $all_p ? '' : $period, 'context' => $ctx ) );
$sec_n   = array( '' => count( $tasks ), 'none' => 0 );
foreach ( $tasks as $t ) {
	$sk           = isset( $secs[ $t['section'] ] ) ? $t['section'] : 'none';
	$sec_n[ $sk ] = ( $sec_n[ $sk ] ?? 0 ) + 1;
}
if ( '' !== $sec ) {
	$tasks = array_values( array_filter( $tasks, function ( $t ) use ( $sec, $secs ) {
		return 'none' === $sec ? ! isset( $secs[ $t['section'] ] ) : $t['section'] === $sec;
	} ) );
}
// Filters: person and deadline.
$today_d = current_time( 'Y-m-d' );
$tmrw_d  = gmdate( 'Y-m-d', strtotime( $today_d . ' +1 day' ) );
$week_d  = gmdate( 'Y-m-d', strtotime( $today_d . ' +7 days' ) );
$tasks   = array_values( array_filter( $tasks, function ( $t ) use ( $who, $due, $due_on, $today_d, $tmrw_d, $week_d ) {
	if ( '' !== $who && ( 'none' === $who ? 0 !== $t['assignee'] : (int) $who !== $t['assignee'] ) ) {
		return false;
	}
	$d    = (string) $t['due_date'];
	$open = ! in_array( $t['status'], array( 'done', 'dropped' ), true );
	switch ( $due ) {
		case 'today':
			return $d === $today_d;
		case 'tomorrow':
			return $d === $tmrw_d;
		case 'overdue':
			return '' !== $d && $d < $today_d && $open;
		case 'week':
			return '' !== $d && $d >= $today_d && $d <= $week_d;
		case 'nodate':
			return '' === $d;
		case 'on':
			return '' !== $due_on && $d === $due_on;
	}
	return true;
} ) );
// Each column: nearest deadline first (no deadline last), then priority.
usort( $tasks, function ( $a, $b ) {
	return array( (string) ( $a['due_date'] ?: '9999-99-99' ), -$a['score'] ) <=> array( (string) ( $b['due_date'] ?: '9999-99-99' ), -$b['score'] );
} );
$someday = sap_tasks( array( 'project_id' => $pid, 'status' => 'someday' ) );
$focuses = sap_focuses( $pid );
$fnames  = wp_list_pluck( $focuses, 'name', 'id' );
$hours   = 0;
$done_h  = 0;
$cols    = array( 'inbox' => array(), 'next' => array(), 'doing' => array(), 'waiting' => array(), 'review' => array(), 'done' => array() );
$dropped = array();
foreach ( $tasks as $t ) {
	if ( in_array( $t['status'], array( 'someday', 'proposed' ), true ) ) {
		continue;
	}
	if ( 'dropped' === $t['status'] ) {
		$dropped[] = $t;
		continue;
	}
	$cols[ $t['status'] ][] = $t;
	$hours                 += $t['effort'];
	if ( 'done' === $t['status'] ) {
		$done_h += $t['effort'];
	}
}
$cap  = (float) $project['capacity_hours'];
$live = array_sum( array_map( 'count', $cols ) );
$here = sap_project_url( $pid, 'plan', array_filter( array( 'period' => $all_p ? 'all' : $period, 'section' => $sec, 'context' => $ctx, 'who' => $who, 'due' => $due, 'on' => $due_on ), 'strlen' ) );
// Cards carry only their summary; the body loads when a card is opened (fast with many tasks).
$args = array( 'fnames' => $fnames, 'here' => $here, 'focuses' => $focuses, 'open_id' => $open ? $open['id'] : 0, 'lazy' => true, 'secs' => $secs );
?>
<div class="sap-toolbar">
	<?php $fbase = sap_project_url( $pid, 'plan' ); ?>
	<form method="get" class="sap-filters" action="<?php echo esc_url( strtok( $fbase, '?' ) ); ?>">
		<?php sap_filter_form( $fbase ); ?>
		<select name="period" onchange="this.form.submit()">
			<option value="all" <?php selected( $all_p ); ?>>همه ماه‌ها</option>
			<?php foreach ( sap_period_options( 12, 3 ) as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( ! $all_p && $k === $period ); ?>><?php echo esc_html( $label ); ?><?php echo sap_period_current() === $k ? ' (ماه جاری)' : ''; ?></option>
			<?php endforeach; ?>
		</select>
		<select name="context" onchange="this.form.submit()">
			<option value="">همه حوزه‌ها</option>
			<?php foreach ( sap_contexts() as $k => $label ) : ?>
				<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $ctx, $k ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<select name="who" onchange="this.form.submit()">
			<option value="">همه اعضا</option>
			<?php foreach ( sap_team_users() as $u ) : ?>
				<option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( $who, (string) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
			<?php endforeach; ?>
			<option value="none" <?php selected( $who, 'none' ); ?>>بدون مسئول</option>
		</select>
		<input type="hidden" name="due" value="<?php echo esc_attr( $due ); ?>">
		<input type="hidden" name="section" value="<?php echo esc_attr( $sec ); ?>">
	</form>
	<div class="sap-actions">
		<?php if ( sap_can_plan() && sap_charter( $project )['services'] ) : ?><a class="sap-btn" href="<?php echo esc_url( sap_project_url( $pid, 'charter', $all_p ? array() : array( 'm' => $period ) ) ); ?>"><?php echo sap_icon( 'check', 16 ); // phpcs:ignore ?>افزودن از چک‌لیست</a><?php endif; ?>
		<?php if ( ! $ops ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sap-inline">
			<?php sap_form_fields( 'sap_plan_generate', array( 'project_id' => $pid, 'period' => $period ) ); ?>
			<label class="sap-inline-label">ظرفیت <input type="number" name="capacity" min="1" value="<?php echo esc_attr( (int) $cap ); ?>" class="is-tiny"> ساعت</label>
			<button class="sap-btn is-primary" type="submit"><?php echo sap_icon( 'spark' ); // phpcs:ignore ?><?php echo $tasks ? 'تکمیل هوشمند برنامه' : 'ساخت اکشن پلن هوشمند'; ?></button>
		</form>
		<?php $tpl_n = count( sap_project_recurring( $pid ) ); ?>
		<?php if ( $tpl_n ) : ?>
			<button type="button" class="sap-btn" data-sap-plan-recurring="<?php echo esc_attr( $pid ); ?>" data-period="<?php echo esc_attr( $period ); ?>" title="کارهایی که «تکرار ماهانه» گرفته‌اند"><?php echo sap_icon( 'refresh', 16 ); // phpcs:ignore ?>کارهای ماهانه ثابت (<?php echo esc_html( sap_num( $tpl_n ) ); ?>)</button>
		<?php endif; ?>
		<?php if ( $cols['next'] || $cols['doing'] || $cols['waiting'] || $cols['inbox'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php sap_form_fields( 'sap_plan_carry', array( 'project_id' => $pid, 'from' => $period ) ); ?>
				<button class="sap-btn" type="submit" title="کارهای ناتمام (غیر دوره‌ای) به ماه بعد منتقل می‌شوند">انتقال ناتمام‌ها به <?php echo esc_html( sap_period_label( sap_period_shift( $period, 1 ) ) ); ?></button>
			</form>
		<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<?php
$period_q = $all_p ? 'all' : $period;
$due_url  = function ( $v, $extra = array() ) use ( $pid, $period_q, $ctx, $who ) {
	return sap_project_url( $pid, 'plan', array_filter( array_merge( array( 'period' => $period_q, 'context' => $ctx, 'who' => $who, 'due' => $v ), $extra ), 'strlen' ) );
};
$due_opts = array( '' => 'همه', 'today' => 'امروز', 'tomorrow' => 'فردا', 'overdue' => 'عقب‌افتاده', 'week' => '۷ روز آینده', 'nodate' => 'بدون ددلاین' );
?>
<?php
$sec_url = function ( $k ) use ( $pid, $period_q, $ctx, $who, $due ) {
	return sap_project_url( $pid, 'plan', array_filter( array( 'period' => $period_q, 'section' => $k, 'context' => $ctx, 'who' => $who, 'due' => $due ), 'strlen' ) );
};
?>
<nav class="sap-sections" data-sap-sections="<?php echo esc_attr( $pid ); ?>" aria-label="بخش‌های پروژه">
	<a class="<?php echo '' === $sec ? 'is-active' : ''; ?>" href="<?php echo esc_url( $sec_url( '' ) ); ?>">همه بخش‌ها <em><?php echo esc_html( sap_num( $sec_n[''] ) ); ?></em></a>
	<?php foreach ( $secs as $k => $s ) : ?>
		<a class="<?php echo $k === $sec ? 'is-active' : ''; ?>" href="<?php echo esc_url( $sec_url( $k ) ); ?>" style="--c:<?php echo esc_attr( $s['color'] ); ?>" data-key="<?php echo esc_attr( $k ); ?>"><i></i><?php echo esc_html( $s['name'] ); ?> <em><?php echo esc_html( sap_num( $sec_n[ $k ] ?? 0 ) ); ?></em></a>
	<?php endforeach; ?>
	<?php if ( $secs && ! empty( $sec_n['none'] ) ) : ?>
		<a class="<?php echo 'none' === $sec ? 'is-active' : ''; ?>" href="<?php echo esc_url( $sec_url( 'none' ) ); ?>">بدون بخش <em><?php echo esc_html( sap_num( $sec_n['none'] ) ); ?></em></a>
	<?php endif; ?>
	<?php if ( sap_can() || sap_is_pm() ) : ?>
		<details class="sap-sections-add">
			<summary title="بخش‌های پروژه (مثلاً طراحی سایت، ترب، باسلام)"><?php echo sap_icon( 'plus', 14 ); // phpcs:ignore ?><?php echo $secs ? 'بخش' : 'تعریف بخش‌های پروژه'; ?></summary>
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
	<?php endif; ?>
</nav>

<div class="sap-due-filter">
	<span class="sap-muted sap-small"><?php echo sap_icon( 'clock', 14 ); // phpcs:ignore ?>ددلاین:</span>
	<?php foreach ( $due_opts as $k => $l ) : ?>
		<a class="<?php echo $k === $due ? 'is-active' : ''; ?><?php echo 'overdue' === $k ? ' is-bad' : ''; ?>" href="<?php echo esc_url( $due_url( $k ) ); ?>"><?php echo esc_html( $l ); ?></a>
	<?php endforeach; ?>
	<form method="get" class="sap-due-on" action="<?php echo esc_url( strtok( sap_project_url( $pid, 'plan' ), '?' ) ); ?>">
		<?php sap_filter_form( sap_project_url( $pid, 'plan' ) ); ?>
		<input type="hidden" name="period" value="<?php echo esc_attr( $period_q ); ?>"><input type="hidden" name="context" value="<?php echo esc_attr( $ctx ); ?>"><input type="hidden" name="who" value="<?php echo esc_attr( $who ); ?>"><input type="hidden" name="due" value="on">
		<input type="date" name="on" value="<?php echo esc_attr( $due_on ); ?>" onchange="this.form.submit()" class="<?php echo 'on' === $due ? 'is-active' : ''; ?>" title="تاریخ مشخص">
	</form>
</div>

<?php
// A new month has started: show what happened last month and offer to carry over / build.
$prev_p = sap_period_shift( $period, -1 );
if ( ! $ops && sap_period_current() === $period && ! $tasks ) :
	$prev_t    = sap_tasks( array( 'project_id' => $pid, 'period' => $prev_p ) );
	$prev_open = count( array_filter( $prev_t, function ( $t ) {
		return in_array( $t['status'], array( 'inbox', 'next', 'doing', 'waiting' ), true ) && ! $t['recurring'];
	} ) );
	$prev_done = count( array_filter( $prev_t, function ( $t ) {
		return 'done' === $t['status'];
	} ) );
	if ( $prev_t ) :
		sap_month_snapshot( $project, $prev_p );
		?>
		<section class="sap-panel sap-newmonth">
			<div>
				<b><?php echo esc_html( sap_period_label( $period ) ); ?> شروع شده و هنوز برنامه‌ای ندارد.</b>
				<p class="sap-muted sap-small"><?php echo esc_html( sprintf( '%s: %s کار از %s کار انجام شد و کارنامه آن ماه ذخیره شده (در تب «لاگ اقدامات» و گزارش سئو). کارهای انجام‌شده ماه قبل همان‌جا می‌مانند و در برنامه این ماه تکرار نمی‌شوند.', sap_period_label( $prev_p ), sap_num( $prev_done ), sap_num( count( $prev_t ) ) ) ); ?></p>
			</div>
			<div class="sap-actions">
				<?php if ( $prev_open ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php sap_form_fields( 'sap_plan_carry', array( 'project_id' => $pid, 'from' => $prev_p ) ); ?>
						<button class="sap-btn" type="submit">۱. انتقال <?php echo esc_html( sap_num( $prev_open ) ); ?> کار ناتمام به این ماه</button>
					</form>
				<?php endif; ?>
				<a class="sap-btn is-primary" href="<?php echo esc_url( sap_project_url( $pid, 'overview' ) ); ?>"><?php echo $prev_open ? '۲. ' : ''; ?>تحلیل کامل با داده‌های تازه</a>
			</div>
		</section>
		<?php
	endif;
endif;
?>

<details class="sap-panel sap-custom" data-sap-custom="<?php echo esc_attr( $pid ); ?>" data-period="<?php echo esc_attr( $period ); ?>">
	<summary><?php echo sap_icon( 'spark', 16 ); // phpcs:ignore ?><b>تعریف کار با توضیح خودتان</b><small class="sap-muted">بنویسید چه می‌خواهید؛ هوش مصنوعی آن را به کارهای قابل واگذاری با مراحل، چک‌لیست صفحات و ساعت تبدیل می‌کند</small></summary>
	<form data-sap-custom-form>
		<label class="sap-field"><span>برای کدام Focus؟</span>
			<select name="focus_id"><option value="0">— بدون Focus —</option><?php foreach ( $focuses as $f ) : ?><option value="<?php echo esc_attr( $f['id'] ); ?>"><?php echo esc_html( $f['name'] ); ?></option><?php endforeach; ?></select>
		</label>
		<label class="sap-field is-wide"><span>چه کاری لازم است؟</span><textarea name="brief" rows="4" required placeholder="مثلاً: برای همه محصولات دسته‌بندی دستمال کفش، ویژگی‌های محصول از کارفرما گرفته شود، در ویژگی‌های ووکامرس ثبت شود و توضیحات محصولات کامل و جامع نوشته شود."></textarea></label>
		<button type="submit" class="sap-btn is-primary" <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 16 ); // phpcs:ignore ?>تبدیل به کار</button>
	</form>
	<div data-sap-custom-out></div>
</details>

<section class="sap-panel sap-capacity">
	<div>
		<b>اکشن پلن <?php echo esc_html( sap_period_label( $period ) ); ?></b>
		<span class="sap-muted"><?php echo esc_html( sprintf( '%s کار · %s ساعت برنامه‌ریزی‌شده از ظرفیت %s ساعت · %s ساعت انجام شده', sap_num( $live ), sap_num( $hours, 1 ), sap_num( $cap ), sap_num( $done_h, 1 ) ) ); ?></span>
	</div>
	<div class="sap-progress is-cap"><i class="is-done" style="width:<?php echo esc_attr( min( 100, round( 100 * $done_h / max( 1, $cap ) ) ) ); ?>%"></i><i style="width:<?php echo esc_attr( max( 0, min( 100, round( 100 * ( $hours - $done_h ) / max( 1, $cap ) ) ) ) ); ?>%"></i></div>
	<?php if ( $hours > $cap ) : ?>
		<p class="sap-warn">برنامه از ظرفیت ماه بیشتر است؛ کارهای کم‌امتیاز را به «شاید بعداً» یا ماه بعد منتقل کنید.</p>
	<?php endif; ?>
</section>

<?php $new_due = isset( $_GET['new_due'] ) ? (string) sap_parse_date( sanitize_text_field( wp_unslash( $_GET['new_due'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>
<?php $draft_q = isset( $_GET['draft'] ) ? sanitize_key( wp_unslash( $_GET['draft'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>
<details class="sap-panel sap-capture" id="capture" <?php echo '' !== $new_due || '' !== $draft_q ? 'open' : ''; ?>>
	<?php $n_drafts = sap_drafts_allowed() ? count( sap_drafts_all() ) : 0; ?>
	<summary><?php echo sap_icon( 'plus' ); // phpcs:ignore ?>ثبت کار جدید (Capture)<?php if ( $n_drafts ) : ?> <em class="sap-capture-drafts"><?php echo esc_html( sap_num( $n_drafts ) ); ?> پیش‌نویس</em><?php endif; ?></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sap-form" data-sap-brief-form data-sap-dupcheck data-sap-draft-form data-project="<?php echo esc_attr( $pid ); ?>">
		<?php sap_form_fields( 'sap_task_save', array( 'project_id' => $pid, '_return' => $here ) ); ?>
		<input type="hidden" name="draft_id" value="" data-sap-draft-id>
		<input type="hidden" name="project_id_brief" value="<?php echo esc_attr( $pid ); ?>" data-sap-brief-project>
		<div class="sap-grid-3">
			<label class="is-wide">عنوان کار<input type="text" name="title" required autocomplete="off" placeholder="مثلاً: کیورد ریسرچ زیرکلاستر اسکوتر برقی بچگانه"></label>
			<div class="sap-dup is-wide" data-sap-dup hidden aria-live="polite"></div>
			<?php if ( $secs ) : ?><label>بخش پروژه<select name="section"><option value="">— بدون بخش —</option><?php foreach ( $secs as $k => $sv ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, $sec ); ?>><?php echo esc_html( $sv['name'] ); ?></option><?php endforeach; ?></select></label><?php endif; ?>
			<label>حوزه<select name="context"><?php foreach ( sap_contexts() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label>وضعیت<select name="status"><?php foreach ( sap_task_statuses() as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, 'next' ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
			<label>Focus<select name="focus_id"><option value="0">—</option><?php foreach ( $focuses as $f ) : ?><option value="<?php echo esc_attr( $f['id'] ); ?>"><?php echo esc_html( $f['name'] ); ?></option><?php endforeach; ?></select></label>
			<label>زمان تخمینی (ساعت)<input type="number" name="effort" min="0.25" step="0.25" value="1"></label>
			<label>مسئول<select name="assignee"><option value="0">—</option><?php foreach ( sap_team_users() as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>"><?php echo esc_html( $u->display_name ); ?></option><?php endforeach; ?></select></label>
			<label>ددلاین<input type="date" name="due_date" value="<?php echo esc_attr( $new_due ); ?>" title="کار در ماهِ ددلاینش قرار می‌گیرد"></label>
			<?php sap_view( 'repeat-field', array( 'value' => '' ) ); ?>
			<label>آدرس صفحه<input type="url" name="url" dir="ltr"></label>
			<input type="hidden" name="period" value="<?php echo esc_attr( $period ); ?>">
		</div>
		<input type="hidden" name="needs_client" value="0">
		<label class="sap-check sap-client-tick"><input type="checkbox" name="needs_client" value="1"> 🛡 نیاز به تأیید کارفرما <small class="sap-muted">— پیش از اجرا در پورتال پایلوت برای کارفرما فرستاده می‌شود؛ بدون تیک نیازی به تأیید نیست</small></label>
		<label>توضیحات<textarea name="notes" rows="4" data-sap-brief-notes placeholder="کوتاه بنویسید؛ «شفاف‌سازی» هدف، مراحل، خروجی و متن گزارش را کامل می‌کند."></textarea></label>
		<?php sap_view( 'checklist-field', array( 'items' => array() ) ); ?>
		<input type="hidden" name="outcome" data-sap-brief-outcome>
		<div class="sap-brief-bar">
			<button type="button" class="sap-btn is-soft is-small" data-sap-brief <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 14 ); // phpcs:ignore ?>شفاف‌سازی با هوش مصنوعی</button>
			<button class="sap-btn is-primary" type="submit">ثبت کار</button>
		</div>
	</form>
	<?php sap_view( 'task-drafts', array( 'mode' => 'form', 'project_id' => $pid, 'auto' => $draft_q ) ); ?>
</details>

<div class="sap-bulkbar" data-sap-bulkbar>
	<label class="sap-check"><input type="checkbox" data-sap-bulk-toggle> انتخاب چندتایی</label>
	<span class="sap-bulk-tools" hidden>
		<label class="sap-check"><input type="checkbox" data-sap-bulk-all> همه کارهای این ماه</label>
		<b data-sap-bulk-n>۰</b> انتخاب‌شده
		<select data-sap-bulk-do>
			<option value="">— اقدام —</option>
			<option value="delete">حذف</option>
			<optgroup label="تغییر وضعیت"><?php foreach ( sap_task_statuses() as $k => $label ) : ?><option value="status:<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></optgroup>
			<optgroup label="انتقال به ماه"><?php foreach ( sap_period_options( 1, 3 ) as $k => $label ) : ?><option value="period:<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></optgroup>
		</select>
		<button type="button" class="sap-btn is-small is-primary" data-sap-bulk-go>اعمال</button>
	</span>
</div>

<?php
// The month by weeks: every task in the week of its deadline, its state on the card.
$board = array();
foreach ( array( 'inbox', 'next', 'doing', 'waiting', 'review', 'done' ) as $st ) {
	$board = array_merge( $board, $cols[ $st ] );
}
$today_w = current_time( 'Y-m-d' );
if ( $all_p ) {
	// All months: one column per month.
	$by_p = array();
	foreach ( $board as $t ) {
		$by_p[ $t['period'] ?: '' ][] = $t;
	}
	krsort( $by_p );
	$wcols = array();
	foreach ( $by_p as $pk => $list ) {
		$wcols[] = array( 'label' => '' !== $pk ? sap_period_label( $pk ) : 'بدون ماه', 'days' => '', 'tasks' => $list, 'to' => '', 'from' => '', 'len' => 0, 'drop' => false );
	}
	$none = array();
} else {
	$placed = sap_weeks_place( $board, $period, $pid );
	$wcols  = $placed['weeks'];
	$none   = $placed['none'];
	list( $ps, $pe ) = sap_period_range( $period, $pid );
	$plen = max( 1, (int) round( ( strtotime( $pe ) - strtotime( $ps ) ) / DAY_IN_SECONDS ) + 1 );
}
$week_card = function ( $list ) use ( $args ) {
	$open = array_values( array_filter( $list, function ( $t ) {
		return 'done' !== $t['status'];
	} ) );
	$done = array_values( array_filter( $list, function ( $t ) {
		return 'done' === $t['status'];
	} ) );
	foreach ( $open as $t ) {
		sap_view( 'task-card', array_merge( $args, array( 't' => $t ) ) );
	}
	if ( ! $list ) {
		echo '<p class="sap-muted sap-col-empty">کاری در این هفته نیست</p>';
	}
	if ( $done ) {
		printf( '<details class="sap-week-done" %s><summary>%s کار انجام شد</summary>', count( $done ) <= 3 ? 'open' : '', esc_html( sap_num( count( $done ) ) ) );
		foreach ( $done as $t ) {
			sap_view( 'task-card', array_merge( $args, array( 't' => $t ) ) );
		}
		echo '</details>';
	}
};
// The deadline a card gets when it is dropped on a week: its last working day (Thursday rather than Friday).
$drop_day = function ( $w ) {
	$to = $w['to'];
	if ( 5 === (int) gmdate( 'w', strtotime( $to ) ) && $to > $w['from'] ) {
		$to = gmdate( 'Y-m-d', strtotime( $to . ' -1 day' ) );
	}
	return $to;
};
?>
<?php if ( ! $all_p && $wcols ) : ?>
	<?php
	// The month as one line: each week a leg (width = its days), filled by what is
	// done, and a needle at today.
	$m_done = 0;
	$m_all  = 0;
	foreach ( $wcols as $w ) {
		$ws      = sap_weeks_stats( $w['tasks'] );
		$m_done += $ws['done'];
		$m_all  += $ws['n'];
	}
	$needle = $today_w >= $ps && $today_w <= $pe ? round( 100 * ( ( strtotime( $today_w ) - strtotime( $ps ) ) / DAY_IN_SECONDS + 0.5 ) / $plen, 2 ) : null;
	?>
	<nav class="sap-rail" aria-label="هفته‌های <?php echo esc_attr( sap_period_label( $period ) ); ?>">
		<div class="sap-rail-head">
			<b><?php echo esc_html( sap_period_label( $period ) ); ?></b>
			<span><?php echo esc_html( sprintf( '%s از %s کار انجام شد', sap_num( $m_done ), sap_num( $m_all ) ) ); ?></span>
			<?php if ( $none ) : ?><a href="#wk-none" class="sap-rail-none"><?php echo esc_html( sprintf( '%s کار بدون ددلاین', sap_num( count( $none ) ) ) ); ?></a><?php endif; ?>
		</div>
		<div class="sap-rail-track">
			<?php foreach ( $wcols as $w ) : ?>
				<?php
				$ws  = sap_weeks_stats( $w['tasks'] );
				$pct = $ws['n'] ? round( 100 * $ws['done'] / $ws['n'] ) : 0;
				$cls = $today_w >= $w['from'] && $today_w <= $w['to'] ? 'is-now' : ( $w['to'] < $today_w ? 'is-past' : '' );
				?>
				<a href="#wk-<?php echo esc_attr( $w['n'] ); ?>" class="sap-rail-seg <?php echo esc_attr( $cls ); ?><?php echo $ws['late'] ? ' has-late' : ''; ?>" style="flex:<?php echo esc_attr( $w['len'] ); ?>;--p:<?php echo esc_attr( $pct ); ?>%" title="<?php echo esc_attr( $w['label'] . ' · ' . $w['days'] ); ?>">
					<i aria-hidden="true"></i>
					<span><?php echo esc_html( $w['label'] ); ?></span>
					<small><?php echo $ws['n'] ? esc_html( sap_num( $ws['done'] ) . '/' . sap_num( $ws['n'] ) ) : '—'; ?><?php echo $ws['late'] ? ' · ' . esc_html( sap_num( $ws['late'] ) ) . ' دیر' : ''; ?></small>
				</a>
			<?php endforeach; ?>
			<?php if ( null !== $needle ) : ?><span class="sap-rail-needle" style="inset-inline-start:<?php echo esc_attr( $needle ); ?>%" title="امروز"><em>امروز</em></span><?php endif; ?>
		</div>
	</nav>
<?php endif; ?>
<div class="sap-board-wrap"><div class="sap-board is-weeks" data-sap-weeks>
	<?php if ( $none ) : ?>
		<section class="sap-col sap-week is-none" id="wk-none" data-sap-week="" aria-label="کارهای بدون ددلاین">
			<header class="sap-week-head">
				<h3>زمان‌بندی نشده <em><?php echo esc_html( sap_num( count( $none ) ) ); ?></em></h3>
				<p class="sap-week-sub">ددلاین ندارند؛ به هفته‌ای بکشید تا زمان بگیرند.</p>
			</header>
			<?php $week_card( $none ); ?>
		</section>
	<?php endif; ?>
	<?php foreach ( $wcols as $w ) : ?>
		<?php
		$st   = sap_weeks_stats( $w['tasks'] );
		$now  = '' !== $w['from'] && $today_w >= $w['from'] && $today_w <= $w['to'];
		$past = '' !== $w['to'] && $w['to'] < $today_w;
		$wcap = ! $all_p && $cap ? round( $cap * $w['len'] / $plen ) : 0;
		$pct  = $st['n'] ? round( 100 * $st['done'] / $st['n'] ) : 0;
		?>
		<section class="sap-col sap-week<?php echo $now ? ' is-now' : ''; ?><?php echo $past ? ' is-past' : ''; ?>" <?php echo ! empty( $w['n'] ) ? 'id="wk-' . esc_attr( $w['n'] ) . '"' : ''; ?> <?php echo $all_p ? '' : 'data-sap-week="' . esc_attr( $drop_day( $w ) ) . '"'; ?> aria-label="<?php echo esc_attr( $w['label'] ); ?>">
			<header class="sap-week-head">
				<div class="sap-week-title">
					<?php if ( ! empty( $w['n'] ) ) : ?><span class="sap-week-n" aria-hidden="true"><?php echo esc_html( sap_fa( $w['n'] ) ); ?></span><?php endif; ?>
					<div>
						<h3><?php echo esc_html( $w['label'] ); ?><?php if ( $now ) : ?> <b class="sap-week-now">این هفته</b><?php endif; ?></h3>
						<?php if ( '' !== $w['days'] ) : ?><p class="sap-week-sub"><?php echo esc_html( $w['days'] ); ?></p><?php endif; ?>
					</div>
					<?php if ( $st['n'] ) : ?><span class="sap-week-ring" style="--p:<?php echo esc_attr( $pct ); ?>%" title="<?php echo esc_attr( sprintf( '%s از %s کار انجام شد', sap_num( $st['done'] ), sap_num( $st['n'] ) ) ); ?>"><b><?php echo esc_html( sap_num( $st['done'] ) ); ?></b><small>/<?php echo esc_html( sap_num( $st['n'] ) ); ?></small></span><?php endif; ?>
				</div>
				<?php if ( $st['n'] ) : ?>
					<div class="sap-week-meta">
						<?php if ( $wcap ) : ?>
							<span class="sap-week-load<?php echo $st['hours'] > $wcap ? ' is-over' : ''; ?>" title="ساعت برآوردی کارهای این هفته در برابر سهم این هفته از ظرفیت ماهانه پروژه"><i style="--p:<?php echo esc_attr( min( 100, round( 100 * $st['hours'] / max( 1, $wcap ) ) ) ); ?>%"></i><?php echo esc_html( sap_num( $st['hours'], 1 ) . ' از ' . sap_num( $wcap ) ); ?> ساعت</span>
						<?php endif; ?>
						<?php if ( $st['late'] ) : ?><span class="sap-week-late"><?php echo esc_html( sap_num( $st['late'] ) ); ?> عقب‌افتاده</span><?php endif; ?>
					</div>
				<?php endif; ?>
			</header>
			<?php $week_card( $w['tasks'] ); ?>
		</section>
	<?php endforeach; ?>
</div></div>

<?php if ( $someday ) : ?>
	<details class="sap-panel">
		<summary>شاید بعداً (Someday / Maybe) — <?php echo esc_html( sap_num( count( $someday ) ) ); ?> مورد</summary>
		<div class="sap-stack">
			<?php
			foreach ( $someday as $t ) {
				sap_view( 'task-card', array_merge( $args, array( 't' => $t ) ) );
			}
			?>
		</div>
	</details>
<?php endif; ?>
<?php if ( $dropped ) : ?>
	<details class="sap-panel">
		<summary>حذف‌شده‌های این ماه — <?php echo esc_html( sap_num( count( $dropped ) ) ); ?> مورد</summary>
		<div class="sap-stack">
			<?php
			foreach ( $dropped as $t ) {
				sap_view( 'task-card', array_merge( $args, array( 't' => $t ) ) );
			}
			?>
		</div>
	</details>
<?php endif; ?>
