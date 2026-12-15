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
</div>
