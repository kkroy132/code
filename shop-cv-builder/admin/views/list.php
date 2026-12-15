<?php
/** All CVs: money summary, search, table. */
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended
$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$msg      = isset( $_GET['scb_msg'] ) ? sanitize_key( wp_unslash( $_GET['scb_msg'] ) ) : '';
// phpcs:enable
$cur      = (string) get_option( 'scb_currency', '৳' );
$totals   = SCB_Storage::totals();
$result   = SCB_Storage::query( $search, $paged );
$ai       = SCB_AI_Log::month();
$money    = function ( $n ) use ( $cur ) {
	return esc_html( $cur . ' ' . number_format_i18n( $n, floor( $n ) == $n ? 0 : 2 ) ); // phpcs:ignore Universal.Operators.StrictComparisons
};
?>
<div class="wrap scb-wrap">
	<h1 class="wp-heading-inline">CV Builder</h1>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=scb-edit' ) ); ?>" class="page-title-action">New CV</a>
	<hr class="wp-header-end">

	<?php if ( 'deleted' === $msg ) : ?>
		<div class="notice notice-success is-dismissible"><p>CV deleted.</p></div>
	<?php endif; ?>

	<div class="scb-cards">
		<div class="scb-card"><span>Today</span><strong><?php echo $money( $totals['today'] ); // phpcs:ignore ?></strong><em>paid</em></div>
		<div class="scb-card"><span>This month</span><strong><?php echo $money( $totals['month'] ); // phpcs:ignore ?></strong><em>paid</em></div>
		<div class="scb-card scb-card-warn"><span>Unpaid</span><strong><?php echo $money( $totals['unpaid'] ); // phpcs:ignore ?></strong><em><?php echo (int) $totals['unpaid_count']; ?> CV(s)</em></div>
		<div class="scb-card"><span>Total CVs</span><strong><?php echo (int) $totals['count']; ?></strong><em>saved</em></div>
		<div class="scb-card"><span>AI this month</span><strong><?php echo $ai['cost_known'] ? '$' . esc_html( number_format_i18n( $ai['cost'], 3 ) ) : esc_html( number_format_i18n( $ai['tokens'] ) ); ?></strong><em><?php echo (int) $ai['calls']; ?> call(s)<?php echo $ai['cost_known'] ? '' : ' · tokens'; ?></em></div>
	</div>

	<form method="get" class="scb-search">
		<input type="hidden" name="page" value="scb">
		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="Search by name…">
		<button class="button">Search</button>
		<?php if ( '' !== $search ) : ?><a href="<?php echo esc_url( admin_url( 'admin.php?page=scb' ) ); ?>">Clear</a><?php endif; ?>
	</form>

	<table class="widefat striped scb-table">
		<thead><tr><th>Customer</th><th>Template</th><th>Price</th><th>Payment</th><th>Updated</th><th class="scb-actions-col">Actions</th></tr></thead>
		<tbody>
		<?php if ( ! $result['ids'] ) : ?>
			<tr><td colspan="6" class="scb-empty">
				<?php echo '' !== $search ? 'No CVs match your search.' : 'No CVs yet. Click “New CV” to make the first one.'; ?>
			</td></tr>
		<?php endif; ?>
		<?php
		foreach ( $result['ids'] as $id ) :
			$cv = SCB_Storage::get( $id );
			if ( ! $cv ) {
				continue;
			}
			$d   = $cv['data'];
			$tpl = SCB_Renderer::templates();
			$ex  = SCB_Admin::export_urls( $id );
			?>
			<tr>
				<td>
					<a class="row-title" href="<?php echo esc_url( admin_url( 'admin.php?page=scb-edit&id=' . $id ) ); ?>"><?php echo esc_html( SCB_Data::display_name( $d ) ); ?></a>
					<div class="scb-sub"><?php echo esc_html( implode( ' · ', array_filter( array( $d['personal']['title'], $d['personal']['phone'] ), 'strlen' ) ) ); ?></div>
				</td>
				<td><?php echo esc_html( isset( $tpl[ $d['design']['template'] ] ) ? $tpl[ $d['design']['template'] ]['label'] : '—' ); ?></td>
				<td><?php echo $cv['price'] > 0 ? $money( $cv['price'] ) : '—'; // phpcs:ignore ?></td>
				<td>
					<a href="<?php echo esc_url( SCB_Admin::action_url( 'togglepaid', $id ) ); ?>" class="scb-pill <?php echo $cv['paid'] ? 'scb-paid' : 'scb-unpaid'; ?>" title="Click to change"><?php echo $cv['paid'] ? 'Paid' : 'Unpaid'; ?></a>
				</td>
				<td><?php echo esc_html( mysql2date( 'j M Y, g:i a', $cv['modified'] ) ); ?></td>
				<td class="scb-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=scb-edit&id=' . $id ) ); ?>">Edit</a>
					<a href="<?php echo esc_url( $ex['pdf'] ); ?>">PDF</a>
					<a href="<?php echo esc_url( $ex['docx'] ); ?>">DOCX</a>
					<a href="<?php echo esc_url( SCB_Admin::action_url( 'duplicate', $id ) ); ?>">Duplicate</a>
					<a href="<?php echo esc_url( SCB_Admin::action_url( 'delete', $id ) ); ?>" class="scb-del" onclick="return confirm('Delete this CV permanently?');">Delete</a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $result['pages'] > 1 ) : ?>
		<div class="tablenav"><div class="tablenav-pages">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $paged,
						'total'     => $result['pages'],
						'prev_text' => '‹',
						'next_text' => '›',
					)
				)
			);
			?>
		</div></div>
	<?php endif; ?>
</div>
