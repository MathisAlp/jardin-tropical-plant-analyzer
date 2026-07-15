<?php
/**
 * Communique avec l'API externe Plant.id pour analyser une photo de plante.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Api_Client.
 *
 * Envoie une photo déjà préparée (convertie, redimensionnée) à l'API Plant.id
 * et retourne sa réponse. Tous les messages destinés au visiteur restent
 * volontairement génériques et sans détail technique : le détail technique de
 * chaque erreur va uniquement dans error_log(), consultable par
 * l'administrateur du serveur, jamais affiché sur le site.
 */
class JTPA_Api_Client {

	/**
	 * Adresse de l'API d'identification de plantes.
	 *
	 * @var string
	 */
	const API_ENDPOINT = 'https://api.plant.id/v3/identification';

	/**
	 * Délai maximal d'attente de la réponse de l'API, en secondes.
	 *
	 * @var int
	 */
	const REQUEST_TIMEOUT_SECONDS = 30;

	/**
	 * Envoie une image à l'API Plant.id et retourne sa réponse.
	 *
	 * @param string $image_data Contenu binaire de l'image (JPEG) à analyser.
	 * @return array Tableau avec 'success' (bool) et 'message' (string|null).
	 *               Si 'success' est true, contient aussi 'raw_result' (le
	 *               tableau PHP décodé de la réponse JSON de l'API).
	 */
	public static function analyze( $image_data ) {
		// Étape a : sans clé API, impossible d'appeler le service. On ne
		// mentionne jamais la clé elle-même dans le log ni dans le message.
		$api_key = JTPA_Admin::get_api_key();

		if ( empty( $api_key ) ) {
			error_log( 'JTPA_Api_Client : aucune clé API configurée.' );

			return array(
				'success' => false,
				'message' => "Le service d'analyse n'est pas configuré pour le moment, merci de réessayer plus tard.",
			);
		}

		// Étape b : l'API Plant.id attend l'image encodée en base64 dans le
		// corps JSON de la requête, pas en tant que fichier envoyé directement.
		$image_base64 = base64_encode( $image_data );

		// Étape c : on ajoute les paramètres de requête souhaités (détails
		// renvoyés, langue des résultats).
		// local_name renvoie la traduction du nom pour les maladies/carences
		// (ex: 'excès d'eau' au lieu de 'water excess'), alors que 'name' reste
		// un identifiant technique non traduit. Pour les espèces de plantes, le
		// nom scientifique en latin (name) ne se traduit jamais, c'est normal -
		// c'est 'common_names' qui donne le nom en français dans ce cas.
		// 'treatment' est nécessaire pour obtenir les conseils de traitement
		// (biologique/chimique/prévention) associés à chaque maladie détectée.
		$url = add_query_arg(
			array(
				'details'  => 'common_names,url,local_name,treatment',
				'language' => 'fr',
			),
			self::API_ENDPOINT
		);

		// Étape d : on appelle l'API avec wp_remote_post(), l'API HTTP
		// standard de WordPress (jamais curl directement).
		// Le paramètre 'health' doit être dans le corps JSON de la requête,
		// pas dans l'URL - contrairement à 'details' et 'language' qui sont
		// eux de vrais paramètres d'URL. C'est ce qui permet d'obtenir à la
		// fois l'identification ET le diagnostic de santé en un seul appel
		// (2 crédits au lieu d'1).
		$response = wp_remote_post(
			$url,
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Api-Key'      => $api_key,
				),
				'body'    => wp_json_encode(
					array(
						'images' => array( $image_base64 ),
						'health' => 'all',
					)
				),
				'timeout' => self::REQUEST_TIMEOUT_SECONDS,
			)
		);

		// Étape e : une erreur ici veut dire que la requête n'a même pas pu
		// partir ou revenir (problème réseau, DNS, timeout...). Le détail
		// technique va dans le log, le visiteur ne voit qu'un message générique.
		if ( is_wp_error( $response ) ) {
			error_log( 'JTPA_Api_Client : ' . $response->get_error_message() );

			return array(
				'success' => false,
				'message' => "Impossible de contacter le service d'analyse pour le moment, merci de réessayer dans quelques instants.",
			);
		}

		$status_code = wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Étape g : la clé API a été refusée par Plant.id (invalide, expirée...).
		if ( 401 === $status_code || 403 === $status_code ) {
			error_log( 'JTPA_Api_Client : clé API refusée par le service (code ' . $status_code . '). Extrait de la réponse : ' . substr( $body, 0, 500 ) );

			return array(
				'success' => false,
				'message' => 'Le service d\'analyse est temporairement indisponible, merci de réessayer plus tard.',
			);
		}

		// Étape h : ce code signifie que les crédits sont insuffisants sur le
		// compte Kindwise (Plant.id), pas que le service est surchargé.
		if ( 429 === $status_code ) {
			error_log( 'JTPA_Api_Client : crédits insuffisants sur le compte Kindwise (code 429). Extrait de la réponse : ' . substr( $body, 0, 500 ) );

			return array(
				'success' => false,
				'message' => 'Le service d\'analyse est temporairement indisponible, merci de réessayer plus tard.',
			);
		}

		// Étape i : le service d'analyse rencontre un problème de son côté.
		if ( $status_code >= 500 ) {
			error_log( 'JTPA_Api_Client : erreur serveur du service d\'analyse (code ' . $status_code . '). Extrait de la réponse : ' . substr( $body, 0, 500 ) );

			return array(
				'success' => false,
				'message' => 'Le service d\'analyse rencontre un problème technique, merci de réessayer plus tard.',
			);
		}

		// Étape j : tout autre code que 200/201 est une réponse inattendue.
		if ( 200 !== $status_code && 201 !== $status_code ) {
			error_log( 'JTPA_Api_Client : réponse inattendue (code ' . $status_code . '). Extrait de la réponse : ' . substr( $body, 0, 500 ) );

			return array(
				'success' => false,
				'message' => 'Le service d\'analyse est temporairement indisponible, merci de réessayer plus tard.',
			);
		}

		// Étape k : on décode la réponse JSON en tableau PHP.
		$decoded = json_decode( $body, true );

		if ( null === $decoded && JSON_ERROR_NONE !== json_last_error() ) {
			error_log( 'JTPA_Api_Client : erreur de décodage JSON (' . json_last_error_msg() . ').' );

			return array(
				'success' => false,
				'message' => 'Le service d\'analyse est temporairement indisponible, merci de réessayer plus tard.',
			);
		}

		// Étape l : tout s'est bien passé.
		return array(
			'success'    => true,
			'message'    => null,
			'raw_result' => $decoded,
		);
	}
}
