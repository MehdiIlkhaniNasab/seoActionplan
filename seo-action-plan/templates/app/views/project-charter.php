<?php
/**
 * «شناسنامه پروژه»: the contract in numbers — length, services with their
 * checklists (items this project leaves out, counts), commitments outside the
 * checklists, what the client delivers, what is out of scope, who does each
 * role — then the planner: questions, a plan to review, and the tasks.
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid      = (int) $project['id'];
$c        = sap_charter( $project );
$services = sap_services();
$users    = sap_team_users();
$roles    = sap_service_roles();
$picked   = array();
foreach ( $c['services'] as $s ) {
	$picked[ $s['sid'] ] = $s;
}
$plan  = (array) ( $c['plan']['tasks'] ?? array() );
$made  = (array) ( $c['created']['map'] ?? array() );
$weeks = sap_charter_weeks( $c );
$scope = '' !== (string) $c['start'] ? sap_charter_scope( $c ) : array();
$hours = array_sum( array_column( $scope, 'hours' ) );
?>
<?php sap_view( 'charter-progress', array( 'project' => $project ) ); ?>

<form class="sap-panel sap-charter" data-sap-charter="<?php echo esc_attr( $pid ); ?>">
	<header class="sap-charter-head">
		<div>
			<h2>شناسنامه پروژه</h2>
			<p class="sap-muted sap-small">همه‌چیز عددی: چه خدماتی، چه تعداد، تا کی، چه کسی؛ و آنچه کارفرما باید بدهد و آنچه جزو قرارداد نیست.</p>
		</div>
		<?php if ( $scope ) : ?><div class="sap-charter-sum"><b><?php echo esc_html( sap_num( count( $scope ) ) ); ?></b> آیتم · <b><?php echo esc_html( sap_num( round( $hours ) ) ); ?></b> ساعت کار برآوردی · <b><?php echo esc_html( sap_num( $weeks ) ); ?></b> هفته</div><?php endif; ?>
	</header>

	<fieldset class="sap-charter-sec">
		<legend>قرارداد</legend>
		<div class="sap-grid-3">
			<label>تاریخ شروع<input type="date" name="start" value="<?php echo esc_attr( $c['start'] ); ?>" required></label>
			<label>مدت (ماه)<input type="number" name="months" min="1" max="36" value="<?php echo esc_attr( (int) $c['months'] ); ?>" required></label>
			<label>ساعت کار هر نفر در هفته<input type="number" name="hours" min="5" max="60" value="<?php echo esc_attr( (int) $c['hours'] ); ?>"></label>
		</div>
		<label>هدف و نتیجه مورد انتظار (عددی)<textarea name="goal" rows="2" placeholder="مثلاً: راه‌اندازی فروشگاه با ۲۰۰۰ محصول تا پایان ماه سوم؛ اتصال کامل به ترب و باسلام."><?php echo esc_textarea( $c['goal'] ); ?></textarea></label>
	</fieldset>

	<fieldset class="sap-charter-sec">
		<legend>تیم پروژه</legend>
		<div class="sap-grid-3">
			<?php foreach ( $roles as $r ) : ?>
				<?php if ( 'کارفرما' === $r ) { continue; } ?>
				<label><?php echo esc_html( $r ); ?><select name="team[<?php echo esc_attr( $r ); ?>]"><option value="0">—</option><?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( (int) ( $c['team'][ $r ] ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option><?php endforeach; ?></select></label>
			<?php endforeach; ?>
		</div>
	</fieldset>

	<fieldset class="sap-charter-sec">
		<legend>خدمات قرارداد</legend>
		<?php if ( ! $services ) : ?>
			<p class="sap-muted">هنوز خدمتی تعریف نشده؛ از <a href="<?php echo esc_url( sap_url( 'services' ) ); ?>">خدمات و چک‌لیست‌ها</a> چک‌لیست را بارگذاری کنید.</p>
		<?php endif; ?>
		<?php foreach ( $services as $sv ) : ?>
			<?php $on = isset( $picked[ $sv['id'] ] ); $ps = $picked[ $sv['id'] ] ?? array( 'off' => array(), 'qty' => array() ); ?>
			<details class="sap-charter-svc-pick<?php echo $on ? ' is-on' : ''; ?>" data-sap-csvc="<?php echo esc_attr( $sv['id'] ); ?>" <?php echo $on ? 'open' : ''; ?>>
				<summary><label class="sap-check" onclick="event.stopPropagation()"><input type="checkbox" data-sap-csvc-on <?php checked( $on ); ?>> <b><?php echo esc_html( $sv['name'] ); ?></b></label><small class="sap-muted">تیک آیتم‌هایی را که این پروژه لازم ندارد بردارید؛ تعداد کارهای شمارشی را بنویسید.</small></summary>
				<?php foreach ( $sv['phases'] as $ph ) : ?>
					<div class="sap-charter-phase">
						<p class="sap-label"><?php echo esc_html( $ph['name'] ); ?></p>
						<ul>
							<?php foreach ( $ph['items'] as $it ) : ?>
								<li>
									<label class="sap-check"><input type="checkbox" data-sap-citem="<?php echo esc_attr( $it['id'] ); ?>" <?php checked( ! in_array( $it['id'], (array) $ps['off'], true ) ); ?>> <?php echo esc_html( $it['t'] ); ?> <small class="sap-muted"><?php echo esc_html( $it['role'] ); ?></small></label>
									<?php if ( '' !== $it['unit'] ) : ?><label class="sap-charter-qty">تعداد <?php echo esc_html( $it['unit'] ); ?><input type="number" min="0" data-sap-cqty="<?php echo esc_attr( $it['id'] ); ?>" value="<?php echo esc_attr( (int) ( $ps['qty'][ $it['id'] ] ?? 0 ) ?: '' ); ?>" class="is-tiny"></label><?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endforeach; ?>
			</details>
		<?php endforeach; ?>
	</fieldset>

	<fieldset class="sap-charter-sec">
		<legend>تعهدات خارج از چک‌لیست</legend>
		<label>هر خط یک مورد: «عنوان | تعداد | واحد | نقش»<textarea name="extras" rows="3" placeholder="تولید محتوای صفحات دسته | 15 | صفحه | محتوا"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['qty'] ? ' | ' . $x['qty'] . ' | ' . $x['unit'] : '' ) . ' | ' . $x['role']; }, $c['extras'] ) ) ); ?></textarea></label>
	</fieldset>

	<fieldset class="sap-charter-sec">
		<legend>کارفرما و حدود قرارداد</legend>
		<label>کارفرما چه چیزهایی باید تحویل بدهد؟ هر خط: «مورد | تاریخ»<textarea name="client" rows="3" placeholder="فهرست و قیمت ۲۰۰۰ محصول در اکسل | 1405/10/01"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['due'] ? ' | ' . sap_jdate( $x['due'], 'short' ) : '' ); }, $c['client'] ) ) ); ?></textarea></label>
		<label>خارج از قرارداد (هر خط یک مورد)<textarea name="out" rows="2" placeholder="عکاسی محصولات، تولید ویدیو، تبلیغات کلیکی"><?php echo esc_textarea( $c['out'] ); ?></textarea></label>
	</fieldset>

	<div class="sap-form-foot"><button type="submit" class="sap-btn is-primary">ذخیره شناسنامه</button></div>
</form>

<section class="sap-panel sap-planner" data-sap-planner="<?php echo esc_attr( $pid ); ?>">
	<header class="sap-charter-head">
		<div>
			<h2>برنامه‌ریز هوشمند</h2>
			<p class="sap-muted sap-small">قوی‌ترین مدل هوش مصنوعی شناسنامه را می‌خواند، سؤال‌های همین پروژه را می‌پرسد (تعدادها، منبع اطلاعات، ابهام‌ها) و بعد کارها را فاز به فاز طراحی می‌کند: آیتم‌های مرتبط در یک کار با چک‌لیست، کارهای شمارشی در دسته‌های هفتگی متناسب با ظرفیت تیم، به ترتیب فازها. برنامه را می‌بینید و ویرایش می‌کنید، بعد کارها ساخته می‌شوند.</p>
		</div>
		<button type="button" class="sap-btn is-primary" data-sap-plan-ask <?php disabled( ! $scope ); ?>><?php echo sap_icon( 'spark', 16 ); // phpcs:ignore ?>۱. سؤال‌های برنامه‌ریز</button>
	</header>
	<div data-sap-plan-qs></div>
	<?php if ( $c['qa'] ) : ?>
		<details class="sap-planner-qa"><summary>جواب‌های ثبت‌شده (<?php echo esc_html( sap_num( count( $c['qa'] ) ) ); ?>)</summary><dl><?php foreach ( $c['qa'] as $x ) : ?><dt><?php echo esc_html( $x['q'] ?: $x['id'] ); ?></dt><dd><?php echo esc_html( $x['a'] ); ?></dd><?php endforeach; ?></dl></details>
	<?php endif; ?>
	<div class="sap-planner-run">
		<button type="button" class="sap-btn" data-sap-plan-run <?php disabled( ! $scope ); ?>><?php echo sap_icon( 'spark', 16 ); // phpcs:ignore ?>۲. ساخت پیش‌نمایش برنامه</button>
		<span class="sap-muted sap-small" data-sap-plan-state></span>
	</div>
	<?php if ( $plan ) : ?>
		<?php foreach ( (array) ( $c['plan']['warnings'] ?? array() ) as $w ) : ?><p class="sap-alert is-warn sap-small"><?php echo esc_html( $w ); ?></p><?php endforeach; ?>
		<?php
		$load = sap_charter_load( $c );
		$over = array();
		foreach ( $load as $role => $wk ) {
			foreach ( $wk as $n => $h ) {
				if ( $h > $c['hours'] ) {
					$over[] = sprintf( '«%s» در هفته %s: %s ساعت (ظرفیت %s)', $role, sap_num( $n ), sap_num( round( $h ) ), sap_num( $c['hours'] ) );
				}
			}
		}
		?>
		<?php if ( $over ) : ?><p class="sap-alert is-warn sap-small">هفته‌های پر: <?php echo esc_html( implode( '، ', array_slice( $over, 0, 8 ) ) ); ?></p><?php endif; ?>
		<?php
		$by_week = array();
		foreach ( $plan as $t ) {
			$by_week[ (int) $t['week'] ][] = $t;
		}
		ksort( $by_week );
		?>
		<div class="sap-planner-weeks">
			<?php foreach ( $by_week as $n => $list ) : ?>
				<section class="sap-planner-week">
					<h3>هفته <?php echo esc_html( sap_fa( $n ) ); ?> <small><?php echo esc_html( 'ددلاین ' . sap_jdate( sap_charter_week_due( $c, $n ), 'day' ) . ' · ' . sap_num( round( array_sum( array_column( $list, 'hours' ) ) ) ) . ' ساعت' ); ?></small></h3>
					<ul>
						<?php foreach ( $list as $t ) : ?>
							<li class="<?php echo empty( $t['on'] ) ? 'is-off' : ''; ?><?php echo isset( $made[ $t['id'] ] ) ? ' is-made' : ''; ?>" data-sap-ptask="<?php echo esc_attr( $t['id'] ); ?>">
								<label class="sap-check"><input type="checkbox" data-sap-ptask-on <?php checked( ! empty( $t['on'] ) ); ?> <?php disabled( isset( $made[ $t['id'] ] ) ); ?>></label>
								<div>
									<b><?php echo esc_html( 'کارفرما' === $t['role'] ? 'دریافت از کارفرما: ' . $t['title'] : $t['title'] ); ?></b>
									<small class="sap-muted"><?php echo esc_html( $t['service'] . ' · ' . $t['phase'] . ' · ' . $t['role'] . ( ! empty( $c['team'][ $t['role'] ] ) ? ' (' . sap_user_name( $c['team'][ $t['role'] ] ) . ')' : '' ) . ' · ' . sap_num( $t['hours'], 1 ) . ' ساعت' . ( $t['checklist'] ? ' · چک‌لیست ' . sap_num( count( $t['checklist'] ) ) . ' مورد' : '' ) ); ?></small>
									<?php if ( $t['checklist'] ) : ?><details><summary>چک‌لیست</summary><ul class="sap-planner-check"><?php foreach ( $t['checklist'] as $ci ) : ?><li><?php echo esc_html( $ci ); ?></li><?php endforeach; ?></ul></details><?php endif; ?>
								</div>
								<?php if ( ! isset( $made[ $t['id'] ] ) ) : ?><label class="sap-planner-wk">هفته<input type="number" min="1" max="<?php echo esc_attr( $weeks ); ?>" value="<?php echo esc_attr( (int) $t['week'] ); ?>" data-sap-ptask-week class="is-tiny"></label><?php else : ?><span class="sap-chip is-good">ساخته شد</span><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<div class="sap-form-foot">
			<button type="button" class="sap-btn is-primary" data-sap-plan-create><?php echo sap_icon( 'check', 16 ); // phpcs:ignore ?>۳. ساخت کارها در اکشن پلن</button>
			<small class="sap-muted">کارهای تیک‌خورده ساخته می‌شوند، با مسئول نقش خودشان و ددلاین هفته‌شان. کارهای ساخته‌شده دوباره ساخته نمی‌شوند.</small>
		</div>
	<?php endif; ?>
</section>
