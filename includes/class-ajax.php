<?php
/**
 * Gère la requête AJAX qui reçoit la photo envoyée par le visiteur.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Ajax.
 *
 * S'occupe de recevoir et de contrôler superficiellement la photo envoyée
 * par le formulaire du modal. Aucun appel à un service externe et aucune
 * vérification profonde du fichier ne sont faits ici : ce sera ajouté dans
 * une prochaine étape.
 */
class JTPA_Ajax {

	/**
	 * Initialise les hooks WordPress de l'AJAX.
	 */
	public function init() {
		// "wp_ajax_" est utilisé pour les visiteurs connectés à WordPress.
		add_action( 'wp_ajax_jtpa_analyze_plant', array( $this, 'handle_analyze_request' ) );

		// "wp_ajax_nopriv_" est indispensable : nos visiteurs ne sont
		// généralement pas connectés à WordPress.
		add_action( 'wp_ajax_nopriv_jtpa_analyze_plant', array( $this, 'handle_analyze_request' ) );
	}

	/**
	 * Traite la requête AJAX envoyée par le formulaire d'analyse.
	 */
	public function handle_analyze_request() {
		// Défense en profondeur : même si le bouton est déjà caché côté
		// visiteur quand le module est désactivé, cette vérification empêche
		// aussi un appel direct à ce endpoint de fonctionner.
		if ( ! JTPA_Admin::is_enabled() ) {
			wp_send_json_error(
				array(
					'message' => "Ce service n'est pas disponible actuellement.",
				)
			);
		}

		// On vérifie d'abord le nonce, pour être sûr que la requête vient bien
		// de notre formulaire. Le "false" en dernier paramètre évite que
		// WordPress arrête le script brutalement : on veut répondre en JSON.
		$nonce_valide = check_ajax_referer( 'jtpa_analyze_nonce', 'nonce', false );

		if ( ! $nonce_valide ) {
			wp_send_json_error(
				array(
					'message' => 'Votre session a expiré, merci de recharger la page et réessayer.',
				)
			);
		}

		// On vérifie que ce visiteur n'a pas déjà atteint son quota d'analyses
		// gratuites pour aujourd'hui.
		if ( JTPA_Rate_Limiter::is_rate_limited() ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						'Vous avez atteint la limite de %d analyses gratuites pour aujourd\'hui. Réessayez demain, ou contactez directement Jardin Tropical pour un accompagnement personnalisé.',
						JTPA_DEFAULT_MAX_REQUESTS_PER_DAY
					),
				),
				429
			);
		}

		JTPA_Rate_Limiter::increment_usage();

		// On vérifie qu'un fichier a bien été envoyé.
		if ( ! isset( $_FILES['jtpa_photo'] ) ) {
			wp_send_json_error(
				array(
					'message' => 'Aucune photo reçue.',
				)
			);
		}

		$erreur_upload = $_FILES['jtpa_photo']['error'];

		if ( UPLOAD_ERR_NO_FILE === $erreur_upload ) {
			wp_send_json_error(
				array(
					'message' => 'Aucune photo reçue.',
				)
			);
		} elseif ( UPLOAD_ERR_INI_SIZE === $erreur_upload || UPLOAD_ERR_FORM_SIZE === $erreur_upload ) {
			wp_send_json_error(
				array(
					'message' => 'Cette image est trop volumineuse pour le serveur.',
				)
			);
		} elseif ( UPLOAD_ERR_OK !== $erreur_upload ) {
			wp_send_json_error(
				array(
					'message' => "Une erreur est survenue lors de l'envoi de la photo.",
				)
			);
		}

		// On vérifie maintenant le contenu réel du fichier (type MIME détecté
		// à partir de ses données, lisibilité de l'image, taille), et non plus
		// seulement ce que le navigateur a déclaré.
		$validation = JTPA_Security::validate_uploaded_file( $_FILES['jtpa_photo'] );

		if ( ! $validation['valid'] ) {
			// Le fichier n'est pas valide, on ne le garde pas sur le serveur.
			@unlink( $_FILES['jtpa_photo']['tmp_name'] );

			wp_send_json_error(
				array(
					'message' => $validation['message'],
				)
			);
		}

		// On convertit la photo en JPEG et on la redimensionne si besoin, pour
		// préparer son envoi à l'API d'analyse (branché en Phase 9).
		$resultat = JTPA_Image_Processor::process( $_FILES['jtpa_photo']['tmp_name'], $validation['real_mime_type'] );

		// PHP supprimerait de toute façon ce fichier temporaire à la fin de la
		// requête, mais on le fait ici explicitement et immédiatement pour
		// respecter notre engagement : aucune photo n'est conservée, même
		// temporairement plus longtemps que nécessaire. On n'a plus besoin du
		// fichier d'origine, que le traitement ait réussi ou échoué.
		@unlink( $_FILES['jtpa_photo']['tmp_name'] );

		if ( ! $resultat['success'] ) {
			wp_send_json_error(
				array(
					'message' => $resultat['message'],
				)
			);
		}

		// Important : $resultat['image_data'] (la photo convertie en mémoire)
		// n'est stockée nulle part ici — ni en log, ni sur le disque, ni dans
		// une variable conservée au-delà de cette fonction. Elle est transmise
		// directement à l'API externe ci-dessous, jamais sauvegardée entre temps.
		$api_result = JTPA_Api_Client::analyze( $resultat['image_data'] );

		if ( ! $api_result['success'] ) {
			wp_send_json_error(
				array(
					'message' => $api_result['message'],
				)
			);
		}

		// On transforme la réponse brute de l'API en données propres et
		// prévisibles, prêtes à être affichées (la mise en forme HTML viendra
		// dans une prochaine étape).
		$resultat_formate = JTPA_Result_Formatter::format( $api_result['raw_result'] );

		$response_data = array(
			'result' => $resultat_formate,
		);

		wp_send_json_success( $response_data );
	}
}
