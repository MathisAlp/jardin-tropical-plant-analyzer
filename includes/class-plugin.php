<?php
/**
 * Classe principale du plugin.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Plugin.
 *
 * Utilise le pattern "singleton" : il ne peut exister qu'une seule
 * instance de cette classe pendant toute la durée de vie du plugin.
 */
class JTPA_Plugin {

	/**
	 * L'unique instance de la classe.
	 *
	 * @var JTPA_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Constructeur privé.
	 *
	 * Il est privé pour empêcher de créer une instance avec "new JTPA_Plugin()".
	 * On doit obligatoirement passer par get_instance().
	 */
	private function __construct() {}

	/**
	 * Retourne l'unique instance de la classe.
	 *
	 * Si l'instance n'existe pas encore, elle est créée ici,
	 * puis réutilisée à chaque appel suivant.
	 *
	 * @return JTPA_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Lance le plugin.
	 */
	public function run() {
		// On initialise la partie visible par les visiteurs (bouton et modal).
		$frontend = new JTPA_Frontend();
		$frontend->init();

		// On initialise la gestion de la requête AJAX d'analyse de photo.
		$ajax = new JTPA_Ajax();
		$ajax->init();

		// On initialise la page de réglages du plugin dans l'administration.
		$admin = new JTPA_Admin();
		$admin->init();
	}

	/**
	 * Exécutée lors de l'activation du plugin.
	 */
	public static function activate() {
		// Le code d'activation sera ajouté ici dans une prochaine étape.
	}

	/**
	 * Exécutée lors de la désactivation du plugin.
	 */
	public static function deactivate() {
		// Le code de désactivation sera ajouté ici dans une prochaine étape.
	}
}
