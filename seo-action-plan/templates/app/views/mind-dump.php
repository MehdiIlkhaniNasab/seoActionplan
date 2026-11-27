<?php
/**
 * «ذهن‌ریزی» — a private notebook in each person's desk. Write whatever is on
 * your mind; the AI reads it (only when asked) into what to do, what the mind is
 * busy with, the challenge, and where to start. Only the person sees it.
 *
 * @package SeoActionPlan
 */

defined( 'ABSPATH' ) || exit;

$notes   = sap_mind_all();
$cur     = $notes[0] ?? null;
$res     = $cur['result'] ?? null;
$open_n  = $res ? count( array_filter( (array) $res['checklist'], function ( $c ) {
	return empty( $c['d'] );
} ) ) : 0;
$can_t   = sap_can() || sap_is_pm();
$when_l  = array( 'now' => 'امروز', 'soon' => 'این هفته', 'later' => 'بعداً' );
$projects = $can_t ? sap_projects() : array();
// The person's own notes, for switching between them without a request.
$payload = array_map( function ( $n ) {
	return array( 'id' => $n['id'], 'text' => $n['text'], 'at' => $n['at'], 'result' => $n['result'] );
}, $notes );
?>
<details class="sap-mind" data-sap-mind data-ai="<?php echo sap_ai_connected() ? '1' : ''; ?>" data-can-task="<?php echo $can_t ? '1' : ''; ?>">
	<summary>
		<span class="sap-mind-mark" aria-hidden="true"><?php echo sap_icon( 'brain', 18 ); // phpcs:ignore ?></span>
		<span class="sap-mind-sum"><b>ذهنت را خالی کن</b><small>هر چه در سرت است بنویس؛ مرتبش می‌کنیم</small></span>
		<?php if ( $open_n ) : ?><em class="sap-mind-badge"><?php echo esc_html( sap_num( $open_n ) ); ?> کار باز از یادداشت قبلی</em><?php endif; ?>
		<span class="sap-mind-lock" title="این یادداشت‌ها فقط برای خودت است؛ مدیر و بقیه تیم آن‌ها را نمی‌بینند"><?php echo sap_icon( 'lock', 13 ); // phpcs:ignore ?>فقط خودت</span>
	</summary>
	<div class="sap-mind-body">
		<div class="sap-mind-page">
			<div class="sap-mind-bar">
				<span data-sap-mind-when><?php echo $cur ? esc_html( 'یادداشت ' . sap_jdate( substr( $cur['at'], 0, 10 ), 'short' ) ) : 'یادداشت تازه'; ?></span>
				<span class="sap-mind-state" data-sap-mind-state aria-live="polite"></span>
				<button type="button" class="sap-linkbtn" data-sap-mind-new>یادداشت تازه</button>
			</div>
			<label class="screen-reader-text" for="sap-mind-text">ذهن‌ریزی</label>
			<textarea id="sap-mind-text" data-sap-mind-text rows="10" placeholder="هر چه در ذهنت است، بی‌ترتیب: کارهایی که یادت نرود، چیزی که نگرانت کرده، قول‌هایی که دادی، ایده‌ها، پیام‌هایی که باید جواب بدهی…"><?php echo esc_textarea( $cur ? $cur['text'] : '' ); ?></textarea>
			<div class="sap-mind-actions">
				<button type="button" class="sap-btn is-primary" data-sap-mind-analyze <?php disabled( ! sap_ai_connected() ); ?>><?php echo sap_icon( 'spark', 15 ); // phpcs:ignore ?>مرتبش کن</button>
				<small class="sap-muted"><?php echo sap_ai_connected() ? 'خودکار ذخیره می‌شود. «مرتبش کن» چک‌لیست کارها و یک تحلیل کوتاه می‌سازد.' : 'خودکار ذخیره می‌شود. برای تحلیل، هوش مصنوعی را در تنظیمات وصل کنید.'; ?></small>
			</div>
				<details class="sap-mind-history" data-sap-mind-hist <?php echo count( $notes ) > 1 ? '' : 'hidden'; ?>>
					<summary>یادداشت‌های قبلی (<?php echo esc_html( sap_num( max( 0, count( $notes ) - 1 ) ) ); ?>)</summary>
					<ul>
						<?php foreach ( array_slice( $notes, 1 ) as $n ) : ?>
							<li><button type="button" data-sap-mind-open="<?php echo esc_attr( $n['id'] ); ?>"><b><?php echo esc_html( sap_jdate( substr( $n['at'], 0, 10 ), 'short' ) ); ?></b><span><?php echo esc_html( mb_strimwidth( preg_replace( '/\s+/u', ' ', $n['text'] ), 0, 70, '…' ) ); ?></span></button></li>
						<?php endforeach; ?>
					</ul>
				</details>
		</div>
		<div class="sap-mind-read" data-sap-mind-read aria-live="polite"></div>
	</div>
	<?php if ( $can_t ) : ?>
		<template data-sap-mind-projects><?php foreach ( $projects as $p ) : ?><option value="<?php echo esc_attr( $p['id'] ); ?>"><?php echo esc_html( $p['name'] ); ?></option><?php endforeach; ?></template>
	<?php endif; ?>
	<script type="application/json" data-sap-mind-data><?php echo wp_json_encode( array( 'notes' => $payload, 'when' => $when_l ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
</details>
