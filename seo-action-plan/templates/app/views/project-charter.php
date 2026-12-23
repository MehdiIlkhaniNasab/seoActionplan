<?php
/**
 * «شناسنامه پروژه»: every month's work ticked from the checklists, where the
 * contract stands, and the contract itself (length, goal, team and their hours,
 * other commitments, what the client delivers, what is out of scope).
 *
 * @package SeoActionPlan
 * @var array $project
 */

defined( 'ABSPATH' ) || exit;

$pid = (int) $project['id'];
sap_period_project( $pid );
$c      = sap_charter( $project );
$users  = sap_team_users();
$people = sap_charter_people( $c );
$facts  = array();
if ( '' !== (string) $c['start'] ) {
	$facts[] = sap_num( (int) $c['months'] ) . ' ماه، ' . sap_jdate( $c['start'] ) . ' تا ' . sap_jdate( sap_charter_end( $c ) );
}
if ( $people ) {
	$facts[] = sap_num( count( $people ) ) . ' نفر، ' . sap_num( array_sum( $people ) ) . ' ساعت در هفته';
}
$ready = 2 === count( $facts );
sap_view( 'charter-pick', array( 'project' => $project ) );
sap_view( 'charter-progress', array( 'project' => $project ) );
?>
<details class="sap-panel sap-dossier" <?php echo $ready ? '' : 'open'; ?>>
	<summary><h2>قرارداد و تیم</h2><span><?php echo esc_html( $facts ? implode( '؛ ', $facts ) : 'تاریخ شروع، مدت و نفرات پروژه را مشخص کنید' ); ?></span></summary>
	<form data-sap-charter="<?php echo esc_attr( $pid ); ?>">
		<section>
			<h3>قرارداد</h3>
			<div class="sap-grid-3">
				<label>تاریخ شروع<input type="date" name="start" value="<?php echo esc_attr( $c['start'] ); ?>" required></label>
				<label>مدت قرارداد<span class="sap-input-unit"><input type="number" name="months" min="1" max="36" value="<?php echo esc_attr( (int) $c['months'] ); ?>" required><em>ماه</em></span></label>
				<label>ساعت پیش‌فرض هر نفر در هفته<span class="sap-input-unit"><input type="number" name="hours" min="5" max="60" value="<?php echo esc_attr( (int) $c['hours'] ); ?>" data-sap-uh-default><em>ساعت</em></span></label>
			</div>
			<label>هدف و نتیجه مورد انتظار<textarea name="goal" rows="2" placeholder="مثلاً: راه‌اندازی فروشگاه با ۲۰۰۰ محصول تا پایان ماه سوم"><?php echo esc_textarea( $c['goal'] ); ?></textarea></label>
		</section>
		<section>
			<h3>تیم پروژه</h3>
			<p class="sap-muted sap-small">کارهای هر نقش به همین نفر واگذار می‌شود.</p>
			<div class="sap-ct-team">
				<?php foreach ( sap_service_roles() as $r ) : ?>
					<?php if ( 'کارفرما' === $r ) { continue; } ?>
					<label><?php echo esc_html( $r ); ?><select name="team[<?php echo esc_attr( $r ); ?>]"><option value="0">انتخاب نفر…</option><?php foreach ( $users as $u ) : ?><option value="<?php echo esc_attr( $u->ID ); ?>" <?php selected( (int) ( $c['team'][ $r ] ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option><?php endforeach; ?></select></label>
				<?php endforeach; ?>
			</div>
			<div class="sap-uh" data-sap-uh <?php echo $people ? '' : 'hidden'; ?>>
				<h4>ساعت هفتگی هر نفر در این پروژه</h4>
				<div class="sap-uh-list" data-sap-uh-list>
					<?php foreach ( $people as $uid => $uh ) : ?>
						<label class="sap-uh-row" data-uid="<?php echo esc_attr( $uid ); ?>"><span><?php echo esc_html( sap_user_name( $uid ) ); ?></span><span class="sap-input-unit"><input type="number" name="uh[<?php echo esc_attr( $uid ); ?>]" min="1" max="60" value="<?php echo esc_attr( $uh ); ?>"><em>ساعت</em></span></label>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
		<section>
			<h3>تعهدات دیگر و حدود قرارداد</h3>
			<p class="sap-muted sap-small">هر خط یک مورد. تعهدات خارج از چک‌لیست هم در بخش بالا تیک می‌خورند و کار می‌شوند.</p>
			<label>تعهدات خارج از چک‌لیست <small>عنوان | تعداد | واحد | نقش</small><textarea name="extras" rows="3" placeholder="تولید محتوای صفحات دسته | 15 | صفحه | محتوا"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['qty'] ? ' | ' . $x['qty'] . ' | ' . $x['unit'] : ' |  | ' ) . ' | ' . $x['role']; }, $c['extras'] ) ) ); ?></textarea></label>
			<div class="sap-grid-2">
				<label>کارفرما تحویل می‌دهد <small>مورد | تاریخ</small><textarea name="client" rows="3" placeholder="فهرست و قیمت ۲۰۰۰ محصول در اکسل | 1405/10/01"><?php echo esc_textarea( implode( "\n", array_map( function ( $x ) { return $x['t'] . ( $x['due'] ? ' | ' . sap_jdate( $x['due'], 'short' ) : '' ); }, $c['client'] ) ) ); ?></textarea></label>
				<label>خارج از قرارداد<textarea name="out" rows="3" placeholder="عکاسی محصولات&#10;تولید ویدیو"><?php echo esc_textarea( $c['out'] ); ?></textarea></label>
			</div>
		</section>
		<div class="sap-form-foot"><button type="submit" class="sap-btn is-primary">ذخیره شناسنامه</button></div>
	</form>
</details>
