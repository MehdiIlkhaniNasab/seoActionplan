<?php
/**
 * «کار چک‌لیستی» switch + items (one per line) for task forms, with AI fill.
 *
 * @package SeoActionPlan
 * @var array $items current checklist items (may be empty)
 */

defined( 'ABSPATH' ) || exit;

$items = (array) ( $items ?? array() );
$on    = (bool) $items;
$stds  = empty( $work ) ? sap_standards() : array();
?>
<?php if ( $stds ) : ?>
	<div class="sap-std-field" data-sap-std-field>
		<label class="sap-std-pick"><span><b>استاندارد کار</b><small class="sap-muted">چک‌لیست استاندارد همین نوع کار، برای هر واحد جدا. از روی عنوان پیشنهاد می‌شود.</small></span>
			<select name="work_std" data-sap-std-select>
				<option value="" data-unit="">— بدون استاندارد —</option>
				<?php foreach ( $stds as $s ) : ?><option value="<?php echo esc_attr( $s['id'] ); ?>" data-unit="<?php echo esc_attr( $s['unit'] ); ?>" data-match="<?php echo esc_attr( $s['match'] ); ?>"><?php echo esc_html( $s['name'] . ( '' !== $s['unit'] ? ' (هر ' . $s['unit'] . ')' : '' ) ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<div class="sap-std-units" data-sap-std-units hidden>
			<label>تعداد <span data-sap-std-unit></span><input type="number" name="work_n" min="1" max="500" value="1"></label>
			<label>نام‌ها (اختیاری، هر خط یکی)<textarea name="work_names" rows="3" placeholder="کفش مدل X&#10;کفش مدل Y"></textarea></label>
		</div>
	</div>
<?php endif; ?>
<div class="sap-check-field<?php echo $on ? ' is-on' : ''; ?>" data-sap-check-field>
	<input type="hidden" name="checklist_sent" value="1">
	<label class="sap-switch">
		<input type="checkbox" name="has_checklist" value="1" data-sap-check-toggle <?php checked( $on ); ?>>
		<span class="sap-switch-track" aria-hidden="true"></span>
		<span class="sap-switch-text"><b>✅ کار چک‌لیستی</b><small class="sap-muted">مسئول هر مورد را جدا تیک می‌زند و نوار پیشرفت می‌بیند؛ با آخرین تیک، گزارش کار باز می‌شود.</small></span>
	</label>
	<div class="sap-check-items" <?php echo $on ? '' : 'hidden'; ?>>
		<textarea name="checklist" rows="5" data-sap-check-text <?php disabled( ! $on ); ?> placeholder="هر خط یک مورد؛ مثلاً:&#10;محصول ۱: پاشنه کش فلزی بلند&#10;محصول ۲: پاشنه کش پلاستیکی"><?php echo esc_textarea( sap_checklist_to_text( $items ) ); ?></textarea>
		<div class="sap-ci-rows" data-sap-ci-rows hidden></div>
		<div class="sap-check-tools">
			<button type="button" class="sap-btn is-soft is-small" data-sap-check-ai <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 13 ); // phpcs:ignore ?>ساخت موارد با هوش مصنوعی</button>
			<small class="sap-muted" data-sap-check-n></small>
		</div>
	</div>
</div>
