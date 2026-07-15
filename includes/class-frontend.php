<?php
/**
 * Gère l'affichage côté visiteur (bouton flottant et modal).
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Frontend.
 *
 * S'occupe de tout ce qui est visible par les visiteurs du site :
 * le bouton flottant et la structure vide du modal.
 */
class JTPA_Frontend {

	/**
	 * Initialise les hooks WordPress du frontend.
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_button_and_modal' ) );
	}

	/**
	 * Charge le CSS et le JS du frontend.
	 */
	public function enqueue_assets() {
		// On ne charge jamais ces fichiers dans l'administration.
		if ( is_admin() ) {
			return;
		}

		// Le module peut être désactivé depuis les réglages : dans ce cas, on
		// ne charge ni le CSS ni le JS.
		if ( ! JTPA_Admin::is_enabled() ) {
			return;
		}

		wp_enqueue_style(
			'jtpa-frontend',
			JTPA_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			JTPA_VERSION
		);

		wp_enqueue_script(
			'jtpa-frontend',
			JTPA_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			JTPA_VERSION,
			true
		);

		// On transmet au JavaScript l'URL AJAX, le nonce de sécurité et la
		// taille maximale de fichier acceptée.
		wp_localize_script(
			'jtpa-frontend',
			'jtpaFrontendData',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'jtpa_analyze_nonce' ),
				'maxFileSize' => JTPA_Admin::get_max_file_size_bytes(),
			)
		);
	}

	/**
	 * Affiche le bouton flottant et la coquille vide du modal.
	 */
	public function render_button_and_modal() {
		// On n'affiche rien dans l'administration.
		if ( is_admin() ) {
			return;
		}

		// On n'affiche rien non plus si le module a été désactivé depuis les réglages.
		if ( ! JTPA_Admin::is_enabled() ) {
			return;
		}

		$classe_bouton = 'jtpa-float-button' . ( 'bottom-right' !== JTPA_Admin::get_button_position() ? ' jtpa-position-' . JTPA_Admin::get_button_position() : '' );
		?>
		<button
			type="button"
			id="jtpa-open-modal"
			class="<?php echo esc_attr( $classe_bouton ); ?>"
			aria-label="<?php echo esc_attr( 'Analyser ma plante avec une photo' ); ?>"
		>
			<?php echo esc_html( JTPA_Admin::get_button_text() ); ?>
		</button>

		<div id="jtpa-modal-container" class="jtpa-modal">
			<?php
			$modal_template = JTPA_PLUGIN_DIR . 'templates/modal-analyzer.php';

			if ( file_exists( $modal_template ) ) {
				require $modal_template;
			}
			?>
		</div>
		<?php
	}
}
