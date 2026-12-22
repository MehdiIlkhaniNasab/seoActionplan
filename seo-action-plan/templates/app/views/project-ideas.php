<?php
/**
 * Content ideas: new articles suggested by the AI from the project's data.
 * Approve one into a month of the content calendar, reject it (with a note, so
 * it is not suggested again), edit it or comment on it.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid      = $project['id'];
$statuses = sap_idea_statuses();
// phpcs:ignore WordPress.Security.NonceVerification
$show     = isset( $_GET['show'] ) && array_key_exists( sanitize_key( $_GET['show'] ), $statuses + array( 'all' => '' ) ) ? sanitize_key( $_GET['show'] ) : 'new';
$all      = sap_ideas( $pid );
$counts   = array_count_values( array_column( $all, 'status' ) );
$list     = 'all' === $show ? $all : array_values( array_filter( $all, function ( $i ) use ( $show ) {
	return $i['status'] === $show;
} ) );
$prio     = array( 'high' => 0, 'medium' => 1, 'low' => 2 );
usort( $list, function ( $a, $b ) use ( $prio ) {
	return ( $prio[ $a['priority'] ] ?? 1 ) <=> ( $prio[ $b['priority'] ] ?? 1 ) ?: $b['volume'] <=> $a['volume'];
} );
$fnames   = wp_list_pluck( sap_focuses( $pid ), 'name', 'id' );
$months   = sap_period_options( 0, 4 );
$intents  = array( 'informational' => 'اطلاعاتی', 'commercial' => 'تجاری/مقایسه', 'transactional' => 'خرید' );
$plabel   = array( 'high' => 'اولویت بالا', 'medium' => 'اولویت متوسط', 'low' => 'اولویت پایین' );
$base     = sap_project_url( $pid, 'ideas' );
?>
<section class="sap-panel sap-ideas-intro">
	<div class="sap-keymap-head">
		<div>
			<h2><?php echo sap_icon( 'spark' ); // phpcs:ignore ?>ایده‌های محتوای جدید</h2>
			<p class="sap-muted">ایده‌ها فقط از «کاندیداهای تأییدشده» ساخته می‌شوند: کوئری‌های سرچ کنسول، سوالات کاربران و گپ رقبا که در نقشه محتوایی، تقویم و ایده‌های قبلی هدف‌گیری نشده‌اند و سایت در آن‌ها رتبه ۱ تا ۵ ندارد. کلمات با نیت خرید به‌جای مقاله، فرصت صفحه دسته/محصول می‌شوند و کلماتی که صفحه‌ای از سایت در جایگاه ۶ تا ۲۰ دارد به «بهینه‌سازی همان صفحه» می‌روند تا کنیبال ساخته نشود. هر ایده: کلمه اصلی و فرعی، عنوان، هدف، ساختار و ۵ لینک داخلی.</p>
		</div>
		<div class="sap-actions">
			<label class="sap-inline-label">تعداد <input type="number" class="is-tiny" min="3" max="16" value="10" data-sap-ideas-count></label>
			<button type="button" class="sap-btn is-primary" data-sap-ideas-gen="<?php echo esc_attr( $pid ); ?>" <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark' ); // phpcs:ignore ?>ساخت ایده‌های جدید</button>
		</div>
	</div>
</section>

<?php sap_view( 'content-slots', array( 'project' => $project, 'kind' => 'new' ) ); ?>

<details class="sap-panel sap-kwidea">
	<summary><?php echo sap_icon( 'plus', 16 ); // phpcs:ignore ?><b>ایده دستی با کلمه کلیدی خودتان</b><small class="sap-muted">کلمه اصلی و فرعی را بدهید؛ هوش مصنوعی عنوان، بریف، تیترها و لینک‌های داخلی را می‌سازد و ایده در فهرست زیر منتظر تأیید شما می‌ماند</small></summary>
	<form data-sap-kwidea="<?php echo esc_attr( $pid ); ?>" data-period="<?php echo esc_attr( sap_period_current( $pid ) ); ?>" data-as-idea="1">
		<label class="sap-field"><span>کلمه کلیدی اصلی</span><input type="text" name="keyword" required placeholder="مثلاً روش بستن بند کفش"></label>
		<label class="sap-field"><span>کلمات فرعی (اختیاری، با ، جدا کنید)</span><input type="text" name="secondary" placeholder="بستن بند کفش ورزشی، گره بند کفش"></label>
		<label class="sap-field is-wide"><span>توضیح و نکات (اختیاری)</span><textarea name="notes" rows="2" placeholder="مخاطب، زاویه، صفحه‌ای که باید تقویت شود، چیزهایی که حتماً باشد…"></textarea></label>
		<button type="submit" class="sap-btn is-primary" <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 16 ); // phpcs:ignore ?>ساخت ایده با بریف</button>
	</form>
</details>

<?php $pool = sap_dataset_payload( $pid, 'ideas_pool' ); ?>
<details class="sap-panel sap-pool" <?php echo $pool ? '' : 'open'; ?>>
	<summary><b>کاندیداهای تأییدشده برای محتوای جدید</b>
		<?php if ( $pool ) : ?><span class="sap-muted sap-small"> — <?php echo esc_html( sprintf( '%s موضوع مقاله · %s فرصت صفحه دسته/محصول · %s بهینه‌سازی صفحه فعلی · بروزرسانی %s', sap_num( count( $pool['blog'] ) ), sap_num( count( $pool['landing'] ) ), sap_num( count( $pool['optimize'] ) ), sap_jdate( $pool['at'], 'short' ) ) ); ?></span><?php endif; ?>
	</summary>
	<div class="sap-pool-bar">
		<button type="button" class="sap-btn is-soft is-small" data-sap-step="ideas_pool" data-project="<?php echo esc_attr( $pid ); ?>"><?php echo sap_icon( 'refresh', 14 ); // phpcs:ignore ?>بروزرسانی کاندیداها (رایگان)</button>
		<?php if ( $pool ) : ?>
			<span class="sap-small sap-muted"><?php echo esc_html( sprintf( 'کنار گذاشته شد: %s کلمه با رتبه ۱ تا ۵، %s کلمه هدف‌گیری‌شده، %s کلمه برند', sap_num( $pool['excluded']['ranking'] ), sap_num( $pool['excluded']['covered'] ), sap_num( $pool['excluded']['brand'] ) ) ); ?></span>
			<a class="sap-small" href="<?php echo esc_url( sap_project_url( $pid, 'audit' ) . '#' ); ?>">فرصت‌های صفحه و بهینه‌سازی در پیشنهادهای محتوا</a>
		<?php endif; ?>
	</div>
	<?php if ( $pool && $pool['blog'] ) : ?>
		<div class="sap-table-wrap"><table class="sap-table is-compact">
			<thead><tr><th>کلمه اصلی</th><th>کلمات هم‌خانواده</th><th>حجم</th><th>جایگاه فعلی</th><th>منبع</th><th>دلیل</th></tr></thead>
			<tbody>
				<?php
				$srcl = array( 'gsc' => 'سرچ کنسول', 'questions' => 'سوال کاربران', 'competitor' => 'گپ رقبا' );
				foreach ( array_slice( $pool['blog'], 0, 25 ) as $t ) :
					?>
					<tr>
						<td><b><?php echo esc_html( $t['keyword'] ); ?></b></td>
						<td class="sap-small"><?php echo esc_html( implode( '، ', array_map( function ( $s ) {
							return $s[0];
						}, array_slice( $t['secondary'], 0, 5 ) ) ) ); ?></td>
						<td><?php echo $t['volume'] ? esc_html( sap_num( $t['volume'] ) ) : '—'; ?></td>
						<td><?php echo null === $t['pos'] ? 'بدون رتبه' : esc_html( sap_num( $t['pos'], 1 ) ); ?></td>
						<td class="sap-small"><?php echo esc_html( implode( '، ', array_map( function ( $s ) use ( $srcl ) {
							return $srcl[ $s ] ?? $s;
						}, $t['sources'] ) ) ); ?></td>
						<td class="sap-small sap-muted"><?php echo esc_html( implode( ' · ', array_slice( $t['evidence'], 0, 2 ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table></div>
	<?php elseif ( $pool ) : ?>
		<p class="sap-muted">کاندیدای تازه‌ای برای مقاله جدید نیست؛ کلمات پرنمایش یا هدف‌گیری شده‌اند یا سایت در آن‌ها رتبه خوب دارد. برای پیدا کردن موضوعات تازه، از تب «رقبا» گپ رقبا را بگیرید.</p>
	<?php endif; ?>
</details>

<div class="sap-toolbar">
	<div class="sap-seg">
		<?php foreach ( array( 'new' => $statuses['new'], 'approved' => $statuses['approved'], 'scheduled' => $statuses['scheduled'], 'published' => $statuses['published'], 'rejected' => $statuses['rejected'], 'all' => 'همه' ) as $k => $label ) : ?>
			<a class="<?php echo $k === $show ? 'is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'show', $k, $base ) ); ?>"><?php echo esc_html( $label ); ?> <small><?php echo esc_html( sap_num( 'all' === $k ? count( $all ) : ( $counts[ $k ] ?? 0 ) ) ); ?></small></a>
		<?php endforeach; ?>
	</div>
	<a class="sap-btn is-small" href="<?php echo esc_url( sap_project_url( $pid, 'calendar' ) ); ?>"><?php echo sap_icon( 'clock', 14 ); // phpcs:ignore ?>تقویم محتوا</a>
</div>

<?php if ( ! $list ) : ?>
	<div class="sap-empty">
		<?php echo sap_icon( 'spark', 32 ); // phpcs:ignore ?>
		<p><?php echo 'new' === $show ? 'ایده جدیدی منتظر بررسی نیست. «ساخت ایده‌های جدید» را بزنید.' : 'موردی نیست.'; ?></p>
	</div>
<?php endif; ?>

<div class="sap-ideas">
	<?php foreach ( $list as $i ) : ?>
		<article class="sap-idea is-<?php echo esc_attr( $i['status'] ); ?>" data-sap-idea="<?php echo esc_attr( $i['id'] ); ?>">
			<header>
				<div>
					<h3><?php echo esc_html( $i['keyword'] ); ?></h3>
					<?php if ( $i['title'] ) : ?><p class="sap-idea-title"><?php echo esc_html( $i['title'] ); ?></p><?php endif; ?>
				</div>
				<div class="sap-idea-kp" title="حجم جستجوی ماهانه کلمه اصلی"><b><?php echo $i['kp'] ? esc_html( sap_num( $i['kp'] ) ) : '—'; ?></b><small>KP</small></div>
			</header>
			<div class="sap-idea-chips">
				<span class="sap-chip is-prio-<?php echo esc_attr( $i['priority'] ); ?>"><?php echo esc_html( $plabel[ $i['priority'] ] ?? '' ); ?></span>
				<?php if ( isset( $intents[ $i['intent'] ] ) ) : ?><span class="sap-chip"><?php echo esc_html( $intents[ $i['intent'] ] ); ?></span><?php endif; ?>
				<?php if ( $i['focus_id'] && isset( $fnames[ $i['focus_id'] ] ) ) : ?><span class="sap-chip is-focus"><?php echo sap_icon( 'target', 12 ); // phpcs:ignore ?><?php echo esc_html( $fnames[ $i['focus_id'] ] ); ?></span><?php endif; ?>
				<?php if ( $i['cluster'] ) : ?><span class="sap-chip"><?php echo esc_html( $i['cluster'] ); ?></span><?php endif; ?>
				<?php if ( 'scheduled' === $i['status'] && $i['period'] ) : ?><span class="sap-chip is-src-sheet">تقویم <?php echo esc_html( sap_period_label( $i['period'] ) ); ?></span><?php endif; ?>
			</div>
			<?php if ( $i['goal'] ) : ?><p class="sap-idea-goal"><b>هدف:</b> <?php echo esc_html( $i['goal'] ); ?></p><?php endif; ?>
			<?php if ( ! empty( $i['evidence'][0] ) ) : ?><p class="sap-small sap-muted"><b>استناد:</b> <?php echo esc_html( $i['evidence'][0] ); ?></p><?php endif; ?>
			<?php $sec = sap_idea_secondary( $i ); ?>
			<?php if ( $sec ) : ?>
				<div class="sap-kw-chips"><?php foreach ( $sec as $s ) : ?><span><?php echo esc_html( $s[0] ); ?><?php echo $s[1] ? '<small>' . esc_html( sap_num( $s[1] ) ) . '</small>' : ''; ?></span><?php endforeach; ?></div>
			<?php endif; ?>
			<details class="sap-more">
				<summary>بریف، ساختار و لینک‌های داخلی</summary>
				<?php if ( $i['brief'] ) : ?><p><?php echo esc_html( $i['brief'] ); ?></p><?php endif; ?>
				<?php if ( $i['outline'] ) : ?><p class="sap-label">ساختار پیشنهادی (H2)</p><ol class="sap-small"><?php foreach ( $i['outline'] as $h ) : ?><li><?php echo esc_html( $h ); ?></li><?php endforeach; ?></ol><?php endif; ?>
				<?php if ( $i['links'] ) : ?>
					<p class="sap-label">لینک‌های خروجی (L / K)</p>
					<ul class="sap-small sap-idea-links"><?php foreach ( $i['links'] as $l ) : ?><li><?php echo sap_page_link( $l['url'], sap_page_title( $pid, $l['url'] ) ); // phpcs:ignore ?> ← «<?php echo esc_html( $l['anchor'] ); ?>»</li><?php endforeach; ?></ul>
				<?php endif; ?>
				<?php if ( $i['source_note'] ) : ?><p class="sap-small"><b>منبع پیشنهادی:</b> <?php echo esc_html( $i['source_note'] ); ?></p><?php endif; ?>
				<form class="sap-idea-edit" data-sap-idea-edit>
					<div class="sap-grid-2">
						<label>کلمه اصلی<input type="text" name="keyword" value="<?php echo esc_attr( $i['keyword'] ); ?>"></label>
						<label>عنوان<input type="text" name="title" value="<?php echo esc_attr( $i['title'] ); ?>"></label>
					</div>
					<label>کلمات فرعی (با ، جدا کنید)<input type="text" name="secondary" value="<?php echo esc_attr( implode( '، ', array_column( $sec, 0 ) ) ); ?>"></label>
					<label>هدف<input type="text" name="goal" value="<?php echo esc_attr( $i['goal'] ); ?>"></label>
					<button type="submit" class="sap-btn is-small">ذخیره ویرایش</button>
				</form>
			</details>
			<?php sap_view( 'comments', array( 'type' => 'idea', 'object_id' => $i['id'], 'project_id' => $pid ) ); ?>
			<footer class="sap-idea-actions">
				<?php if ( in_array( $i['status'], array( 'new', 'approved', 'rejected' ), true ) ) : ?>
					<select data-sap-idea-month>
						<?php foreach ( $months as $k => $label ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $k, sap_period_current( $pid ) ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="sap-btn is-small is-primary" data-sap-idea-do="schedule"><?php echo sap_icon( 'check', 14 ); // phpcs:ignore ?>تأیید و افزودن به تقویم</button>
				<?php endif; ?>
				<?php if ( 'new' === $i['status'] ) : ?>
					<button type="button" class="sap-btn is-small" data-sap-idea-do="approve">تأیید (زمان‌بندی بعداً)</button>
				<?php endif; ?>
				<?php if ( 'rejected' !== $i['status'] && 'published' !== $i['status'] ) : ?>
					<button type="button" class="sap-btn is-small is-ghost" data-sap-idea-do="reject" title="قبل از رد، دلیلش را در «دیدگاه من» بنویسید تا هوش مصنوعی یاد بگیرد">رد</button>
				<?php endif; ?>
				<button type="button" class="sap-btn is-small is-ghost is-danger" data-sap-idea-do="delete" title="حذف کامل"><?php echo sap_icon( 'trash', 14 ); // phpcs:ignore ?></button>
			</footer>
		</article>
	<?php endforeach; ?>
</div>
