<?php
/**
 * One page of a problem: its name and place in WordPress, the address on its
 * own line, labelled facts, and links to edit or see it.
 *
 * @package SeoActionPlan
 * @var array $project
 * @var array $item  url + values by column key; plugin (redirect plugin) is optional.
 * @var array $cols  Column key => label.
 */

defined( 'ABSPATH' ) || exit;

$base = sap_site_base( $project );
$w    = '' !== (string) ( $item['url'] ?? '' ) ? sap_page_where( $project, $item['url'] ) : null;
$rule = $w && ! empty( $item['plugin'] ) ? sap_redirect_admin_url( $base, $item ) : '';
$long = array();
$tiny = array();
foreach ( $cols as $k => $label ) {
	$v = is_scalar( $item[ $k ] ?? null ) ? trim( (string) $item[ $k ] ) : '';
	if ( '' === $v || '0' === $v && in_array( $k, array( 'impr', 'errors' ), true ) ) {
		continue;
	}
	if ( preg_match( '#^(https?:/)?/#i', $v ) || mb_strlen( $v ) > 34 ) {
		$long[ $label ] = $v;
	} else {
		$tiny[ $label ] = is_numeric( $v ) ? sap_num( $v, false !== strpos( $v, '.' ) ? 2 : 0 ) : $v;
	}
}
?>
<div class="sap-where">
	<?php if ( $w ) : ?>
		<div class="sap-where-top">
			<span class="sap-where-type is-<?php echo esc_attr( $w['state'] ); ?>"><?php echo esc_html( $w['type'] ); ?></span>
			<b><?php echo esc_html( $w['title'] ); ?></b>
			<span class="sap-where-acts">
				<?php if ( $rule && $rule !== $w['edit'] ) : ?><a class="sap-btn is-small is-soft" href="<?php echo esc_url( $rule ); ?>" target="_blank" rel="noopener">قانون ریدایرکت</a><?php endif; ?>
				<?php if ( '' !== $w['edit'] ) : ?><a class="sap-btn is-small is-soft" href="<?php echo esc_url( $w['edit'] ); ?>" target="_blank" rel="noopener"><?php echo 'gone' === $w['state'] ? 'قانون ریدایرکت' : 'ویرایش در وردپرس'; ?></a><?php endif; ?>
			</span>
		</div>
		<p class="sap-where-find"><?php echo esc_html( 'page' === $w['state'] ? 'پیشخوان › ' . $w['menu'] . ( $w['editor'] ? ' (ساخته‌شده با ' . $w['editor'] . ')' : '' ) : $w['find'] ); ?></p>
		<p class="sap-where-url"><?php echo sap_url_tag( $w['url'], 220 ); // phpcs:ignore ?></p>
	<?php endif; ?>
	<?php if ( $long ) : ?>
		<dl class="sap-where-long">
			<?php foreach ( $long as $label => $v ) : ?><div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo sap_field_value( $v, $base ); // phpcs:ignore ?></dd></div><?php endforeach; ?>
		</dl>
	<?php endif; ?>
	<?php if ( $tiny ) : ?>
		<p class="sap-where-tiny"><?php foreach ( $tiny as $label => $v ) : ?><span><?php echo esc_html( $label ); ?> <b><bdi><?php echo esc_html( $v ); ?></bdi></b></span><?php endforeach; ?></p>
	<?php endif; ?>
</div>
