<?php
/**
 * Gère la page de réglages du plugin dans l'administration WordPress.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Admin.
 *
 * Affiche et enregistre la page de réglages du plugin, via l'API de réglages
 * standard de WordPress (Settings API). Tous les réglages du plugin sont
 * stockés dans une seule option WordPress (un tableau), sous des clés
 * différentes, plutôt que dans plusieurs options séparées.
 */
class JTPA_Admin {

	/**
	 * Nom de l'option WordPress unique qui contient tous les réglages du
	 * plugin (ex: 'api_key', et d'autres clés qui viendront plus tard).
	 *
	 * @var string
	 */
	const OPTION_NAME = 'jtpa_settings';

	/**
	 * Texte du bouton flottant par défaut.
	 *
	 * @var string
	 */
	const DEFAULT_BUTTON_TEXT = 'Analyser ma plante';

	/**
	 * Position du bouton flottant par défaut.
	 *
	 * @var string
	 */
	const DEFAULT_BUTTON_POSITION = 'bottom-right';

	/**
	 * Message d'introduction par défaut, affiché en haut du modal.
	 *
	 * @var string
	 */
	const DEFAULT_INTRO_MESSAGE = 'Prenez une photo nette et bien éclairée de votre plante.';

	/**
	 * Taille maximale des photos par défaut, en mégaoctets.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_FILE_SIZE_MB = 5;

	/**
	 * Taille minimale autorisée pour le réglage de taille maximale, en mégaoctets.
	 *
	 * @var int
	 */
	const MIN_FILE_SIZE_MB = 1;

	/**
	 * Taille maximale autorisée pour le réglage de taille maximale, en mégaoctets.
	 *
	 * @var int
	 */
	const MAX_FILE_SIZE_MB = 10;

	/**
	 * Positions valides pour le bouton flottant.
	 *
	 * @var array
	 */
	const ALLOWED_POSITIONS = array( 'bottom-right', 'bottom-left', 'bottom-center' );

	/**
	 * Message de confidentialité affiché aux visiteurs.
	 *
	 * Volontairement une constante, PAS un réglage en base de données : ce
	 * message engage la confidentialité des visiteurs et ne doit jamais
	 * pouvoir être supprimé ou modifié depuis l'administration, contrairement
	 * au reste des réglages de cette page.
	 *
	 * @var string
	 */
	const PRIVACY_NOTICE = "Cette photo sera envoyée à un service d'analyse externe uniquement pour ce diagnostic, puis supprimée automatiquement — nous ne conservons aucune photo.";

	/**
	 * Initialise les hooks WordPress de l'administration.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );

		// Ajoute un raccourci "Réglages" sous le nom du plugin dans la page
		// Extensions de WordPress.
		add_filter( 'plugin_action_links_' . plugin_basename( JTPA_PLUGIN_FILE ), array( $this, 'add_settings_link' ) );
	}

	/**
	 * Ajoute le menu du plugin dans l'administration WordPress.
	 *
	 * On utilise add_menu_page() plutôt que add_options_page() : le plugin a
	 * maintenant sa propre icône de premier niveau dans la barre latérale de
	 * l'admin, au lieu d'être caché sous le menu "Réglages". L'URL de la page
	 * change en conséquence : admin.php?page=jtpa-settings au lieu de
	 * options-general.php?page=jtpa-settings.
	 */
	public function register_settings_page() {
		add_menu_page(
			'JT Plant Analyzer',                    // Titre de la page.
			'JT Plant Analyzer',                    // Titre affiché dans le menu.
			'manage_options',                       // Capacité requise pour y accéder.
			'jtpa-settings',                         // Slug unique de la page.
			array( $this, 'render_settings_page' ),  // Fonction qui affiche la page.
			'dashicons-camera',                      // Icône native WordPress, cohérente avec la fonction photo du plugin.
			null                                     // Position : on laisse WordPress choisir, pour éviter tout conflit avec un autre plugin utilisant déjà une position numérique fixe.
		);
	}

	/**
	 * Ajoute un lien "Réglages" dans la liste des actions du plugin, sur la
	 * page Extensions de WordPress (à côté de "Désactiver", etc.).
	 *
	 * @param array $links Les liens d'action déjà existants pour ce plugin.
	 * @return array Les liens d'action, avec notre lien "Réglages" en premier.
	 */
	public function add_settings_link( array $links ) {
		$lien_reglages = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'admin.php?page=jtpa-settings' ) ),
			esc_html( 'Réglages' )
		);

		array_unshift( $links, $lien_reglages );

		return $links;
	}

	/**
	 * Déclare les réglages, leurs sections et leurs champs auprès de la
	 * Settings API.
	 *
	 * La structure (une section + des champs ajoutés un par un) permet
	 * d'ajouter facilement d'autres champs dans ces sections, ou de nouvelles
	 * sections, lors d'une prochaine étape.
	 */
	public function register_settings() {
		register_setting(
			'jtpa_settings_group',
			self::OPTION_NAME,
			array(
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);

		add_settings_section(
			'jtpa_api_section',
			'Connexion à l\'API d\'analyse',
			null, // Pas de texte de description nécessaire pour l'instant.
			'jtpa-settings'
		);

		add_settings_field(
			'api_key',
			'Clé API Kindwise (Plant.id)',
			array( $this, 'render_field_api_key' ),
			'jtpa-settings',
			'jtpa_api_section'
		);

		add_settings_section(
			'jtpa_general_section',
			'Apparence et comportement',
			null,
			'jtpa-settings'
		);

		add_settings_field(
			'enabled',
			'Activer le module',
			array( $this, 'render_field_enabled' ),
			'jtpa-settings',
			'jtpa_general_section'
		);

		add_settings_field(
			'button_text',
			'Texte du bouton',
			array( $this, 'render_field_button_text' ),
			'jtpa-settings',
			'jtpa_general_section'
		);

		add_settings_field(
			'button_position',
			'Position du bouton',
			array( $this, 'render_field_button_position' ),
			'jtpa-settings',
			'jtpa_general_section'
		);

		add_settings_field(
			'intro_message',
			"Message d'introduction personnalisé",
			array( $this, 'render_field_intro_message' ),
			'jtpa-settings',
			'jtpa_general_section'
		);

		add_settings_field(
			'max_file_size_mb',
			'Taille maximale des photos (Mo)',
			array( $this, 'render_field_max_file_size' ),
			'jtpa-settings',
			'jtpa_general_section'
		);
	}

	/**
	 * Nettoie et fusionne les réglages soumis avec les réglages existants.
	 *
	 * @param array $input Les valeurs soumises par le formulaire.
	 * @return array Les réglages complets à enregistrer.
	 */
	public function sanitize_settings( array $input ) {
		// On repart des réglages déjà enregistrés, pour ne pas perdre les
		// clés qui ne sont pas dans ce formulaire.
		$reglages_actuels = get_option( self::OPTION_NAME, array() );

		if ( isset( $input['api_key'] ) && '' !== trim( sanitize_text_field( $input['api_key'] ) ) ) {
			$reglages_actuels['api_key'] = trim( sanitize_text_field( $input['api_key'] ) );
		}
		// Si le champ a été laissé vide, on ne touche pas à la valeur
		// existante : cela évite d'effacer accidentellement une clé déjà
		// enregistrée si l'administrateur oublie de la re-saisir à chaque
		// fois qu'il modifie un autre réglage sur cette page.

		// Une case à cocher non cochée n'est jamais envoyée dans $_POST : son
		// absence signifie donc "décoché", pas une erreur à ignorer.
		$reglages_actuels['enabled'] = isset( $input['enabled'] ) ? '1' : '0';

		$texte_bouton = isset( $input['button_text'] ) ? trim( sanitize_text_field( $input['button_text'] ) ) : '';
		$reglages_actuels['button_text'] = '' !== $texte_bouton ? $texte_bouton : self::DEFAULT_BUTTON_TEXT;

		// On protège contre une valeur injectée manuellement en dehors de la
		// liste du menu déroulant (ex: requête forgée à la main).
		$position_soumise = isset( $input['button_position'] ) ? $input['button_position'] : '';
		$reglages_actuels['button_position'] = in_array( $position_soumise, self::ALLOWED_POSITIONS, true )
			? $position_soumise
			: self::DEFAULT_BUTTON_POSITION;

		$message_intro = isset( $input['intro_message'] ) ? trim( sanitize_textarea_field( $input['intro_message'] ) ) : '';
		$reglages_actuels['intro_message'] = '' !== $message_intro ? $message_intro : self::DEFAULT_INTRO_MESSAGE;

		$taille_soumise = isset( $input['max_file_size_mb'] ) ? absint( $input['max_file_size_mb'] ) : 0;
		if ( 0 === $taille_soumise ) {
			$reglages_actuels['max_file_size_mb'] = self::DEFAULT_MAX_FILE_SIZE_MB;
		} else {
			$reglages_actuels['max_file_size_mb'] = max( self::MIN_FILE_SIZE_MB, min( self::MAX_FILE_SIZE_MB, $taille_soumise ) );
		}

		return $reglages_actuels;
	}

	/**
	 * Affiche le champ de saisie de la clé API.
	 */
	public function render_field_api_key() {
		$reglages     = get_option( self::OPTION_NAME, array() );
		$cle_existante = isset( $reglages['api_key'] ) ? $reglages['api_key'] : '';
		?>
		<input
			type="password"
			name="jtpa_settings[api_key]"
			id="jtpa_api_key"
			class="regular-text"
			value=""
			autocomplete="off"
		/>
		<?php if ( '' !== $cle_existante ) : ?>
			<p class="description">
				<?php echo esc_html( 'Une clé est déjà enregistrée. Laissez ce champ vide pour la conserver, ou saisissez-en une nouvelle pour la remplacer.' ); ?>
			</p>
		<?php else : ?>
			<p class="description">
				<?php echo esc_html( 'Aucune clé enregistrée pour le moment.' ); ?>
			</p>
		<?php endif; ?>
		<?php
	}

	/**
	 * Affiche la case à cocher qui active/désactive le module.
	 */
	public function render_field_enabled() {
		$reglages = get_option( self::OPTION_NAME, array() );
		// Par défaut (réglage absent), le module est activé.
		$est_active = ! isset( $reglages['enabled'] ) || '1' === $reglages['enabled'];
		?>
		<input
			type="checkbox"
			name="jtpa_settings[enabled]"
			id="jtpa_enabled"
			value="1"
			<?php checked( $est_active ); ?>
		/>
		<label for="jtpa_enabled">
			<?php echo esc_html( 'Afficher le bouton sur le site' ); ?>
		</label>
		<?php
	}

	/**
	 * Affiche le champ de saisie du texte du bouton.
	 */
	public function render_field_button_text() {
		$reglages = get_option( self::OPTION_NAME, array() );
		$valeur   = isset( $reglages['button_text'] ) ? $reglages['button_text'] : self::DEFAULT_BUTTON_TEXT;
		?>
		<input
			type="text"
			name="jtpa_settings[button_text]"
			id="jtpa_button_text"
			class="regular-text"
			value="<?php echo esc_attr( $valeur ); ?>"
		/>
		<?php
	}

	/**
	 * Affiche le menu déroulant de la position du bouton.
	 */
	public function render_field_button_position() {
		$reglages = get_option( self::OPTION_NAME, array() );
		$valeur   = isset( $reglages['button_position'] ) ? $reglages['button_position'] : self::DEFAULT_BUTTON_POSITION;

		$positions = array(
			'bottom-right'  => 'En bas à droite',
			'bottom-left'   => 'En bas à gauche',
			'bottom-center' => 'En bas au centre',
		);
		?>
		<select name="jtpa_settings[button_position]" id="jtpa_button_position">
			<?php foreach ( $positions as $cle => $libelle ) : ?>
				<option value="<?php echo esc_attr( $cle ); ?>" <?php selected( $valeur, $cle ); ?>>
					<?php echo esc_html( $libelle ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Affiche le champ de saisie du message d'introduction personnalisé.
	 */
	public function render_field_intro_message() {
		$reglages = get_option( self::OPTION_NAME, array() );
		$valeur   = isset( $reglages['intro_message'] ) ? $reglages['intro_message'] : self::DEFAULT_INTRO_MESSAGE;
		?>
		<textarea
			name="jtpa_settings[intro_message]"
			id="jtpa_intro_message"
			rows="3"
			class="large-text"
		><?php echo esc_textarea( $valeur ); ?></textarea>
		<p class="description">
			<?php
			echo esc_html(
				'Ce texte s\'affiche avant la mention de confidentialité, qui elle reste fixe et non modifiable : « ' . self::PRIVACY_NOTICE . ' »'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Affiche le champ de saisie de la taille maximale des photos.
	 */
	public function render_field_max_file_size() {
		$reglages = get_option( self::OPTION_NAME, array() );
		$valeur   = isset( $reglages['max_file_size_mb'] ) ? $reglages['max_file_size_mb'] : self::DEFAULT_MAX_FILE_SIZE_MB;
		?>
		<input
			type="number"
			name="jtpa_settings[max_file_size_mb]"
			id="jtpa_max_file_size"
			min="<?php echo esc_attr( self::MIN_FILE_SIZE_MB ); ?>"
			max="<?php echo esc_attr( self::MAX_FILE_SIZE_MB ); ?>"
			step="1"
			class="small-text"
			value="<?php echo esc_attr( $valeur ); ?>"
		/>
		<?php
	}

	/**
	 * Affiche la page de réglages complète.
	 */
	public function render_settings_page() {
		// Sécurité supplémentaire : même si WordPress filtre déjà l'accès au
		// menu, on vérifie aussi ici que l'utilisateur a bien le droit.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<form method="post" action="options.php">
				<?php
				settings_fields( 'jtpa_settings_group' );
				do_settings_sections( 'jtpa-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Récupère la clé API enregistrée, de façon centralisée.
	 *
	 * À utiliser partout où le plugin a besoin de la clé API (par exemple le
	 * futur client de l'API externe), plutôt que d'appeler get_option()
	 * directement à plusieurs endroits du code.
	 *
	 * @return string
	 */
	public static function get_api_key() {
		$reglages = get_option( self::OPTION_NAME, array() );

		return isset( $reglages['api_key'] ) ? $reglages['api_key'] : '';
	}

	/**
	 * Indique si le module est activé (affiché sur le site).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$reglages = get_option( self::OPTION_NAME, array() );

		// Seule la valeur explicite '0' désactive le module : un réglage
		// absent ou toute autre valeur laisse le module activé par défaut.
		return ! isset( $reglages['enabled'] ) || '0' !== $reglages['enabled'];
	}

	/**
	 * Récupère le texte du bouton flottant.
	 *
	 * @return string
	 */
	public static function get_button_text() {
		$reglages = get_option( self::OPTION_NAME, array() );

		return isset( $reglages['button_text'] ) ? $reglages['button_text'] : self::DEFAULT_BUTTON_TEXT;
	}

	/**
	 * Récupère la position du bouton flottant.
	 *
	 * @return string
	 */
	public static function get_button_position() {
		$reglages = get_option( self::OPTION_NAME, array() );

		return isset( $reglages['button_position'] ) ? $reglages['button_position'] : self::DEFAULT_BUTTON_POSITION;
	}

	/**
	 * Récupère le message d'introduction personnalisé.
	 *
	 * @return string
	 */
	public static function get_intro_message() {
		$reglages = get_option( self::OPTION_NAME, array() );

		return isset( $reglages['intro_message'] ) ? $reglages['intro_message'] : self::DEFAULT_INTRO_MESSAGE;
	}

	/**
	 * Récupère la taille maximale des photos, en mégaoctets.
	 *
	 * @return int
	 */
	public static function get_max_file_size_mb() {
		$reglages = get_option( self::OPTION_NAME, array() );

		return isset( $reglages['max_file_size_mb'] ) ? (int) $reglages['max_file_size_mb'] : self::DEFAULT_MAX_FILE_SIZE_MB;
	}

	/**
	 * Récupère la taille maximale des photos, en octets.
	 *
	 * @return int
	 */
	public static function get_max_file_size_bytes() {
		return self::get_max_file_size_mb() * 1024 * 1024;
	}
}
