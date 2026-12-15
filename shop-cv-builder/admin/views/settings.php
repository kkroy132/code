<?php
/** Settings: OpenRouter, money, privacy. */
defined( 'ABSPATH' ) || exit;

$has_const = defined( 'SCB_OPENROUTER_KEY' ) && SCB_OPENROUTER_KEY;
$has_key   = '' !== SCB_AI_Import::api_key();
?>
<div class="wrap scb-wrap">
	<h1>CV Builder – Settings</h1>
	<form method="post" action="options.php" class="scb-settings">
		<?php settings_fields( 'scb_settings' ); ?>

		<h2>AI import (OpenRouter)</h2>
		<p class="description">Used to read an old CV from a photo, scan or PDF. Each import costs a small amount of OpenRouter credit. Please tell customers that their CV is sent to an AI service for reading.</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="scb_openrouter_key">OpenRouter API key</label></th>
				<td>
					<?php if ( $has_const ) : ?>
						<em>Set in <code>wp-config.php</code> (SCB_OPENROUTER_KEY).</em>
					<?php else : ?>
						<input type="password" id="scb_openrouter_key" name="scb_openrouter_key" value="" autocomplete="new-password" class="regular-text" placeholder="<?php echo $has_key ? '•••••••• saved – leave empty to keep' : 'sk-or-…'; ?>">
						<p class="description">Create one at openrouter.ai → Keys. It is stored in your site database. To keep it out of the database, define <code>SCB_OPENROUTER_KEY</code> in <code>wp-config.php</code> instead.</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="scb_openrouter_model">Model</label></th>
				<td>
					<input type="text" id="scb_openrouter_model" name="scb_openrouter_model" value="<?php echo esc_attr( get_option( 'scb_openrouter_model', '' ) ); ?>" class="regular-text" placeholder="<?php echo esc_attr( SCB_AI_Import::DEFAULT_MODEL ); ?>">
					<p class="description">Any OpenRouter model that accepts images and PDF files. Leave empty for the default (<code><?php echo esc_html( SCB_AI_Import::DEFAULT_MODEL ); ?></code>). For hard-to-read handwriting or poor photos, try a stronger model such as <code>anthropic/claude-sonnet-4.5</code>.</p>
				</td>
			</tr>
		</table>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="scb_openrouter_fallback_model">Backup model (optional)</label></th>
				<td>
					<input type="text" id="scb_openrouter_fallback_model" name="scb_openrouter_fallback_model" value="<?php echo esc_attr( get_option( 'scb_openrouter_fallback_model', '' ) ); ?>" class="regular-text" placeholder="e.g. anthropic/claude-sonnet-4.5">
					<p class="description">Used only when the first answer looks broken (no name found, invalid email, or nothing found). Most CVs never need it, so it adds cost only for the hard ones. Leave empty to turn off.</p>
				</td>
			</tr>
			<tr>
				<th scope="row">Text PDFs and Word files</th>
				<td>
					<label><input type="checkbox" name="scb_local_text" value="1" <?php checked( (int) get_option( 'scb_local_text', 1 ), 1 ); ?>> Read them on this server and send only the text (cheaper and usually more exact)</label>
					<p class="description">Scans and photos are always read by the AI model. If the text result looks broken, the file is sent to the model as a whole instead. Identical files are answered from a 3-day cache at no cost.</p>
				</td>
			</tr>
		</table>

		<h2>Shop</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="scb_currency">Currency symbol</label></th>
				<td><input type="text" id="scb_currency" name="scb_currency" value="<?php echo esc_attr( get_option( 'scb_currency', '৳' ) ); ?>" class="small-text"></td>
			</tr>
			<tr>
				<th scope="row"><label for="scb_default_price">Default price per CV</label></th>
				<td><input type="number" step="any" min="0" id="scb_default_price" name="scb_default_price" value="<?php echo esc_attr( get_option( 'scb_default_price', 0 ) ); ?>" class="small-text"></td>
			</tr>
		</table>

		<h2>Privacy</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="scb_retention_days">Delete CVs automatically after</label></th>
				<td>
					<input type="number" min="0" id="scb_retention_days" name="scb_retention_days" value="<?php echo esc_attr( (int) get_option( 'scb_retention_days', 0 ) ); ?>" class="small-text"> days since the last edit
					<p class="description">0 = keep until you delete them. CVs hold personal data (phone, address, photo), so deleting finished jobs is a good habit. Photos are stored in a private folder and are removed together with the CV.</p>
				</td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<?php
	$ai_now = SCB_AI_Log::month();
	$ai_log = SCB_AI_Log::recent( 15 );
	?>
	<div class="scb-settings scb-usage">
		<h2>AI usage</h2>
		<p>
			This month: <strong><?php echo (int) $ai_now['calls']; ?></strong> AI call(s),
			<strong><?php echo esc_html( number_format_i18n( $ai_now['tokens'] ) ); ?></strong> tokens<?php echo $ai_now['cost_known'] ? ', cost <strong>$' . esc_html( number_format_i18n( $ai_now['cost'], 4 ) ) . '</strong>' : ' (cost not reported by some models)'; ?>,
			<strong><?php echo (int) $ai_now['cached']; ?></strong> answered from cache for free.
			<span class="description">OpenRouter bills in US dollars. Only numbers are recorded here, never CV content.</span>
		</p>
		<?php if ( $ai_log ) : ?>
			<table class="widefat striped">
				<thead><tr><th>When</th><th>Model</th><th>Method</th><th>Tokens</th><th>Cost</th><th>Result</th></tr></thead>
				<tbody>
				<?php foreach ( $ai_log as $e ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( 'j M, g:i a', (int) $e['time'] ) ); ?></td>
						<td><code><?php echo esc_html( $e['model'] ); ?></code></td>
						<td><?php echo esc_html( $e['mode'] ); ?></td>
						<td><?php echo $e['cached'] ? '—' : esc_html( number_format_i18n( (int) $e['prompt_tokens'] + (int) $e['completion_tokens'] ) ); ?></td>
						<td><?php echo $e['cached'] ? '$0 (cache)' : ( null === $e['cost'] ? '—' : '$' . esc_html( number_format_i18n( (float) $e['cost'], 4 ) ) ); ?></td>
						<td><?php echo $e['ok'] ? 'OK' : esc_html( 'Failed' . ( $e['note'] ? ' – ' . $e['note'] : '' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="description">No AI calls yet.</p>
		<?php endif; ?>
	</div>
</div>
