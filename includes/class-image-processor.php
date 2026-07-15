<?php
/**
 * Convertit et redimensionne les photos avant leur envoi à l'API d'analyse.
 *
 * @package Jardin_Tropical_Plant_Analyzer
 */

// Si ce fichier est appelé directement en dehors de WordPress, on arrête tout.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Classe JTPA_Image_Processor.
 *
 * Prépare une photo validée pour l'analyse : conversion en JPEG (les fichiers
 * HEIC/HEIF ne sont pas acceptés par la plupart des API), et redimensionnement
 * si l'image est plus grande que nécessaire.
 */
class JTPA_Image_Processor {

	/**
	 * Nombre maximal de pixels (largeur x hauteur) recommandé par le
	 * fournisseur de l'API pour de meilleures performances (2 mégapixels).
	 *
	 * @var int
	 */
	const MAX_MEGAPIXELS = 2000000;

	/**
	 * Qualité de compression utilisée pour l'export JPEG (0 à 100).
	 *
	 * @var int
	 */
	const JPEG_QUALITY = 85;

	/**
	 * Vérifie si ce serveur peut vraiment convertir des fichiers HEIC.
	 *
	 * La présence de la classe Imagick ne suffit pas : il faut aussi que la
	 * bibliothèque système utilisée par Imagick ait été compilée avec le
	 * support du format HEIC, ce qui n'est pas toujours le cas.
	 *
	 * @return bool
	 */
	public static function is_heic_conversion_supported() {
		if ( ! class_exists( 'Imagick' ) ) {
			return false;
		}

		try {
			$imagick = new Imagick();
			$formats = $imagick->queryFormats( 'HEIC' );

			return ! empty( $formats );
		} catch ( \Exception $e ) {
			// On ne laisse jamais une exception remonter depuis cette méthode :
			// si quelque chose ne va pas, on considère simplement que le HEIC
			// n'est pas supporté.
			return false;
		}
	}

	/**
	 * Convertit une image en JPEG et la redimensionne si nécessaire.
	 *
	 * @param string $tmp_path       Chemin du fichier temporaire sur le disque.
	 * @param string $real_mime_type Type MIME réel du fichier (détecté par JTPA_Security).
	 * @return array Tableau avec 'success' (bool) et 'message' (string|null).
	 *               Si 'success' est true, contient aussi 'image_data'
	 *               (chaîne binaire JPEG), 'width', 'height' et 'final_size'.
	 */
	public static function process( $tmp_path, $real_mime_type ) {
		if ( 'image/heic' === $real_mime_type || 'image/heif' === $real_mime_type ) {
			return self::process_heic( $tmp_path );
		}

		return self::process_avec_gd( $tmp_path, $real_mime_type );
	}

	/**
	 * Traite un fichier HEIC/HEIF avec l'extension Imagick.
	 *
	 * @param string $tmp_path Chemin du fichier temporaire.
	 * @return array
	 */
	private static function process_heic( $tmp_path ) {
		if ( ! self::is_heic_conversion_supported() ) {
			return array(
				'success' => false,
				'message' => "Ce format de photo (HEIC) n'est pas pris en charge par ce serveur pour le moment. Vous pouvez utiliser directement l'appareil photo depuis cette fenêtre, ou choisir une image JPG, PNG ou WebP.",
			);
		}

		try {
			$imagick = new Imagick( $tmp_path );

			// Les photos prises avec un téléphone stockent souvent leur
			// orientation dans une métadonnée plutôt que de tourner les pixels
			// eux-mêmes. autoOrient() lit cette métadonnée, pivote l'image en
			// conséquence, puis la normalise pour que le résultat final
			// s'affiche toujours à l'endroit.
			$imagick->autoOrient();

			$imagick->setImageFormat( 'jpeg' );
			$imagick->setImageCompressionQuality( self::JPEG_QUALITY );

			$largeur = $imagick->getImageWidth();
			$hauteur = $imagick->getImageHeight();

			// Si l'image est plus grande que la taille recommandée, on la
			// redimensionne en conservant ses proportions.
			if ( $largeur * $hauteur > self::MAX_MEGAPIXELS ) {
				$echelle           = sqrt( self::MAX_MEGAPIXELS / ( $largeur * $hauteur ) );
				$nouvelle_largeur  = (int) round( $largeur * $echelle );
				$nouvelle_hauteur  = (int) round( $hauteur * $echelle );

				$imagick->resizeImage( $nouvelle_largeur, $nouvelle_hauteur, Imagick::FILTER_LANCZOS, 1, true );
			}

			$donnees_image = $imagick->getImageBlob();

			// On relit les dimensions APRÈS le redimensionnement éventuel.
			$largeur_finale = $imagick->getImageWidth();
			$hauteur_finale = $imagick->getImageHeight();

			$imagick->clear();
			$imagick->destroy();

			return array(
				'success'    => true,
				'message'    => null,
				'image_data' => $donnees_image,
				'width'      => $largeur_finale,
				'height'     => $hauteur_finale,
				'final_size' => strlen( $donnees_image ),
			);
		} catch ( \ImagickException $e ) {
			error_log( 'JTPA_Image_Processor (HEIC) : ' . $e->getMessage() );

			return array(
				'success' => false,
				'message' => "Cette image n'a pas pu être traitée, merci d'en essayer une autre.",
			);
		} catch ( \Exception $e ) {
			error_log( 'JTPA_Image_Processor (HEIC) : ' . $e->getMessage() );

			return array(
				'success' => false,
				'message' => "Cette image n'a pas pu être traitée, merci d'en essayer une autre.",
			);
		}
	}

	/**
	 * Traite un fichier JPEG, PNG ou WebP avec l'extension GD.
	 *
	 * @param string $tmp_path       Chemin du fichier temporaire.
	 * @param string $real_mime_type Type MIME réel du fichier (détecté par JTPA_Security).
	 * @return array
	 */
	private static function process_avec_gd( $tmp_path, $real_mime_type ) {
		if ( ! function_exists( 'imagecreatefromjpeg' ) || ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'imagecreatefromwebp' ) || ! function_exists( 'imagejpeg' ) ) {
			error_log( 'JTPA_Image_Processor : les fonctions GD nécessaires sont indisponibles sur ce serveur.' );

			return array(
				'success' => false,
				'message' => 'Le serveur ne peut pas traiter les images pour le moment, merci de réessayer plus tard.',
			);
		}

		// On utilise le type MIME déjà détecté par JTPA_Security pour choisir
		// la bonne fonction GD de chargement.
		switch ( $real_mime_type ) {
			case 'image/jpeg':
				$image = imagecreatefromjpeg( $tmp_path );
				break;
			case 'image/png':
				$image = imagecreatefrompng( $tmp_path );
				break;
			case 'image/webp':
				$image = imagecreatefromwebp( $tmp_path );
				break;
			default:
				$image = false;
				break;
		}

		if ( false === $image ) {
			return array(
				'success' => false,
				'message' => "Cette image n'a pas pu être traitée, merci d'en essayer une autre.",
			);
		}

		// Comme pour le HEIC, les photos JPEG de téléphone stockent souvent
		// leur orientation dans une métadonnée EXIF plutôt que dans les pixels
		// eux-mêmes. GD ne lit pas cette métadonnée automatiquement (contrairement
		// à Imagick), donc on la lit et on pivote nous-mêmes si nécessaire. Les
		// PNG et WebP ne portent quasiment jamais cette métadonnée en pratique
		// côté smartphone, donc on ne fait ce test que pour le JPEG.
		if ( 'image/jpeg' === $real_mime_type && function_exists( 'exif_read_data' ) ) {
			try {
				$exif = @exif_read_data( $tmp_path );

				if ( is_array( $exif ) && isset( $exif['Orientation'] ) ) {
					switch ( $exif['Orientation'] ) {
						case 3:
							$image = imagerotate( $image, 180, 0 );
							break;
						case 6:
							// Photo prise téléphone tourné vers la droite.
							$image = imagerotate( $image, -90, 0 );
							break;
						case 8:
							// Photo prise téléphone tourné vers la gauche.
							$image = imagerotate( $image, 90, 0 );
							break;
						default:
							// Valeurs 1, 2, 4, 5, 7 : cas de miroir trop rares
							// pour une photo de plante prise normalement, on ne
							// complexifie pas davantage.
							break;
					}
				}
			} catch ( \Exception $e ) {
				// exif_read_data() peut lever une erreur sur des métadonnées
				// corrompues : ce n'est pas critique, on continue simplement
				// avec l'image non réorientée plutôt que de faire échouer tout
				// le traitement pour ce détail.
			}
		}

		$largeur = imagesx( $image );
		$hauteur = imagesy( $image );

		// Si l'image est plus grande que la taille recommandée, on crée une
		// nouvelle image plus petite en conservant les proportions.
		if ( $largeur * $hauteur > self::MAX_MEGAPIXELS ) {
			$echelle          = sqrt( self::MAX_MEGAPIXELS / ( $largeur * $hauteur ) );
			$nouvelle_largeur = (int) round( $largeur * $echelle );
			$nouvelle_hauteur = (int) round( $hauteur * $echelle );

			$image_redimensionnee = imagecreatetruecolor( $nouvelle_largeur, $nouvelle_hauteur );
			imagecopyresampled( $image_redimensionnee, $image, 0, 0, 0, 0, $nouvelle_largeur, $nouvelle_hauteur, $largeur, $hauteur );
			imagedestroy( $image );

			$image_finale   = $image_redimensionnee;
			$largeur_finale = $nouvelle_largeur;
			$hauteur_finale = $nouvelle_hauteur;
		} else {
			$image_finale   = $image;
			$largeur_finale = $largeur;
			$hauteur_finale = $hauteur;
		}

		// On convertit l'image finale en JPEG directement en mémoire, sans
		// jamais écrire de fichier sur le disque.
		ob_start();
		imagejpeg( $image_finale, null, self::JPEG_QUALITY );
		$donnees_image = ob_get_clean();

		imagedestroy( $image_finale );

		return array(
			'success'    => true,
			'message'    => null,
			'image_data' => $donnees_image,
			'width'      => $largeur_finale,
			'height'     => $hauteur_finale,
			'final_size' => strlen( $donnees_image ),
		);
	}
}
