<?php
/**
 * The checklist of a task form: none, one of the agency's checklists (repeated
 * for every unit, suggested from the title), or items written by hand.
 *
 * @package SeoActionPlan
 * @var array      $items Current hand-written items (may be empty).
 * @var array|null $work  The task's checklist, when it already has one.
 */

defined( 'ABSPATH' ) || exit;

$items = (array) ( $items ?? array() );
$on    = (bool) $items;
$stds  = empty( $work ) ? sap_standards() : array();
$mode  = $on ? 'hand' : 'none';
$uid   = 'ck' . wp_rand( 100, 999999 );
?>
<fieldset class="sap-ckf" data-sap-ckf data-mode="<?php echo esc_attr( $mode ); ?>">
	<legend>چک‌لیست</legend>
	<div class="sap-seg" role="radiogroup" aria-label="چک‌لیست کار">
		<label><input type="radio" name="<?php echo esc_attr( $uid ); ?>" value="none" data-sap-ckf-mode <?php checked( 'none', $mode ); ?>><span>بدون چک‌لیست</span></label>
		<?php if ( $stds ) : ?><label><input type="radio" name="<?php echo esc_attr( $uid ); ?>" value="ready" data-sap-ckf-mode><span>چک‌لیست آماده</span></label><?php endif; ?>
		<label><input type="radio" name="<?php echo esc_attr( $uid ); ?>" value="hand" data-sap-ckf-mode <?php checked( 'hand', $mode ); ?>><span>نوشتن موارد</span></label>
	</div>

	<?php if ( $stds ) : ?>
		<div class="sap-ckf-pane" data-sap-std-field data-pane="ready" hidden>
			<label class="sap-ckf-row"><span>کدام چک‌لیست</span>
				<select name="work_std" data-sap-std-select>
					<option value="" data-unit="">— انتخاب کنید —</option>
					<?php foreach ( $stds as $s ) : ?><option value="<?php echo esc_attr( $s['id'] ); ?>" data-unit="<?php echo esc_attr( $s['unit'] ); ?>" data-match="<?php echo esc_attr( trim( $s['match'] . ',' . $s['name'], ',' ) ); ?>"><?php echo esc_html( $s['name'] . ' · ' . sap_num( count( $s['steps'] ) ) . ' مورد' ); ?></option><?php endforeach; ?>
				</select>
			</label>
			<div class="sap-ckf-units" data-sap-std-units hidden>
				<label class="sap-ckf-row"><span>تعداد <b data-sap-std-unit></b></span><input type="number" name="work_n" min="1" max="500" value="1"></label>
				<label class="sap-ckf-row is-top"><span>نام‌ها <small>اختیاری، هر خط یکی</small></span><textarea name="work_names" rows="3" placeholder="کفش مدل X&#10;کفش مدل Y"></textarea></label>
			</div>
		</div>
	<?php endif; ?>

	<div class="sap-check-field sap-ckf-pane<?php echo $on ? ' is-on' : ''; ?>" data-sap-check-field data-pane="hand" <?php echo $on ? '' : 'hidden'; ?>>
		<input type="hidden" name="checklist_sent" value="1">
		<input type="checkbox" name="has_checklist" value="1" data-sap-check-toggle <?php checked( $on ); ?> hidden>
		<div class="sap-check-items" <?php echo $on ? '' : 'hidden'; ?>>
			<textarea name="checklist" rows="5" data-sap-check-text <?php disabled( ! $on ); ?> placeholder="هر خط یک مورد"><?php echo esc_textarea( sap_checklist_to_text( $items ) ); ?></textarea>
			<div class="sap-ci-rows" data-sap-ci-rows hidden></div>
			<div class="sap-check-tools">
				<button type="button" class="sap-linkbtn" data-sap-check-ai <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 13 ); // phpcs:ignore ?>پیشنهاد موارد با هوش مصنوعی</button>
				<small class="sap-muted" data-sap-check-n></small>
			</div>
		</div>
	</div>
</fieldset>
