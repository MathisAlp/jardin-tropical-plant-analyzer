<?php
/**
 * Contenu du modal d'analyse de plante.
 *
 * Ce fichier est inclus depuis JTPA_Frontend::render_button_and_modal().
 * Il n'est pas censé être appelé directement via une URL, mais on garde
 * quand même la vérification ABSPATH par cohérence avec le reste du plugin.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div
	class="jtpa-modal-inner"
	role="dialog"
	aria-modal="true"
	aria-labelledby="jtpa-modal-title"
>
	<button
		type="button"
		id="jtpa-modal-close"
		class="jtpa-modal-close"
		aria-label="<?php echo esc_attr( "Fermer la fenêtre d'analyse" ); ?>"
	>
		<?php echo esc_html( '×' ); ?>
	</button>

	<div class="jtpa-modal-header">
		<span class="jtpa-header-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path></svg></span>
		<h2 id="jtpa-modal-title"><?php echo esc_html( 'Analyser ma plante' ); ?></h2>
	</div>

	<p class="jtpa-modal-intro">
		<?php echo esc_html( JTPA_Admin::get_intro_message() ); ?>
	</p>
	<p class="jtpa-modal-intro">
		<?php echo esc_html( JTPA_Admin::PRIVACY_NOTICE ); ?>
	</p>

	<form id="jtpa-analyzer-form">
		<div class="jtpa-upload-control jtpa-dropzone-wrapper">
			<input
				type="file"
				id="jtpa-photo-input"
				name="jtpa_photo"
				accept="image/jpeg,image/png,image/webp,image/heic,image/heif"
				capture="environment"
				class="jtpa-visually-hidden-input"
			/>
			<label for="jtpa-photo-input" class="jtpa-dropzone-label">
				<span class="jtpa-dropzone-icon"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"></path><path d="M12 12v9"></path><path d="m16 16-4-4-4 4"></path></svg></span>
				<span class="jtpa-dropzone-text" id="jtpa-dropzone-text"><?php echo esc_html( 'Choisissez ou prenez une photo' ); ?></span>
				<span class="jtpa-dropzone-hint"><?php echo esc_html( sprintf( 'JPG, PNG, WebP ou HEIC — %d Mo max', JTPA_Admin::get_max_file_size_mb() ) ); ?></span>
			</label>
		</div>

		<div id="jtpa-file-error" class="jtpa-file-error" aria-live="polite"></div>

		<div id="jtpa-preview-container" class="jtpa-preview-container" hidden>
			<img id="jtpa-preview-image" alt="<?php echo esc_attr( 'Aperçu de la photo sélectionnée' ); ?>" />
		</div>

		<button
			type="submit"
			id="jtpa-submit-button"
			class="jtpa-submit-button jtpa-upload-control"
			disabled
		>
			<span class="jtpa-btn-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"></path><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"></path></svg></span>
			<span><?php echo esc_html( JTPA_Admin::get_button_text() ); ?></span>
		</button>
	</form>

	<div id="jtpa-loading-state" hidden>
		<p><?php echo esc_html( 'Analyse en cours, merci de patienter...' ); ?></p>
	</div>

	<div id="jtpa-result-state" hidden>
		<!-- Phase 10 -->
	</div>

	<button
		type="button"
		id="jtpa-reset-button"
		class="jtpa-reset-button"
		hidden
	>
		<span class="jtpa-btn-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path><path d="M3 3v5h5"></path><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"></path><path d="M16 16h5v5"></path></svg></span>
		<span><?php echo esc_html( 'Analyser une nouvelle plante' ); ?></span>
	</button>

	<div id="jtpa-error-state" aria-live="polite" hidden></div>
</div>
