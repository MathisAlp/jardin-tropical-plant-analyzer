<?php
/**
 * Vérifie réellement le contenu des photos envoyées par les visiteurs.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Security.
 *
 * Contrôle qu'un fichier envoyé est vraiment une image du bon format, en
 * regardant son contenu réel plutôt que ce que prétend le navigateur.
 */
class JTPA_Security {

	/**
	 * Types MIME d'image autorisés.
	 *
	 * @var array
	 */
	const ALLOWED_MIME_TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif' );

	/**
	 * Vérifie en profondeur un fichier envoyé via $_FILES.
	 *
	 * @param array $file Une entrée de $_FILES (ex: $_FILES['jtpa_photo']).
	 * @return array Un tableau avec au moins 'valid' (bool) et 'message'
	 *                (string|null). Si 'valid' est true, contient aussi
	 *                'real_mime_type' (le type MIME réellement détecté).
	 */
	public static function validate_uploaded_file( array $file ) {
		// Étape a : on vérifie que le fichier a bien été envoyé via un vrai
		// formulaire HTTP (upload), et pas placé là d'une autre façon (par
		// exemple en manipulant directement la variable $_FILES).
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return array(
				'valid'   => false,
				'message' => 'Fichier invalide.',
			);
		}

		// Étape b : la fonction finfo_open() fait partie de l'extension PHP
		// "fileinfo", presque toujours activée. Dans le cas très rare où elle
		// serait absente, on préfère refuser proprement plutôt que planter,
		// et on note l'anomalie pour l'administrateur sans donner ce détail
		// technique au visiteur.
		if ( ! function_exists( 'finfo_open' ) ) {
			error_log( 'JTPA_Security : la fonction finfo_open() est indisponible sur ce serveur.' );

			return array(
				'valid'   => false,
				'message' => 'Le serveur ne peut pas vérifier cette image pour le moment, merci de réessayer plus tard.',
			);
		}

		// Étape c : on ouvre le fichier et on regarde ses tout premiers octets
		// (sa "signature") pour déterminer son VRAI type, indépendamment de ce
		// que le navigateur a déclaré dans la requête (information falsifiable).
		$finfo           = finfo_open( FILEINFO_MIME_TYPE );
		$real_mime_type  = finfo_file( $finfo, $file['tmp_name'] );
		finfo_close( $finfo );

		if ( ! in_array( $real_mime_type, self::ALLOWED_MIME_TYPES, true ) ) {
			return array(
				'valid'   => false,
				'message' => 'Format non accepté. Utilisez une image JPG, PNG, WebP ou HEIC.',
			);
		}

		// Étape d : pour les formats que PHP sait lire nativement (JPEG, PNG,
		// WebP), on demande en plus à getimagesize() d'ouvrir le fichier. Si
		// elle échoue, cela veut dire que le fichier a la bonne signature mais
		// des données d'image cassées ou incomplètes. Le HEIC/HEIF n'est pas
		// géré par getimagesize(), donc on ne fait pas ce test pour ces deux
		// formats.
		$formats_lisibles_par_php = array( 'image/jpeg', 'image/png', 'image/webp' );

		if ( in_array( $real_mime_type, $formats_lisibles_par_php, true ) ) {
			$infos_image = getimagesize( $file['tmp_name'] );

			if ( false === $infos_image ) {
				return array(
					'valid'   => false,
					'message' => "Cette image semble corrompue ou illisible, merci d'en choisir une autre.",
				);
			}
		}

		// Étape e : on vérifie que le fichier ne dépasse pas la taille
		// maximale autorisée par le plugin (réglable dans l'administration).
		if ( $file['size'] > JTPA_Admin::get_max_file_size_bytes() ) {
			return array(
				'valid'   => false,
				'message' => sprintf( 'Cette image est trop lourde (%d Mo maximum).', JTPA_Admin::get_max_file_size_mb() ),
			);
		}

		// Étape f : toutes les vérifications sont passées, le fichier est valide.
		return array(
			'valid'          => true,
			'message'        => null,
			'real_mime_type' => $real_mime_type,
		);
	}
}
