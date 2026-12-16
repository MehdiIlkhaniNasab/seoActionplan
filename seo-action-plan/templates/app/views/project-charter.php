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

<?php
$people   = count( array_unique( array_filter( (array) $c['team'] ) ) );
$capacity = sap_charter_capacity( $c ) * $weeks;
$fit      = $hours && $capacity ? min( 160, round( 100 * $hours / $capacity ) ) : 0;
$missing  = $scope ? count( sap_charter_missing_qty( $c ) ) : 0;
?>
<form class="sap-dossier" data-sap-charter="<?php echo esc_attr( $pid ); ?>">
	<div class="sap-dossier-main">
		<section class="sap-dossier-sec">
			<header><span class="sap-dossier-n">۱</span><div><h2>قرارداد</h2><p>مدت، شروع و نتیجه‌ای که قول داده شده؛ همه با عدد.</p></div></header>
			<div class="sap-grid-3">
				<label>تاریخ شروع<input type="date" name="start" value="<?php echo esc_attr( $c['start'] ); ?>" required></label>
				<label>مدت قرارداد<span class="sap-input-unit"><input type="number" name="months" min="1" max="36" value="<?php echo esc_attr( (int) $c['months'] ); ?>" required><em>ماه</em></span></label>
				<label>ساعت پیش‌فرض هر نفر در هفته<span class="sap-input-unit"><input type="number" name="hours" min="5" max="60" value="<?php echo esc_attr( (int) $c['hours'] ); ?>" data-sap-uh-default><em>ساعت</em></span></label>
			</div>
			<label>هدف و نتیجه مورد انتظار<textarea name="goal" rows="2" placeholder="مثلاً: راه‌اندازی فروشگاه با ۲۰۰۰ محصول تا پایان ماه سوم؛ اتصال کامل به ترب و باسلام."><?php echo esc_textarea( $c['goal'] ); ?></textarea></label>
		</section>

		<section class="sap-dossier-sec">
			<header><span class="sap-dossier-n">۲</span><div><h2>تیم پروژه</h2><p>کارهای هر نقش به همین نفر واگذار می‌شود و ساعت هفتگی هر نفر در همین پروژه را جدا تعیین کنید.</p></div></header>
			<div class="sap-ct-team">
				<?php foreach ( $roles as $r ) : ?>
					<?php if ( 'کارفرما' === $r ) { continue; } ?>
					<label class="sap-team-slot<?php echo empty( $c['team'][ $r ] ) ? ' is-empty' : ''; ?>"><span><?php echo esc_html( $r ); ?></span><select name="team[<?php echo esc_attr( $r ); ?>]"><option value="0">انتخاب نفر…</option><?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( (int) ( $c['team'][ $r ] ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option><?php endforeach; ?></select></label>
				<?php endforeach; ?>
			</div>
			<div class="sap-uh" data-sap-uh>
				<h3>ساعت هفتگی هر نفر در این پروژه</h3>
				<p class="sap-uh-empty sap-muted" <?php echo sap_charter_people( $c ) ? 'hidden' : ''; ?>>بعد از انتخاب نفرات، ساعت هر کدام اینجا تعیین می‌شود.</p>
				<div class="sap-uh-list" data-sap-uh-list>
					<?php foreach ( sap_charter_people( $c ) as $uid => $uh ) : ?>
						<label class="sap-uh-row" data-uid="<?php echo esc_attr( $uid ); ?>"><span><?php echo esc_html( sap_user_name( $uid ) ); ?></span><span class="sap-input-unit"><input type="number" name="uh[<?php echo esc_attr( $uid ); ?>]" min="1" max="60" value="<?php echo esc_attr( $uh ); ?>"><em>ساعت</em></span></label>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<section class="sap-dossier-sec">
			<header><span class="sap-dossier-n">۳</span><div><h2>خدمات قرارداد</h2><p>خدمت را روشن کنید، آیتم‌هایی که لازم نیست را بردارید و تعداد کارهای شمارشی را بنویسید. اگر پروژه از قبل جریان داشته، آیتم‌های انجام‌شده را «قبلاً انجام شده» بزنید تا دوباره کار ساخته نشود؛ برای کار شمارشی فقط تعداد باقی‌مانده را بنویسید.</p></div></header>
			<?php if ( $c['services'] ) : ?>
				<div class="sap-prior-bar" data-sap-prior>
					<span><?php echo esc_html( ( $pn = count( sap_charter_prior( $c ) ) ) ? sprintf( '%s آیتم قبلاً انجام شده و در برنامه نمی‌آید.', sap_num( $pn ) ) : 'این پروژه از قبل کار داشته؟ آیتم‌هایی را که کارشان در اکشن پلن هست پیدا کنید.' ); ?></span>
					<button type="button" class="sap-btn is-small is-soft" data-sap-prior-find>پیدا کردن از کارهای فعلی پروژه</button>
					<div class="sap-prior-list" data-sap-prior-list hidden></div>
				</div>
			<?php endif; ?>
			<?php if ( ! $services ) : ?>
				<p class="sap-dossier-empty">هنوز خدمتی تعریف نشده. <a href="<?php echo esc_url( sap_url( 'services', array( 'new' => 1 ) ) ); ?>">اولین چک‌لیست را بارگذاری کنید</a>.</p>
			<?php endif; ?>
			<?php foreach ( $services as $sv ) : ?>
				<?php
				$on   = isset( $picked[ $sv['id'] ] );
				$ps   = $picked[ $sv['id'] ] ?? array( 'off' => array(), 'qty' => array() );
				$all  = sap_service_items( $sv );
				$kept = count( $all ) - count( array_intersect( (array) $ps['off'], array_keys( $all ) ) );
				$pdone = (array) ( $ps['done'] ?? array() );
				?>
				<div class="sap-svc-pick<?php echo $on ? ' is-on' : ''; ?>" data-sap-csvc="<?php echo esc_attr( $sv['id'] ); ?>">
					<div class="sap-svc-pick-head">
						<label class="sap-switch"><input type="checkbox" data-sap-csvc-on <?php checked( $on ); ?>><span class="sap-switch-track" aria-hidden="true"></span><span class="sap-switch-text"><b><?php echo esc_html( $sv['name'] ); ?></b><small class="sap-muted"><?php echo esc_html( $on ? sprintf( '%s از %s آیتم در این پروژه', sap_num( $kept ), sap_num( count( $all ) ) ) . ( $pdone ? ' · ' . sap_num( count( $pdone ) ) . ' قبلاً انجام شده' : '' ) : sprintf( '%s مرحله، %s آیتم', sap_num( count( $sv['phases'] ) ), sap_num( count( $all ) ) ) ); ?></small></span></label>
						<button type="button" class="sap-linkbtn" data-sap-csvc-open aria-expanded="<?php echo $on ? 'true' : 'false'; ?>"><?php echo $on ? 'بستن جزئیات' : 'جزئیات'; ?></button>
					</div>
					<div class="sap-svc-pick-body" <?php echo $on ? '' : 'hidden'; ?>>
						<?php foreach ( $sv['phases'] as $phi => $ph ) : ?>
							<fieldset class="sap-svc-phase">
								<legend><label class="sap-check"><input type="checkbox" data-sap-cphase-all> <?php echo esc_html( $ph['name'] ); ?></label><button type="button" class="sap-linkbtn" data-sap-cphase-done>همه قبلاً انجام شده</button></legend>
								<ul>
									<?php foreach ( $ph['items'] as $it ) : ?>
										<?php $it += array( 'rep' => '' ); ?>
										<?php $pd = isset( $pdone[ $it['id'] ] ); ?>
										<li class="<?php echo '' !== $it['unit'] ? 'is-counted' : ''; ?><?php echo $pd ? ' is-prior' : ''; ?>">
											<label class="sap-check"><input type="checkbox" data-sap-citem="<?php echo esc_attr( $it['id'] ); ?>" <?php checked( ! in_array( $it['id'], (array) $ps['off'], true ) ); ?>> <span><?php echo esc_html( $it['t'] ); ?></span></label>
											<span class="sap-svc-role"><?php echo esc_html( $it['role'] ); ?></span>
											<?php if ( '' !== $it['rep'] ) : ?><span class="sap-chip is-monthly"><?php echo esc_html( sap_service_rep_label( $it['rep'] ) ); ?></span><?php endif; ?>
											<button type="button" class="sap-prior-btn" data-sap-cdone="<?php echo esc_attr( $it['id'] ); ?>" aria-pressed="<?php echo $pd ? 'true' : 'false'; ?>" title="<?php echo esc_attr( $pd ? 'قبلاً انجام شده: ' . $pdone[ $it['id'] ] : 'قبلاً انجام شده؟' ); ?>"><?php echo $pd ? 'انجام شده' : 'قبلاً انجام شده؟'; ?></button>
											<?php if ( '' !== $it['unit'] ) : ?><label class="sap-svc-qty"><span class="screen-reader-text">تعداد</span><input type="number" min="0" data-sap-cqty="<?php echo esc_attr( $it['id'] ); ?>" value="<?php echo esc_attr( (int) ( $ps['qty'][ $it['id'] ] ?? 0 ) ?: '' ); ?>" placeholder="<?php echo esc_attr( '' !== $it['rep'] ? 'در ماه' : 'تعداد' ); ?>"><em><?php echo esc_html( $it['unit'] . ( '' !== $it['rep'] ? '/ماه' : '' ) ); ?></em></label><?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</fieldset>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>

		<section class="sap-dossier-sec">
			<header><span class="sap-dossier-n">۴</span><div><h2>تعهدات دیگر، کارفرما و حدود قرارداد</h2><p>هر خط یک مورد. این‌ها برای کارفرما هم در پایلوت نشان داده می‌شوند.</p></div></header>
			<label>تعهدات خارج از چک‌لیست <small class="sap-muted">«عنوان | تعداد | واحد | نقش»</small><textarea name="extras" rows="3" placeholder="تولید محتوای صفحات دسته | 15 | صفحه | محتوا"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['qty'] ? ' | ' . $x['qty'] . ' | ' . $x['unit'] : '' ) . ' | ' . $x['role']; }, $c['extras'] ) ) ); ?></textarea></label>
			<div class="sap-grid-2">
				<label>کارفرما تحویل می‌دهد <small class="sap-muted">«مورد | تاریخ»</small><textarea name="client" rows="3" placeholder="فهرست و قیمت ۲۰۰۰ محصول در اکسل | 1405/10/01"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['due'] ? ' | ' . sap_jdate( $x['due'], 'short' ) : '' ); }, $c['client'] ) ) ); ?></textarea></label>
				<label>خارج از قرارداد<textarea name="out" rows="3" placeholder="عکاسی محصولات&#10;تولید ویدیو&#10;تبلیغات کلیکی"><?php echo esc_textarea( $c['out'] ); ?></textarea></label>
			</div>
		</section>
	</div>

	<aside class="sap-dossier-aside" aria-label="خلاصه شناسنامه">
		<div class="sap-gauge<?php echo $fit > 100 ? ' is-over' : ( $fit > 85 ? ' is-tight' : '' ); ?>" style="--p:<?php echo esc_attr( min( 100, $fit ) ); ?>%">
			<b><?php echo $capacity ? esc_html( sap_num( $fit ) . '٪' ) : '—'; ?></b>
			<span><?php echo ! $capacity ? 'برای سنجش ظرفیت، تیم را مشخص کنید' : ( $fit > 100 ? 'بیشتر از ظرفیت تیم' : ( $fit > 85 ? 'نزدیک سقف ظرفیت' : 'در ظرفیت تیم جا می‌شود' ) ); ?></span>
		</div>
		<dl class="sap-dossier-facts">
			<div><dt>مدت</dt><dd><?php echo esc_html( sap_num( $weeks ) ); ?> هفته</dd></div>
			<div><dt>پایان</dt><dd><?php echo '' !== (string) $c['start'] ? esc_html( sap_jdate( sap_charter_end( $c ), 'short' ) ) : '—'; ?></dd></div>
			<div><dt>آیتم‌ها</dt><dd><?php echo esc_html( sap_num( count( $scope ) ) ); ?></dd></div>
			<div><dt>کار برآوردی</dt><dd><?php echo esc_html( sap_num( round( $hours ) ) ); ?> ساعت</dd></div>
			<div><dt>ظرفیت تیم</dt><dd><?php echo esc_html( sap_num( $capacity ) ); ?> ساعت</dd></div>
			<div><dt>نفرات</dt><dd><?php echo esc_html( sap_num( $people ) ); ?></dd></div>
		</dl>
		<?php if ( $missing ) : ?><p class="sap-dossier-need"><?php echo esc_html( sprintf( 'تعداد %s کار شمارشی هنوز مشخص نیست؛ برنامه‌ریز آن‌ها را می‌پرسد.', sap_num( $missing ) ) ); ?></p><?php endif; ?>
		<button type="submit" class="sap-btn is-primary sap-dossier-save">ذخیره شناسنامه</button>
	</aside>
</form>

<section class="sap-panel sap-planner" data-sap-planner="<?php echo esc_attr( $pid ); ?>">
	<header class="sap-planner-head">
		<div>
			<h2>برنامه‌ریز هوشمند</h2>
			<p class="sap-muted sap-small">برنامه‌ریز اول با شما درباره پروژه گفت‌وگو می‌کند (هدف، وضعیت فعلی سایت، کارهایی که قبلاً انجام شده، اولویت‌ها) و برداشت و پیشنهادهایش را می‌گوید. بعد کارها را مرحله به مرحله طراحی می‌کند: آیتم‌های مرتبط در یک کار با چک‌لیست، کارهای شمارشی در دسته‌های هفتگی به اندازه ظرفیت تیم. برنامه را می‌بینید و ویرایش می‌کنید؛ بعد کارها ساخته می‌شوند.</p>
		</div>
	</header>
	<?php
	$step_done = array( (bool) $c['qa'], (bool) $plan, (bool) $made );
	$steps     = array(
		array( 'شناخت پروژه', 'گفت‌وگو: هدف، وضعیت، کارهای قبلی', '<button type="button" class="sap-btn is-small' . ( $step_done[0] ? '' : ' is-primary' ) . '" data-sap-plan-ask ' . disabled( ! $scope, true, false ) . '>' . ( $step_done[0] ? 'ادامه گفت‌وگو' : 'شروع گفت‌وگو' ) . '</button>' ),
		array( 'پیش‌نمایش برنامه', 'هفته به هفته، قابل ویرایش', '<button type="button" class="sap-btn is-small' . ( $step_done[0] && ! $step_done[1] ? ' is-primary' : '' ) . '" data-sap-plan-run ' . disabled( ! $scope, true, false ) . '>' . ( $step_done[1] ? 'ساخت دوباره' : 'ساخت پیش‌نمایش' ) . '</button>' ),
		array( 'ساخت کارها', $made ? sap_num( count( $made ) ) . ' کار ساخته شده' : 'در اکشن پلن، با مسئول و ددلاین', $plan ? ( $made ? '<button type="button" class="sap-btn is-small is-primary" data-sap-plan-rebuild>ساخت دوباره کارها</button>' : '<button type="button" class="sap-btn is-small' . ( $step_done[1] ? ' is-primary' : '' ) . '" data-sap-plan-create>ساخت کارها</button>' ) : '' ),
	);
	$active = $step_done[2] ? 3 : ( $step_done[1] ? 2 : ( $step_done[0] ? 1 : 0 ) );
	?>
	<ol class="sap-steps">
		<?php foreach ( $steps as $i => $stp ) : ?>
			<li class="<?php echo $step_done[ $i ] ? 'is-done' : ''; ?><?php echo $i === $active ? ' is-active' : ''; ?>">
				<span class="sap-steps-n" aria-hidden="true"><?php echo $step_done[ $i ] ? '✓' : esc_html( sap_fa( $i + 1 ) ); ?></span>
				<div><b><?php echo esc_html( $stp[0] ); ?></b><small><?php echo esc_html( $stp[1] ); ?></small></div>
				<?php echo $stp[2]; // phpcs:ignore ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( $made && $plan ) : ?>
		<div class="sap-rebuild" data-sap-rebuild hidden>
			<p><b>ساخت دوباره کارها</b> همه <?php echo esc_html( sap_num( count( $made ) ) ); ?> کاری که از شناسنامه ساخته شده (با تیک‌ها، گزارش‌ها و نظرهایشان) از پایگاه داده پاک می‌شود و کارها از برنامه فعلی با تاریخ‌ها و افراد تازه ساخته می‌شوند.</p>
			<label class="sap-check"><input type="checkbox" data-sap-rebuild-keep checked> کارهای انجام‌شده بمانند (آیتم‌هایشان دوباره ساخته نمی‌شود)</label>
			<div><button type="button" class="sap-btn is-small is-danger" data-sap-rebuild-go>پاک کردن و ساخت دوباره</button> <button type="button" class="sap-btn is-small is-ghost" data-sap-rebuild-no>انصراف</button></div>
		</div>
	<?php endif; ?>
	<p class="sap-muted sap-small" data-sap-plan-state aria-live="polite"></p>
	<?php if ( ! empty( $c['brief']['summary'] ) ) : ?>
		<div class="sap-brief">
			<h3>برداشت برنامه‌ریز از پروژه</h3>
			<p><?php echo nl2br( esc_html( $c['brief']['summary'] ) ); ?></p>
			<?php if ( ! empty( $c['brief']['tips'] ) ) : ?><ul><?php foreach ( $c['brief']['tips'] as $tip ) : ?><li><?php echo esc_html( $tip ); ?></li><?php endforeach; ?></ul><?php endif; ?>
		</div>
	<?php endif; ?>
	<div data-sap-plan-qs></div>
	<?php if ( $c['qa'] ) : ?>
		<details class="sap-planner-qa"><summary>جواب‌های گفت‌وگو (<?php echo esc_html( sap_num( count( $c['qa'] ) ) ); ?>)</summary><dl><?php foreach ( $c['qa'] as $x ) : ?><dt><?php echo esc_html( $x['q'] ?: $x['id'] ); ?></dt><dd><?php echo esc_html( $x['a'] ); ?></dd><?php endforeach; ?></dl></details>
	<?php endif; ?>
	<?php if ( $plan ) : ?>
		<?php foreach ( (array) ( $c['plan']['warnings'] ?? array() ) as $w ) : ?><p class="sap-alert is-warn sap-small"><?php echo esc_html( $w ); ?></p><?php endforeach; ?>
		<?php
		$load = sap_charter_load( $c );
		$over = array();
		// One person can hold several roles: add their roles up before comparing with their hours.
		$per = array();
		foreach ( $load as $role => $wk ) {
			$uid = absint( $c['team'][ $role ] ?? 0 );
			$key = $uid ? 'u' . $uid : 'r' . $role;
			$per[ $key ]['name'] = $uid ? sap_user_name( $uid ) : $role;
			$per[ $key ]['cap']  = sap_charter_role_hours( $c, $role );
			foreach ( $wk as $n => $h ) {
				$per[ $key ]['wk'][ $n ] = ( $per[ $key ]['wk'][ $n ] ?? 0 ) + $h;
			}
		}
		foreach ( $per as $who ) {
			foreach ( $who['wk'] as $n => $h ) {
				if ( $h > $who['cap'] ) {
					$over[] = sprintf( '«%s» در هفته %s: %s ساعت (ظرفیت %s)', $who['name'], sap_num( $n ), sap_num( round( $h ) ), sap_num( $who['cap'] ) );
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
									<b><?php echo esc_html( 'کارفرما' === $t['role'] ? 'دریافت از کارفرما: ' . $t['title'] : $t['title'] ); ?></b><?php if ( ! empty( $t['month'] ) ) : ?> <span class="sap-chip is-monthly">ماهانه</span><?php endif; ?>
									<small class="sap-muted"><?php echo esc_html( $t['service'] . ' · ' . $t['phase'] . ' · ' . $t['role'] . ( ( $who = ! empty( $c['team'][ $t['role'] ] ) ? sap_user_name( $c['team'][ $t['role'] ] ) : '' ) ? ' (' . $who . ')' : '' ) . ' · ' . sap_num( $t['hours'], 1 ) . ' ساعت' . ( $t['checklist'] ? ' · چک‌لیست ' . sap_num( count( $t['checklist'] ) ) . ' مورد' : '' ) ); ?></small>
									<?php if ( $t['checklist'] ) : ?><details><summary>چک‌لیست</summary><ul class="sap-planner-check"><?php foreach ( $t['checklist'] as $ci ) : ?><li><?php echo esc_html( $ci ); ?></li><?php endforeach; ?></ul></details><?php endif; ?>
								</div>
								<?php if ( ! isset( $made[ $t['id'] ] ) ) : ?><label class="sap-planner-wk">هفته<input type="number" min="1" max="<?php echo esc_attr( $weeks ); ?>" value="<?php echo esc_attr( (int) $t['week'] ); ?>" data-sap-ptask-week class="is-tiny"></label><?php else : ?><span class="sap-chip is-good">ساخته شد</span><?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endforeach; ?>
		</div>
		<p class="sap-muted sap-small sap-planner-foot">کارهای تیک‌خورده با مسئول نقش خودشان و ددلاین هفته‌شان ساخته می‌شوند. اگر تاریخ، تیم یا خدمات را عوض کردید: «ساخت پیش‌نمایش» را دوباره بزنید، بعد «ساخت دوباره کارها».</p>
	<?php endif; ?>
</section>
