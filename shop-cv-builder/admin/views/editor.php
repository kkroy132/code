<?php
/** Editor shell. The form itself is built by admin/js/editor.js. */
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap scb-wrap scb-editor-wrap">
	<div class="scb-topbar">
		<h1 id="scb-title">New CV</h1>
		<div class="scb-topbar-actions">
			<span id="scb-status" class="scb-status" aria-live="polite"></span>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=scb' ) ); ?>">← All CVs</a>
			<button type="button" class="button" id="scb-pdfview">Preview PDF</button>
			<button type="button" class="button" id="scb-pdf">Download PDF</button>
			<button type="button" class="button" id="scb-docx">Download DOCX</button>
			<button type="button" class="button button-primary" id="scb-save">Save</button>
		</div>
	</div>
	<noscript><p>This editor needs JavaScript.</p></noscript>
	<div class="scb-editor">
		<div class="scb-form" id="scb-form"></div>
		<div class="scb-preview">
			<div class="scb-preview-bar">
				<span class="scb-tabs">
					<button type="button" class="scb-tab is-active" id="scb-tab-preview">Live preview</button>
					<button type="button" class="scb-tab" id="scb-tab-orig" hidden>Original CV</button>
				</span>
				<span id="scb-preview-state"></span>
			</div>
			<div class="scb-original" id="scb-original" hidden></div>
			<div class="scb-preview-scroll" id="scb-preview-scroll">
				<div id="scb-preview-box"><iframe id="scb-preview-frame" title="CV preview"></iframe></div>
			</div>
		</div>
	</div>
</div>
