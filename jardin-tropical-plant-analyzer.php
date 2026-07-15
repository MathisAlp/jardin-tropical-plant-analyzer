<?php
/**
 * Plugin Name: JT Plant Analyzer
 * Description: Description: Permet aux visiteurs du site d'analyser une photo de leur plante (identification, état de santé, conseils d'entretien).
 * Version: 1.0.0
 * Author: Jardin Tropical
 * Text Domain: jardin-tropical-plant-analyzer
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Numéro de version du plugin.
define( 'JTPA_VERSION', '1.0.0' );

// Chemin complet vers ce fichier principal du plugin.
define( 'JTPA_PLUGIN_FILE', __FILE__ );

// Chemin absolu du dossier du plugin, se termine par un slash.
define( 'JTPA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

// URL du dossier du plugin, se termine par un slash.
define( 'JTPA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Taille maximale par défaut acceptée pour une photo, en octets (5 Mo).
define( 'JTPA_DEFAULT_MAX_FILE_SIZE_BYTES', 5 * 1024 * 1024 );

// Nombre maximal d'analyses gratuites autorisées par visiteur et par jour.
define( 'JTPA_DEFAULT_MAX_REQUESTS_PER_DAY', 5 );

// On charge la classe principale du plugin.
require_once JTPA_PLUGIN_DIR . 'includes/class-plugin.php';

// On charge la classe qui gère l'affichage côté visiteur (frontend).
require_once JTPA_PLUGIN_DIR . 'includes/class-frontend.php';

// On charge la classe qui vérifie réellement le contenu des photos envoyées.
require_once JTPA_PLUGIN_DIR . 'includes/class-security.php';

// On charge la classe qui convertit et redimensionne les photos.
require_once JTPA_PLUGIN_DIR . 'includes/class-image-processor.php';

// On charge la classe qui limite le nombre de requêtes par visiteur.
require_once JTPA_PLUGIN_DIR . 'includes/class-rate-limiter.php';

// On charge la classe qui gère la page de réglages du plugin.
require_once JTPA_PLUGIN_DIR . 'includes/class-admin.php';

// On charge la classe qui communique avec l'API externe d'analyse de plantes.
require_once JTPA_PLUGIN_DIR . 'includes/class-api-client.php';

// On charge la classe qui transforme la réponse brute de l'API en données
// propres et prévisibles.
require_once JTPA_PLUGIN_DIR . 'includes/class-result-formatter.php';

// On charge la classe qui gère la requête AJAX d'analyse de photo.
require_once JTPA_PLUGIN_DIR . 'includes/class-ajax.php';

/**
 * Démarre le plugin.
 *
 * Récupère l'instance unique de la classe principale (singleton)
 * et lance son exécution.
 */
function jtpa_run_plugin() {
	$plugin = JTPA_Plugin::get_instance();
	$plugin->run();
}

// Hook déclenché lors de l'activation du plugin.
register_activation_hook( __FILE__, array( 'JTPA_Plugin', 'activate' ) );

// Hook déclenché lors de la désactivation du plugin.
register_deactivation_hook( __FILE__, array( 'JTPA_Plugin', 'deactivate' ) );

// On lance le plugin.
jtpa_run_plugin();
